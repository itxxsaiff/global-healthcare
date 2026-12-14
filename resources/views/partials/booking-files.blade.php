{{-- Reports the patient attached when booking. --}}
@if ($booking->attachments->isNotEmpty())
    <div class="border-top pt-3 mt-3">
        <div class="small text-muted mb-2">Reports & files from the patient (private)</div>
        <ul class="doc-files list-unstyled mb-0">
            @foreach ($booking->attachments as $file)
                <li><a href="{{ route('bookings.attachment', [$booking, $file]) }}" target="_blank" class="small doc-name"><i class="ri-{{ $file->isImage() ? 'image' : 'file-pdf-2' }}-line" aria-hidden="true"></i> <span>{{ $file->original_name }} <span class="text-muted text-nowrap">({{ $file->sizeLabel() }})</span></span></a></li>
            @endforeach
        </ul>
    </div>
@endif
