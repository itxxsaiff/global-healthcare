<?php

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Enums\VerificationStatus;
use App\Models\Condition;
use App\Models\Country;
use App\Models\Language;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\PractitionerProfile;
use App\Models\User;
use App\Notifications\PractitionerApproved;
use App\Services\Booking\BookingService;
use App\Services\Booking\SlotService;
use App\Services\Media\DocumentStore;
use App\Services\Verification\ProfileChecklist;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Azmat's testing round 4, 12 Dec 2026: plan before submit, payout account, overseas fee, online hours. */
class ClientFeedbackDec12Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
    }

    private function plan(string $code): Plan
    {
        return Plan::where('code', $code)->firstOrFail();
    }

    /** A draft profile with everything done except the plan step. */
    private function readyDoctor(bool $intl = false): PractitionerProfile
    {
        $factory = PractitionerProfile::factory();
        $p = ($intl ? $factory->international() : $factory)->create(['headshot_path' => 'headshots/me.webp']);
        $p->languages()->attach(Language::where('code', 'en')->value('id'));
        $p->conditions()->attach(Condition::query()->value('id'));
        foreach ($p->requiredDocumentTypes() as $type) {
            app(DocumentStore::class)->store($p, $type, UploadedFile::fake()->create($type->value.'.pdf', 100, 'application/pdf'));
        }

        return $p->fresh();
    }

    private function choose(PractitionerProfile $p, string $code, ?string $account = null)
    {
        return $this->actingAs($p->user)->post(route('practitioner.onboarding.plan'), ['plan_id' => $this->plan($code)->id, 'payout_account' => $account]);
    }

    private function patientIn(string $iso2): User
    {
        $u = User::factory()->create(['timezone' => 'UTC']);
        $u->patientProfile()->create(['country_id' => Country::where('iso2', $iso2)->value('id')]);

        return $u->fresh();
    }

    public function test_plan_step_comes_after_documents_and_shows_the_right_plans(): void
    {
        $pk = $this->readyDoctor();
        $this->assertFalse(app(ProfileChecklist::class)->for($pk)['plan']['done']);

        $this->actingAs($pk->user)->get(route('practitioner.onboarding.show', ['step' => 'plan']))->assertOk()
            ->assertSeeInOrder(['Documents', 'Choose your plan', 'Review'])
            ->assertSee('Starter')->assertSee('Choose free plan')->assertSee('Rs 2,500')->assertSee('Rs 8,000')
            ->assertSee('Only for Free plan selectors');

        // Overseas doctors: international paid plans only, payout account optional.
        $intl = $this->readyDoctor(intl: true);
        $page = $this->actingAs($intl->user)->get(route('practitioner.onboarding.show', ['step' => 'plan']))->assertOk();
        $page->assertSee('$30')->assertSee('$280')->assertDontSee('Choose free plan')->assertDontSee('Only for Free plan selectors');
        $this->assertSame(Plan::where('market', 'intl')->where('is_active', true)->count(), substr_count($page->getContent(), 'name="plan_id" value="'));
    }

    public function test_submit_stays_disabled_until_a_plan_is_chosen(): void
    {
        $p = $this->readyDoctor();

        $this->actingAs($p->user)->get(route('practitioner.onboarding.show', ['step' => 'review']))
            ->assertSee('Choose your plan first, then you can submit.');
        $this->actingAs($p->user)->post(route('practitioner.onboarding.submit'))->assertSessionHasErrors('profile');
        $this->assertSame(VerificationStatus::Draft, $p->fresh()->verification_status);
    }

    public function test_payout_account_rules_for_pakistan(): void
    {
        $p = $this->readyDoctor();

        // Free plan without an account: stays on the plan step and the box is flagged.
        $this->choose($p, 'pk_free')->assertRedirect(route('practitioner.onboarding.show', ['step' => 'plan']).'#payout');
        $p->refresh();
        $this->assertSame('pk_free', $p->selectedPlan->code, 'The click still records the plan');
        $this->assertSame('needed', $p->payoutIssue());
        $this->assertFalse(app(ProfileChecklist::class)->for($p)['plan']['done']);

        $this->choose($p, 'pk_free', ' JazzCash  0300 1234567 ')->assertRedirect(route('practitioner.onboarding.show', ['step' => 'review']));
        $p->refresh();
        $this->assertSame('JazzCash 0300 1234567', $p->payout_account);
        $this->assertNull($p->payoutIssue());
        $this->assertTrue(app(ProfileChecklist::class)->for($p)['plan']['done']);

        // Switching to a paid plan with the account still filled: flagged as not needed.
        $this->choose($p, 'pk_pro_1m', 'JazzCash 0300 1234567')->assertRedirect(route('practitioner.onboarding.show', ['step' => 'plan']).'#payout');
        $this->assertSame('not_needed', $p->fresh()->payoutIssue());
        $this->choose($p, 'pk_pro_1m', '')->assertRedirect(route('practitioner.onboarding.show', ['step' => 'review']));
        $this->assertNull($p->fresh()->payoutIssue());

        // Stored encrypted.
        $this->choose($p, 'pk_free', 'Meezan Bank PK00MEZN0001');
        $this->assertNotSame('Meezan Bank PK00MEZN0001', \DB::table('practitioner_profiles')->where('id', $p->id)->value('payout_account'));
    }

    public function test_payout_account_is_optional_and_never_flagged_abroad(): void
    {
        $p = $this->readyDoctor(intl: true);
        $this->choose($p, 'intl_1m', 'PayPal me@example.com')->assertRedirect(route('practitioner.onboarding.show', ['step' => 'review']));
        $this->assertNull($p->fresh()->payoutIssue());
        $this->choose($p, 'intl_1m', '')->assertRedirect(route('practitioner.onboarding.show', ['step' => 'review']));

        // A Pakistani plan can't be picked from abroad.
        $this->actingAs($p->user)->post(route('practitioner.onboarding.plan'), ['plan_id' => $this->plan('pk_free')->id])->assertSessionHasErrors('plan_id');
    }

    public function test_free_plan_submit_records_the_plan_and_goes_live_on_approval(): void
    {
        $p = $this->readyDoctor();
        $this->choose($p, 'pk_free', 'EasyPaisa 0345 7654321');

        $this->actingAs($p->user)->post(route('practitioner.onboarding.submit'))
            ->assertRedirect(route('practitioner.dashboard'))
            ->assertSessionHas('success', 'Your application has been submitted for document verification. Your profile will go live once verified.');
        $p->refresh();
        $this->assertSame(VerificationStatus::Pending, $p->verification_status);
        $this->assertSame('pk_free', $p->activeMembership->plan->code);
        $this->assertFalse($p->is_public);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.verifications.index'))->assertSee('Starter')->assertSee('Free');
        $this->actingAs($admin)->get(route('admin.verifications.show', $p))->assertSee('Plan & payout', false)->assertSee('EasyPaisa 0345 7654321');

        $this->actingAs($admin)->post(route('admin.verifications.approve', $p));
        $this->assertTrue($p->fresh()->is_public);
        Notification::assertSentTo($p->user, PractitionerApproved::class, fn ($n) => $n->live && ! $n->reverified);
    }

    public function test_paid_plan_is_paid_at_submit_but_profile_waits_for_verification(): void
    {
        $p = $this->readyDoctor();
        $this->choose($p, 'pk_pro_6m');

        $this->actingAs($p->user)->get(route('practitioner.onboarding.show', ['step' => 'review']))->assertSee('Submit and pay Rs 5,000');
        $res = $this->actingAs($p->user)->post(route('practitioner.onboarding.submit'));
        $res->assertRedirect();
        $this->assertStringContainsString('/payments/', $res->headers->get('Location'));

        $p->refresh();
        $this->assertSame(VerificationStatus::Pending, $p->verification_status);
        $pending = $p->memberships()->where('status', MembershipStatus::PendingPayment)->firstOrFail();

        // Admin sees it isn't paid yet.
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.verifications.index'))->assertSee('Pro')->assertSee('Not paid');

        // Pay: the plan starts straight away, the profile stays hidden until verified.
        $payment = $pending->payments()->latest('id')->firstOrFail();
        $this->actingAs($p->user)->post(URL::temporarySignedRoute('payments.fake.complete', now()->addHour(), $payment), ['outcome' => 'pay'])
            ->assertRedirect(route('practitioner.dashboard'))
            ->assertSessionHas('success', 'Payment received. Your application has been submitted for document verification. Your profile will go live once verified.');
        $p->refresh();
        $this->assertSame('pk_pro_6m', $p->activeMembership->plan->code);
        $this->assertFalse($p->is_public);
        $this->actingAs($admin)->get(route('admin.verifications.index'))->assertSee('Paid');

        $this->actingAs($admin)->post(route('admin.verifications.approve', $p));
        $this->assertTrue($p->fresh()->is_public);
        Notification::assertSentTo($p->user, PractitionerApproved::class, fn ($n) => $n->live);
    }

    public function test_unpaid_paid_plan_waits_and_admin_can_activate_it_by_hand(): void
    {
        $p = $this->readyDoctor();
        $this->choose($p, 'pk_pro_1m');
        $this->actingAs($p->user)->post(route('practitioner.onboarding.submit'));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('admin.verifications.approve', $p));
        $this->assertFalse($p->fresh()->is_public, 'Not paid yet');
        Notification::assertSentTo($p->user, PractitionerApproved::class, fn ($n) => ! $n->live);
        $this->actingAs($p->user)->get(route('practitioner.dashboard'))->assertSee('Complete payment');

        $this->actingAs($admin)->post(route('admin.verifications.plan.activate', $p), ['plan_id' => $this->plan('pk_pro_1m')->id])
            ->assertSessionHas('success');
        $p->refresh();
        $this->assertTrue($p->is_public);
        $this->assertSame('manual', $p->activeMembership->gateway);
        $this->assertNotNull($p->activeMembership->ends_at);
    }

    public function test_overseas_fee_is_saved_shown_and_charged_to_overseas_patients(): void
    {
        $p = PractitionerProfile::factory()->live('pk_pro_1m')->create(['fee_minor' => 300000]);
        $this->actingAs($p->user)->put(route('practitioner.onboarding.details'), [
            'title' => 'Dr.', 'gender' => 'female', 'primary_specialty_id' => $p->primary_specialty_id, 'qualifications' => 'MBBS',
            'license_number' => $p->license_number, 'licensing_body' => 'PMDC', 'years_experience' => 5, 'timezone' => 'Asia/Karachi',
            'fee' => 3000, 'second_fee' => 25, 'session_minutes' => 30,
        ])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(2500, (int) $p->second_fee_minor);
        $this->assertSame('$25', $p->secondFeeLabel());

        foreach (range(0, 6) as $d) {
            $p->availabilityRules()->create(['weekday' => $d, 'start_time' => '09:00', 'end_time' => '21:00']);
        }
        $p = $p->fresh();

        $this->get(route('practitioners.show', $p))->assertSee('Rs 3,000')->assertSee('$25 for patients outside Pakistan');
        $abroad = $this->patientIn('GB');
        $this->actingAs($abroad)->get(route('practitioners.show', $p))->assertSee('$25')->assertSee('Rs 3,000 for patients in Pakistan');

        $slots = app(SlotService::class)->slotsUtc($p, 7);
        $booking = app(BookingService::class)->request($abroad, $p, $slots[0], null, 'UTC');
        $this->assertSame([2500, 'USD'], [(int) $booking->fee_minor, $booking->currency]);

        $home = app(BookingService::class)->request($this->patientIn('PK'), $p, $slots[1], null, 'Asia/Karachi');
        $this->assertSame([300000, 'PKR'], [(int) $home->fee_minor, $home->currency]);

        // No second fee set: everyone pays the normal fee.
        $p->forceFill(['second_fee_minor' => null])->save();
        $this->assertSame([300000, 'PKR'], $p->fresh()->feeFor($abroad));
    }

    public function test_online_hours_are_saved_from_the_profile_and_read_naturally(): void
    {
        $p = PractitionerProfile::factory()->live()->create();

        $this->actingAs($p->user)->put(route('practitioner.onboarding.hours'), ['online_days' => [1, 2, 3, 4, 5], 'online_from' => '17:00', 'online_to' => '20:30'])
            ->assertSessionHasNoErrors();
        $this->assertSame(5, $p->availabilityRules()->count());
        $this->assertSame([['days' => 'Mon – Fri', 'time' => '5:00 PM – 8:30 PM']], $p->fresh()->onlineHours());

        $this->get(route('practitioners.show', $p))->assertSee('Mon – Fri')->assertSee('5:00 PM – 8:30 PM');
        $this->actingAs($p->user)->get(route('practitioner.onboarding.show', ['step' => 'details']))
            ->assertSee('Online consultation hours')->assertSee('<option value="17:00" selected>5:00 PM</option>', false);

        $this->actingAs($p->user)->put(route('practitioner.onboarding.hours'), ['online_days' => [6], 'online_from' => '20:00', 'online_to' => '18:00'])
            ->assertSessionHasErrors('online_to');
        $this->actingAs($p->user)->put(route('practitioner.onboarding.hours'), ['online_from' => '10:00', 'online_to' => '12:00'])
            ->assertSessionHasErrors('online_days');
    }

    public function test_whatsapp_and_linkedin_show_on_paid_plans_only(): void
    {
        $contact = ['whatsapp_number' => '+92 300 7654321', 'linkedin_url' => 'https://linkedin.com/in/dr-test'];
        $free = PractitionerProfile::factory()->live('pk_free')->create($contact);
        $paid = PractitionerProfile::factory()->live('pk_pro_1m')->create($contact);

        $this->assertNotSame('+92 300 7654321', $free->fresh()->publicWhatsapp(), 'Free plan: enquiries go to the Allbari number');
        $this->assertFalse($free->fresh()->showsLinkedin());
        $this->get(route('practitioners.show', $free))->assertDontSee('linkedin.com/in/dr-test');

        $this->assertSame('+92 300 7654321', $paid->fresh()->publicWhatsapp());
        $this->assertTrue($paid->fresh()->showsLinkedin());
        $this->get(route('practitioners.show', $paid))->assertSee('linkedin.com/in/dr-test');
    }

    public function test_deleting_own_account_cancels_the_plan_and_removes_the_profile(): void
    {
        $p = PractitionerProfile::factory()->live('pk_pro_1m')->create();
        $p->user->forceFill(['password' => bcrypt('secret123')])->save();
        $this->assertTrue($p->fresh()->is_public);

        $this->actingAs($p->user)->delete(route('account.destroy'), ['password' => 'secret123'])->assertRedirect();

        $this->assertSame(0, Membership::where('practitioner_profile_id', $p->id)->whereIn('status', [MembershipStatus::Active, MembershipStatus::PastDue, MembershipStatus::PendingPayment])->count());
        $this->get('/doctor/'.$p->slug)->assertNotFound();
    }

    public function test_verified_practitioner_cannot_swap_plan_in_the_wizard_but_can_save_payout(): void
    {
        $p = PractitionerProfile::factory()->live('pk_free')->create();
        $this->choose($p, 'pk_pro_12m', 'JazzCash 0300 1111111')->assertRedirect(route('practitioner.onboarding.show', ['step' => 'plan']));
        $p->refresh();
        $this->assertNull($p->selected_plan_id);
        $this->assertSame('JazzCash 0300 1111111', $p->payout_account);
        $this->assertSame('pk_free', $p->plan()->code);
    }

    public function test_picked_files_and_profile_picture_have_remove_buttons(): void
    {
        $p = $this->readyDoctor();
        $p->forceFill(['headshot_path' => 'headshots/me.webp'])->save();

        $this->actingAs($p->user)->get(route('practitioner.onboarding.show', ['step' => 'documents']))->assertOk()
            ->assertSee('name="government_id[]" multiple', false)->assertSee('data-max-files="4"', false)
            ->assertSee('aria-label="Remove government_id.pdf"', false);

        $this->actingAs($p->user)->get(route('practitioner.onboarding.show', ['step' => 'about']))->assertOk()
            ->assertSee('data-photo-clear', false)->assertSee('data-remove-form="remove-photo"', false)->assertSee('id="remove-photo"', false);
    }
}
