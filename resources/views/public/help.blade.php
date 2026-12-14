@extends('layouts.app')
@section('title', 'Help & guides')
@section('description', 'Short guides: how to book an online consultation, and how practitioners complete their profile and upload documents.')
@section('content')
<header class="directory-head directory-head-sm">
    <div class="container container-narrow">
        <span class="eyebrow mb-2">Help</span>
        <h1 class="mb-1">Help & guides</h1>
        <p class="text-muted mb-0">Short, step-by-step guides. Can't find your answer? <a href="{{ route('contact') }}">Contact us</a>.</p>
    </div>
</header>
<section class="container container-narrow py-5">
    <div class="row g-3">
        @foreach ($guides as $slug => $g)
            <div class="col-md-4">
                <a href="{{ route('help.guide', $slug) }}" class="guide-card card-soft p-4 h-100 d-block text-decoration-none">
                    <span class="icon-tile sm tone-{{ $slug === \App\Support\Guides::BOOKING ? 'teal' : ($slug === \App\Support\Guides::PRACTITIONER_PK ? 'amber' : 'sky') }} mb-3"><i class="ri-{{ $slug === \App\Support\Guides::BOOKING ? 'calendar-check' : 'file-user' }}-line fs-5" aria-hidden="true"></i></span>
                    <div class="small text-muted">{{ $g['audience'] }}</div>
                    <div class="fw-bold text-ink mb-1">{{ $g['title'] }}</div>
                    <div class="small text-muted">{{ count($g['steps']) }} steps{{ \App\Support\Guides::video($g) ? ' · with video' : '' }}</div>
                </a>
            </div>
        @endforeach
    </div>
</section>
@endsection
