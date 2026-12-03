<?php

namespace App\Console\Commands;

use App\Enums\ArticleStatus;
use App\Enums\ModerationStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Answer;
use App\Models\Article;
use App\Models\PractitionerProfile;
use App\Models\Question;
use App\Models\Review;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Finds demo/test accounts (emails ending in .test, as created by DemoSeeder) and,
 * with --hide, takes them and everything they wrote off the public site. Nothing is
 * deleted, so bookings and payment records stay intact.
 *
 *   php artisan app:demo-data          # report only
 *   php artisan app:demo-data --hide   # suspend them and unpublish their content
 */
class DemoData extends Command
{
    protected $signature = 'app:demo-data {--hide : Suspend demo accounts and unpublish their profiles, reviews, questions, answers and articles}';

    protected $description = 'Report (or hide) demo accounts and content so nothing fake shows on the live site';

    public function handle(): int
    {
        $users = User::query()->where('email', 'like', '%.test')->get();
        $ids = $users->pluck('id');
        $profileIds = PractitionerProfile::query()->whereIn('user_id', $ids)->pluck('id');

        $counts = [
            'Demo accounts' => $users->count(),
            '  of which practitioners' => $users->where('role', Role::Practitioner)->count(),
            '  of which admins' => $users->where('role', Role::Admin)->count(),
            'Public demo profiles' => PractitionerProfile::query()->whereIn('id', $profileIds)->where('is_public', true)->count(),
            'Published reviews by/for demo accounts' => Review::query()->where('status', ModerationStatus::Approved)
                ->where(fn ($q) => $q->whereIn('patient_id', $ids)->orWhereIn('practitioner_profile_id', $profileIds))->count(),
            'Published demo questions' => Question::query()->whereIn('patient_id', $ids)->where('status', ModerationStatus::Approved)->count(),
            'Published demo answers' => Answer::query()->whereIn('practitioner_profile_id', $profileIds)->where('status', ModerationStatus::Approved)->count(),
            'Published demo articles' => Article::query()->whereIn('author_id', $ids)->where('status', ArticleStatus::Approved)->count(),
        ];
        $this->table(['What', 'Count'], collect($counts)->map(fn ($v, $k) => [$k, $v])->values()->all());

        if ($users->isEmpty()) {
            $this->info('No demo accounts found. Nothing fake is shown on the site.');

            return self::SUCCESS;
        }

        if (! $this->option('hide')) {
            $this->line('Emails: '.$users->pluck('email')->implode(', '));
            $this->warn('Run again with --hide to take these off the public site.');

            return self::SUCCESS;
        }

        $realAdmins = User::query()->where('role', Role::Admin)->where('status', UserStatus::Active)->whereNotIn('id', $ids)->count();
        $toSuspend = $realAdmins > 0 ? $ids : $users->where('role', '!==', Role::Admin)->pluck('id');
        if ($realAdmins === 0 && $users->where('role', Role::Admin)->isNotEmpty()) {
            $this->warn('Demo admin left active because there is no other admin. Create one with: php artisan app:create-admin, then run this again.');
        }

        DB::transaction(function () use ($ids, $profileIds, $toSuspend) {
            User::query()->whereIn('id', $toSuspend)->update(['status' => UserStatus::Suspended]);
            PractitionerProfile::query()->whereIn('id', $profileIds)->update(['is_public' => false]);
            Review::query()->where(fn ($q) => $q->whereIn('patient_id', $ids)->orWhereIn('practitioner_profile_id', $profileIds))->update(['status' => ModerationStatus::Rejected]);
            Question::query()->whereIn('patient_id', $ids)->update(['status' => ModerationStatus::Rejected]);
            Answer::query()->whereIn('practitioner_profile_id', $profileIds)->update(['status' => ModerationStatus::Rejected]);
            Article::query()->whereIn('author_id', $ids)->update(['status' => ArticleStatus::Rejected]);
        });

        $this->info('Done. Demo accounts are suspended and their content is no longer public.');

        return self::SUCCESS;
    }
}
