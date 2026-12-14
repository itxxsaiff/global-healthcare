<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ModerationStatus;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PractitionerDocument;
use App\Models\PractitionerProfile;
use App\Services\Accounts\AccountRemover;
use App\Services\Auth\EmailCodeService;
use App\Services\Media\VideoService;
use App\Services\Membership\MembershipService;
use App\Services\Verification\ProfileChecklist;
use App\Services\Verification\VerificationService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class VerificationController extends Controller
{
    public function __construct(private readonly VerificationService $verification) {}

    public function index(Request $request): View
    {
        $tab = in_array($request->query('status'), ['pending', 'rejected', 'draft'], true) ? $request->query('status') : 'pending';

        $profiles = PractitionerProfile::query()
            ->where('verification_status', $tab)
            ->with(['user:id,name,email,email_verified_at,created_at', 'primarySpecialty:id,name,requires_licence', 'country:id,name', 'documents:id,practitioner_profile_id,type,status', 'selectedPlan', 'activeMembership.plan'])
            ->orderBy($tab === 'pending' ? 'submitted_at' : 'updated_at', $tab === 'pending' ? 'asc' : 'desc')
            ->paginate(20)->withQueryString();

        $counts = PractitionerProfile::query()->selectRaw('verification_status, COUNT(*) c')->groupBy('verification_status')->pluck('c', 'verification_status');

        return view('admin.verifications.index', compact('profiles', 'tab', 'counts') + ['checklist' => app(ProfileChecklist::class)]);
    }

    public function show(PractitionerProfile $profile, ProfileChecklist $checklist): View
    {
        $profile->load(['user', 'primarySpecialty', 'subSpecialties', 'conditions', 'languages', 'tags', 'documents', 'country', 'city', 'memberships.plan', 'selectedPlan', 'activeMembership.plan']);

        $history = AuditLog::query()
            ->where('subject_type', 'practitioner')->where('subject_id', $profile->id)
            ->with('actor:id,name')->latest('id')->limit(15)->get();

        return view('admin.verifications.show', [
            'profile' => $profile,
            'checklist' => $checklist->for($profile),
            'history' => $history,
            'plans' => app(MembershipService::class)->plansFor($profile),
        ]);
    }

    /** The doctor never received (or never entered) the 6-digit email code. */
    public function resendEmailCode(PractitionerProfile $profile, EmailCodeService $codes): RedirectResponse
    {
        $user = $profile->user;
        if ($user->hasVerifiedEmail()) {
            return back()->with('info', 'This email address is already verified.');
        }
        if (($wait = $codes->secondsUntilResend($user)) > 0) {
            return back()->with('warning', "A code was sent less than a minute ago. Try again in {$wait} seconds.");
        }

        return $codes->send($user)
            ? back()->with('success', "A new 6-digit code has been emailed to {$user->email}.")
            : back()->with('error', 'The email could not be sent. Check the mail (SMTP) settings in .env, or mark the email as verified if you have confirmed it another way.');
    }

    /** Admin has confirmed the address another way (e.g. phone or WhatsApp). */
    /** Remove a practitioner account and everything uploaded (e.g. test or abandoned sign-ups). */
    public function destroy(Request $request, PractitionerProfile $profile, AccountRemover $remover): RedirectResponse
    {
        $user = $profile->user;
        if ($reason = $remover->blocker($user)) {
            return back()->with('error', $reason);
        }
        $name = $user->name;
        $mode = $remover->close($user, $request->user());

        return redirect()->route('admin.verifications.index', ['status' => $request->input('back', $profile->verification_status->value)])
            ->with('success', $mode === 'deleted'
                ? "{$name}'s account, profile and documents have been deleted."
                : "{$name}'s account is closed. Their booking history is kept anonymously; their profile, photo and documents are deleted.");
    }

    /** The doctor paid for a plan outside the website (bank transfer etc.): switch it on by hand. */
    public function activatePlan(Request $request, PractitionerProfile $profile, MembershipService $memberships): RedirectResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'integer']]);
        $plan = $memberships->plansFor($profile)->firstWhere('id', (int) $data['plan_id']);
        if (! $plan) {
            return back()->with('error', 'That plan is not available for this practitioner.');
        }
        $memberships->activateManually($profile, $plan, $request->user());

        return back()->with('success', "{$plan->name} plan is now active for this practitioner.");
    }

    /** Doctor can't log in: email them a link to choose a new password. */
    public function sendPasswordReset(PractitionerProfile $profile): RedirectResponse
    {
        $status = Password::sendResetLink(['email' => $profile->user->email]);
        AuditLog::record('user.password_reset_sent_by_admin', $profile->user);

        return back()->with($status === Password::RESET_LINK_SENT ? 'success' : 'error', $status === Password::RESET_LINK_SENT
            ? "Password reset link sent to {$profile->user->email}. It works for 60 minutes."
            : 'A link was sent a moment ago. Please wait a minute before sending another.');
    }

    public function markEmailVerified(Request $request, PractitionerProfile $profile): RedirectResponse
    {
        $user = $profile->user;
        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
            AuditLog::record('user.email_verified_by_admin', $profile, ['email' => $user->email]);
        }

        return back()->with('success', "{$user->email} is marked as verified. {$user->firstName()} can now log in and complete the profile.");
    }

    public function approve(Request $request, PractitionerProfile $profile): RedirectResponse
    {
        $this->verification->approve($profile, $request->user());

        return redirect()->route('admin.verifications.index')->with('success', "{$profile->user->name} is verified and has been emailed to choose a plan.");
    }

    /** Mark one file as not acceptable, with the reason the practitioner will see next to it. */
    public function rejectDocument(Request $request, PractitionerDocument $document): RedirectResponse
    {
        abort_unless($document->practitioner->verification_status === VerificationStatus::Pending, 403);
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']], ['note.required' => 'Write what is wrong with this file.']);
        $document->forceFill(['status' => ModerationStatus::Rejected, 'note' => $data['note'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()])->save();
        AuditLog::record('document.rejected', $document->practitioner, ['type' => $document->type->value, 'note' => $data['note']]);

        return back()->with('success', "Marked {$document->original_name} for a new upload. When you're done, press \"Not approve, send back\".");
    }

    public function undoDocument(Request $request, PractitionerDocument $document): RedirectResponse
    {
        abort_unless($document->practitioner->verification_status === VerificationStatus::Pending, 403);
        $document->forceFill(['status' => ModerationStatus::Pending, 'note' => null, 'reviewed_by' => null, 'reviewed_at' => null])->save();

        return back();
    }

    public function reject(Request $request, PractitionerProfile $profile): RedirectResponse
    {
        $hasDocs = $profile->documents()->where('status', ModerationStatus::Rejected)->exists();
        $data = $request->validate(['reason' => [$hasDocs ? 'nullable' : 'required', 'string', 'min:10', 'max:1000']]);
        $this->verification->reject($profile, $request->user(), $data['reason'] ?? null);

        return redirect()->route('admin.verifications.index')->with('success', "Changes requested from {$profile->user->name}.");
    }

    public function suspend(Request $request, PractitionerProfile $profile): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->verification->suspend($profile, $data['reason']);

        return back()->with('success', 'Profile suspended and hidden from the directory.');
    }

    public function reinstate(PractitionerProfile $profile): RedirectResponse
    {
        $this->verification->reinstate($profile);

        return back()->with('success', 'Profile reinstated.');
    }

    /** Take down an intro video (e.g. off-topic or unprofessional). The doctor can add a new one. */
    public function removeVideo(PractitionerProfile $profile, VideoService $videos): RedirectResponse
    {
        $videos->delete($profile->intro_video_path);
        $profile->forceFill(['intro_video_url' => null, 'intro_video_path' => null, 'intro_video_seconds' => null])->save();
        AuditLog::record('practitioner.video_removed', $profile);

        return back()->with('success', 'Intro video removed from the profile.');
    }
}
