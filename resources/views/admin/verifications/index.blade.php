@extends('layouts.dashboard')
@section('title', 'Verification queue')
@section('crumb', 'Verification queue')
@section('content')
<h1 class="dash-title">Verification queue</h1>
<p class="text-muted mb-4">Check each practitioner's ID, degree and licence before their profile can go live. Profiles reach "Waiting for review" once the practitioner presses <em>Submit for verification</em>.</p>

<ul class="nav nav-pills gap-2 mb-3">
    @foreach (['pending' => 'Waiting for review', 'rejected' => 'Not approved (sent back)', 'draft' => 'Still completing profile'] as $key => $label)
        <li class="nav-item"><a class="chip {{ $tab === $key ? 'active' : '' }}" href="{{ route('admin.verifications.index', ['status' => $key]) }}">{{ $label }} <strong>{{ $counts[$key] ?? 0 }}</strong></a></li>
    @endforeach
</ul>

@if ($profiles->isEmpty())
    <x-empty icon="check-circle" title="Nothing here" text="No practitioners in this list right now." />
@else
    <div class="table-card table-responsive">
        <table class="table table-clean">
            <thead><tr><th>Practitioner</th><th>Specialty</th><th>Country</th><th>Plan</th><th>Documents</th><th>{{ $tab === 'pending' ? 'Submitted' : 'Updated' }}</th><th class="col-actions">Actions</th></tr></thead>
            <tbody>
            @foreach ($profiles as $p)
                <tr>
                    <td>
                        <div class="cell-user">
                            <x-avatar :profile="$p" size="sm" round />
                            <div class="min-w-0"><div class="name">{{ $p->user->name }}</div><div class="sub">{{ $p->user->email }}</div>@unless ($p->user->email_verified_at)<span class="status tone-warning mt-1"><i class="ri-mail-close-line"></i> Email not verified</span>@endunless</div>
                        </div>
                    </td>
                    <td>{{ $p->primarySpecialty?->name ?? '—' }}
                        @if ($tab === 'draft')
                            @php $missing = collect($checklist->for($p))->reject(fn ($i) => $i['done'])->pluck('label'); @endphp
                            @if ($missing->isNotEmpty())<div class="small text-muted mt-1">Missing: {{ $missing->implode(', ') }}</div>@else<div class="small text-success mt-1">All done, not submitted yet</div>@endif
                        @endif
                    </td>
                    <td>{{ $p->country?->name }}</td>
                    <td class="small">
                        @if ($plan = $p->effectivePlan())
                            <div class="fw-semibold">{{ $plan->name }}</div>
                            @if ($plan->isFree())<span class="status tone-info">Free</span>
                            @elseif ($p->hasPaidPlanRunning())<span class="status tone-success">Paid</span>
                            @else<span class="status tone-warning">Not paid</span>@endif
                        @else
                            <span class="text-muted">Not chosen</span>
                        @endif
                    </td>
                    @php
                        $required = $p->requiredDocumentTypes();
                        $docs = $p->documents->pluck('type')->unique()->filter(fn ($t) => in_array($t, $required, true))->count();
                    @endphp
                    <td><span class="status tone-{{ $docs === count($required) ? 'success' : 'warning' }}">{{ $docs }} / {{ count($required) }} documents</span>@if ($p->documents->count() > $docs)<div class="small text-muted mt-1">{{ $p->documents->count() }} files</div>@endif</td>
                    <td class="small text-nowrap">{{ ($tab === 'pending' ? $p->submitted_at : $p->updated_at)?->diffForHumans() }}</td>
                    <td class="col-actions"><div class="actions">
                        @if ($tab === 'pending')<x-act icon="shield-check-line" label="Review documents" tone="success" :href="route('admin.verifications.show', $p)" />@else<x-act icon="eye-line" label="View profile" :href="route('admin.verifications.show', $p)" />@endif
                        <form method="POST" action="{{ route('admin.verifications.destroy', $p) }}" class="d-inline" onsubmit="return confirm(@js('Delete '.$p->user->name.'\'s account and all their documents? This cannot be undone.'))">
                            @csrf @method('DELETE')<input type="hidden" name="back" value="{{ $tab }}">
                            <x-act icon="delete-bin-line" label="Delete account" tone="danger" type="submit" />
                        </form>
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $profiles->links() }}
@endif
@endsection
