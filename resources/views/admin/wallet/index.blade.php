@extends('layouts.dashboard')
@section('title', 'Commission wallet')
@section('crumb', 'Commission wallet')
@php $rate = (int) ($commissionRate ?? 2000) / 100; @endphp
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
        <h1 class="dash-title">Commission wallet</h1>
        <p class="text-muted mb-0">Starter-plan bookings paid through the platform: the platform keeps {{ $rate + 0 }}% and the practitioner is owed {{ 100 - $rate }}%. Totals are after refunds.</p>
    </div>
    <form class="table-toolbar mb-0">
        <input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control form-control-sm">
        <span class="text-muted">to</span>
        <input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control form-control-sm">
        <button class="btn btn-sm btn-primary"><i class="ri-calendar-check-line"></i> Apply</button>
    </form>
</div>
@forelse ($summary as $currency => $sum)
    <div class="row g-3 mb-2">
        <div class="col-6 col-xl-3"><x-stat icon="credit-card" tone="sky" :label="'Consultation fees collected · '.$currency" :value="\App\Support\Money::format($sum['fees'], $currency)" note="paid through the platform" /></div>
        <div class="col-6 col-xl-3"><x-stat icon="trending-up" tone="teal" :label="'Platform commission · '.$currency" :value="\App\Support\Money::format($sum['commission'], $currency)" note="the platform's share" /></div>
        <div class="col-6 col-xl-3"><x-stat icon="users" tone="amber" :label="'Practitioners\' share · '.$currency" :value="\App\Support\Money::format($sum['share'], $currency)" note="earned by practitioners" /></div>
        <div class="col-6 col-xl-3"><x-stat icon="banknote" tone="leaf" :label="'Paid out · '.$currency" :value="\App\Support\Money::format($sum['paid_out'], $currency)" note="transferred to practitioners" /></div>
    </div>
    @if ($sum['refunded'] > 0)
        <p class="small text-muted mb-4"><i class="ri-refund-2-line"></i> {{ \App\Support\Money::format($sum['refunded'], $currency) }} was refunded to patients in this period and is already taken off the figures above.</p>
    @else
        <div class="mb-4"></div>
    @endif
@empty
    <div class="alert alert-light border">No ledger activity in this period yet.</div>
@endforelse

<div class="row g-4">
    <div class="col-xl-7">
        <div class="card-soft p-4 h-100">
            <h2 class="h5 mb-3">Owed to practitioners</h2>
            <div class="table-responsive">
                <table class="table table-clean mb-0">
                    <thead><tr><th>Practitioner</th><th class="text-end">Balance</th></tr></thead>
                    <tbody>
                    @forelse ($owed as $o)
                        <tr><td><div class="cell-user"><x-avatar :name="$o->name" size="xs" round /><span class="name">{{ $o->name }}</span></div></td><td class="text-end fw-semibold text-ink">{{ \App\Support\Money::format((int) $o->balance, $o->currency) }}</td></tr>
                    @empty
                        <tr class="empty-row"><td colspan="2"><i class="ri-checkbox-circle-line"></i>Nothing owed.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $owed->links() }}</div>
        </div>
    </div>
    <div class="col-xl-5">
        <form method="POST" action="{{ route('admin.wallet.payouts.store') }}" enctype="multipart/form-data" class="card-soft p-4 h-100">
            @csrf
            <h2 class="h5 mb-3">Record a payout</h2>
            <select name="practitioner_profile_id" class="form-select mb-2" required>
                <option value="">Practitioner…</option>
                @foreach ($payees as $o)<option value="{{ $o->practitioner_profile_id }}">{{ $o->name }}</option>@endforeach
            </select>
            <div class="row g-2 mb-2">
                <div class="col-4"><select name="currency" class="form-select"><option>PKR</option><option>USD</option>@foreach (array_keys(\App\Support\Currencies::LOCAL) as $c)@continue($c === 'PKR')<option>{{ $c }}</option>@endforeach</select></div>
                <div class="col-8"><input type="number" step="1" min="1" name="amount" class="form-control" placeholder="Amount" required></div>
            </div>
            <input name="method" class="form-control mb-2" placeholder="Method (bank transfer, JazzCash…)" required>
            <input name="reference" class="form-control mb-2" placeholder="Transaction reference">
            <label class="form-label small mb-1" for="receipt">Receipt / screenshot <span class="text-muted fw-normal">(optional)</span></label>
            <input id="receipt" type="file" name="receipt" accept="application/pdf,image/*" class="form-control mb-1 @error('receipt') is-invalid @enderror">
            <div class="form-hint mb-2">PDF or image, up to 5 MB. The practitioner can see it next to the payout.</div>
            <x-field-error name="receipt" />
            <input type="date" name="paid_at" value="{{ now()->toDateString() }}" class="form-control mb-3" required>
            <button class="btn btn-primary w-100"><i class="ri-hand-coin-line"></i> Record payout</button>
        </form>
    </div>
</div>

<h2 class="h5 mt-5 mb-3">Recent ledger entries</h2>
<div class="table-card table-responsive">
    <table class="table table-clean">
        <thead><tr><th>When</th><th>Practitioner</th><th>Type</th><th>Note</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
        @foreach ($recent as $e)
            <tr><td class="small text-nowrap">{{ $e->created_at->format('j M, H:i') }}</td><td><span class="fw-semibold">{{ $e->practitioner->user->name }}</span></td><td class="small">{{ $e->type->label() }}</td><td class="small text-muted">{{ $e->note }}@if ($e->payout?->receipt_path) · <a href="{{ route('payouts.receipt', $e->payout) }}" target="_blank">Receipt</a>@endif</td><td class="text-end {{ $e->amount_minor < 0 ? 'text-danger' : '' }}">{{ $e->amountLabel() }}</td></tr>
        @endforeach
        </tbody>
    </table>
</div>
{{ $recent->links() }}
@endsection
