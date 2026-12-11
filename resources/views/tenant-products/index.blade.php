@extends('layouts.app')
@section('title', 'Produk Saya')

@section('content')
<div class="d-flex flex-wrap gap-2 align-items-start justify-content-between mb-3">
    <div>
        <h1 class="page-title">Produk saya</h1>
        <div class="text-muted small">{{ $user->tenant->name }} · {{ $user->tenant->typeLabel() }}</div>
    </div>
    @if ($event && ! $event->isClosed())
        <a href="{{ route('tenant-products.create', $event) }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Ajukan produk baru</a>
    @endif
</div>

@if ($events->isEmpty())
    <div class="card card-body text-center text-muted py-5">
        <i class="bi bi-calendar-x fs-2 d-block mb-2"></i>Anda belum ditugaskan pada kegiatan mana pun. Hubungi admin.
    </div>
@else
    <form method="get" class="mb-3" style="max-width: 480px">
        <label class="form-label small mb-1" for="event">Kegiatan</label>
        <select class="form-select" id="event" name="event" onchange="this.form.submit()">
            @foreach ($events as $e)
                <option value="{{ $e->id }}" @selected($event?->id === $e->id)>{{ $e->name }} ({{ $e->statusLabel() }})</option>
            @endforeach
        </select>
    </form>

    @if ($event->hasMarkup())
        <div class="alert alert-info small"><i class="bi bi-info-circle me-1"></i>Kegiatan ini memakai up harga <strong>{{ $event->markupLabel() }}</strong>. Harga yang Anda ajukan adalah harga dasar (hak Anda); harga di kasir otomatis ditambah up harga.</div>
    @endif

    @if ($event->isClosed())
        <div class="alert alert-secondary small"><i class="bi bi-lock me-1"></i>Kegiatan sudah ditutup; pengajuan baru tidak dapat dibuat.</div>
    @endif

    @php($pending = $submissions->where('status', 'pending'))
    @if ($pending->isNotEmpty())
        <div class="alert alert-warning small d-flex gap-2">
            <i class="bi bi-hourglass-split"></i>
            <div><strong>{{ $pending->count() }} pengajuan</strong> menunggu validasi admin. Produk/stok baru tampil di kasir setelah disetujui.</div>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-header bg-transparent fw-semibold">Produk di kegiatan ini</div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead><tr><th>Produk</th><th class="text-end">Harga</th><th class="text-end">Stok diterima</th><th class="text-end">Terjual</th><th class="text-end">Sisa</th><th></th></tr></thead>
                <tbody>
                @forelse ($products as $ep)
                    @php($s = $summary[$ep->id] ?? ['opening' => 0, 'in' => 0, 'sold' => 0, 'out' => 0])
                    <tr class="{{ $ep->is_active ? '' : 'text-muted' }}">
                        <td>
                            <span class="fw-medium">{{ $ep->product->name }}</span>
                            @unless ($ep->is_active)<span class="badge text-bg-secondary">Tidak dijual</span>@endunless
                            <div class="small text-muted">{{ $ep->product->code }} · {{ $ep->product->unit }}</div>
                        </td>
                        <td class="text-end num">
                            {{ rupiah($ep->selling_price) }}
                            @if ($ep->base_price !== $ep->selling_price)<div class="small text-muted">hak Anda {{ rupiah($ep->base_price) }}</div>@endif
                        </td>
                        <td class="text-end num">{{ $s['opening'] + $s['in'] }}</td>
                        <td class="text-end num">{{ $s['sold'] }}</td>
                        <td class="text-end num fw-semibold {{ $ep->isLowStock() ? 'text-danger' : '' }}">{{ $ep->current_stock }}</td>
                        <td class="text-end">
                            @unless ($event->isClosed())
                                <button class="btn btn-sm btn-outline-primary text-nowrap" type="button" data-bs-toggle="collapse" data-bs-target="#restock{{ $ep->id }}">
                                    <i class="bi bi-plus-circle me-1"></i>Tambah stok
                                </button>
                            @endunless
                        </td>
                    </tr>
                    @unless ($event->isClosed())
                        <tr class="collapse" id="restock{{ $ep->id }}">
                            <td colspan="6" class="bg-light">
                                <form method="post" action="{{ route('tenant-products.restock', [$event, $ep]) }}" class="row g-2 align-items-end">
                                    @csrf
                                    <div class="col-5 col-md-2">
                                        <label class="form-label small mb-1" for="qty{{ $ep->id }}">Jumlah</label>
                                        <input class="form-control" type="number" inputmode="numeric" min="1" max="100000" id="qty{{ $ep->id }}" name="quantity" required>
                                    </div>
                                    <div class="col-7 col-md-6">
                                        <label class="form-label small mb-1" for="note{{ $ep->id }}">Catatan <span class="text-muted">(opsional)</span></label>
                                        <input class="form-control" id="note{{ $ep->id }}" name="note" maxlength="500" placeholder="Mis. kiriman kedua">
                                    </div>
                                    <div class="col-12 col-md-4"><button class="btn btn-primary w-100">Ajukan tambah stok</button></div>
                                </form>
                            </td>
                        </tr>
                    @endunless
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada produk Anda di kegiatan ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header bg-transparent fw-semibold">Riwayat pengajuan</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0 align-middle">
                <thead><tr><th>Tanggal</th><th>Jenis</th><th>Produk</th><th class="text-end">Harga</th><th class="text-end">Jumlah</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($submissions as $sub)
                    <tr>
                        <td class="text-nowrap small">{{ $sub->created_at->format('d/m H:i') }}<div class="text-muted">{{ $sub->submitter->name }}</div></td>
                        <td>{{ $sub->typeLabel() }}</td>
                        <td>
                            {{ $sub->productName() }}
                            @if ($sub->note)<div class="small text-muted">{{ $sub->note }}</div>@endif
                        </td>
                        <td class="text-end num">{{ $sub->isNew() ? rupiah($sub->selling_price) : '—' }}</td>
                        <td class="text-end num">{{ $sub->quantity }}</td>
                        <td>
                            <span class="badge {{ $sub->statusBadgeClass() }}">{{ $sub->statusLabel() }}</span>
                            @if ($sub->review_note)<div class="small {{ $sub->status === 'rejected' ? 'text-danger' : 'text-muted' }}">{{ $sub->review_note }}</div>@endif
                        </td>
                        <td class="text-end">
                            @if ($sub->isPending() && $sub->submitted_by === $user->id)
                                <form method="post" action="{{ route('tenant-products.destroy', $sub) }}" onsubmit="return confirm('Batalkan pengajuan ini?')">
                                    @csrf @method('delete')
                                    <button class="btn btn-sm btn-outline-danger">Batalkan</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada pengajuan.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
