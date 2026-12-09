<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\VerificationStatus;
use App\Models\Article;
use App\Models\Booking;
use App\Models\Membership;
use App\Models\PractitionerProfile;
use App\Models\User;
use App\Services\Accounts\AccountRemover;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Removes every account except admins, plus everything tied to them: practitioner
 * profiles, documents, photos, videos, availability, memberships, bookings, payments,
 * ledger and payouts, reviews, questions, answers, articles, tickets and notifications.
 * Plans, specialties, settings, legal pages and admin accounts are kept.
 *
 *   php artisan app:clear-users                       # dry run: shows what would go
 *   php artisan app:clear-users --force               # remove all non-admin accounts
 *   php artisan app:clear-users --practitioners-only --force   # keep patient accounts
 *   php artisan app:clear-users --status=draft,rejected --force # only practitioners in these
 *                                         verification states (draft = "Profile incomplete",
 *                                         rejected = "Changes requested", pending, approved, suspended)
 */
class ClearUsers extends Command
{
    protected $signature = 'app:clear-users {--practitioners-only : Keep patient accounts} {--status= : Only practitioners with these verification statuses, comma-separated (implies --practitioners-only)} {--force : Actually delete (otherwise only reports)}';

    protected $description = 'Delete all practitioners (and optionally patients) with all their data, keeping admin accounts';

    public function handle(): int
    {
        $admins = User::withTrashed()->where('role', Role::Admin)->count();
        if ($admins === 0) {
            $this->error('No admin account exists. Create one first: php artisan app:create-admin');

            return self::FAILURE;
        }

        $statuses = collect(explode(',', (string) $this->option('status')))->map(fn ($s) => trim($s))->filter();
        $unknown = $statuses->reject(fn ($s) => VerificationStatus::tryFrom($s));
        if ($unknown->isNotEmpty()) {
            $this->error('Unknown status: '.$unknown->implode(', ').'. Use: '.collect(VerificationStatus::cases())->map->value->implode(', '));

            return self::FAILURE;
        }

        $roles = $this->option('practitioners-only') || $statuses->isNotEmpty() ? [Role::Practitioner] : [Role::Practitioner, Role::Patient];
        $userIds = User::withTrashed()->whereIn('role', $roles)
            ->when($statuses->isNotEmpty(), fn ($q) => $q->whereHas('practitionerProfile', fn ($p) => $p->whereIn('verification_status', $statuses)))
            ->pluck('id');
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

        app(AccountRemover::class)->deleteForGood($userIds);
        cache()->forget('settings.all');

        $this->info($statuses->isNotEmpty()
            ? 'Done. Practitioners with status '.$statuses->implode(', ').' were removed. Everyone else is unchanged.'
            : 'Done. Only admin accounts remain. Plans, specialties, settings and pages are unchanged.');

        return self::SUCCESS;
    }
}
