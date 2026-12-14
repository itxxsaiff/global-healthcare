{{-- A "How to…" link that opens the guide in a pop-up, so nobody loses their place. --}}
@php $guide = \App\Support\Guides::get($slug); $id = 'guide-'.$slug; @endphp
<button type="button" class="{{ $class ?? 'btn btn-paper btn-sm' }}" data-bs-toggle="modal" data-bs-target="#{{ $id }}">
    <i class="ri-play-circle-line" aria-hidden="true"></i> {{ $label ?? $guide['title'] }}
</button>
@push('modals')
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <div class="small text-muted">{{ $guide['audience'] }}</div>
                    <h2 class="modal-title h5" id="{{ $id }}-title">{{ $guide['title'] }}</h2>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">@include('partials.guide-body', ['guide' => $guide, 'compact' => true])</div>
            <div class="modal-footer">
                <a href="{{ route('help.guide', $slug) }}" target="_blank" class="btn btn-link btn-sm me-auto">Open as a page</a>
                <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">Got it</button>
            </div>
        </div>
    </div>
</div>
@endpush
