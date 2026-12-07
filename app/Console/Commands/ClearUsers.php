<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Article;
use App\Models\Booking;
use App\Models\Membership;
use App\Models\PractitionerDocument;
use App\Models\PractitionerProfile;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Media\DocumentStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes every account except admins, plus everything tied to them: practitioner
 * profiles, documents, photos, videos, availability, memberships, bookings, payments,
 * ledger and payouts, reviews, questions, answers, articles, tickets and notifications.
 * Plans, specialties, settings, legal pages and admin accounts are kept.
 *
 *   php artisan app:clear-users                       # dry run: shows what would go
 *   php artisan app:clear-users --force               # remove all non-admin accounts
 *   php artisan app:clear-users --practitioners-only --force   # keep patient accounts
 */
class ClearUsers extends Command
{
    protected $signature = 'app:clear-users {--practitioners-only : Keep patient accounts} {--force : Actually delete (otherwise only reports)}';

    protected $description = 'Delete all practitioners (and optionally patients) with all their data, keeping admin accounts';

    public function handle(): int
    {
        $admins = User::withTrashed()->where('role', Role::Admin)->count();
        if ($admins === 0) {
            $this->error('No admin account exists. Create one first: php artisan app:create-admin');

            return self::FAILURE;
        }

        $roles = $this->option('practitioners-only') ? [Role::Practitioner] : [Role::Practitioner, Role::Patient];
        $userIds = User::withTrashed()->whereIn('role', $roles)->pluck('id');
        $profileIds = PractitionerProfile::query()->whereIn('user_id', $userIds)->pluck('id');
        $bookingIds = Booking::query()->whereIn('patient_id', $userIds)->orWhereIn('practitioner_profile_id', $profileIds)->pluck('id');
        $membershipIds = Membership::query()->whereIn('practitioner_profile_id', $profileIds)->pluck('id');
        $paymentIds = DB::table('payments')
            ->whereIn('user_id', $userIds)
            ->orWhere(fn ($q) => $q->where('payable_type', 'booking')->whereIn('payable_id', $bookingIds))
            ->orWhere(fn ($q) => $q->where('payable_type', 'membership')->whereIn('payable_id', $membershipIds))
            ->pluck('id');

        $this->table(['What will be deleted', 'Count'], [
            ['Practitioners', User::withTrashed()->whereIn('id', $userIds)->where('role', Role::Practitioner)->count()],
            ['Patients', User::withTrashed()->whereIn('id', $userIds)->where('role', Role::Patient)->count()],
            ['Bookings', $bookingIds->count()],
            ['Payments', $paymentIds->count()],
            ['Memberships', $membershipIds->count()],
            ['Ledger entries', DB::table('ledger_entries')->whereIn('practitioner_profile_id', $profileIds)->orWhereIn('booking_id', $bookingIds)->count()],
            ['Questions', DB::table('questions')->whereIn('patient_id', $userIds)->count()],
            ['Articles', Article::query()->whereIn('author_id', $userIds)->count()],
            ['Kept: admin accounts', $admins],
        ]);

        if (! $this->option('force')) {
            $this->warn('Nothing deleted yet. Run again with --force to delete the above.');

            return self::SUCCESS;
        }

        // Files to remove once the database rows are gone.
        $publicFiles = PractitionerProfile::query()->whereIn('id', $profileIds)->get(['headshot_path', 'intro_video_path'])
            ->flatMap(fn ($p) => [$p->headshot_path, $p->intro_video_path])
            ->merge(Article::query()->whereIn('author_id', $userIds)->pluck('featured_image_path'))
            ->filter()->values()->all();
        $privateFiles = PractitionerDocument::query()->whereIn('practitioner_profile_id', $profileIds)->pluck('path')
            ->merge(TicketMessage::query()->whereIn('user_id', $userIds)->pluck('attachment_path'))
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
        cache()->forget('settings.all');

        $this->info('Done. Only admin accounts remain. Plans, specialties, settings and pages are unchanged.');

        return self::SUCCESS;
    }
}
