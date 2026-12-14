<?php

namespace Tests\Feature\Public;

use App\Models\Page;
use App\Models\PractitionerProfile;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\SlotService;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Safepay website checklist. */
class ComplianceTest extends TestCase
{
    private const ADDRESS = 'Liaqat Rd, Ghulam Ali Street, Street No. 4, Lalazar Cly, Wah Cantt, Punjab, Pakistan';

    public function test_every_required_policy_page_exists_and_is_linked_in_the_footer(): void
    {
        $home = $this->get('/')->assertOk();

        foreach (['terms', 'privacy', 'refund-policy', 'complaints', 'service-delivery'] as $slug) {
            $this->assertNotNull(Page::where('slug', $slug)->first(), "Missing page {$slug}");
            $home->assertSee(route('pages.show', $slug), false);
            $this->get(route('pages.show', $slug))->assertOk()->assertDontSee('{business_name}')->assertDontSee('{support_email}');
        }
        $home->assertSee(route('contact'), false);
    }

    public function test_terms_name_the_business_owner_address_and_governing_law(): void
    {
        $this->get(route('pages.show', 'terms'))->assertOk()
            ->assertSee('AlBariCare')->assertSee('Ammara Idrees')->assertSee('Sole Proprietorship')
            ->assertSee(self::ADDRESS)->assertSee('Governing law and jurisdiction')
            ->assertSee('laws of the Islamic Republic of Pakistan')->assertSee('the competent courts of Pakistan');

        Setting::put('jurisdiction_city', 'Rawalpindi');
        $this->get(route('pages.show', 'terms'))->assertSee('the competent courts at Rawalpindi, Pakistan');
    }

    public function test_contact_page_and_footer_show_address_email_and_phone(): void
    {
        Setting::put('support_email', 'hello@allbari.com');
        Setting::put('support_phone', '+92 51 1234567');

        $this->get(route('contact'))->assertOk()
            ->assertSee(self::ADDRESS)->assertSee('hello@allbari.com')->assertSee('+92 51 1234567')->assertSee('AlBariCare');
        $this->get('/')->assertSee(self::ADDRESS)->assertSee('hello@allbari.com')->assertSee('+92 51 1234567');
    }

    public function test_unconfirmed_timelines_are_flagged_not_invented(): void
    {
        // Complaint times confirmed by the client; refund time still open.
        $this->get(route('pages.show', 'complaints'))->assertSee('within 24 hours')->assertSee('within 3–5 working days')->assertDontSee('[to be confirmed]');
        $this->get(route('pages.show', 'refund-policy'))->assertSee('[to be confirmed]');

        Setting::put('complaint_response_days', 2);
        Setting::put('complaint_resolution_days', 7);
        Setting::put('refund_processing_days', 10);

        $this->get(route('pages.show', 'complaints'))->assertSee('within 2 working days')->assertSee('within 7 working days')->assertDontSee('[to be confirmed]');
        $this->get(route('pages.show', 'refund-policy'))->assertSee('within 10 working days')->assertSee('24 hours');
    }

    public function test_admin_can_update_business_details(): void
    {
        $this->actingAs(User::factory()->admin()->create())->put(route('admin.settings.update'), [
            'business_name' => 'AlBariCare', 'business_owner' => 'Ammara Idrees', 'business_structure' => 'Sole Proprietorship',
            'business_address' => 'New address, Wah Cantt', 'support_phone' => '03001234567', 'jurisdiction_city' => '',
            'complaint_response_days' => '', 'complaint_resolution_days' => '', 'refund_processing_days' => '', 'no_show_report_hours' => 48,
            'platform_whatsapp' => '+923001112222', 'support_email' => 'help@example.com', 'request_response_hours' => 24, 'payment_window_hours' => 12,
            'min_notice_hours' => 0, 'booking_horizon_days' => 30, 'max_open_requests_per_patient' => 3, 'free_cancellation_hours' => 24,
            'membership_grace_days' => 3, 'document_max_kb' => 3072,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('03001234567', Setting::get('support_phone')); // leading zero kept
        $this->assertSame(0, Setting::get('min_notice_hours'));
        $this->assertSame('24 hours', Setting::get('complaint_response_days'), 'Empty falls back to the confirmed default');
        $this->get(route('contact'))->assertSee('New address, Wah Cantt')->assertSee('03001234567');
    }

    public function test_sign_up_screens_show_no_made_up_testimonial(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('A patient from Lahore');
    }

    public function test_demo_accounts_can_be_found_and_hidden(): void
    {
        $demo = PractitionerProfile::factory()->live()->create();
        $demo->user->forceFill(['email' => 'dr.demo@doctor.test'])->save();
        $real = PractitionerProfile::factory()->live()->create();
        $patient = User::factory()->create(['email' => 'fake@example.test']);
        foreach (range(0, 6) as $d) {
            $real->availabilityRules()->create(['weekday' => $d, 'start_time' => '08:00', 'end_time' => '22:00']);
        }
        Notification::fake();
        $booking = app(BookingService::class)
            ->request($patient, $real->fresh(), app(SlotService::class)->slotsUtc($real->fresh(), 7)[0], null, 'UTC');
        Review::query()->forceCreate([
            'booking_id' => $booking->id, 'patient_id' => $patient->id, 'practitioner_profile_id' => $real->id,
            'rating' => 5, 'body' => 'Fake review', 'status' => 'approved',
        ]);

        $this->artisan('app:demo-data')->assertSuccessful();
        $this->assertTrue($demo->fresh()->is_public); // report only

        $this->artisan('app:demo-data --hide')->assertSuccessful();
        $this->assertFalse($demo->fresh()->is_public);
        $this->assertTrue($real->fresh()->is_public);
        $this->assertSame('rejected', Review::first()->status->value);
        $this->get(route('practitioners.show', $real->slug))->assertDontSee('Fake review');
    }

    public function test_no_identity_or_bank_numbers_on_public_pages(): void
    {
        foreach (['/', route('contact'), route('pages.show', 'terms'), route('for-practitioners')] as $url) {
            $this->get($url)->assertDontSee('CNIC')->assertDontSee('IBAN')->assertDontSee('NTN');
        }
    }
}
