<?php

namespace App\Services\Accounts;

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Enums\VerificationStatus;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Membership;
use App\Models\PractitionerDocument;
use App\Models\PractitionerProfile;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Media\DocumentStore;
use App\Services\Membership\MembershipService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Closing accounts: by the user ("Delete my account"), by an admin, or in bulk
 * (php artisan app:clear-users).
 *
 * - No bookings or payments on record: the account and everything tied to it is
 *   deleted for good (profile, documents, photo, video, tickets, questions…).
 * - Bookings or payments on record: those stay for the other person and for the
 *   accounts, but the person is anonymised ("Deleted user"), their files are deleted,
 *   the profile is hidden and they can no longer log in.
 */
class AccountRemover
{
    /** Bookings still in progress: these must be cancelled or finished first. */
    public const ACTIVE_BOOKINGS = [BookingStatus::Requested, BookingStatus::AwaitingPayment, BookingStatus::Confirmed];

    /** Why this account can't be closed yet, or null when it can. */
    public function blocker(User $user): ?string
    {
        if ($user->role === Role::Admin) {
            return 'Admin accounts cannot be deleted here.';
        }
        $active = $this->bookingsFor(collect([$user->id]))
            ->whereIn('status', array_map(fn ($s) => $s->value, self::ACTIVE_BOOKINGS))
            ->where('starts_at', '>', now())->count();

        return $active > 0
            ? 'There '.($active === 1 ? 'is 1 upcoming booking' : "are {$active} upcoming bookings").' on this account. Please cancel or finish '.($active === 1 ? 'it' : 'them').' first.'
            : null;
    }

    /** @return 'deleted'|'anonymised' */
    public function close(User $user, ?User $by = null): string
    {
        if ($reason = $this->blocker($user)) {
            throw new InvalidArgumentException($reason);
        }

        $hasRecords = $this->bookingsFor(collect([$user->id]))->exists() || DB::table('payments')->where('user_id', $user->id)->exists();
        AuditLog::record($by ? 'user.deleted_by_admin' : 'user.deleted_own_account', $user, [
            'email' => $user->email, 'role' => $user->role->value, 'mode' => $hasRecords ? 'anonymised' : 'deleted',
        ]);

        // Stop any running plan first (and its Stripe auto-renewal) so nothing is charged again.
        if ($user->practitionerProfile) {
            app(MembershipService::class)->cancelAll($user->practitionerProfile);
        }

        if ($hasRecords) {
            $this->anonymise($user);

            return 'anonymised';
        }

        $this->deleteForGood(collect([$user->id]));

        return 'deleted';
    }

    /**
     * Hard delete of these users and everything tied to them, money records included.
     * Only for accounts without real bookings (or the bulk clean-up command).
     *
     * @param  Collection<int, int>  $userIds
     */
    public function deleteForGood(Collection $userIds): void
    {
        $profileIds = PractitionerProfile::query()->whereIn('user_id', $userIds)->pluck('id');
        $bookingIds = $this->bookingsFor($userIds)->pluck('id');

        // Verified practitioners: keep the licence / ID fingerprints (not the numbers) so the
        // same person can't simply open a fresh account. Unverified drafts leave nothing behind.
        PractitionerProfile::query()->whereIn('id', $profileIds)->whereNotNull('verified_at')
            ->where(fn ($q) => $q->whereNotNull('license_key')->orWhereNotNull('id_number_hash'))
            ->get(['license_key', 'id_number_hash'])
            ->each(fn ($p) => DB::table('closed_identities')->insert(['license_key' => $p->license_key, 'id_number_hash' => $p->id_number_hash, 'reason' => 'account deleted', 'closed_at' => now()]));
        $membershipIds = Membership::query()->whereIn('practitioner_profile_id', $profileIds)->pluck('id');
        $paymentIds = DB::table('payments')
            ->whereIn('user_id', $userIds)
            ->orWhere(fn ($q) => $q->where('payable_type', 'booking')->whereIn('payable_id', $bookingIds))
            ->orWhere(fn ($q) => $q->where('payable_type', 'membership')->whereIn('payable_id', $membershipIds))
            ->pluck('id');

        $publicFiles = PractitionerProfile::query()->whereIn('id', $profileIds)->get(['headshot_path', 'intro_video_path'])
            ->flatMap(fn ($p) => [$p->headshot_path, $p->intro_video_path])
            ->merge(Article::query()->whereIn('author_id', $userIds)->pluck('featured_image_path'))
            ->filter()->values()->all();
        $privateFiles = PractitionerDocument::query()->whereIn('practitioner_profile_id', $profileIds)->pluck('path')
            ->merge(TicketMessage::query()->whereIn('user_id', $userIds)->pluck('attachment_path'))
            ->merge(DB::table('booking_attachments')->whereIn('booking_id', $bookingIds)->pluck('path'))
            ->merge(DB::table('payouts')->whereIn('practitioner_profile_id', $profileIds)->pluck('receipt_path'))
            ->filter()->values()->all();

        DB::transaction(function () use ($userIds, $profileIds, $bookingIds, $paymentIds) {
            // Money records first: they deliberately block deletes (restrictOnDelete).
            DB::table('ledger_entries')->whereIn('practitioner_profile_id', $profileIds)->orWhereIn('booking_id', $bookingIds)->delete();
            DB::table('payouts')->whereIn('practitioner_profile_id', $profileIds)->delete();
            DB::table('payment_events')->whereIn('payment_id', $paymentIds)->delete();
            DB::table('payments')->whereIn('id', $paymentIds)->delete();
            DB::table('bookings')->whereIn('id', $bookingIds)->delete(); // reviews + history cascade

            DB::table('notifications')->where('notifiable_type', 'user')->whereIn('notifiable_id', $userIds)->delete();
            DB::table('sessions')->whereIn('user_id', $userIds)->delete();

            // Profiles, documents, availability, memberships, questions, answers,
            // articles, tickets and email codes all cascade from the user.
            User::withTrashed()->whereIn('id', $userIds)->forceDelete();
        });

        Storage::disk('public')->delete($publicFiles);
        Storage::disk(DocumentStore::DISK)->delete($privateFiles);
    }

    /** Keeps booking and payment history, removes the person. */
    private function anonymise(User $user): void
    {
        $profile = $user->practitionerProfile;
        $publicFiles = array_filter([$profile?->headshot_path, $profile?->intro_video_path]);
        // Documents, plus any reports a closed patient account attached to its bookings (health data).
        $patientFiles = DB::table('booking_attachments')->whereIn('booking_id', Booking::query()->where('patient_id', $user->id)->select('id'));
        $privateFiles = array_merge($profile ? $profile->documents()->pluck('path')->all() : [], (clone $patientFiles)->pluck('path')->all());
        $patientFiles->delete();

        $keys = $profile ? ['license_key' => $profile->license_key, 'id_number_hash' => $profile->id_number_hash] : [];

        DB::transaction(function () use ($user, $profile, $keys) {
            if ($profile) {
                $profile->documents()->delete();
                $profile->forceFill([
                    'verification_status' => VerificationStatus::Suspended,
                    'rejection_reason' => 'Account closed',
                    'is_public' => false, 'is_featured' => false,
                    'headshot_path' => null, 'intro_video_path' => null, 'intro_video_url' => null,
                    'bio' => null, 'headline' => null, 'whatsapp_number' => null, 'linkedin_url' => null,
                    'license_number' => null, 'clinics' => null, 'id_number' => null, 'payout_account' => null,
                ])->save();
                // Keep only the fingerprints of the licence / ID numbers, so the same person can't
                // close an account and open a fresh one to get round the free plan rules.
                DB::table('practitioner_profiles')->where('id', $profile->id)->update($keys);
            }
            $user->patientProfile?->forceFill(['phone' => null, 'date_of_birth' => null, 'birth_year' => null])->save();

            $user->forceFill([
                'name' => 'Deleted user',
                'email' => 'deleted-'.$user->id.'-'.Str::lower(Str::random(8)).'@deleted.invalid',
                'password' => Str::random(40),
                'remember_token' => null,
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
            ])->save();

            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('email_verification_codes')->where('user_id', $user->id)->delete();
            $user->delete(); // soft delete: can't log in, history keeps its foreign keys
        });

        Storage::disk('public')->delete($publicFiles);
        Storage::disk(DocumentStore::DISK)->delete($privateFiles);
    }

    private function bookingsFor(Collection $userIds)
    {
        $profileIds = PractitionerProfile::query()->whereIn('user_id', $userIds)->pluck('id');

        return Booking::query()->where(fn ($q) => $q->whereIn('patient_id', $userIds)->orWhereIn('practitioner_profile_id', $profileIds));
    }
}
