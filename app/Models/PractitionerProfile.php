<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Enums\Gender;
use App\Enums\Market;
use App\Enums\MembershipStatus;
use App\Enums\ModerationStatus;
use App\Enums\VerificationStatus;
use App\Support\Currencies;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PractitionerProfile extends Model
{
    use HasFactory, SoftDeletes;

    /** Titles offered in the dropdown; "Other" lets the doctor type their own (max 40 characters). */
    public const TITLES = ['Dr.', 'Prof.', 'Psychologist', 'Clinical Psychologist', 'Mr.', 'Ms.', 'Mrs.'];

    /** Up to this many files per document type (e.g. degree plus extra courses). */
    public const MAX_FILES_PER_DOCUMENT = 5;

    /** Client doc: bio capped at 200 words. */
    public const BIO_MAX_WORDS = 200;

    protected $fillable = [
        'slug', 'title', 'gender', 'country_id', 'city_id', 'city_other', 'timezone', 'market',
        'primary_specialty_id', 'headline', 'qualifications', 'license_number', 'licensing_body', 'id_number',
        'years_experience', 'fee_minor', 'fee_currency', 'second_fee_minor', 'second_currency', 'session_minutes', 'bio',
        'linkedin_url', 'intro_video_url', 'intro_video_path', 'intro_video_seconds', 'whatsapp_number', 'other_languages', 'other_specialties', 'other_conditions', 'headshot_path',
    ];

    protected static function booted(): void
    {
        // Comparable forms of the licence and ID numbers, used to spot a second account.
        static::saving(function (self $p) {
            if ($p->isDirty('license_number')) {
                $p->license_key = self::licenceKey($p->license_number);
            }
            if ($p->isDirty('id_number')) {
                $p->id_number_hash = self::idHash($p->id_number);
            }
        });
    }

    /** "PMDC 12345-P" → "PMDC12345P"; empty / N/A → null (nothing to compare). */
    public static function licenceKey(?string $number): ?string
    {
        $key = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $number));

        return in_array($key, ['', 'NA', 'NONE', 'NIL', 'NOTAPPLICABLE'], true) || strlen($key) < 3 ? null : substr($key, 0, 80);
    }

    /** Keyed hash of a CNIC / passport number (letters and digits only), so the number itself stays encrypted. */
    public static function idHash(?string $number): ?string
    {
        $key = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $number));

        return $key === '' ? null : hash_hmac('sha256', $key, (string) config('app.key'));
    }

    /** Another account already uses this licence or ID number? Returns that profile. */
    public static function duplicateOf(string $field, ?string $value, ?int $exceptId): ?self
    {
        [$column, $key] = $field === 'id_number' ? ['id_number_hash', self::idHash($value)] : ['license_key', self::licenceKey($value)];
        if (! $key) {
            return null;
        }

        return self::query()->where($column, $key)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->first()
            // A deleted verified account: report it as a (blank) match so the number stays blocked.
            ?? (DB::table('closed_identities')->where($column, $key)->exists() ? new self : null);
    }

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'market' => Market::class,
            'verification_status' => VerificationStatus::class,
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'is_public' => 'boolean',
            'is_featured' => 'boolean',
            'rating_avg' => 'float',
            'clinics' => 'array',
            'payout_account' => 'encrypted',
            'id_number' => 'encrypted',
            'bookings_paused' => 'boolean',
        ];
    }

    // ── Relationships ──────────────────────────────────────────────

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function primarySpecialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class, 'primary_specialty_id');
    }

    public function subSpecialties(): BelongsToMany
    {
        return $this->belongsToMany(Specialty::class, 'practitioner_specialty');
    }

    public function conditions(): BelongsToMany
    {
        return $this->belongsToMany(Condition::class);
    }

    public function languages(): BelongsToMany
    {
        return $this->belongsToMany(Language::class)->orderBy('sort');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function approvedTags(): BelongsToMany
    {
        return $this->tags()->where('status', ModerationStatus::Approved);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PractitionerDocument::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function activeMembership(): HasOne
    {
        return $this->hasOne(Membership::class)
            ->whereIn('status', [MembershipStatus::Active, MembershipStatus::PastDue])
            ->latestOfMany('starts_at');
    }

    public function availabilityRules(): HasMany
    {
        return $this->hasMany(AvailabilityRule::class)->orderBy('weekday')->orderBy('start_time');
    }

    public function availabilityExceptions(): HasMany
    {
        return $this->hasMany(AvailabilityException::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function approvedReviews(): HasMany
    {
        return $this->reviews()->where('status', ModerationStatus::Approved)->latest();
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    // ── Scopes ─────────────────────────────────────────────────────

    public function scopePublic(Builder $query): void
    {
        $query->where('is_public', true);
    }

    // ── Presentation helpers ───────────────────────────────────────

    public function displayName(): string
    {
        return trim(($this->title ? $this->title.' ' : '').$this->user?->name);
    }

    public function headshotUrl(): ?string
    {
        return $this->headshot_path ? Storage::disk('public')->url($this->headshot_path) : null;
    }

    public function feeLabel(): string
    {
        return Money::format($this->fee_minor, $this->fee_currency);
    }

    public function locationLabel(): string
    {
        return collect([$this->city?->name ?? $this->city_other, $this->country?->name])->filter()->implode(', ');
    }

    /** "Other" specialties typed by the doctor, e.g. "Grief counselling, Couples therapy". */
    public function otherSpecialtyList(): array
    {
        return self::splitList($this->other_specialties);
    }

    public function otherConditionList(): array
    {
        return self::splitList($this->other_conditions);
    }

    /** Comma-separated free text → clean, unique list. */
    public static function splitList(?string $text): array
    {
        return collect(explode(',', (string) $text))
            ->map(fn ($t) => trim(preg_replace('/\s+/', ' ', $t)))
            ->filter()->unique(fn ($t) => mb_strtolower($t))->values()->all();
    }

    public const MAX_CLINICS = 3;

    public const WEEKDAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    /**
     * Optional hospitals/clinics where the doctor also sees patients in person,
     * ready to display, e.g. "Mon – Fri" and "5:30 pm – 8:00 pm".
     *
     * @return list<array{name: string, city: string, days: string, time: string}>
     */
    public function clinicList(): array
    {
        return collect($this->clinics ?? [])->map(fn (array $c) => [
            'name' => (string) ($c['name'] ?? ''),
            'city' => (string) ($c['city'] ?? ''),
            'days' => self::daysLabel($c['days'] ?? []),
            'time' => self::timeLabel($c['from'] ?? null, $c['to'] ?? null),
        ])->filter(fn ($c) => $c['name'] !== '')->values()->all();
    }

    /** [1,2,3,4,5] → "Mon – Fri"; [1,3,5] → "Mon, Wed, Fri"; all seven → "Every day". */
    public static function daysLabel(array $days): string
    {
        $days = collect($days)->map(fn ($d) => (int) $d)->filter(fn ($d) => isset(self::WEEKDAYS[$d]))->unique()->sort()->values()->all();
        if (count($days) === 7) {
            return 'Every day';
        }

        $runs = [];
        foreach ($days as $d) {
            $last = array_key_last($runs);
            if ($last !== null && end($runs[$last]) === $d - 1) {
                $runs[$last][] = $d;
            } else {
                $runs[] = [$d];
            }
        }

        return collect($runs)->flatMap(fn ($run) => count($run) >= 3
            ? [self::WEEKDAYS[$run[0]].' – '.self::WEEKDAYS[end($run)]]
            : array_map(fn ($d) => self::WEEKDAYS[$d], $run))->implode(', ');
    }

    public static function timeLabel(?string $from, ?string $to): string
    {
        $fmt = fn (?string $t) => $t ? Carbon::createFromFormat('H:i', $t)->format('g:i A') : null;

        return collect([$fmt($from), $fmt($to)])->filter()->implode(' – ');
    }

    public function plan(): ?Plan
    {
        return $this->activeMembership?->plan;
    }

    /** The plan chosen in the profile wizard before submitting (step "Choose your plan"). */
    public function selectedPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'selected_plan_id');
    }

    /** A paid plan that is already running can't be swapped in the wizard (money was taken). */
    public function hasPaidPlanRunning(): bool
    {
        $plan = $this->plan();

        return $plan !== null && ! $plan->isFree();
    }

    /** The plan that counts: a running paid plan, else the one picked in the wizard, else the running one. */
    public function effectivePlan(): ?Plan
    {
        return $this->hasPaidPlanRunning() ? $this->plan() : ($this->selectedPlan ?? $this->plan());
    }

    /**
     * Payout account rule for Pakistani practitioners (client, 12 Dec 2026):
     * the free plan needs an account for commission payouts; paid plans must not have one.
     * Overseas practitioners: optional, never flagged.
     *
     * @return 'needed'|'not_needed'|null
     */
    public function payoutIssue(?Plan $plan = null): ?string
    {
        $plan ??= $this->effectivePlan();
        if (! $plan || $this->market !== Market::Pk) {
            return null;
        }
        $hasAccount = filled($this->payout_account);

        return match (true) {
            $plan->isFree() && ! $hasAccount => 'needed',
            ! $plan->isFree() && $hasAccount => 'not_needed',
            default => null,
        };
    }

    /**
     * Placeholders for the licence fields, by the practitioner's country.
     *
     * @return array{number: string, body: string, other_number: string, other_body: string}
     */
    public function licenceExamples(): array
    {
        $nonDoctorIntl = ['other_number' => 'e.g. registration or membership no., or N/A', 'other_body' => 'e.g. your national psychology / dietetics council, or N/A'];

        return match (strtoupper((string) $this->country?->iso2)) {
            'PK' => ['number' => 'e.g. PMDC 12345-P', 'body' => 'e.g. Pakistan Medical & Dental Council', 'other_number' => 'e.g. PPA-1234 or degree reg. no.', 'other_body' => 'e.g. PPA, PNDS'],
            'CA' => ['number' => 'e.g. CPSO #123456', 'body' => 'e.g. CPSO / your provincial College of Physicians and Surgeons'] + $nonDoctorIntl,
            'GB' => ['number' => 'e.g. GMC 1234567 or HCPC PYL12345', 'body' => 'e.g. GMC (doctors) or HCPC'] + $nonDoctorIntl,
            'AE' => ['number' => 'e.g. DHA-P-0123456', 'body' => 'e.g. DHA, MOHAP or DOH Abu Dhabi'] + $nonDoctorIntl,
            'AU' => ['number' => 'e.g. AHPRA MED0001234567', 'body' => 'e.g. AHPRA (Medical Board of Australia)'] + $nonDoctorIntl,
            'US' => ['number' => 'e.g. State License # A123456', 'body' => 'e.g. Medical Board of California (your State Medical Board)'] + $nonDoctorIntl,
            default => ['number' => 'e.g. GMC-1234567 or State License #', 'body' => 'e.g. National / State Medical or Health Council'] + $nonDoctorIntl,
        };
    }

    // ── Fees ───────────────────────────────────────────────────────

    /**
     * The optional second fee. Pakistani doctors: a USD fee for patients outside Pakistan.
     * Overseas doctors: a fee in their own currency for local clients (they choose the currency).
     */
    public function secondCurrency(): string
    {
        if ($this->fee_currency === 'PKR') {
            return 'USD';
        }

        return $this->second_currency
            ?: (Currencies::forCountry($this->country?->iso2) !== 'USD' ? Currencies::forCountry($this->country?->iso2) : null)
            ?: 'GBP';
    }

    public function secondFeeLabel(): ?string
    {
        return $this->second_fee_minor ? Money::format($this->second_fee_minor, $this->secondCurrency()) : null;
    }

    /** Who pays the second fee, e.g. "patients outside Pakistan", "local clients in Canada". */
    public function secondFeeAudience(): string
    {
        return match (true) {
            $this->fee_currency === 'PKR' => 'patients outside Pakistan',
            $this->secondCurrency() === 'PKR' => 'patients in Pakistan',
            $this->secondCurrency() === 'EUR' && Currencies::forCountry($this->country?->iso2) !== 'EUR' => 'patients in the eurozone',
            default => 'local clients'.($this->country ? ' in '.$this->country->name : ''),
        };
    }

    /** Who pays the main fee when a second fee is set. */
    public function mainFeeAudience(): string
    {
        return $this->fee_currency === 'PKR' ? 'patients in Pakistan' : 'patients elsewhere';
    }

    /** Does this patient pay the second fee? PK doctors: patients abroad. Overseas doctors: patients in that currency's country. */
    public function paysSecondFee(?User $patient): bool
    {
        $iso = $patient?->patientProfile?->country?->iso2;
        if (! $iso || ! $this->second_fee_minor) {
            return false;
        }

        return $this->fee_currency === 'PKR'
            ? strtoupper($iso) !== 'PK'
            : Currencies::forCountry($iso) === $this->secondCurrency();
    }

    /**
     * Fee (minor units) and currency for this patient: the second fee when it applies to them,
     * otherwise the normal fee.
     *
     * @return array{0: int, 1: string}
     */
    public function feeFor(?User $patient): array
    {
        return $this->paysSecondFee($patient)
            ? [(int) $this->second_fee_minor, $this->secondCurrency()]
            : [(int) $this->fee_minor, (string) $this->fee_currency];
    }

    public function feeLabelFor(?User $patient): string
    {
        [$minor, $currency] = $this->feeFor($patient);

        return Money::format($minor, $currency);
    }

    /** Readable online consultation hours from the weekly schedule, e.g. ["Mon – Fri", "5:00 pm – 8:00 pm"] rows. */
    public function onlineHours(): array
    {
        $rules = $this->relationLoaded('availabilityRules') ? $this->availabilityRules : $this->availabilityRules()->get();

        // Group days that share the same window(s); weekday 0 = Sunday in the schedule, 7 in clinic labels.
        return $rules->groupBy('weekday')
            ->map(fn ($g) => $g->sortBy('start_time')->map(fn ($r) => self::timeLabel(substr($r->start_time, 0, 5), substr($r->end_time, 0, 5)))->implode(', '))
            ->groupBy(fn ($time) => $time, true)
            ->map(fn ($days, $time) => ['days' => self::daysLabel($days->keys()->map(fn ($d) => $d === 0 ? 7 : $d)->all()), 'time' => $time])
            ->values()->all();
    }

    /** LinkedIn shows only on paid plans (client doc). */
    public function showsLinkedin(): bool
    {
        return (bool) $this->plan()?->shows_linkedin && filled($this->linkedin_url);
    }

    /** Doctor's own WhatsApp only on paid plans; Plan 1 enquiries go to the platform number. */
    public function publicWhatsapp(): ?string
    {
        if ($this->plan()?->direct_dealing && filled($this->whatsapp_number)) {
            return $this->whatsapp_number;
        }

        return Setting::get('platform_whatsapp');
    }

    public function videoEmbedUrl(): ?string
    {
        return $this->introVideo()['embed'] ?? null;
    }

    /**
     * The optional intro video, ready for the profile page (a click-to-play facade, so
     * nothing heavy loads until the visitor asks for it).
     *
     * @return array{type: 'youtube'|'vimeo'|'file', src: string, embed: string|null, thumb: string|null, seconds: int|null, length: string|null}|null
     */
    public function introVideo(): ?array
    {
        if ($this->intro_video_path) {
            return [
                'type' => 'file',
                'src' => Storage::disk('public')->url($this->intro_video_path),
                'embed' => null,
                'thumb' => $this->headshotUrl(),
                'seconds' => $this->intro_video_seconds,
                'length' => $this->intro_video_seconds ? intdiv($this->intro_video_seconds, 60).':'.str_pad((string) ($this->intro_video_seconds % 60), 2, '0', STR_PAD_LEFT) : null,
            ];
        }

        $parsed = self::parseVideoUrl($this->intro_video_url);
        if (! $parsed) {
            return null;
        }

        return [
            'type' => $parsed['provider'],
            'src' => $this->intro_video_url,
            'embed' => $parsed['provider'] === 'youtube'
                ? 'https://www.youtube-nocookie.com/embed/'.$parsed['id']
                : 'https://player.vimeo.com/video/'.$parsed['id'],
            'thumb' => $parsed['provider'] === 'youtube' ? 'https://i.ytimg.com/vi/'.$parsed['id'].'/hqdefault.jpg' : $this->headshotUrl(),
            'seconds' => null,
            'length' => null,
        ];
    }

    public function hasIntroVideo(): bool
    {
        return $this->introVideo() !== null;
    }

    /** @return array{provider: 'youtube'|'vimeo', id: string}|null */
    public static function parseVideoUrl(?string $url): ?array
    {
        if (! $url) {
            return null;
        }
        if (preg_match('~^https://(?:(?:www|m)\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~i', $url, $m)) {
            return ['provider' => 'youtube', 'id' => $m[1]];
        }
        if (preg_match('~^https://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)~i', $url, $m)) {
            return ['provider' => 'vimeo', 'id' => $m[1]];
        }

        return null;
    }

    /** Doctors need a PMDC (or similar) licence; psychologists, dietitians and therapists don't. */
    public function requiresLicence(): bool
    {
        return $this->primarySpecialty?->requires_licence ?? true;
    }

    /** @return list<DocumentType> documents needed before submitting for verification */
    public function requiredDocumentTypes(): array
    {
        return array_values(array_filter(DocumentType::required(), fn (DocumentType $t) => $t !== DocumentType::License || $this->requiresLicence()));
    }

    public function hasDocument(string $type): bool
    {
        return $this->documents->contains(fn ($d) => $d->type->value === $type);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
