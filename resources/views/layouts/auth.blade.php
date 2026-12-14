<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head')
</head>
<body>
<div class="auth-shell">
    <div class="auth-form">
        <div class="d-flex justify-content-between align-items-center">
            <x-logo />
            <a href="{{ route('home') }}" class="small text-muted d-inline-flex align-items-center gap-1"><x-icon name="arrow-left" size="sm" /> Back to site</a>
        </div>
        <div class="auth-form-inner">
            <x-flash />
            @yield('content')
        </div>
        <p class="small text-muted mb-0">Protected by encryption. We never share your health information.</p>
    </div>
    <aside class="auth-side">
        <div class="auth-photo" aria-hidden="true"><img src="/images/hero-doctor.webp" alt="" width="720" height="860"></div>
        <div>
            <span class="eyebrow">@yield('side_eyebrow', 'How it works')</span>
        </div>
        <div>
            @hasSection('side')
                @yield('side')
            @else
                {{-- No testimonials here until there are real ones (Safepay: no dummy testimonials). --}}
                <p class="auth-side-lead mb-3" style="max-width: 30rem">Choose a licence-checked doctor, pick a time in your own time zone and talk from home, in the language you're most comfortable with.</p>
                <p class="mb-0" style="max-width: 30rem">You see the fee before you book, and you only pay once the doctor has accepted your request.</p>
            @endif
        </div>
        <div class="row g-3">
            <div class="col-4"><div class="auth-side-card"><strong class="d-block font-serif fs-3 text-white">14</strong><small>specialties, all non-emergency</small></div></div>
            <div class="col-4"><div class="auth-side-card"><strong class="d-block font-serif fs-3 text-white">100%</strong><small>licence-checked practitioners</small></div></div>
            <div class="col-4"><div class="auth-side-card"><strong class="d-block font-serif fs-3 text-white">9+</strong><small>countries, your local time zone</small></div></div>
        </div>
    </aside>
</div>
@include('partials.pwa')
@stack('modals')
</body>
</html>
