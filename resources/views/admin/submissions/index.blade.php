@extends('layouts.app')
@section('title', 'Validasi Pengajuan')

@section('content')
<div class="mb-3">
    <h1 class="page-title">Validasi pengajuan</h1>
    <div class="text-muted small">Produk baru dan tambah stok yang diajukan kasir tenant/dosen. Baru berlaku di kasir setelah disetujui.</div>
</div>

<ul class="nav nav-tabs mb-3">
    @foreach (['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'all' => 'Semua'] as $key => $label)
        <li class="nav-item">
            <a class="nav-link {{ $status === $key ? 'active' : '' }}" href="{{ route('admin.submissions.index', array_filter(['status' => $key, 'event' => request('event'), 'tenant' => request('tenant')])) }}">
                {{ $label }}
                @if ($key !== 'all')<span class="badge {{ $key === 'pending' && ($counts[$key] ?? 0) ? 'text-bg-warning' : 'text-bg-light' }} ms-1">{{ $counts[$key] ?? 0 }}</span>@endif
            </a>
        </li>
    @endforeach
</ul>

<form class="row g-2 mb-3" method="get">
    <input type="hidden" name="status" value="{{ $status }}">
    <div class="col-12 col-md-5">
        <select class="form-select" name="event" aria-label="Kegiatan">
            <option value="">Semua kegiatan</option>
            @foreach ($events as $e)<option value="{{ $e->id }}" @selected(request('event') == $e->id)>{{ $e->name }}</option>@endforeach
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
            <thead><tr><th>Diajukan</th><th>Jenis</th><th>Produk</th><th>Tenant / Dosen</th><th>Kegiatan</th><th class="text-end">Harga</th><th class="text-end">Jumlah</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($submissions as $sub)
                <tr>
                    <td class="small text-nowrap">{{ $sub->created_at->format('d/m/Y H:i') }}<div class="text-muted">{{ $sub->submitter->name }}</div></td>
                    <td><span class="badge {{ $sub->isNew() ? 'text-bg-primary' : 'text-bg-info' }}">{{ $sub->typeLabel() }}</span></td>
                    <td class="fw-medium">{{ $sub->productName() }}</td>
                    <td>{{ $sub->tenant->name }}</td>
                    <td class="small">{{ $sub->event->name }}</td>
                    <td class="text-end num">{{ $sub->isNew() ? rupiah($sub->selling_price) : '—' }}</td>
                    <td class="text-end num">{{ $sub->quantity }}</td>
                    <td>
                        <span class="badge {{ $sub->statusBadgeClass() }}">{{ $sub->statusLabel() }}</span>
                        @if ($sub->reviewer)<div class="small text-muted">{{ $sub->reviewer->name }}</div>@endif
                    </td>
                    <td class="text-end"><a href="{{ route('admin.submissions.show', $sub) }}" class="btn btn-sm {{ $sub->isPending() ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $sub->isPending() ? 'Periksa' : 'Detail' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada pengajuan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $submissions->links() }}</div>
@endsection
