<?php

namespace Tests\Feature\Admin;

use App\Models\Booking;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PractitionerProfile;
use App\Models\Question;
use App\Models\User;
use App\Payments\DTOs\GatewayEvent;
use App\Payments\PaymentService;
use App\Services\Booking\BookingService;
use App\Services\Booking\SlotService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClearUsersTest extends TestCase
{
    private function paidBooking(PractitionerProfile $doctor, User $patient): Booking
    {
        foreach (range(0, 6) as $d) {
            $doctor->availabilityRules()->create(['weekday' => $d, 'start_time' => '08:00', 'end_time' => '22:00']);
        }
        $service = app(BookingService::class);
        $booking = $service->accept($service->request($patient, $doctor->fresh(), app(SlotService::class)->slotsUtc($doctor->fresh(), 7)[0], null, 'UTC'), $doctor->user);
        $this->actingAs($patient)->post(route('patient.bookings.pay', $booking));
        app(PaymentService::class)->handle(new GatewayEvent('fake', 'clr'.$booking->id, GatewayEvent::SUCCEEDED, paymentUuid: $booking->payments()->first()->uuid));

        return $booking->fresh();
    }

    public function test_removes_everyone_but_admins_with_all_their_data(): void
    {
        Notification::fake();
        Storage::fake('public');
        Storage::disk('public')->put('headshots/dr.webp', 'x');

        $admin = User::factory()->admin()->create();
        $doctor = PractitionerProfile::factory()->live()->create(['headshot_path' => 'headshots/dr.webp']);
        $patient = User::factory()->create();
        $this->paidBooking($doctor, $patient);
        Question::factory()->create(['patient_id' => $patient->id]);

        $this->assertGreaterThan(0, LedgerEntry::count());

        // Dry run deletes nothing.
        $this->artisan('app:clear-users')->assertSuccessful();
        $this->assertSame(3, User::count());

        $this->artisan('app:clear-users --force')->assertSuccessful();

        $this->assertSame([$admin->id], User::withTrashed()->pluck('id')->all());
        $this->assertSame(0, PractitionerProfile::count());
        $this->assertSame(0, Booking::count());
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, LedgerEntry::count());
        $this->assertSame(0, Question::count());
        $this->assertGreaterThan(0, Plan::count());
        Storage::disk('public')->assertMissing('headshots/dr.webp');

        $this->get('/')->assertOk();
        $this->get(route('directory'))->assertOk();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_can_keep_patients(): void
    {
        User::factory()->admin()->create();
        PractitionerProfile::factory()->live()->create();
        $patient = User::factory()->create();

        $this->artisan('app:clear-users --practitioners-only --force')->assertSuccessful();

        $this->assertSame(0, PractitionerProfile::count());
        $this->assertNotNull($patient->fresh());
    }

    public function test_refuses_without_an_admin(): void
    {
        PractitionerProfile::factory()->live()->create();

        $this->artisan('app:clear-users --force')->assertFailed();
        $this->assertSame(1, PractitionerProfile::count());
    }

    public function test_new_pakistan_prices_show_everywhere(): void
    {
        (require database_path('migrations/2026_12_07_100000_update_pakistan_pro_plan_prices.php'))->up();

        $this->get('/')->assertOk()->assertSee('Rs 2,500 / month')->assertDontSee('Rs 5,000 / month');
        $this->get(route('for-practitioners'))->assertOk()->assertSee('Rs 2,500')->assertSee('Rs 5,000')->assertSee('Rs 8,000')
            ->assertDontSee('Rs 27,000')->assertDontSee('Rs 50,000');

        $this->actingAs(PractitionerProfile::factory()->create()->user);
        $this->assertSame(250000, Plan::where('code', 'pk_pro_1m')->value('price_minor'));
        $this->assertSame(0, Plan::where('code', 'pk_free')->value('price_minor'));
        $this->assertSame(2000, Plan::where('code', 'pk_free')->value('commission_bps'));
    }
}
