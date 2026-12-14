<?php

namespace App\Http\Controllers\Practitioner;

use App\Enums\DocumentType;
use App\Enums\ModerationStatus;
use App\Enums\Role;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Practitioner\AboutRequest;
use App\Http\Requests\Practitioner\DetailsRequest;
use App\Http\Requests\Practitioner\DocumentsRequest;
use App\Http\Requests\Practitioner\FocusRequest;
use App\Models\AuditLog;
use App\Models\Condition;
use App\Models\Language;
use App\Models\PractitionerDocument;
use App\Models\PractitionerProfile;
use App\Models\Specialty;
use App\Models\Tag;
use App\Models\User;
use App\Notifications\PractitionerProfileChanged;
use App\Payments\PaymentManager;
use App\Services\Media\DocumentStore;
use App\Services\Media\ImageService;
use App\Services\Membership\MembershipService;
use App\Services\Verification\ProfileChecklist;
use App\Services\Verification\VerificationService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Practitioner profile wizard: details → focus → about → documents → plan → review & submit.
 * Once approved, the same screens are used to edit the profile.
 */
class OnboardingController extends Controller
{
    public const STEPS = [
        'details' => 'Professional details',
        'focus' => 'Specialties & languages',
        'about' => 'Bio, photo & video',
        'documents' => 'Documents',
        'plan' => 'Choose your plan',
        'review' => 'Review & submit',
    ];

    public function __construct(
        private readonly ProfileChecklist $checklist,
        private readonly VerificationService $verification,
        private readonly MembershipService $memberships,
    ) {}

    public function show(Request $request): View
    {
        $profile = $this->profile($request)->load(['country.cities', 'subSpecialties', 'conditions', 'languages', 'tags', 'documents', 'primarySpecialty', 'selectedPlan', 'activeMembership.plan', 'availabilityRules']);
        $step = array_key_exists($request->query('step'), self::STEPS) ? $request->query('step') : $this->firstIncompleteStep($profile);

        return view('practitioner.onboarding', [
            'profile' => $profile,
            'step' => $step,
            'steps' => self::STEPS,
            'checklist' => $this->checklist->for($profile),
            'editable' => $profile->verification_status->isEditable(),
            'specialties' => Specialty::tree(),
            'conditions' => Condition::query()->active()->orderBy('name')->get(['id', 'name']),
            'languages' => Language::query()->orderBy('sort')->get(['id', 'name']),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'documentTypes' => DocumentType::cases(),
            'plans' => $this->memberships->plansFor($profile),
        ]);
    }

    public function details(DetailsRequest $request): RedirectResponse
    {
        $profile = $this->profile($request);
        $data = $request->validated();
        $licenceChanged = $profile->license_number !== null && $profile->license_number !== ($data['license_number'] ?? null);

        if ((int) $profile->primary_specialty_id !== (int) $data['primary_specialty_id']) {
            $profile->subSpecialties()->detach(); // sub-specialties belong to the old parent
        }

        $otherCity = ($data['city_id'] ?? null) === 'other';
        $before = ['Title' => $profile->title, 'Qualifications' => $profile->qualifications, 'Main specialty' => $profile->primarySpecialty?->name];
        $profile->fill([
            ...collect($data)->except(['fee', 'second_fee', 'second_currency', 'title_other', 'city_other', 'id_number'])->all(),
            // An empty box never wipes a saved ID number.
            'id_number' => filled($data['id_number'] ?? null) ? Str::squish($data['id_number']) : $profile->id_number,
            'title' => ($data['title'] ?? null) === 'other' ? Str::squish($data['title_other']) : ($data['title'] ?? null),
            'city_id' => $otherCity ? null : ($data['city_id'] ?? null),
            'city_other' => $otherCity ? Str::squish($data['city_other']) : null,
            'fee_minor' => Money::toMinor($data['fee']),
            'second_fee_minor' => filled($data['second_fee'] ?? null) ? Money::toMinor($data['second_fee']) : null,
            // PK doctors' second fee is always USD; overseas doctors pick their local currency.
            'second_currency' => $profile->fee_currency === 'PKR' ? null : ($data['second_currency'] ?? null),
        ])->save();

        if ($licenceChanged) {
            $this->verification->requireReverification($profile, 'licence number');
        } elseif ($profile->verification_status === VerificationStatus::Approved) {
            // Fee and timing are the practitioner's to change; bigger changes are flagged for the team.
            $after = ['Title' => $profile->title, 'Qualifications' => $profile->qualifications, 'Main specialty' => $profile->fresh('primarySpecialty')->primarySpecialty?->name];
            $changes = collect($before)->filter(fn ($old, $label) => (string) $old !== (string) $after[$label])->map(fn ($old, $label) => [$old, $after[$label]])->all();
            if ($changes) {
                AuditLog::record('practitioner.important_change', $profile, $changes);
                Notification::send(User::query()->where('role', Role::Admin)->get(), new PractitionerProfileChanged($profile, $changes));
            }
        }

        return $this->next('details', 'Professional details saved.');
    }

    public function focus(FocusRequest $request): RedirectResponse
    {
        $profile = $this->profile($request);
        $data = $request->validated();

        $profile->subSpecialties()->sync($data['sub_specialties'] ?? []);
        $profile->conditions()->sync($data['conditions'] ?? []);
        $profile->languages()->sync($data['languages']);
        $list = fn (?string $text) => implode(', ', PractitionerProfile::splitList($text)) ?: null;
        $profile->forceFill([
            'other_languages' => $data['other_languages'] ?? null,
            'other_specialties' => $list($data['other_specialties'] ?? null),
            'other_conditions' => $list($data['other_conditions'] ?? null),
        ])->save();

        // Custom certifications (e.g. EMDR, Art Therapy) go into the admin approval queue.
        $names = collect(explode(',', (string) ($data['custom_tags'] ?? '')))
            ->map(fn ($t) => Str::of($t)->squish()->limit(40, '')->toString())->filter()->unique()->take(5);
        $tagIds = $names->map(function ($name) use ($request) {
            return Tag::query()->firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'status' => ModerationStatus::Pending, 'suggested_by' => $request->user()->id],
            )->id;
        });
        $profile->tags()->sync($tagIds);

        return $this->next('focus', 'Specialties and languages saved.');
    }

    public function about(AboutRequest $request, ImageService $images): RedirectResponse
    {
        $profile = $this->profile($request);
        $profile->fill($request->safe()->only(['headline', 'bio']));

        if ($request->hasFile('headshot')) {
            $profile->headshot_path = $images->storeHeadshot($request->file('headshot'), $profile->headshot_path);
        }
        $profile->save();

        return $this->next('about', 'Bio and photo saved.');
    }

    public function destroyPhoto(Request $request, ImageService $images): RedirectResponse
    {
        $profile = $this->profile($request);
        abort_unless($profile->verification_status->isEditable(), 403);

        $images->delete($profile->headshot_path);
        $profile->forceFill(['headshot_path' => null])->save();

        return redirect()->route('practitioner.onboarding.show', ['step' => 'about'])->with('success', 'Picture removed. Add a new one whenever you like.');
    }

    public function documents(DocumentsRequest $request, DocumentStore $store): RedirectResponse|JsonResponse
    {
        $profile = $this->profile($request);

        $count = 0;
        foreach (DocumentType::cases() as $type) {
            foreach (Arr::wrap($request->file($type->value)) as $file) {
                $store->store($profile, $type, $file);
                $count++;
            }
        }

        $this->verification->requireReverification($profile, 'documents');

        // Stay on this step until the required ones are in, so doctors can keep adding files.
        $done = $this->checklist->for($profile->load('documents'))['documents']['done'];
        // Background uploads send one file per request, so their message can't count the batch.
        $message = $request->expectsJson() ? 'Documents uploaded successfully.' : ($count === 1 ? '1 file uploaded securely.' : "{$count} files uploaded securely.");

        $response = $done
            ? $this->next('documents', $message)
            : redirect()->route('practitioner.onboarding.show', ['step' => 'documents'])->with('success', $message);

        // The upload screen sends files one by one in the background and moves on when all are in.
        return $request->expectsJson()
            ? response()->json(['redirect' => $response->getTargetUrl(), 'done' => $done, 'count' => $count])
            : $response;
    }

    public function destroyDocument(Request $request, PractitionerDocument $document, DocumentStore $store): RedirectResponse
    {
        $profile = $this->profile($request);
        abort_unless($document->practitioner_profile_id === $profile->id, 404);
        abort_unless($profile->verification_status->isEditable(), 403);

        $store->delete($document);
        $this->verification->requireReverification($profile, 'documents');

        return redirect()->route('practitioner.onboarding.show', ['step' => 'documents'])->with('success', 'File removed.');
    }

    /**
     * Step 5: the plan. Clicking a plan button saves it straight away (with the payout account
     * typed on the same screen); "Save account number" saves the account only.
     */
    public function plan(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);
        abort_unless($profile->verification_status->isEditable(), 403);
        // Verified profiles change plan on the Membership page; a paid plan already running is kept.
        $canPick = $profile->verification_status !== VerificationStatus::Approved && ! $profile->hasPaidPlanRunning();

        $data = $request->validate([
            'plan_id' => ['nullable', 'integer', function ($attr, $value, $fail) use ($profile) {
                if (! $this->memberships->plansFor($profile)->contains('id', (int) $value)) {
                    $fail('Please choose one of the plans shown.');
                }
            }],
            'payout_account' => ['nullable', 'string', 'max:160'],
        ]);

        $profile->forceFill([
            'selected_plan_id' => $canPick && filled($data['plan_id'] ?? null) ? (int) $data['plan_id'] : $profile->selected_plan_id,
            'payout_account' => filled($data['payout_account'] ?? null) ? Str::squish($data['payout_account']) : null,
        ])->save();
        $profile->load(['selectedPlan', 'activeMembership.plan']);
        $plan = $profile->effectivePlan();

        if (! $plan) {
            return back()->withErrors(['plan_id' => 'Please choose a plan.']);
        }
        if ($canPick && filled($data['plan_id'] ?? null)) {
            AuditLog::record('practitioner.plan_selected', $profile, ['plan' => $plan->code]);
        }

        // The payout box turns red on this screen when it doesn't match the plan.
        if ($profile->payoutIssue() || $profile->verification_status === VerificationStatus::Approved) {
            return redirect()->to(route('practitioner.onboarding.show', ['step' => 'plan']).($profile->payoutIssue() ? '#payout' : ''))
                ->with($profile->payoutIssue() ? 'info' : 'success', $profile->payoutIssue() ? "{$plan->name} plan selected. Please check your payout account below." : 'Payout account saved.');
        }

        return redirect()->route('practitioner.onboarding.show', ['step' => 'review'])->with('success', "{$plan->name} plan selected.");
    }

    /**
     * Final step. Free plan: recorded and the application goes to the verification queue.
     * Paid plan: the application goes to the queue and the practitioner pays right away;
     * the profile still only goes public once admin has verified the documents.
     */
    public function submit(Request $request, PaymentManager $gateways): RedirectResponse|View
    {
        $profile = $this->profile($request);
        $this->verification->submit($profile);

        $plan = $profile->effectivePlan();
        $submitted = 'Your application has been submitted for document verification. Your profile will go live once verified.';

        if (! $plan || $profile->activeMembership?->plan_id === $plan->id) {
            return redirect()->route('practitioner.dashboard')->with('success', $submitted);
        }

        if ($plan->isFree()) {
            $this->memberships->activateFree($profile, $plan, notify: false);

            return redirect()->route('practitioner.dashboard')->with('success', $submitted);
        }

        if (! $gateways->isAvailable((string) config("platform.gateways.{$profile->market->value}"))) {
            return redirect()->route('practitioner.dashboard')->with('success', $submitted.' Online card payment is still being set up, so our team will contact you to activate the '.$plan->name.' plan.');
        }

        $checkout = $this->memberships->choose($profile->fresh(), $plan);

        return $checkout?->redirectUrl ? redirect()->away($checkout->redirectUrl) : view('payments.redirect', ['checkout' => $checkout]);
    }

    /** Online consultation hours from the profile form: same window on the chosen days. */
    public function hours(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);
        $data = $request->validate([
            'online_days' => ['required', 'array', 'min:1'],
            'online_days.*' => ['integer', 'between:0,6'],
            'online_from' => ['required', 'date_format:H:i'],
            'online_to' => ['required', 'date_format:H:i', 'after:online_from'],
        ], [
            'online_days.required' => 'Choose at least one day.',
            'online_to.after' => 'The end time must be later than the start time.',
        ]);

        DB::transaction(function () use ($profile, $data) {
            $profile->availabilityRules()->delete();
            foreach (array_unique($data['online_days']) as $day) {
                $profile->availabilityRules()->create(['weekday' => (int) $day, 'start_time' => $data['online_from'], 'end_time' => $data['online_to']]);
            }
        });

        return redirect()->route('practitioner.onboarding.show', ['step' => 'details'])->withFragment('online-hours')->with('success', 'Online hours saved.');
    }

    private function profile(Request $request): PractitionerProfile
    {
        return $request->user()->practitionerProfile()->firstOrFail();
    }

    private function next(string $current, string $message): RedirectResponse
    {
        $keys = array_keys(self::STEPS);
        $next = $keys[array_search($current, $keys, true) + 1] ?? 'review';

        return redirect()->route('practitioner.onboarding.show', ['step' => $next])->with('success', $message);
    }

    private function firstIncompleteStep(PractitionerProfile $profile): string
    {
        if ($profile->verification_status !== VerificationStatus::Draft) {
            return 'review';
        }
        foreach ($this->checklist->for($profile) as $item) {
            if (! $item['done']) {
                return $item['step'];
            }
        }

        return 'review';
    }
}
