@php($missing = \App\Support\Business::unconfirmed())
@if ($missing)
    <div class="alert alert-warning small d-flex gap-2 align-items-start" style="max-width: 760px">
        <i class="ri-time-line fs-5"></i>
        <div>
            <strong>Policy timelines to confirm.</strong> The public policies show "[to be confirmed]" until these are set in <a href="{{ route('admin.settings.edit') }}">Settings</a>:
            {{ collect($missing)->map(fn ($k) => \App\Http\Controllers\Admin\SettingsController::FIELDS[$k][0])->implode(', ') }}.
            Safepay needs these before approving online payments.
        </div>
    </div>
@endif
