<?php

namespace Tests\Feature;

use App\Enums\VerificationStatus;
use App\Models\Condition;
use App\Models\Country;
use App\Models\Language;
use App\Models\Plan;
use App\Models\PractitionerDocument;
use App\Models\PractitionerProfile;
use App\Models\User;
use App\Notifications\PractitionerProfileChanged;
use App\Notifications\PractitionerRejected;
use App\Services\Accounts\AccountRemover;
use App\Services\Booking\BookingService;
use App\Services\Booking\SlotService;
use App\Services\Media\DocumentStore;
use App\Services\Verification\ProfileChecklist;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Azmat's testing round 5, 13–14 Dec 2026. */
class ClientFeedbackDec14Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
    }

    private function patientIn(string $iso2): User
    {
        $u = User::factory()->create(['timezone' => 'UTC']);
        $u->patientProfile()->create(['country_id' => Country::where('iso2', $iso2)->value('id')]);

        return $u->fresh();
    }

    private function details(PractitionerProfile $p, array $extra = []): array
    {
        return [
            'title' => 'Dr.', 'gender' => 'female', 'primary_specialty_id' => $p->primary_specialty_id, 'qualifications' => 'MBBS',
            'license_number' => $p->license_number, 'licensing_body' => 'GMC', 'years_experience' => 5, 'timezone' => $p->timezone,
            'fee' => $p->fee_minor / 100, 'session_minutes' => 30, ...$extra,
        ];
    }

    // ── Text & mobile ───────────────────────────────────────────────

    public function test_complaints_page_shows_the_confirmed_times(): void
    {
        $this->get(route('pages.show', 'complaints'))->assertOk()
            ->assertSee('within 24 hours')->assertSee('within 3–5 working days')->assertDontSee('[to be confirmed]');
    }

    public function test_unknown_links_show_a_friendly_404(): void
    {
        $this->get('/no-such-page-here')->assertNotFound()->assertSee('Page not found')->assertSee('Go to the home page');
        $this->get('/doctor/nobody-at-all')->assertNotFound()->assertSee('Page not found');
    }

    public function test_profile_and_booking_pages_say_it_is_not_an_emergency_service(): void
    {
        $p = PractitionerProfile::factory()->live()->create();
        $this->get(route('practitioners.show', $p))->assertSee('Not for emergencies.')->assertSee('1122');
        $this->get(route('booking.create', $p->slug))->assertSee('Not for emergencies.');
    }

    // ── International practitioners ─────────────────────────────────

    public function test_licence_examples_follow_the_practitioners_country(): void
    {
        $cases = ['CA' => 'CPSO', 'GB' => 'GMC 1234567', 'AE' => 'DHA-P', 'AU' => 'AHPRA', 'US' => 'State License #', 'DE' => 'GMC-1234567 or State License #', 'PK' => 'PMDC 12345-P'];
        foreach ($cases as $iso => $expected) {
            $p = (new PractitionerProfile)->setRelation('country', new Country(['iso2' => $iso]));
            $this->assertStringContainsString($expected, $p->licenceExamples()['number'], $iso);
        }

        $uk = PractitionerProfile::factory()->international()->create();
        $this->actingAs($uk->user)->get(route('practitioner.onboarding.show', ['step' => 'details']))
            ->assertSee('GMC (doctors) or HCPC')->assertSee('write N/A if not applicable');
        $this->actingAs($uk->user)->get(route('practitioner.onboarding.show', ['step' => 'documents']))
            ->assertSee('Your national or state licensing / registration body (e.g. GMC, DHA, CPSO, PMDC).')->assertDontSee('PMDC, PNC');
    }

    public function test_overseas_doctor_sets_a_fee_in_their_own_currency_for_local_clients(): void
    {
        $uk = PractitionerProfile::factory()->international()->live('intl_1m')->create(['fee_minor' => 8000]);
        $this->actingAs($uk->user)->get(route('practitioner.onboarding.show', ['step' => 'details']))
            ->assertSee('Fee in your own currency for your local clients')->assertDontSee('Fee for patients in Pakistan (PKR)')
            ->assertSee('<option value="GBP" selected>GBP</option>', false);

        $this->actingAs($uk->user)->put(route('practitioner.onboarding.details'), $this->details($uk, ['second_fee' => 60, 'second_currency' => 'GBP']))
            ->assertSessionHasNoErrors();
        $uk->refresh();
        $this->assertSame(['GBP', 6000], [$uk->second_currency, (int) $uk->second_fee_minor]);
        $this->assertSame('£60', $uk->secondFeeLabel());

        foreach (range(0, 6) as $d) {
            $uk->availabilityRules()->create(['weekday' => $d, 'start_time' => '08:00', 'end_time' => '22:00']);
        }
        $uk = $uk->fresh();

        // A patient in the UK sees and pays pounds; anyone else pays dollars.
        $this->get(route('practitioners.show', $uk))->assertSee('$80')->assertSee('£60 for local clients in United Kingdom');
        $local = $this->patientIn('GB');
        $this->actingAs($local)->get(route('practitioners.show', $uk))->assertSee('£60')->assertSee('$80 for patients elsewhere');

        $slots = app(SlotService::class)->slotsUtc($uk, 7);
        $b = app(BookingService::class)->request($local, $uk, $slots[0], null, 'Europe/London');
        $this->assertSame([6000, 'GBP'], [(int) $b->fee_minor, $b->currency]);
        $b2 = app(BookingService::class)->request($this->patientIn('PK'), $uk, $slots[1], null, 'Asia/Karachi');
        $this->assertSame([8000, 'USD'], [(int) $b2->fee_minor, $b2->currency]);

        // Unsupported currency is refused.
        $this->actingAs($uk->user)->put(route('practitioner.onboarding.details'), $this->details($uk, ['second_fee' => 60, 'second_currency' => 'KWD']))
            ->assertSessionHasErrors('second_currency');
    }

    public function test_overseas_doctor_with_an_old_pkr_second_fee_still_charges_pakistani_patients_in_pkr(): void
    {
        $uk = PractitionerProfile::factory()->international()->live('intl_1m')->create(['second_fee_minor' => 500000, 'second_currency' => 'PKR']);
        $this->assertSame([500000, 'PKR'], $uk->feeFor($this->patientIn('PK')));
        $this->assertSame([8000, 'USD'], $uk->feeFor($this->patientIn('GB')));
    }

    public function test_pakistani_doctor_second_fee_is_still_usd_for_overseas_patients(): void
    {
        $pk = PractitionerProfile::factory()->live()->create(['fee_minor' => 300000, 'second_fee_minor' => 2500]);
        $this->assertSame([2500, 'USD'], $pk->feeFor($this->patientIn('GB')));
        $this->assertSame([300000, 'PKR'], $pk->feeFor($this->patientIn('PK')));
        $this->assertSame('patients outside Pakistan', $pk->secondFeeAudience());
    }

    // ── Faster document uploads ─────────────────────────────────────

    public function test_documents_can_be_sent_one_by_one_in_the_background(): void
    {
        $p = PractitionerProfile::factory()->create();
        $file = fn ($name) => UploadedFile::fake()->image($name, 1200, 900)->size(400);

        $this->actingAs($p->user)->postJson(route('practitioner.onboarding.documents'), ['government_id' => [$file('front.jpg')]])
            ->assertOk()->assertJson(['done' => false, 'count' => 1])
            ->assertJsonPath('redirect', route('practitioner.onboarding.show', ['step' => 'documents']));
        $this->actingAs($p->user)->postJson(route('practitioner.onboarding.documents'), ['degree' => [$file('degree.jpg')]])->assertOk();
        $this->actingAs($p->user)->postJson(route('practitioner.onboarding.documents'), ['license' => [$file('licence.jpg')]])
            ->assertOk()->assertJson(['done' => true])
            ->assertJsonPath('redirect', route('practitioner.onboarding.show', ['step' => 'plan']));

        // A bad file comes back as a readable error for that file.
        $this->actingAs($p->user)->postJson(route('practitioner.onboarding.documents'), ['degree' => [UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')]])
            ->assertStatus(422)->assertJsonPath('errors', fn ($e) => str_contains(json_encode($e), 'File size exceeds 5MB'));

        $this->actingAs($p->user)->get(route('practitioner.onboarding.show', ['step' => 'documents']))
            ->assertSee('data-upload-form', false)->assertSee('Uploading documents, please wait')->assertSee('photos are made smaller automatically');
    }

    // ── Verification & profile rules ───────────────────────────────

    private function pendingWithDocs(): PractitionerProfile
    {
        $p = PractitionerProfile::factory()->create(['verification_status' => VerificationStatus::Pending, 'submitted_at' => now(), 'headshot_path' => 'h.webp']);
        $p->languages()->attach(Language::where('code', 'en')->value('id'));
        $p->conditions()->attach(Condition::query()->value('id'));
        foreach ($p->requiredDocumentTypes() as $type) {
            app(DocumentStore::class)->store($p, $type, UploadedFile::fake()->create($type->value.'.pdf', 50, 'application/pdf'));
        }
        $p->forceFill(['selected_plan_id' => Plan::where('code', 'pk_free')->value('id'), 'payout_account' => 'JazzCash 0300 1111111'])->save();

        return $p->fresh();
    }

    public function test_admin_can_send_back_one_document_with_a_reason_and_only_that_one_is_re_uploaded(): void
    {
        $p = $this->pendingWithDocs();
        $admin = User::factory()->admin()->create();
        $degree = $p->documents()->where('type', 'degree')->first();

        $this->actingAs($admin)->get(route('admin.verifications.show', $p))->assertSee('Ask for a new file');
        $this->actingAs($admin)->post(route('admin.verifications.documents.reject', $degree), ['note' => 'Too blurry to read, please upload a clear scan.'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('admin.verifications.show', $p))->assertSee('1 file marked for a new upload')->assertSee('Too blurry to read');

        // Send back without typing anything else.
        $this->actingAs($admin)->post(route('admin.verifications.reject', $p), ['reason' => ''])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(VerificationStatus::Rejected, $p->verification_status);
        Notification::assertSentTo($p->user, PractitionerRejected::class, function ($n) use ($p) {
            $mail = $n->toMail($p->user)->render();

            return str_contains($mail, 'Educational degree') && str_contains($mail, 'Too blurry to read');
        });

        // Screen: reason next to the file, upload box only for the degree.
        $page = $this->actingAs($p->user)->get(route('practitioner.onboarding.show', ['step' => 'documents']))->assertOk()
            ->assertSee('Our team needs a new file for:')->assertSee('Too blurry to read');
        $this->assertStringContainsString('name="degree[]"', $page->getContent());
        $this->assertStringNotContainsString('name="government_id[]"', $page->getContent());
        $this->actingAs($p->user)->get(route('practitioner.dashboard'))->assertSee('Upload the new files');

        // The sent-back file doesn't count until a new one is in.
        $this->assertFalse(app(ProfileChecklist::class)->for($p)['documents']['done']);
        $this->actingAs($p->user)->post(route('practitioner.onboarding.documents'), ['degree' => [UploadedFile::fake()->create('degree-clear.pdf', 80, 'application/pdf')]]);
        $this->assertTrue(app(ProfileChecklist::class)->for($p->fresh())['documents']['done']);

        // On approval the old rejected file is removed.
        $this->actingAs($p->user)->post(route('practitioner.onboarding.submit'));
        $this->actingAs($admin)->post(route('admin.verifications.approve', $p->fresh()));
        $this->assertNull(PractitionerDocument::find($degree->id));
        $this->assertSame(3, $p->documents()->count());
    }

    public function test_the_same_licence_or_cnic_cannot_open_a_second_account(): void
    {
        $first = PractitionerProfile::factory()->live()->create(['license_number' => 'PMDC 55555-P', 'id_number' => '37405-1234567-1']);
        $second = PractitionerProfile::factory()->create();

        $this->actingAs($second->user)->put(route('practitioner.onboarding.details'), $this->details($second, ['license_number' => 'pmdc-55555p', 'licensing_body' => 'PMDC', 'timezone' => 'Asia/Karachi']))
            ->assertSessionHasErrors(['license_number' => 'This licence number is already registered with another account. If it is yours, please log in to that account or contact support.']);
        $this->actingAs($second->user)->put(route('practitioner.onboarding.details'), $this->details($second, ['id_number' => '3740512345671', 'timezone' => 'Asia/Karachi']))
            ->assertSessionHasErrors('id_number');

        // N/A never clashes; the number itself is stored encrypted.
        $this->assertNull(PractitionerProfile::licenceKey('N/A'));
        $this->assertNotSame('37405-1234567-1', \DB::table('practitioner_profiles')->where('id', $first->id)->value('id_number'));

        // Closing the first account keeps the fingerprint, so it still can't be reused.
        app(AccountRemover::class)->close($first->user);
        $this->assertNotNull(PractitionerProfile::duplicateOf('id_number', '37405 1234567 1', $second->id));
        $this->assertNotNull(PractitionerProfile::duplicateOf('license_number', 'PMDC 55555-P', $second->id));

        // New applications must give the number.
        $draft = PractitionerProfile::factory()->create(['id_number' => null]);
        $this->actingAs($draft->user)->put(route('practitioner.onboarding.details'), $this->details($draft, ['timezone' => 'Asia/Karachi']))
            ->assertSessionHasErrors('id_number');
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.verifications.show', $second))->assertOk()->assertSee('CNIC / passport');
    }

    public function test_fee_and_timing_changes_are_free_but_big_changes_alert_the_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $p = PractitionerProfile::factory()->live()->create(['qualifications' => 'MBBS', 'timezone' => 'Asia/Karachi']);

        $this->actingAs($p->user)->put(route('practitioner.onboarding.details'), $this->details($p, ['fee' => 4000]))->assertSessionHasNoErrors();
        Notification::assertNotSentTo($admin, PractitionerProfileChanged::class);

        $this->actingAs($p->user)->put(route('practitioner.onboarding.details'), $this->details($p->fresh(), ['qualifications' => 'MBBS, FCPS (Dermatology)']))->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertTrue($p->is_public, 'Stays live');
        Notification::assertSentTo($admin, PractitionerProfileChanged::class, fn ($n) => isset($n->changes['Qualifications']) && $n->changes['Qualifications'][1] === 'MBBS, FCPS (Dermatology)');
    }

    public function test_practitioner_can_pause_and_resume_new_bookings(): void
    {
        $p = PractitionerProfile::factory()->live()->create();
        foreach (range(0, 6) as $d) {
            $p->availabilityRules()->create(['weekday' => $d, 'start_time' => '09:00', 'end_time' => '21:00']);
        }

        $this->actingAs($p->user)->get(route('practitioner.dashboard'))->assertSee('Pause bookings / Unavailable');
        $this->actingAs($p->user)->post(route('practitioner.availability.pause'), ['paused' => 1])->assertSessionHas('success');
        $p->refresh();
        $this->assertTrue($p->bookings_paused);
        $this->assertTrue($p->is_public, 'Profile stays visible');

        auth()->logout();
        $this->get(route('practitioners.show', $p))->assertSee('Not taking new bookings right now');
        $this->get(route('booking.create', $p->slug))->assertRedirect(route('practitioners.show', $p));
        $slot = app(SlotService::class)->slotsUtc($p, 7)[0];
        $this->expectException(ValidationException::class);
        try {
            app(BookingService::class)->request($this->patientIn('PK'), $p, $slot, null, 'Asia/Karachi');
        } finally {
            $this->actingAs($p->user)->post(route('practitioner.availability.pause'), ['paused' => 0]);
            $this->assertFalse($p->fresh()->bookings_paused);
        }
    }
}
