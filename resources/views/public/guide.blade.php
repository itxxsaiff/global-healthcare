@extends('layouts.app')
@section('title', $guide['title'].' · '.$guide['audience'])
@section('description', $guide['intro'])
@section('content')
<header class="directory-head directory-head-sm">
    <div class="container container-narrow">
        <a href="{{ route('help') }}" class="small"><i class="ri-arrow-left-line" aria-hidden="true"></i> Help & guides</a>
        <span class="eyebrow mb-2 d-block mt-2">{{ $guide['audience'] }}</span>
        <h1 class="mb-0">{{ $guide['title'] }}</h1>
    </div>
</header>
<article class="container container-narrow py-5">
    @include('partials.guide-body', ['guide' => $guide])

    <div class="d-flex flex-wrap gap-2 mt-4">
        @if ($slug === \App\Support\Guides::BOOKING)
            <a href="{{ route('directory') }}" class="btn btn-primary">Find a doctor</a>
        @else
            <a href="{{ route('register.practitioner') }}" class="btn btn-primary">Apply to list</a>
        @endif
        @foreach ($others as $s => $o)<a href="{{ route('help.guide', $s) }}" class="btn btn-paper">{{ $s === \App\Support\Guides::BOOKING ? $o['title'] : 'Guide '.lcfirst($o['audience']) }}</a>@endforeach
    </div>
</article>
@endsection
