<?php

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Models\Country;
use App\Models\Language;
use App\Models\PractitionerProfile;
use App\Models\Specialty;
use App\Models\User;
use App\Services\Verification\ProfileChecklist;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Azmat's testing round 2, 10 Dec 2026. */
class ClientFeedbackDec10Test extends TestCase
{
    private function details(Specialty $specialty, array $overrides = []): array
    {
        return array_merge([
            'gender' => 'female', 'primary_specialty_id' => $specialty->id, 'qualifications' => 'MS Clinical Psychology',
            'years_experience' => 5, 'timezone' => 'Asia/Karachi', 'fee' => 3000, 'session_minutes' => 45,
        ], $overrides);
    }

    // No. 1: PMDC only for doctors
    public function test_licence_is_optional_for_psychologists_dietitians_and_therapists_but_required_for_doctors(): void
    {
        Storage::fake('local');
        $psych = Specialty::query()->where('slug', 'clinical-psychologists-counselors')->firstOrFail();
        $derm = Specialty::query()->where('slug', 'dermatologists')->firstOrFail();
        $this->assertFalse($psych->requires_licence);
        $this->assertFalse(Specialty::query()->where('slug', 'dietitians-clinical-nutritionists')->value('requires_licence'));
        $this->assertTrue($derm->requires_licence);

        $doctor = PractitionerProfile::factory()->create(['license_number' => null, 'licensing_body' => null]);
        $this->actingAs($doctor->user);

        $this->put(route('practitioner.onboarding.details'), $this->details($derm))->assertSessionHasErrors(['license_number', 'licensing_body']);
        $this->put(route('practitioner.onboarding.details'), $this->details($psych))->assertSessionHasNoErrors();
        $doctor->refresh();
        $this->assertNull($doctor->license_number);
        $this->assertTrue(app(ProfileChecklist::class)->for($doctor)['details']['done']);

        $this->get(route('practitioner.onboarding.show', ['step' => 'details']))->assertOk()->assertSee('PMDC is only for doctors.');

        // Licence certificate is optional too: ID + degree are enough.
        $this->assertSame([DocumentType::GovernmentId, DocumentType::Degree], $doctor->requiredDocumentTypes());
        $this->post(route('practitioner.onboarding.documents'), [
            'government_id' => [UploadedFile::fake()->image('cnic.jpg')],
            'degree' => [UploadedFile::fake()->create('ms.pdf', 300, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $this->assertTrue(app(ProfileChecklist::class)->for($doctor->fresh())['documents']['done']);
        $this->get(route('practitioner.onboarding.show', ['step' => 'documents']))->assertSee('Optional for your specialty');

        // A dermatologist still needs all three.
        $this->assertContains(DocumentType::License, PractitionerProfile::factory()->create(['primary_specialty_id' => $derm->id])->requiredDocumentTypes());
    }

    // No. 2: optional age instead of date of birth
    public function test_patient_can_register_without_age_or_with_an_age(): void
    {
        $base = [
            'role' => 'patient', 'name' => 'Sara Patient', 'password' => 'secret123', 'password_confirmation' => 'secret123',
            'gender' => 'female', 'country_id' => Country::query()->where('iso2', 'PK')->value('id'), 'terms' => '1', 'telehealth_consent' => '1',
        ];

        $this->get(route('register.patient'))->assertOk()->assertSee('Age')->assertDontSee('Date of birth');

        $this->post('/register', $base + ['email' => 'noage@example.com'])->assertSessionHasNoErrors();
        $this->assertNull(User::where('email', 'noage@example.com')->first()->patientProfile->age());
        $this->post('/logout');

        $this->post('/register', $base + ['email' => 'withage@example.com', 'age' => '28'])->assertSessionHasNoErrors();
        $this->assertSame(28, User::where('email', 'withage@example.com')->first()->patientProfile->age());
        $this->post('/logout');

        $this->post('/register', $base + ['email' => 'kid@example.com', 'age' => '10'])->assertSessionHasErrors(['age' => 'You need to be at least 13 years old to create an account.']);
    }

    // No. 3: other language
    public function test_patients_can_search_by_a_language_that_is_not_in_the_list(): void
    {
        foreach (['Punjabi', 'Pashto', 'Sindhi', 'Saraiki', 'Balochi'] as $name) {
            $this->assertTrue(Language::query()->where('name', $name)->exists(), "$name missing");
        }

        $hindko = PractitionerProfile::factory()->live()->create(['other_languages' => 'Hindko']);
        $punjabi = PractitionerProfile::factory()->live()->create();
        $punjabi->languages()->sync([Language::query()->where('code', 'pa')->value('id')]);
        $neither = PractitionerProfile::factory()->live()->create();

        $this->get('/')->assertOk()->assertSee('Other language…', false);

        $this->get(route('directory', ['language_other' => 'hindko']))->assertOk()
            ->assertSee($hindko->user->name)->assertDontSee($neither->user->name)->assertDontSee($punjabi->user->name);
        $this->get(route('directory', ['language_other' => 'Punjabi']))->assertOk()->assertSee($punjabi->user->name)->assertDontSee($hindko->user->name);
        $this->get(route('directory', ['languages' => ['pa'], 'language_other' => 'Hindko']))->assertOk()
            ->assertSee($punjabi->user->name)->assertSee($hindko->user->name)->assertDontSee($neither->user->name);
    }

    // No. 4: plans card only on request
    public function test_home_page_shows_a_practitioner_link_and_keeps_the_plans_card_folded(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Are you a practitioner?')->assertSee('See our plans')
            ->assertSee('id="plans-card"', false)->assertSee('x-show="open" x-cloak', false);
    }
}
