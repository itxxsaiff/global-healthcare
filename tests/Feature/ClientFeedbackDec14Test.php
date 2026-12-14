<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\PractitionerProfile;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\SlotService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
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
}
