<?php

namespace Tests\Feature\Practitioner;

use App\Models\PractitionerProfile;
use App\Models\User;
use Tests\TestCase;

class ClinicsTest extends TestCase
{
    private function row(array $overrides = []): array
    {
        return array_merge(['name' => 'Ayaz Memorial Hospital', 'city' => 'Rawalpindi', 'days' => [1, 2, 3, 4, 5], 'from' => '17:30', 'to' => '20:00'], $overrides);
    }

    public function test_doctor_can_add_in_clinic_details_and_they_show_on_the_profile(): void
    {
        $doctor = PractitionerProfile::factory()->live()->create();

        $this->actingAs($doctor->user)->get(route('practitioner.onboarding.show', ['step' => 'details']))->assertOk()->assertSee('In-clinic practice');
        $this->actingAs($doctor->user)->put(route('practitioner.clinics.update'), ['clinics' => [$this->row()]])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals([['name' => 'Ayaz Memorial Hospital', 'city' => 'Rawalpindi', 'days' => [1, 2, 3, 4, 5], 'from' => '17:30', 'to' => '20:00']], $doctor->fresh()->clinics);

        $this->get(route('practitioners.show', $doctor->slug))->assertOk()
            ->assertSee('In-clinic')->assertSee('Ayaz Memorial Hospital')->assertSee('Rawalpindi')
            ->assertSee('Mon – Fri')->assertSee('5:30 pm – 8:00 pm');

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.verifications.show', $doctor))->assertOk()->assertSee('Ayaz Memorial Hospital');
    }

    public function test_it_is_optional_and_empty_rows_are_ignored(): void
    {
        $doctor = PractitionerProfile::factory()->live()->create();

        $this->actingAs($doctor->user)->put(route('practitioner.clinics.update'), ['clinics' => [['name' => '', 'city' => '', 'from' => '', 'to' => '']]])
            ->assertSessionHasNoErrors();
        $this->assertNull($doctor->fresh()->clinics);
        $this->get(route('practitioners.show', $doctor->slug))->assertOk()->assertDontSee('also sees patients in person');
    }

    public function test_removing_all_locations_clears_them(): void
    {
        $doctor = PractitionerProfile::factory()->live()->create(['clinics' => [$this->row()]]);

        $this->actingAs($doctor->user)->put(route('practitioner.clinics.update'), ['clinics' => ''])->assertSessionHasNoErrors();
        $this->assertNull($doctor->fresh()->clinics);
    }

    public function test_half_filled_rows_and_bad_times_are_rejected(): void
    {
        $doctor = PractitionerProfile::factory()->live()->create();

        $this->actingAs($doctor->user)->put(route('practitioner.clinics.update'), ['clinics' => [$this->row(['days' => [], 'city' => ''])]])
            ->assertSessionHasErrors(['clinics.0.days', 'clinics.0.city']);
        $this->actingAs($doctor->user)->put(route('practitioner.clinics.update'), ['clinics' => [$this->row(['from' => '20:00', 'to' => '17:30'])]])
            ->assertSessionHasErrors('clinics.0.to');
        $this->actingAs($doctor->user)->put(route('practitioner.clinics.update'), ['clinics' => array_fill(0, 4, $this->row())])
            ->assertSessionHasErrors('clinics');
        $this->assertNull($doctor->fresh()->clinics);
    }

    public function test_day_labels_read_naturally(): void
    {
        $this->assertSame('Mon – Fri', PractitionerProfile::daysLabel([5, 4, 3, 2, 1]));
        $this->assertSame('Mon, Wed, Fri', PractitionerProfile::daysLabel([1, 3, 5]));
        $this->assertSame('Mon – Wed, Sat, Sun', PractitionerProfile::daysLabel([1, 2, 3, 6, 7]));
        $this->assertSame('Every day', PractitionerProfile::daysLabel(range(1, 7)));
        $this->assertSame('9:00 am – 1:30 pm', PractitionerProfile::timeLabel('09:00', '13:30'));
    }

    public function test_patients_cannot_edit_clinics(): void
    {
        $this->actingAs(User::factory()->create())->put(route('practitioner.clinics.update'), ['clinics' => [$this->row()]])->assertForbidden();
    }
}
