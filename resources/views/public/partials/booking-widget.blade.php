{{-- Booking panel. The slot picker is added with the booking module. --}}
<div class="card-soft p-4">
    <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
            @php
                [, $viewerCurrency] = $profile->feeFor(auth()->user());
                $otherFee = $profile->secondFeeLabel();
                // Show the other price as a side note: overseas fee for a PKR doctor, or the other way round.
                $otherNote = $otherFee && $viewerCurrency === $profile->fee_currency
                    ? $otherFee.($profile->secondCurrency() === 'USD' ? ' for patients outside Pakistan' : ' for patients in Pakistan')
                    : ($otherFee ? $profile->feeLabel().($profile->fee_currency === 'PKR' ? ' for patients in Pakistan' : ' for patients outside Pakistan') : null);
            @endphp
            <div class="font-serif fs-3 fw-semibold lh-1">{{ $profile->feeLabelFor(auth()->user()) }}</div>
            <small class="text-muted">per {{ $profile->session_minutes }}-minute online session</small>
            @if ($otherNote)<div class="small text-muted mt-1">{{ $otherNote }}</div>@endif
        </div>
        <span class="status tone-success">Taking patients</span>
    </div>
    @if ($profile->availabilityRules->isNotEmpty())
        <div class="small text-muted mb-3">
            <div class="mb-1"><x-icon name="calendar" size="sm" /> Online hours <span class="opacity-75">({{ str_replace('_', ' ', $profile->timezone) }} time)</span></div>
            @foreach ($profile->onlineHours() as $row)
                <div class="d-flex justify-content-between gap-3"><span class="fw-semibold text-body">{{ $row['days'] }}</span><span>{{ $row['time'] }}</span></div>
            @endforeach
        </div>
    @endif
    @if (Route::has('booking.create'))
        <a href="{{ route('booking.create', $profile->slug) }}" class="btn btn-primary btn-lg w-100">Choose a time</a>
    @else
        <button class="btn btn-primary btn-lg w-100" disabled>Online booking opening soon</button>
    @endif
</div>
