<?php

namespace Tests\Feature\Practitioner;

use App\Models\PractitionerProfile;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class FailedSaveLoggingTest extends TestCase
{
    public function test_a_failed_profile_save_is_logged_with_the_fields_that_failed(): void
    {
        $doctor = PractitionerProfile::factory()->live()->create();
        Log::spy();

        $this->actingAs($doctor->user)
            ->from(route('practitioner.onboarding.show', ['step' => 'details']))
            ->put(route('practitioner.onboarding.details'), ['fee' => ''])
            ->assertRedirect()->assertSessionHasErrors(['fee', 'primary_specialty_id']);

        Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx) => $msg === 'Form save failed'
            && $ctx['status'] === 422
            && $ctx['user_id'] === $doctor->user_id
            && array_key_exists('fee', $ctx['errors']))->once();
    }

    public function test_public_pages_and_successful_reads_are_not_logged(): void
    {
        Log::spy();
        $this->get('/')->assertOk();
        Log::shouldNotHaveReceived('warning');
    }
}
