@extends('layouts.app')
@section('title', 'Page not found')
@section('noindex', true)
@section('content')
<section class="container py-5 my-lg-4">
    <div class="mx-auto text-center" style="max-width: 560px">
        <div class="font-serif fw-bold text-forest lh-1 mb-2" style="font-size: clamp(4rem, 14vw, 7rem)">404</div>
        <h1 class="h2 mb-2">Page not found</h1>
        <p class="text-muted mb-4">The link may be old or mistyped, or the page has moved. A practitioner's profile also disappears while they are not taking patients.</p>
        <div class="d-flex flex-wrap justify-content-center gap-2">
            <a href="{{ url('/') }}" class="btn btn-primary"><i class="ri-home-5-line" aria-hidden="true"></i> Go to the home page</a>
            @if (Route::has('directory'))<a href="{{ route('directory') }}" class="btn btn-paper"><i class="ri-search-line" aria-hidden="true"></i> Find a doctor</a>@endif
            <a href="{{ route('contact') }}" class="btn btn-paper">Contact us</a>
        </div>
    </div>
</section>
@endsection
