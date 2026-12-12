{{-- Online consultation days and timing (Details step). Same window on the chosen days; the
     full weekly planner (different times per day, days off) stays on the Availability page. --}}
@php
    $rules = $profile->availabilityRules;
    $first = $rules->sortBy('start_time')->first();
    $simple = $rules->map(fn ($r) => substr($r->start_time, 0, 5).'-'.substr($r->end_time, 0, 5))->unique()->count() <= 1;
    $onlineDays = array_map('intval', old('online_days', $rules->pluck('weekday')->unique()->values()->all()));
    $from = old('online_from', $first ? substr($first->start_time, 0, 5) : '17:00');
    $to = old('online_to', $first ? substr($first->end_time, 0, 5) : '21:00');
    $order = [1, 2, 3, 4, 5, 6, 0]; // Mon … Sun (0 = Sunday in the schedule)
@endphp
<section id="online-hours" class="card-soft p-4 mt-4">
    <div class="d-flex gap-3 mb-3">
        <span class="icon-tile sm tone-sage"><i class="ri-video-chat-line fs-5"></i></span>
        <div>
            <h2 class="h5 mb-1">Online consultation hours</h2>
            <p class="small text-muted mb-0">The days and time you take video consultations. Patients see this on your profile and can book inside these hours ({{ str_replace('_', ' ', $profile->timezone) }} time).</p>
        </div>
    </div>

    @if ($rules->isNotEmpty())
        <div class="hours-now mb-3">
            <span class="small text-muted me-1">Now showing:</span>
            @foreach ($profile->onlineHours() as $row)
                <span class="hours-chip"><strong>{{ $row['days'] }}</strong> {{ $row['time'] }}</span>
            @endforeach
        </div>
    @endif

    @if (! $simple)
        <p class="small mb-0">You have different times on different days. <a href="{{ route('practitioner.availability.edit') }}">Edit them on the Availability page</a>.</p>
    @else
        <form method="POST" action="{{ route('practitioner.onboarding.hours') }}">
            @csrf @method('PUT')
            <span class="form-label d-block">Days</span>
            <div class="day-pick">
                @foreach ($order as $d)
                    <input type="checkbox" name="online_days[]" value="{{ $d }}" id="online-d{{ $d }}" @checked(in_array($d, $onlineDays, true))>
                    <label for="online-d{{ $d }}">{{ substr(\App\Models\AvailabilityRule::DAYS[$d], 0, 3) }}</label>
                @endforeach
            </div>
            <x-field-error name="online_days" />
            <div class="row g-3 mt-1">
                <div class="col-6 col-md-3">
                    <label class="form-label" for="online_from">From</label>
                    <x-time-select id="online_from" name="online_from" :value="$from" @class(['is-invalid' => $errors->has('online_from')]) />
                    <x-field-error name="online_from" />
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="online_to">To</label>
                    <x-time-select id="online_to" name="online_to" :value="$to" @class(['is-invalid' => $errors->has('online_to')]) />
                    <x-field-error name="online_to" />
                </div>
                <div class="col-md-6 d-flex align-items-end justify-content-md-end">
                    <button class="btn btn-primary">Save online hours</button>
                </div>
            </div>
            <div class="form-hint mt-2">Need a break in the middle of the day or a different time on Fridays? Use the <a href="{{ route('practitioner.availability.edit') }}">Availability page</a>.</div>
        </form>
    @endif
</section>
