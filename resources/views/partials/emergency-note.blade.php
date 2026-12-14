{{-- "Not an emergency service" note for profile and booking pages. --}}
<div class="emergency-inline {{ $class ?? '' }}" role="note">
    <i class="ri-alarm-warning-line" aria-hidden="true"></i>
    <div><strong>Not for emergencies.</strong> {{ config('app.name') }} is for planned online consultations. In an emergency, call <a href="tel:1122">1122</a> (Rescue) in Pakistan or your local emergency number, or go to the nearest hospital.</div>
</div>
