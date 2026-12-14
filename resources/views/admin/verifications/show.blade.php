@extends('layouts.dashboard')
@section('title', 'Review '.$profile->user->name)
@section('crumb', 'Verification')
@php $status = $profile->verification_status; @endphp
@section('content')
<a href="{{ route('admin.verifications.index') }}" class="small text-muted d-inline-flex gap-1 align-items-center mb-3"><x-icon name="arrow-left" size="sm" /> Back to queue</a>
<div class="d-flex flex-wrap gap-3 align-items-center mb-4">
    <x-avatar :profile="$profile" size="lg" />
    <div class="flex-grow-1">
        <h1 class="dash-title mb-1">{{ $profile->displayName() }}</h1>
        <div class="text-muted">{{ $profile->primarySpecialty?->name }} · {{ $profile->locationLabel() }} · {{ $profile->market->label() }} market</div>
        <div class="small text-muted">{{ $profile->user->email }} · joined {{ $profile->user->created_at->format('j M Y') }}@if ($profile->user->last_login_at) · last login {{ $profile->user->last_login_at->diffForHumans() }}@endif</div>
    </div>
    <form method="POST" action="{{ route('admin.verifications.password.reset', $profile) }}" onsubmit="return confirm('Email this doctor a link to choose a new password?')">
        @csrf
        <button class="btn btn-paper btn-sm" title="For doctors who can't log in"><i class="ri-key-2-line" aria-hidden="true"></i> Send password reset link</button>
    </form>
    <x-status :status="$status" />
</div>

@unless ($profile->user->hasVerifiedEmail())
    <div class="alert alert-warning d-flex flex-wrap gap-3 align-items-start mb-4">
        <i class="ri-mail-close-line fs-4"></i>
        <div class="flex-grow-1" style="min-width: 16rem">
            <strong>Email not verified yet.</strong> {{ $profile->user->firstName() }} can't open the profile pages (details, photo, documents) until they enter the 6-digit code we emailed to {{ $profile->user->email }}. That is why everything below is empty.
            @if ($sent = \App\Models\EmailVerificationCode::where('user_id', $profile->user_id)->value('sent_at'))
                <div class="small mt-1">Last code sent {{ \Illuminate\Support\Carbon::parse($sent)->diffForHumans() }}.</div>
            @else
                <div class="small mt-1">No code has been sent successfully yet. The site's email may not be set up.</div>
            @endif
        </div>
        <div class="d-flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.verifications.email.resend', $profile) }}">@csrf<button class="btn btn-paper btn-sm"><i class="ri-mail-send-line"></i> Resend code</button></form>
            <form method="POST" action="{{ route('admin.verifications.email.verify', $profile) }}" onsubmit="return confirm('Only do this if you have confirmed this email address belongs to the doctor. Continue?')">@csrf<button class="btn btn-primary btn-sm"><i class="ri-checkbox-circle-line"></i> Mark email as verified</button></form>
        </div>
    </div>
@endunless

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card-soft p-4 mb-4">
            <h2 class="h5 mb-3">Documents</h2>
            <div class="row g-3">
                @foreach (\App\Enums\DocumentType::cases() as $type)
                    @php $docs = $profile->documents->where('type', $type)->values(); @endphp
                    @continue($docs->isEmpty() && ! in_array($type, $profile->requiredDocumentTypes(), true))
                    <div class="col-12">
                        <div class="small fw-bold mb-2">{{ $type->label() }} @if ($docs->count() > 1)<span class="text-muted fw-normal">· {{ $docs->count() }} files</span>@endif</div>
                        @if ($docs->isEmpty())
                            <p class="small text-danger mb-0">Missing</p>
                        @else
                            <div class="row g-3">
                                @foreach ($docs as $doc)
                                    <div class="col-sm-6 col-md-4">
                                        <div class="border rounded-3 p-3 h-100 bg-white">
                                            @if ($doc->isImage())
                                                <a href="{{ route('documents.show', $doc) }}" target="_blank"><img src="{{ route('documents.show', $doc) }}" alt="{{ $type->label() }}" class="w-100 rounded-2 border mb-2" style="max-height:180px;object-fit:cover"></a>
                                            @else
                                                <a href="{{ route('documents.show', $doc) }}" target="_blank" class="d-grid bg-paper rounded-2 border mb-2 text-decoration-none" style="height:120px;place-items:center"><span class="text-center"><x-icon name="file-text" size="lg" /><br><small>Open PDF</small></span></a>
                                            @endif
                                            <div class="small text-muted text-truncate">{{ $doc->original_name }}</div>
                                            <div class="small text-muted">{{ $doc->sizeLabel() }} · {{ $doc->created_at->format('j M Y') }}</div>
                                            @if ($doc->status === \App\Enums\ModerationStatus::Rejected)
                                                <div class="doc-rejected mt-2">
                                                    <strong>New file requested:</strong> {{ $doc->note }}
                                                    @if ($status === \App\Enums\VerificationStatus::Pending)
                                                        <form method="POST" action="{{ route('admin.verifications.documents.undo', $doc) }}" class="d-inline">@csrf<button class="btn btn-link btn-sm p-0 align-baseline">Undo</button></form>
                                                    @endif
                                                </div>
                                            @elseif ($status === \App\Enums\VerificationStatus::Pending)
                                                <details class="doc-reject mt-2" @if ($errors->has('note') && (int) old('doc') === $doc->id) open @endif>
                                                    <summary class="small text-danger">Ask for a new file</summary>
                                                    <form method="POST" action="{{ route('admin.verifications.documents.reject', $doc) }}" class="mt-2">
                                                        @csrf <input type="hidden" name="doc" value="{{ $doc->id }}">
                                                        <textarea name="note" rows="2" maxlength="500" required minlength="5" class="form-control form-control-sm mb-2" placeholder="e.g. Blurry, please upload a clear photo of the back side."></textarea>
                                                        <button class="btn btn-outline-danger btn-sm w-100">Mark this file</button>
                                                    </form>
                                                </details>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="small text-muted mt-3 mb-0"><x-icon name="eye" size="sm" /> Each time you open a document it is recorded in the audit log.</p>
        </div>

        <div class="card-soft p-4 mb-4">
            <h2 class="h5 mb-3">Professional details</h2>
            <dl class="row mb-0 small">
                @php
                    $dupLicence = $profile->license_key ? \App\Models\PractitionerProfile::query()->where('license_key', $profile->license_key)->whereKeyNot($profile->id)->with('user')->first() : null;
                    $dupId = $profile->id_number_hash ? \App\Models\PractitionerProfile::query()->where('id_number_hash', $profile->id_number_hash)->whereKeyNot($profile->id)->with('user')->first() : null;
                @endphp
                <dt class="col-sm-4 text-muted">Licence number</dt><dd class="col-sm-8"><span class="font-monospace">{{ $profile->license_number ?? '—' }}</span>
                    @if ($dupLicence)<div class="text-danger small mt-1"><i class="ri-error-warning-line"></i> Also on another account: <a href="{{ route('admin.verifications.show', $dupLicence) }}">{{ $dupLicence->user?->name }}</a> ({{ $dupLicence->verification_status->label() }})</div>@endif</dd>
                <dt class="col-sm-4 text-muted">CNIC / passport</dt><dd class="col-sm-8"><span class="font-monospace">{{ $profile->id_number ?: '—' }}</span>
                    @if ($dupId)<div class="text-danger small mt-1"><i class="ri-error-warning-line"></i> Same number as another account: <a href="{{ route('admin.verifications.show', $dupId) }}">{{ $dupId->user?->name }}</a> ({{ $dupId->verification_status->label() }})</div>@endif</dd>
                <dt class="col-sm-4 text-muted">Licensing body</dt><dd class="col-sm-8">{{ $profile->licensing_body ?? '—' }}</dd>
                <dt class="col-sm-4 text-muted">Qualifications</dt><dd class="col-sm-8">{{ $profile->qualifications ?? '—' }}</dd>
                <dt class="col-sm-4 text-muted">Experience</dt><dd class="col-sm-8">{{ $profile->years_experience }} years</dd>
                <dt class="col-sm-4 text-muted">Gender</dt><dd class="col-sm-8">{{ $profile->gender?->label() }}</dd>
                <dt class="col-sm-4 text-muted">Fee</dt><dd class="col-sm-8">{{ $profile->feeLabel() }} / {{ $profile->session_minutes }} min @if ($profile->secondFeeLabel())<span class="text-muted">· {{ $profile->secondFeeLabel() }} for {{ $profile->secondFeeAudience() }}</span>@endif</dd>
                <dt class="col-sm-4 text-muted">Sub-specialties</dt><dd class="col-sm-8">{{ $profile->subSpecialties->pluck('name')->implode(', ') ?: '—' }}</dd>
                @if ($profile->other_specialties)<dt class="col-sm-4 text-muted">Other specialties</dt><dd class="col-sm-8">{{ $profile->other_specialties }}</dd>@endif
                @if ($profile->other_conditions)<dt class="col-sm-4 text-muted">Other conditions</dt><dd class="col-sm-8">{{ $profile->other_conditions }}</dd>@endif
                <dt class="col-sm-4 text-muted">Symptoms</dt><dd class="col-sm-8">{{ $profile->conditions->pluck('name')->implode(', ') ?: '—' }}</dd>
                <dt class="col-sm-4 text-muted">Languages</dt><dd class="col-sm-8">{{ $profile->languages->pluck('name')->merge(array_filter([$profile->other_languages]))->implode(', ') }}</dd>
                <dt class="col-sm-4 text-muted">Custom tags</dt><dd class="col-sm-8">{{ $profile->tags->map(fn ($t) => $t->name.' ('.$t->status->value.')')->implode(', ') ?: '—' }}</dd>
                <dt class="col-sm-4 text-muted">Links</dt><dd class="col-sm-8">
                    @if ($profile->linkedin_url)<a href="{{ $profile->linkedin_url }}" target="_blank" rel="noopener nofollow">LinkedIn</a>@endif
                </dd>
                <dt class="col-sm-4 text-muted">In-clinic</dt><dd class="col-sm-8">
                    @forelse ($profile->clinicList() as $c)
                        <div>{{ $c['name'] }}, {{ $c['city'] }} <span class="text-muted">· {{ $c['days'] }} · {{ $c['time'] }}</span></div>
                    @empty
                        —
                    @endforelse
                </dd>
                <dt class="col-sm-4 text-muted">Intro video</dt><dd class="col-sm-8">
                    @if ($video = $profile->introVideo())
                        <a href="{{ $video['src'] }}" target="_blank" rel="noopener nofollow"><i class="ri-play-circle-line"></i> {{ $video['type'] === 'file' ? 'Uploaded video'.($video['length'] ? ' ('.$video['length'].')' : '') : ($video['type'] === 'youtube' ? 'YouTube' : 'Vimeo').' link' }}</a>
                        <form method="POST" action="{{ route('admin.verifications.video.destroy', $profile) }}" class="d-inline ms-2" onsubmit="return confirm('Remove this intro video from the public profile?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-link btn-sm text-danger p-0 align-baseline"><i class="ri-delete-bin-line"></i> Remove</button>
                        </form>
                    @else
                        —
                    @endif
                </dd>
            </dl>
        </div>

        <div class="card-soft p-4">
            <h2 class="h5 mb-2">Bio</h2>
            <p class="fw-semibold">{{ $profile->headline }}</p>
            <p class="mb-0" style="white-space: pre-line">{{ $profile->bio }}</p>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card-soft p-4 mb-4">
            <h2 class="h5 mb-3">Decision</h2>
            @if ($status === \App\Enums\VerificationStatus::Pending)
                <p class="small text-muted">Open each document above, then choose one:</p>
                <form method="POST" action="{{ route('admin.verifications.approve', $profile) }}" class="mb-4" onsubmit="return confirm('Approve this practitioner?')">
                    @csrf
                    <button class="btn btn-primary w-100"><x-icon name="badge-check" /> Approve</button>
                    <p class="small text-muted mt-2 mb-0">{{ $profile->activeMembership || $profile->effectivePlan()?->isFree() ? 'The profile goes live straight away with the chosen plan.' : 'The plan isn\'t paid yet, so the profile goes live once it is (or once you activate it below).' }}</p>
                </form>
                @php $markedDocs = $profile->documents->where('status', \App\Enums\ModerationStatus::Rejected); @endphp
                <form method="POST" action="{{ route('admin.verifications.reject', $profile) }}" class="decision-reject">
                    @csrf
                    <h3 class="h6 mb-1 text-danger"><i class="ri-close-circle-line" aria-hidden="true"></i> Not approve</h3>
                    <p class="small text-muted mb-2">The profile goes back to the practitioner by email and on their screen. They upload new files and submit again.</p>
                    @if ($markedDocs->isNotEmpty())
                        <div class="small mb-2"><strong>{{ $markedDocs->count() }} {{ \Illuminate\Support\Str::plural('file', $markedDocs->count()) }} marked for a new upload:</strong>
                            <ul class="mb-0 ps-3">@foreach ($markedDocs as $d)<li>{{ $d->type->label() }}: {{ $d->note }}</li>@endforeach</ul>
                        </div>
                    @else
                        <p class="small text-muted mb-2">Tip: to ask for a specific file again, use "Ask for a new file" under that document above.</p>
                    @endif
                    <label class="form-label small" for="reason">{{ $markedDocs->isNotEmpty() ? 'Anything else? (optional)' : 'What needs fixing?' }}</label>
                    <textarea id="reason" name="reason" rows="3" class="form-control @error('reason') is-invalid @enderror mb-2" placeholder="e.g. The degree and ID photos are not readable. Please upload clear scans." @if ($markedDocs->isEmpty()) required minlength="10" @endif>{{ old('reason') }}</textarea>
                    <x-field-error name="reason" />
                    <button class="btn btn-outline-danger w-100"><i class="ri-arrow-go-back-line"></i> Not approve, send back</button>
                </form>
            @elseif ($status === \App\Enums\VerificationStatus::Approved)
                <p class="small text-muted">Verified {{ $profile->verified_at?->format('j M Y') }}.</p>
                <form method="POST" action="{{ route('admin.verifications.suspend', $profile) }}">
                    @csrf
                    <textarea name="reason" rows="2" class="form-control mb-2" placeholder="Reason for suspension (internal)" required></textarea>
                    <button class="btn btn-outline-danger w-100"><i class="ri-forbid-line"></i> Suspend profile</button>
                </form>
            @elseif ($status === \App\Enums\VerificationStatus::Suspended)
                <p class="small">Suspended: {{ $profile->rejection_reason }}</p>
                <form method="POST" action="{{ route('admin.verifications.reinstate', $profile) }}">@csrf<button class="btn btn-primary w-100"><i class="ri-checkbox-circle-line"></i> Reinstate</button></form>
            @elseif ($status === \App\Enums\VerificationStatus::Rejected)
                <p class="small mb-1"><strong>Sent back:</strong> {{ $profile->rejection_reason }}</p>
                <p class="small text-muted mb-0">Waiting for {{ $profile->user->firstName() }} to update and submit again. It will come back to "Waiting for review".</p>
            @else
                <p class="small text-muted mb-0">{{ $profile->user->firstName() }} hasn't submitted the profile yet. The checklist below shows what's still missing.</p>
            @endif
            <x-field-error name="profile" />
        </div>

        @php $plan = $profile->effectivePlan(); $running = $profile->activeMembership; @endphp
        <div class="card-soft p-4 mb-4">
            <h2 class="h6 mb-2">Plan & payout</h2>
            <dl class="row small mb-0">
                <dt class="col-5 text-muted">Chosen plan</dt>
                <dd class="col-7">{{ $plan ? $plan->name.' · '.$plan->priceLabel().($plan->isFree() ? '' : $plan->interval->shortLabel()) : 'Not chosen yet' }}</dd>
                <dt class="col-5 text-muted">Status</dt>
                <dd class="col-7">
                    @if ($running)
                        <span class="status tone-success">Active</span>
                        <span class="text-muted d-block mt-1">{{ $running->plan->name }}{{ $running->ends_at ? ', until '.$running->ends_at->format('j M Y') : '' }}{{ $running->gateway === 'manual' ? ' (activated by admin)' : '' }}</span>
                    @elseif ($plan && ! $plan->isFree())
                        <span class="status tone-warning">Not paid</span>
                    @elseif ($plan)
                        <span class="status tone-info">Starts on approval</span>
                    @else
                        —
                    @endif
                </dd>
                <dt class="col-5 text-muted">Payout account</dt>
                <dd class="col-7" style="white-space: pre-line">{{ $profile->payout_account ?: '—' }}</dd>
            </dl>
            @if ($profile->payoutIssue() === 'needed')<p class="small text-danger mt-2 mb-0">Free plan without a payout account.</p>@endif
            @if ($plans->isNotEmpty() && $status !== \App\Enums\VerificationStatus::Draft)
                <form method="POST" action="{{ route('admin.verifications.plan.activate', $profile) }}" class="mt-3 pt-3 border-top" onsubmit="return confirm('Activate this plan? Use this when the practitioner paid outside the website.')">
                    @csrf
                    <label class="form-label small" for="plan_id">Activate a plan (paid outside the website)</label>
                    <div class="d-flex gap-2">
                        <select id="plan_id" name="plan_id" class="form-select form-select-sm">
                            @foreach ($plans as $p)<option value="{{ $p->id }}" @selected($plan?->id === $p->id)>{{ $p->name }} · {{ $p->priceLabel() }}</option>@endforeach
                        </select>
                        <button class="btn btn-paper btn-sm text-nowrap">Activate</button>
                    </div>
                </form>
            @endif
        </div>

        <div class="card-soft p-4 mb-4">
            <h2 class="h6 mb-2">Checklist</h2>
            @foreach ($checklist as $item)
                <div class="small d-flex gap-2 align-items-center mb-1"><x-icon :name="$item['done'] ? 'check-circle' : 'x-circle'" class="{{ $item['done'] ? 'text-success' : 'text-danger' }}" /> {{ $item['label'] }}</div>
            @endforeach
            <a href="{{ route('practitioners.show', $profile) }}" target="_blank" class="btn btn-paper btn-sm mt-3 w-100"><x-icon name="eye" /> Preview public profile</a>
        </div>

        <div class="card-soft p-4 mb-4">
            <h2 class="h6 mb-2">History</h2>
            <ul class="timeline mb-0">
                @forelse ($history as $h)
                    <li><strong>{{ str_replace(['practitioner.', '_'], ['', ' '], $h->action) }}</strong> · {{ $h->actor?->name ?? 'System' }}<br><small class="text-muted">{{ $h->created_at->format('j M Y, H:i') }}</small></li>
                @empty
                    <li class="text-muted">No history yet.</li>
                @endforelse
            </ul>
        </div>

        <div class="card-soft p-4 border-danger-subtle">
            <h2 class="h6 mb-2">Delete account</h2>
            <p class="small text-muted">For test, duplicate or abandoned sign-ups. Deletes the account, profile, photo, video and all documents. If there are past bookings, those are kept without the name.</p>
            <form method="POST" action="{{ route('admin.verifications.destroy', $profile) }}" onsubmit="return confirm('Delete this practitioner account and all their documents? This cannot be undone.')">
                @csrf @method('DELETE')
                <input type="hidden" name="back" value="{{ $status->value }}">
                <button class="btn btn-outline-danger btn-sm w-100"><i class="ri-delete-bin-line" aria-hidden="true"></i> Delete this account</button>
            </form>
        </div>
    </div>
</div>
@endsection
