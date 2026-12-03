@extends('layouts.app')
@section('title', 'Contact us')
@section('description', 'Contact '.config('app.name').' by email, phone or WhatsApp. Our registered business address and how to make a complaint.')
@php($biz = \App\Support\Business::class)
@section('content')
<header class="directory-head">
    <div class="container container-narrow">
        <span class="eyebrow mb-2">Help</span>
        <h1 class="mb-1">Contact us</h1>
        <p class="text-muted mb-0">Questions about a booking, a payment or your account? Get in touch and our team will help.</p>
    </div>
</header>

<section class="container container-narrow py-5">
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <a href="mailto:{{ $biz::email() }}" class="card-soft contact-tile p-4 h-100 d-block">
                <span class="icon-tile sm tone-teal mb-3"><i class="ri-mail-line fs-5"></i></span>
                <div class="small text-muted">Email</div>
                <div class="fw-semibold text-ink text-break">{{ $biz::email() }}</div>
            </a>
        </div>
        <div class="col-md-4">
            <a href="{{ $biz::telLink($biz::phone()) }}" class="card-soft contact-tile p-4 h-100 d-block">
                <span class="icon-tile sm tone-sky mb-3"><i class="ri-phone-line fs-5"></i></span>
                <div class="small text-muted">Phone</div>
                <div class="fw-semibold text-ink">{{ $biz::phone() }}</div>
            </a>
        </div>
        <div class="col-md-4">
            <a href="{{ $biz::waLink() }}" target="_blank" rel="noopener" class="card-soft contact-tile p-4 h-100 d-block">
                <span class="icon-tile sm tone-leaf mb-3"><i class="ri-whatsapp-line fs-5"></i></span>
                <div class="small text-muted">WhatsApp</div>
                <div class="fw-semibold text-ink">{{ $biz::whatsapp() }}</div>
            </a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card-soft p-4 h-100">
                <h2 class="h5 mb-3">Business details</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-4 text-muted fw-semibold">Business name</dt><dd class="col-sm-8">{{ $biz::name() }}</dd>
                    <dt class="col-sm-4 text-muted fw-semibold">Owner</dt><dd class="col-sm-8">{{ $biz::owner() }}</dd>
                    <dt class="col-sm-4 text-muted fw-semibold">Structure</dt><dd class="col-sm-8">{{ $biz::structure() }}</dd>
                    <dt class="col-sm-4 text-muted fw-semibold">Registered address</dt><dd class="col-sm-8">{{ $biz::address() }}</dd>
                    <dt class="col-sm-4 text-muted fw-semibold">Website</dt><dd class="col-sm-8 mb-0"><a href="{{ $biz::website() }}">{{ preg_replace('~^https?://~', '', $biz::website()) }}</a></dd>
                </dl>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card-soft p-4 h-100">
                <h2 class="h5 mb-2">Have a complaint?</h2>
                <p class="small text-muted">Tell us what happened and we'll put it right. Our <a href="{{ route('pages.show', 'complaints') }}">Complaints Policy</a> explains the steps and how long each takes.</p>
                @if (auth()->user() && ! auth()->user()->isAdmin())
                    <a href="{{ route('tickets.create') }}" class="btn btn-primary"><i class="ri-customer-service-2-line"></i> Open a support ticket</a>
                @elseif (auth()->guest())
                    <p class="small text-muted mb-0">Already have an account? <a href="{{ route('login') }}">Log in</a> and open a support ticket so we can see your booking.</p>
                @endif
            </div>
        </div>
    </div>

    <div class="card-soft p-4 mt-4">
        <h2 class="h6 mb-2">Policies</h2>
        <div class="d-flex flex-wrap gap-2">
            @foreach ($policies as $slug => $title)
                <a href="{{ route('pages.show', $slug) }}" class="chip">{{ $title }}</a>
            @endforeach
        </div>
    </div>

    <div class="alert alert-light border d-flex gap-2 small mt-4 mb-0">
        <x-icon name="alert" class="mt-1" />
        <div><strong>Not for emergencies.</strong> If you or someone near you is in danger, call your local emergency number (1122 in Pakistan) or go to the nearest hospital.</div>
    </div>
</section>
@endsection
