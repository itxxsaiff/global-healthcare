@extends('layouts.dashboard')
@section('title', 'Dashboard')
@php
    $status = $profile->verification_status;
    $done = collect($checklist)->where('done', true)->count();
    $total = count($checklist);
@endphp
@section('content')
<x-dash-hero :title="auth()->user()->name">
    @if ($profile->is_public && $profile->bookings_paused)
        Your profile is live but <strong>new bookings are paused</strong>. <a href="{{ route('practitioners.show', $profile) }}" target="_blank" class="fw-semibold">View public profile <x-icon name="external" size="sm" /></a>
    @elseif ($profile->is_public)
        Your profile is live and patients can book you. <a href="{{ route('practitioners.show', $profile) }}" target="_blank" class="fw-semibold">View public profile <x-icon name="external" size="sm" /></a>
    @else
        Your profile isn't public yet. Here's what's left before patients can find you.
    @endif
    <x-slot:actions>
        @unless ($profile->is_public)
            @include('partials.guide-modal', ['slug' => \App\Support\Guides::forPractitioner($profile), 'label' => 'How to complete your profile & upload documents', 'class' => 'btn btn-paper btn-sm guide-btn'])
        @endunless
        <x-status :status="$status" />
        @if (Route::has('practitioner.availability.edit'))<a href="{{ route('practitioner.availability.edit') }}" class="btn btn-paper btn-sm"><x-icon name="clock" /> Manage schedule</a>@endif
    </x-slot:actions>
</x-dash-hero>

@include('practitioner.partials.plan-banner')

@if ($status === \App\Enums\VerificationStatus::Approved)
    <div class="pause-card card-soft p-3 mb-4 d-flex flex-wrap align-items-center gap-3 {{ $profile->bookings_paused ? 'is-paused' : '' }}">
        <span class="icon-tile sm {{ $profile->bookings_paused ? 'tone-amber' : 'tone-teal' }}"><i class="ri-{{ $profile->bookings_paused ? 'pause-circle' : 'calendar-check' }}-line fs-5"></i></span>
        <div class="flex-grow-1" style="min-width: 14rem">
            <div class="fw-semibold">{{ $profile->bookings_paused ? 'New bookings are paused' : 'Taking new bookings' }}</div>
            <div class="small text-muted">{{ $profile->bookings_paused ? 'Patients see "Not taking new bookings right now". Your existing bookings still go ahead.' : 'On holiday or busy? Pause new bookings without deleting your account. Existing bookings are not affected.' }}</div>
        </div>
        <form method="POST" action="{{ route('practitioner.availability.pause') }}">
            @csrf <input type="hidden" name="paused" value="{{ $profile->bookings_paused ? 0 : 1 }}">
            <button class="btn {{ $profile->bookings_paused ? 'btn-primary' : 'btn-paper' }} btn-sm">
                <i class="ri-{{ $profile->bookings_paused ? 'play' : 'pause' }}-line" aria-hidden="true"></i> {{ $profile->bookings_paused ? 'Resume bookings' : 'Pause bookings / Unavailable' }}
            </button>
        </form>
    </div>
@endif

@if (! $profile->is_public)
    <div class="card-soft p-4 mb-4">
        <div class="row g-4 align-items-center">
            <div class="col-lg-5">
                @switch($status)
                    @case(\App\Enums\VerificationStatus::Pending)
                        @php $chosen = $profile->effectivePlan(); @endphp
                        <h2 class="h4">We're checking your documents</h2>
                        <p class="text-muted">Your application has been submitted for document verification. Your profile will go live once verified, and we'll email you as soon as it's done.</p>
                        @if ($chosen)
                            <p class="small mb-0">Plan: <strong>{{ $chosen->name }}</strong>
                                @if ($profile->activeMembership)
                                    <span class="status tone-success ms-1">{{ $chosen->isFree() ? 'Active' : 'Paid' }}</span>
                                @else
                                    <span class="status tone-warning ms-1">Payment pending</span>
                                    @if (Route::has('practitioner.membership.show'))<a href="{{ route('practitioner.membership.show') }}" class="ms-1">Complete payment</a>@endif
                                @endif
                            </p>
                        @endif
                        @break
                    @case(\App\Enums\VerificationStatus::Rejected)
                        <h2 class="h4">A few changes needed</h2>
                        @php $sentBack = $profile->documents()->where('status', \App\Enums\ModerationStatus::Rejected)->get(); @endphp
                        <div class="alert alert-warning small mb-3">{{ $profile->rejection_reason }}
                            @if ($sentBack->isNotEmpty())
                                <ul class="mb-0 mt-1 ps-3">@foreach ($sentBack as $d)<li><strong>{{ $d->type->label() }}:</strong> {{ $d->note }}</li>@endforeach</ul>
                            @endif
                        </div>
                        @if (Route::has('practitioner.onboarding.show'))<a href="{{ route('practitioner.onboarding.show', $sentBack->isNotEmpty() ? ['step' => 'documents'] : []) }}" class="btn btn-primary">{{ $sentBack->isNotEmpty() ? 'Upload the new files' : 'Update and resubmit' }}</a>@endif
                        @break
                    @case(\App\Enums\VerificationStatus::Approved)
                        <h2 class="h4">You're verified. One step left to go live</h2>
                        <p class="text-muted">{{ $profile->selectedPlan && ! $profile->selectedPlan->isFree() ? 'Complete the payment for your '.$profile->selectedPlan->name.' plan and your profile goes public straight away.' : 'Choose your plan and your profile goes public as soon as it\'s active.' }}</p>
                        @if (Route::has('practitioner.membership.show'))<a href="{{ route('practitioner.membership.show') }}" class="btn btn-primary">{{ $profile->selectedPlan && ! $profile->selectedPlan->isFree() ? 'Complete payment' : 'Choose a plan' }}</a>@endif
                        @break
                    @default
                        <h2 class="h4">Complete your profile</h2>
                        <p class="text-muted">Patients only see verified practitioners. Finish these steps and submit your profile for review.</p>
                        <div class="progress mb-2" style="height:8px" role="progressbar" aria-valuenow="{{ $done }}" aria-valuemin="0" aria-valuemax="{{ $total }}"><div class="progress-bar bg-success" style="width: {{ $done / $total * 100 }}%"></div></div>
                        <small class="text-muted">{{ $done }} of {{ $total }} done</small>
                @endswitch
            </div>
            <div class="col-lg-7">
                <ul class="list-unstyled d-grid gap-2 mb-0">
                    @foreach ($checklist as $item)
                        <li class="d-flex align-items-center gap-3 p-2 rounded-3 {{ $item['done'] ? '' : 'bg-paper' }}">
                            <x-icon :name="$item['done'] ? 'check-circle' : 'circle-dot'" class="{{ $item['done'] ? 'text-forest' : 'text-muted' }}" />
                            <span class="flex-grow-1 {{ $item['done'] ? 'text-muted text-decoration-line-through' : 'fw-semibold' }}">{{ $item['label'] }}</span>
                            @if (! $item['done'] && $status->isEditable() && Route::has('practitioner.onboarding.show'))
                                <a href="{{ route('practitioner.onboarding.show', ['step' => $item['step']]) }}" class="btn btn-sm btn-paper"><i class="ri-arrow-right-line"></i> Do this</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-6 col-xxl-3"><x-stat icon="inbox" tone="amber" label="Requests to answer" :value="$requests->count()" :href="Route::has('practitioner.bookings.index') ? route('practitioner.bookings.index') : null" /></div>
    <div class="col-6 col-xxl-3"><x-stat icon="calendar" tone="teal" label="Upcoming sessions" :value="$upcoming->count()" /></div>
    <div class="col-6 col-xxl-3"><x-stat icon="check-circle" tone="sky" label="Completed sessions" :value="$stats['completed']" /></div>
    <div class="col-6 col-xxl-3"><x-stat icon="star" tone="coral" label="Rating" :value="$profile->reviews_count ? number_format($profile->rating_avg, 1) : '—'" :note="$profile->reviews_count.' '.\Illuminate\Support\Str::plural('review', $profile->reviews_count)" /></div>
</div>

<div class="row g-4">
    <div class="col-xl-6">
        <div class="card-soft p-4 h-100">
            <div class="card-title-row"><h2>New booking requests</h2>@if (Route::has('practitioner.bookings.index'))<a href="{{ route('practitioner.bookings.index') }}">All bookings</a>@endif</div>
            @forelse ($requests as $b)
                <div class="list-row">
                    <x-avatar :name="$b->patient->name" size="sm" round />
                    <div class="flex-grow-1 min-w-0">
                        <div class="lr-title">{{ $b->patient->name }}</div>
                        <div class="lr-sub">{{ $b->startsAtFor($profile->timezone)->format('D j M, g:i A') }} · reply by {{ $b->respond_by?->setTimezone($profile->timezone)->format('D g:i A') }}</div>
                    </div>
                    @if (Route::has('practitioner.bookings.show'))<a href="{{ route('practitioner.bookings.show', $b) }}" class="btn btn-sm btn-primary"><i class="ri-eye-line"></i> Review</a>@endif
                </div>
            @empty
                <x-empty icon="inbox" title="No new requests" text="New booking requests appear here. You'll also get an email for each one." class="border-0 py-4" />
            @endforelse
        </div>
    </div>
    <div class="col-xl-6">
        <div class="card-soft p-4 h-100">
            <div class="card-title-row"><h2>Coming up</h2></div>
            @forelse ($upcoming as $b)
                <div class="list-row">
                    <x-avatar :name="$b->patient->name" size="sm" round />
                    <div class="flex-grow-1 min-w-0">
                        <div class="lr-title">{{ $b->patient->name }}</div>
                        <div class="lr-sub">{{ $b->startsAtFor($profile->timezone)->format('D j M, g:i A') }}</div>
                    </div>
                    <x-status :status="$b->status" />
                </div>
            @empty
                <x-empty icon="calendar" title="Nothing scheduled yet" text="Confirmed sessions will show here with the patient's local time converted for you." class="border-0 py-4" />
            @endforelse
        </div>
    </div>
</div>
@endsection
