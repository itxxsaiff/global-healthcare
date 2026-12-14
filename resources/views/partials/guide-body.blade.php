{{-- One how-to guide: optional click-to-play video, then numbered steps. Used on the Help page and in pop-ups. --}}
@php $video = \App\Support\Guides::video($guide); @endphp
@if ($video)
    <div class="intro-video ratio ratio-16x9 mb-4" x-data="{ play: false }">
        <template x-if="play"><iframe :src="'{{ $video['embed'] }}?autoplay=1&rel=0'" title="{{ $guide['title'] }}" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe></template>
        <button type="button" x-show="!play" @click="play = true" class="intro-video-facade" aria-label="Play video: {{ $guide['title'] }}">
            @if ($video['thumb'])<img src="{{ $video['thumb'] }}" alt="" loading="lazy" decoding="async">@endif
            <span class="play"><i class="ri-play-fill"></i></span>
            <span class="caption"><strong>{{ $guide['title'] }}</strong><small>Short video guide</small></span>
        </button>
    </div>
@endif
<p class="{{ $compact ?? false ? 'small' : '' }} text-muted">{{ $guide['intro'] }}</p>
<ol class="guide-steps">
    @foreach ($guide['steps'] as [$title, $text])
        <li><strong>{{ $title }}</strong><span>{{ $text }}</span></li>
    @endforeach
</ol>
@isset($guide['note'])<p class="guide-note small mb-0"><i class="ri-information-line" aria-hidden="true"></i> {{ $guide['note'] }}</p>@endisset
