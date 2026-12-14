{{-- Plan ending soon / ended: a clear way to renew, right on the dashboard. --}}
@php
    $current = $profile->activeMembership;
    $endsSoon = $current && ! $current->plan->isFree() && ! $current->auto_renew && $current->ends_at && $current->ends_at->isFuture() && $current->ends_at->lte(now()->addDays(7));
    $lastPaid = $profile->memberships()->with('plan')->whereIn('status', [\App\Enums\MembershipStatus::Expired, \App\Enums\MembershipStatus::PastDue])
        ->where('ends_at', '>=', now()->subDays(30))->latest('ends_at')->first();
    $endedPaid = $lastPaid && ! $lastPaid->plan->isFree() && (! $current || $current->plan->isFree());
@endphp
@if ($profile->verification_status === \App\Enums\VerificationStatus::Approved && ($endsSoon || $endedPaid))
    <div class="plan-banner card-soft p-3 mb-4 d-flex flex-wrap align-items-center gap-3 {{ $endedPaid && ! $profile->is_public ? 'is-hidden' : '' }}">
        <span class="icon-tile sm tone-amber"><i class="ri-time-line fs-5" aria-hidden="true"></i></span>
        <div class="flex-grow-1" style="min-width: 14rem">
            @if ($endsSoon)
                <div class="fw-semibold">Your {{ $current->plan->name }} plan ends {{ $current->ends_at->isToday() ? 'today' : 'on '.$current->ends_at->format('j M Y') }}</div>
                <div class="small text-muted">Renew now to keep your WhatsApp, LinkedIn and zero commission. {{ $profile->market === \App\Enums\Market::Pk ? 'If it ends, you move to the free Starter plan (20% commission per paid booking).' : 'If it ends, your profile is hidden until a plan is active again.' }}</div>
            @elseif ($profile->is_public)
                <div class="fw-semibold">Your {{ $lastPaid->plan->name }} plan ended on {{ $lastPaid->ends_at->format('j M Y') }}</div>
                <div class="small text-muted">You're now on {{ $current?->plan->name ?? 'the free plan' }}: patients contact you through Allbari's WhatsApp and a commission applies to paid bookings. Renew to get your own contact details back.</div>
            @else
                <div class="fw-semibold">Your profile is hidden: your {{ $lastPaid->plan->name }} plan ended</div>
                <div class="small text-muted">Patients can't find or book you until a plan is active again.</div>
            @endif
        </div>
        @if (Route::has('practitioner.membership.show'))<a href="{{ route('practitioner.membership.show') }}" class="btn btn-primary btn-sm"><i class="ri-refresh-line" aria-hidden="true"></i> Renew plan</a>@endif
    </div>
@endif
