<?php

namespace Tests\Feature\Practitioner;

use App\Enums\DocumentType;
use App\Models\City;
use App\Models\Language;
use App\Models\PractitionerProfile;
use App\Models\Specialty;
use App\Models\User;
use App\Services\Verification\ProfileChecklist;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Azmat's testing round, 9 Dec 2026. */
class ClientFeedbackDec9Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
    }

    private function details(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Dr.', 'gender' => 'female', 'primary_specialty_id' => Specialty::query()->whereNull('parent_id')->value('id'),
            'qualifications' => 'MS Clinical Psychology', 'license_number' => 'PMDC-9', 'licensing_body' => 'PMDC',
            'years_experience' => 4, 'timezone' => 'Asia/Karachi', 'fee' => 3000, 'session_minutes' => 45,
        ], $overrides);
    }

    // No. 2: titles
    public function test_psychologist_titles_and_a_custom_title(): void
    {
        $doctor = PractitionerProfile::factory()->create();
        $this->actingAs($doctor->user);

        $this->get(route('practitioner.onboarding.show', ['step' => 'details']))->assertOk()
            ->assertSee('Clinical Psychologist')->assertSee('Other (type your own)');

        $this->put(route('practitioner.onboarding.details'), $this->details(['title' => 'Clinical Psychologist']))->assertSessionHasNoErrors();
        $this->assertSame('Clinical Psychologist', $doctor->fresh()->title);
        $this->assertStringStartsWith('Clinical Psychologist ', $doctor->fresh()->displayName());

        $this->put(route('practitioner.onboarding.details'), $this->details(['title' => 'other', 'title_other' => '  Dietitian ']))->assertSessionHasNoErrors();
        $this->assertSame('Dietitian', $doctor->fresh()->title);
        $this->get(route('practitioner.onboarding.show', ['step' => 'details']))->assertSee('value="Dietitian"', false);

        $this->put(route('practitioner.onboarding.details'), $this->details(['title' => 'other', 'title_other' => '']))->assertSessionHasErrors('title_other');
        $this->put(route('practitioner.onboarding.details'), $this->details(['title' => 'King']))->assertSessionHasErrors('title');
    }

    // No. 3: other city
    public function test_doctor_can_type_a_city_that_is_not_listed_and_patients_can_find_it(): void
    {
        $doctor = PractitionerProfile::factory()->live()->create();
        $same = ['license_number' => $doctor->license_number]; // a new licence number would send them back to review
        $this->actingAs($doctor->user)->put(route('practitioner.onboarding.details'), $this->details($same + ['city_id' => 'other', 'city_other' => 'Wah Cantt']))
            ->assertSessionHasNoErrors();

        $doctor->refresh();
        $this->assertNull($doctor->city_id);
        $this->assertSame('Wah Cantt', $doctor->city_other);
        $this->assertStringContainsString('Wah Cantt, Pakistan', $doctor->locationLabel());

        $this->get(route('directory', ['q' => 'wah cantt']))->assertOk()->assertSee($doctor->user->name);
        $this->get(route('directory', ['country' => 'pk', 'city' => 'other', 'city_name' => 'Wah']))->assertOk()->assertSee($doctor->user->name)->assertSee('Other city');

        // Picking a listed city again clears the typed one.
        $city = City::query()->where('country_id', $doctor->country_id)->firstOrFail();
        $this->actingAs($doctor->user)->put(route('practitioner.onboarding.details'), $this->details($same + ['city_id' => $city->id, 'city_other' => 'Wah Cantt']))->assertSessionHasNoErrors();
        $this->assertSame($city->id, $doctor->fresh()->city_id);
        $this->assertNull($doctor->fresh()->city_other);

        $this->actingAs($doctor->user)->put(route('practitioner.onboarding.details'), $this->details(['city_id' => 'other']))->assertSessionHasErrors('city_other');
        $this->actingAs($doctor->user)->put(route('practitioner.onboarding.details'), $this->details(['city_id' => 999999]))->assertSessionHasErrors('city_id');
    }

    // No. 4: other specialties / conditions
    public function test_other_specialties_and_conditions_are_saved_shown_and_searchable(): void
    {
        $doctor = PractitionerProfile::factory()->live()->create();
        $this->actingAs($doctor->user)->get(route('practitioner.onboarding.show', ['step' => 'focus']))->assertOk()->assertSee('Your other specialties');

        $this->actingAs($doctor->user)->put(route('practitioner.onboarding.focus'), [
            'languages' => [Language::query()->value('id')],
            'other_specialties' => 'Grief counselling,  couples therapy , Grief Counselling,',
            'other_conditions' => 'Phobias',
        ])->assertSessionHasNoErrors();

        $doctor->refresh();
        $this->assertSame('Grief counselling, couples therapy', $doctor->other_specialties);
        $this->assertSame(['Grief counselling', 'couples therapy'], $doctor->otherSpecialtyList());

        $this->get(route('practitioners.show', $doctor->slug))->assertOk()->assertSee('Grief counselling')->assertSee('couples therapy')->assertSee('Phobias');
        $this->get(route('directory', ['q' => 'grief']))->assertOk()->assertSee($doctor->user->name);
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.verifications.show', $doctor))->assertOk()->assertSee('Grief counselling');
    }

    // No. 5: several documents per type, 5 MB
    public function test_doctor_can_upload_several_files_per_document_and_remove_one(): void
    {
        $doctor = PractitionerProfile::factory()->create();
        $this->actingAs($doctor->user);

        $this->post(route('practitioner.onboarding.documents'), [
            'degree' => [
                UploadedFile::fake()->create('mbbs.pdf', 4500, 'application/pdf'), // 4.4 MB: fine now
                UploadedFile::fake()->image('ms-psychology.jpg')->size(900),
            ],
            'certificate' => [UploadedFile::fake()->create('cbt-course.pdf', 300, 'application/pdf')],
        ])->assertSessionHasNoErrors()->assertRedirect(route('practitioner.onboarding.show', ['step' => 'documents']));

        $this->assertSame(2, $doctor->documents()->where('type', DocumentType::Degree)->count());
        $this->assertSame(1, $doctor->documents()->where('type', DocumentType::Certificate)->count());
        $this->get(route('practitioner.onboarding.show', ['step' => 'documents']))->assertOk()
            ->assertSee('mbbs.pdf')->assertSee('ms-psychology.jpg')->assertSee('Other certificates &amp; courses', false)->assertSee('You can add 3 more.');

        // Over the limit of 5 per type.
        $this->post(route('practitioner.onboarding.documents'), [
            'degree' => array_map(fn ($i) => UploadedFile::fake()->create("d{$i}.pdf", 100, 'application/pdf'), range(1, 4)),
        ])->assertSessionHasErrors('degree');

        // Remove one.
        $doc = $doctor->documents()->where('original_name', 'mbbs.pdf')->firstOrFail();
        $this->delete(route('practitioner.onboarding.documents.destroy', $doc))->assertRedirect();
        $this->assertModelMissing($doc);
        Storage::disk('local')->assertMissing($doc->path);

        // Not someone else's.
        $other = PractitionerProfile::factory()->create();
        $theirs = $other->documents()->create(['type' => DocumentType::Degree, 'path' => 'x', 'original_name' => 'x.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => str_repeat('a', 64)]);
        $this->delete(route('practitioner.onboarding.documents.destroy', $theirs))->assertNotFound();

        // Certificates are optional: ID + degree + licence complete the step.
        $this->assertFalse(app(ProfileChecklist::class)->for($doctor->fresh())['documents']['done']);
        $this->post(route('practitioner.onboarding.documents'), [
            'government_id' => [UploadedFile::fake()->image('cnic-front.jpg'), UploadedFile::fake()->image('cnic-back.jpg')],
            'license' => [UploadedFile::fake()->create('pmdc.pdf', 200, 'application/pdf')],
        ])->assertSessionHasNoErrors()->assertRedirect(route('practitioner.onboarding.show', ['step' => 'review']));
        $this->assertTrue(app(ProfileChecklist::class)->for($doctor->fresh())['documents']['done']);

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.verifications.show', $doctor))->assertOk()
            ->assertSee('cnic-front.jpg')->assertSee('cnic-back.jpg')->assertSee('2 files');
    }

    // No. 6: any picture, up to 5 MB
    public function test_profile_picture_can_be_any_image_up_to_5mb(): void
    {
        $doctor = PractitionerProfile::factory()->create(['headshot_path' => null]);
        $this->actingAs($doctor->user)->get(route('practitioner.onboarding.show', ['step' => 'about']))->assertOk()
            ->assertSee('Profile picture')->assertSee("doesn't have to be a picture of you", false)->assertDontSee('Professional headshot');

        $this->actingAs($doctor->user)->post(route('practitioner.onboarding.about'), [
            'headline' => 'Calm, practical support for anxiety and stress.',
            'bio' => str_repeat('word ', 60),
            'headshot' => UploadedFile::fake()->image('flowers.jpg', 250, 250)->size(4500),
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($doctor->fresh()->headshot_path);
    }

    // No. 1: can't log back in
    public function test_failed_login_is_logged_and_explains_how_to_recover(): void
    {
        $user = User::factory()->practitioner()->create(['email' => 'amna@example.com', 'password' => 'right-pass1']);
        Log::spy();

        $this->get(route('login'))->assertSee('name="remember" id="remember" checked', false);
        $this->from(route('login'))->post('/login', ['email' => 'amna@example.com', 'password' => 'wrong-pass1'])
            ->assertSessionHasErrors(['email' => "That email and password don't match. Check the password for typos (tap the eye to see it), or reset it below."]);
        $this->assertGuest();
        $this->followingRedirects()->from(route('login'))->post('/login', ['email' => 'amna@example.com', 'password' => 'wrong-pass1'])
            ->assertSee('Reset it by email');

        Log::shouldHaveReceived('info')->withArgs(fn ($msg, $ctx) => $msg === 'Login failed' && $ctx['email'] === 'amna@example.com' && $ctx['account_exists'] === true)->atLeast()->once();
        Log::shouldNotHaveReceived('info', fn ($msg, $ctx = []) => str_contains(json_encode($ctx), 'wrong-pass1'));

        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'x12345678']);
        Log::shouldHaveReceived('info')->withArgs(fn ($msg, $ctx) => $msg === 'Login failed' && $ctx['account_exists'] === false)->once();
    }

    public function test_admin_can_send_a_doctor_a_password_reset_link(): void
    {
        Notification::fake();
        $doctor = PractitionerProfile::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.verifications.password.reset', $doctor))->assertRedirect()->assertSessionHas('success');

        Notification::assertSentTo($doctor->user, ResetPassword::class);
    }
}
