{{-- Booking panel. The slot picker is added with the booking module. --}}
<div class="card-soft p-4">
    <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
            @php
                // Side note with the other price: "$25 for patients outside Pakistan" / "£60 for local clients in UK".
                $otherNote = ! $profile->second_fee_minor ? null : ($profile->paysSecondFee(auth()->user())
                    ? $profile->feeLabel().' for '.$profile->mainFeeAudience()
                    : $profile->secondFeeLabel().' for '.$profile->secondFeeAudience());
            @endphp
            <div class="font-serif fs-3 fw-semibold lh-1">{{ $profile->feeLabelFor(auth()->user()) }}</div>
            <small class="text-muted">per {{ $profile->session_minutes }}-minute online session</small>
            @if ($otherNote)<div class="small text-muted mt-1">{{ $otherNote }}</div>@endif
        </div>
        <a href="{{ route('help.guide', \App\Support\Guides::BOOKING) }}" class="small d-inline-block mb-2"><i class="ri-question-line" aria-hidden="true"></i> How to book a session</a>
    @if ($profile->bookings_paused)
            <span class="status tone-warning">Away</span>
        @else
            <span class="status tone-success">Taking patients</span>
        @endif
    </div>
    @if ($profile->availabilityRules->isNotEmpty())
        <div class="small text-muted mb-3">
            <div class="mb-1"><x-icon name="calendar" size="sm" /> Online hours <span class="opacity-75">({{ str_replace('_', ' ', $profile->timezone) }} time)</span></div>
            @foreach ($profile->onlineHours() as $row)
                <div class="d-flex justify-content-between gap-3"><span class="fw-semibold text-body">{{ $row['days'] }}</span><span>{{ $row['time'] }}</span></div>
            @endforeach
        </div>
    @endif
    @if ($profile->bookings_paused)
        <button class="btn btn-paper btn-lg w-100" disabled>Not taking new bookings right now</button>
        <p class="small text-muted mt-2 mb-0">{{ $profile->user->firstName() }} is away for now. Please check back later or find another practitioner.</p>
    @elseif (Route::has('booking.create'))
        <a href="{{ route('booking.create', $profile->slug) }}" class="btn btn-primary btn-lg w-100">Choose a time</a>
    @else
        <button class="btn btn-primary btn-lg w-100" disabled>Online booking opening soon</button>
    @endif
</div>
