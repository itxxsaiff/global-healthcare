<?php

namespace App\Http\Controllers\Practitioner;

use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Payments\Gateways\StripeGateway;
use App\Payments\PaymentManager;
use App\Services\Membership\MembershipService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MembershipController extends Controller
{
    public function __construct(private readonly MembershipService $memberships) {}

    public function show(Request $request): View
    {
        $profile = $request->user()->practitionerProfile->load(['activeMembership.plan', 'memberships' => fn ($q) => $q->with('plan')->latest()->limit(10)]);

        return view('practitioner.membership', [
            'profile' => $profile,
            'current' => $profile->activeMembership,
            'plans' => $this->memberships->plansFor($profile),
            'unlocked' => in_array($profile->verification_status, [VerificationStatus::Approved, VerificationStatus::Pending], true),
        ]);
    }

    public function choose(Request $request, Plan $plan)
    {
        $profile = $request->user()->practitionerProfile;
        if ($plan->price_minor > 0 && ! app(PaymentManager::class)->isAvailable((string) config("platform.gateways.{$profile->market->value}"))) {
            return back()->with('info', 'Online payment for paid plans is being set up. Please contact support and we will activate the '.$plan->name.' plan for you.');
        }
        $checkout = $this->memberships->choose($profile, $plan);

        if (! $checkout) {
            return redirect()->route('practitioner.membership.show')->with('success', $profile->verification_status === VerificationStatus::Approved
                ? "You're on the {$plan->name} plan and your profile is live."
                : "You're on the {$plan->name} plan. Your profile will go live once your documents are verified.");
        }

        return $checkout->redirectUrl ? redirect()->away($checkout->redirectUrl) : view('payments.redirect', ['checkout' => $checkout]);
    }

    /** Stripe customer portal: update card, cancel auto-renewal. */
    public function portal(Request $request, PaymentManager $gateways)
    {
        $membership = $request->user()->practitionerProfile->activeMembership;
        abort_unless($membership?->gateway === 'stripe' && $membership->gateway_customer_id, 404);

        /** @var StripeGateway $stripe */
        $stripe = $gateways->driver('stripe');

        return redirect()->away($stripe->billingPortalUrl($membership->gateway_customer_id, route('practitioner.membership.show')));
    }
}
