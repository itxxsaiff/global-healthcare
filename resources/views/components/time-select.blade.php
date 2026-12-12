{{-- Readable time picker: a dropdown of 15-minute steps labelled "5:00 PM" (sends "17:00"). --}}
@props(['value' => null, 'placeholder' => 'Choose time'])
@php
    $value = $value ? substr((string) $value, 0, 5) : null;
    $times = collect(range(0, 24 * 60 - 15, 15))->mapWithKeys(fn ($m) => [sprintf('%02d:%02d', intdiv($m, 60), $m % 60) => \Illuminate\Support\Carbon::today()->addMinutes($m)->format('g:i A')]);
    if ($value && ! $times->has($value)) {
        $times->put($value, \Illuminate\Support\Carbon::createFromFormat('H:i', $value)->format('g:i A'));
        $times = $times->sortKeys();
    }
@endphp
<select {{ $attributes->merge(['class' => 'form-select']) }}>
    <option value="">{{ $placeholder }}</option>
    @foreach ($times as $t => $label)
        <option value="{{ $t }}" @selected($value === $t)>{{ $label }}</option>
    @endforeach
</select>
