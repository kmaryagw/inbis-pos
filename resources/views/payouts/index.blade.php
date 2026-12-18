@extends('layouts.app')
@section('title', 'Pembayaran Tenant')

@php($tabs = ['open' => 'Belum lunas', 'lunas' => 'Lunas', 'all' => 'Semua'])

@section('content')
<div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-3">
    <div>
        <h1 class="page-title">Pembayaran hasil penjualan</h1>
        <div class="text-muted small">Hak tenant/dosen per kegiatan (harga dasar dari transaksi berhasil) dan pembayaran yang sudah dicatat.</div>
    </div>
    <button type="button" class="btn btn-outline-secondary no-print" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak daftar</button>
</div>

<div class="print-only mb-2">
    <div class="fw-bold">INKUBATOR BISNIS UNIVERSITAS UDAYANA — Daftar pembayaran tenant/dosen ({{ $tabs[$status] ?? \App\Services\PayoutService::STATUSES[$status] ?? $status }})</div>
    <div class="small">Dicetak {{ now()->format('d/m/Y H:i') }} oleh {{ auth()->user()->name }}</div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="stat-label">Total hak tenant/dosen</div><div class="stat-value num">{{ rupiah($totals->due) }}</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="stat-label">Sudah dibayar</div><div class="stat-value num text-success">{{ rupiah($totals->paid) }}</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="stat-label">Belum dibayar</div><div class="stat-value num text-danger">{{ rupiah($totals->remaining) }}</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="stat-label">Tenant/dosen belum lunas</div><div class="stat-value num">{{ $totals->unpaid_tenants }}</div>
    </div></div></div>
</div>

<ul class="nav nav-tabs mb-3 no-print">
    @foreach ($tabs as $key => $label)
        <li class="nav-item">
            <a class="nav-link {{ $status === $key ? 'active' : '' }}" href="{{ route('payouts.index', array_filter(['status' => $key, 'event' => request('event'), 'tenant' => request('tenant')])) }}">
                {{ $label }} <span class="badge {{ $key === 'open' && $counts['open'] ? 'text-bg-danger' : 'text-bg-light' }} ms-1">{{ $counts[$key] }}</span>
            </a>
        </li>
    @endforeach
</ul>

<form class="row g-2 mb-3 no-print" method="get">
    <input type="hidden" name="status" value="{{ $status }}">
    <div class="col-12 col-md-5">
        <select class="form-select" name="event" aria-label="Kegiatan">
            <option value="">Semua kegiatan</option>
            @foreach ($events as $e)<option value="{{ $e->id }}" @selected(request('event') == $e->id)>{{ $e->name }} ({{ $e->code }})</option>@endforeach
        </select>
    </div>
    <div class="col-12 col-md-5">
        <select class="form-select" name="tenant" aria-label="Tenant">
            <option value="">Semua tenant/dosen</option>
            @foreach ($tenants as $t)<option value="{{ $t->id }}" @selected(request('tenant') == $t->id)>{{ $t->name }}</option>@endforeach
        </select>
    </div>
    <div class="col-12 col-md-2"><button class="btn btn-outline-secondary w-100"><i class="bi bi-funnel me-1"></i>Filter</button></div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead><tr><th>Kegiatan</th><th>Tenant / Dosen</th><th>Rekening</th><th class="text-end">Hak</th><th class="text-end">Dibayar</th><th class="text-end">Sisa</th><th>Status</th><th class="no-print"></th></tr></thead>
            <tbody>
            @forelse ($rows as $b)
                <tr>
                    <td>
                        <span class="fw-medium">{{ $b->event->name }}</span>
                        <div class="small text-muted">{{ $b->event->code }} · <span class="badge {{ $b->event->statusBadgeClass() }}">{{ $b->event->statusLabel() }}</span></div>
                    </td>
                    <td>
                        <span class="fw-medium">{{ $b->tenant->name }}</span>
                        <div class="small text-muted">{{ $b->tenant->code }} · {{ $b->tenant->typeLabel() }}</div>
                    </td>
                    <td class="small">{{ $b->tenant->bankAccount() ?? '—' }}</td>
                    <td class="text-end num">{{ rupiah($b->due) }}</td>
                    <td class="text-end num">{{ rupiah($b->paid) }}@if ($b->last_paid_at)<div class="small text-muted">{{ \Carbon\Carbon::parse($b->last_paid_at)->format('d/m/Y') }}</div>@endif</td>
                    <td class="text-end num fw-semibold {{ $b->remaining > 0 ? 'text-danger' : ($b->remaining < 0 ? 'text-dark' : '') }}">{{ rupiah($b->remaining) }}</td>
                    <td><span class="badge {{ $b->badge }}">{{ $b->status_label }}</span></td>
                    <td class="text-end no-print">
                        <a href="{{ route('payouts.show', [$b->event, $b->tenant]) }}" class="btn btn-sm {{ $b->remaining > 0 && auth()->user()->isAdmin() ? 'btn-primary' : 'btn-outline-secondary' }} text-nowrap">
                            {{ $b->remaining > 0 && auth()->user()->isAdmin() ? 'Bayar' : 'Detail' }}
                        </a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-4">{{ $status === 'open' ? 'Semua hak tenant/dosen sudah dibayar.' : 'Tidak ada data.' }}</td></tr>
            @endforelse
            </tbody>
            @if ($rows->isNotEmpty())
                <tfoot><tr class="fw-bold">
                    <td colspan="3">Total ({{ $rows->count() }})</td>
                    <td class="text-end num">{{ rupiah($rows->sum('due')) }}</td>
                    <td class="text-end num">{{ rupiah($rows->sum('paid')) }}</td>
                    <td class="text-end num">{{ rupiah($rows->sum('remaining')) }}</td>
                    <td colspan="2"></td>
                </tr></tfoot>
            @endif
        </table>
    </div>
</div>
<p class="small text-muted mt-2">
    Hak dihitung dari harga dasar produk yang terjual (transaksi batal tidak dihitung). Kegiatan yang masih <em>Aktif</em> bisa bertambah haknya;
    sebaiknya bayar setelah kegiatan selesai. Produk tanpa pemilik tidak masuk daftar ini — tetapkan pemiliknya di menu Kepemilikan produk.
</p>
@endsection
