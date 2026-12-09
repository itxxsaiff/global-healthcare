<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\DocumentType;
use App\Enums\VerificationStatus;
use App\Models\Booking;
use App\Models\PractitionerDocument;
use App\Models\PractitionerProfile;
use App\Models\User;
use App\Services\Media\DocumentStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Azmat's testing round 3, 11 Dec 2026: rejecting, fixing documents, deleting accounts. */
class ClientFeedbackDec11Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
    }

    private function doc(PractitionerProfile $p, DocumentType $type, string $name): PractitionerDocument
    {
        return app(DocumentStore::class)->store($p, $type, UploadedFile::fake()->create($name, 100, 'application/pdf'));
    }

    private function booking(User $patient, PractitionerProfile $doctor, BookingStatus $status, $at): Booking
    {
        return Booking::query()->forceCreate([
            'reference' => 'T'.random_int(100000, 999999), 'patient_id' => $patient->id, 'practitioner_profile_id' => $doctor->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30), 'practitioner_timezone' => 'Asia/Karachi', 'patient_timezone' => 'Asia/Karachi',
            'status' => $status, 'flow' => 'direct', 'fee_minor' => 300000, 'currency' => 'PKR',
        ]);
    }

    public function test_admin_can_not_approve_and_the_practitioner_can_then_delete_wrong_documents_and_resubmit(): void
    {
        $doctor = PractitionerProfile::factory()->create(['verification_status' => VerificationStatus::Pending, 'submitted_at' => now()]);
        $wrong = $this->doc($doctor, DocumentType::Degree, 'wrong-degree.pdf');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.verifications.show', $doctor))->assertOk()
            ->assertSee('Not approve, send back')->assertSee('Approve & unlock plans', false);
        $this->actingAs($admin)->post(route('admin.verifications.reject', $doctor), ['reason' => 'The degree photo is not readable, please upload a clear scan.'])->assertRedirect();
        $this->assertSame(VerificationStatus::Rejected, $doctor->fresh()->verification_status);

        // Practitioner: wrong file can be removed, a new one added.
        $this->actingAs($doctor->user)->get(route('practitioner.onboarding.show', ['step' => 'documents']))->assertOk()
            ->assertSee('wrong-degree.pdf')->assertSee('form="remove-doc-'.$wrong->id.'"', false);
        $this->actingAs($doctor->user)->delete(route('practitioner.onboarding.documents.destroy', $wrong))->assertRedirect();
        $this->assertModelMissing($wrong);
        Storage::disk('local')->assertMissing($wrong->path);
    }

    public function test_while_waiting_for_review_documents_are_locked(): void
    {
        $doctor = PractitionerProfile::factory()->create(['verification_status' => VerificationStatus::Pending]);
        $doc = $this->doc($doctor, DocumentType::Degree, 'degree.pdf');

        $this->actingAs($doctor->user)->delete(route('practitioner.onboarding.documents.destroy', $doc))->assertForbidden();
        $this->actingAs($doctor->user)->get(route('practitioner.onboarding.show', ['step' => 'documents']))->assertOk()
            ->assertSee('editing is paused')->assertDontSee('form="remove-doc-', false);
    }

    public function test_incomplete_tab_shows_what_is_missing_and_admin_can_delete_the_account(): void
    {
        $draft = PractitionerProfile::factory()->create(['verification_status' => VerificationStatus::Draft, 'headshot_path' => 'headshots/a.webp']);
        Storage::disk('public')->put('headshots/a.webp', 'x');
        $doc = $this->doc($draft, DocumentType::GovernmentId, 'cnic.pdf');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.verifications.index', ['status' => 'draft']))->assertOk()
            ->assertSee('Missing:')->assertSee('Delete account');

        $this->actingAs($admin)->delete(route('admin.verifications.destroy', $draft), ['back' => 'draft'])
            ->assertRedirect(route('admin.verifications.index', ['status' => 'draft']))->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $draft->user_id]);
        $this->assertDatabaseMissing('practitioner_profiles', ['id' => $draft->id]);
        Storage::disk('local')->assertMissing($doc->path);
        Storage::disk('public')->assertMissing('headshots/a.webp');
    }

    public function test_practitioner_can_delete_their_own_account_with_their_password(): void
    {
        $doctor = PractitionerProfile::factory()->create();
        $user = $doctor->user;
        $this->actingAs($user)->get(route('account.edit'))->assertOk()->assertSee('Delete my account');

        $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'wrong'])->assertSessionHasErrors('password', null, 'deleteAccount');
        $this->assertDatabaseHas('users', ['id' => $user->id]);

        $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'password'])->assertRedirect(route('home'));
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('practitioner_profiles', ['id' => $doctor->id]);
    }

    public function test_accounts_with_booking_history_are_anonymised_and_upcoming_bookings_block_deletion(): void
    {
        $doctor = PractitionerProfile::factory()->live()->create();
        $patient = User::factory()->create();
        $past = $this->booking($patient, $doctor, BookingStatus::Completed, now()->subWeek());
        $upcoming = $this->booking($patient, $doctor, BookingStatus::Confirmed, now()->addDays(2));

        $this->actingAs($patient)->get(route('account.edit'))->assertSee('1 upcoming booking');
        $this->actingAs($patient)->delete(route('account.destroy'), ['password' => 'password'])->assertSessionHasErrors('password', null, 'deleteAccount');
        $this->assertDatabaseHas('users', ['id' => $patient->id, 'deleted_at' => null]);

        $upcoming->forceFill(['status' => BookingStatus::CancelledByPatient])->save();
        $this->actingAs($patient)->delete(route('account.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

        $this->assertModelExists($past); // the doctor keeps the history
        $gone = User::withTrashed()->find($patient->id);
        $this->assertSame('Deleted user', $gone->name);
        $this->assertStringEndsWith('@deleted.invalid', $gone->email);
        $this->assertNotNull($gone->deleted_at);
        $this->post('/login', ['email' => $patient->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_practitioner_can_remove_their_profile_picture(): void
    {
        Storage::disk('public')->put('headshots/me.webp', 'x');
        $doctor = PractitionerProfile::factory()->create(['headshot_path' => 'headshots/me.webp']);

        $this->actingAs($doctor->user)->get(route('practitioner.onboarding.show', ['step' => 'about']))->assertSee('Remove picture');
        $this->actingAs($doctor->user)->delete(route('practitioner.onboarding.photo.destroy'))->assertRedirect();
        $this->assertNull($doctor->fresh()->headshot_path);
        Storage::disk('public')->assertMissing('headshots/me.webp');
    }

    public function test_clear_users_can_target_verification_statuses(): void
    {
        $draft = PractitionerProfile::factory()->create(['verification_status' => VerificationStatus::Draft]);
        $rejected = PractitionerProfile::factory()->create(['verification_status' => VerificationStatus::Rejected]);
        $live = PractitionerProfile::factory()->live()->create();
        $patient = User::factory()->create();
        User::factory()->admin()->create();

        $this->artisan('app:clear-users', ['--status' => 'draft,rejected'])->assertSuccessful(); // dry run
        $this->assertModelExists($draft);

        $this->artisan('app:clear-users', ['--status' => 'draft,rejected', '--force' => true])->assertSuccessful();
        $this->assertModelMissing($draft);
        $this->assertModelMissing($rejected);
        $this->assertModelExists($live);
        $this->assertModelExists($patient);

        $this->artisan('app:clear-users', ['--status' => 'nonsense'])->assertFailed();
    }
}
