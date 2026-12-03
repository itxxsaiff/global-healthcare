@extends('layouts.app')
@section('title', $page->title)
@section('description', $page->meta_description)
@section('content')
<header class="directory-head">
    <div class="container container-narrow">
        <span class="eyebrow mb-2">Policies</span>
        <h1 class="mb-1">{{ $page->title }}</h1>
        <p class="text-muted small mb-0">Last updated {{ $page->updated_at->format('j F Y') }}</p>
    </div>
</header>
<article class="container container-narrow py-5 prose">
    {!! $page->renderedBody() !!}

    <aside class="business-card mt-5">
        <div class="small text-muted fw-semibold mb-1">Operated by</div>
        <div class="fw-semibold text-ink">{{ \App\Support\Business::name() }}</div>
        <div class="small">{{ \App\Support\Business::address() }}</div>
        <div class="small mt-2 d-flex flex-wrap gap-3">
            <a href="mailto:{{ \App\Support\Business::email() }}"><i class="ri-mail-line"></i> {{ \App\Support\Business::email() }}</a>
            <a href="{{ \App\Support\Business::telLink(\App\Support\Business::phone()) }}"><i class="ri-phone-line"></i> {{ \App\Support\Business::phone() }}</a>
            <a href="{{ route('contact') }}"><i class="ri-customer-service-2-line"></i> All contact options</a>
        </div>
    </aside>
</article>
@endsection
