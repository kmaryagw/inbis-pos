@extends('layouts.app')
@section('title', 'Pengajuan #'.$submission->id)

@php($s = $submission)

@section('content')
<div class="mx-auto" style="max-width: 820px">
    <a href="{{ route('admin.submissions.index') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Validasi pengajuan</a>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-1 mb-3">
        <div>
            <h1 class="page-title">{{ $s->typeLabel() }}: {{ $s->productName() }}</h1>
            <div class="text-muted small">
                Pengajuan #{{ $s->id }} · {{ $s->tenant->name }} · {{ $s->event->name }} ({{ $s->event->statusLabel() }})
                · oleh {{ $s->submitter->name }}, {{ $s->created_at->format('d/m/Y H:i') }}
            </div>
        </div>
        <span class="badge {{ $s->statusBadgeClass() }} fs-6">{{ $s->statusLabel() }}</span>
    </div>

    @if ($s->note)
        <div class="alert alert-light border small"><i class="bi bi-chat-left-text me-1"></i><strong>Catatan kasir:</strong> {{ $s->note }}</div>
    @endif

    @unless ($s->isPending())
        <div class="alert {{ $s->status === 'approved' ? 'alert-success' : 'alert-danger' }} small">
            {{ $s->statusLabel() }} oleh <strong>{{ $s->reviewer?->name }}</strong> pada {{ $s->reviewed_at?->format('d/m/Y H:i') }}.
            @if ($s->review_note)<br>Catatan: {{ $s->review_note }}@endif
            @if ($s->product)<br><a href="{{ route('admin.products.show', $s->product) }}">Lihat produk {{ $s->product->code }}</a>@endif
        </div>
    @endunless

    @if ($s->isPending())
        <form method="post" action="{{ route('admin.submissions.approve', $s) }}" class="card mb-3">
            @csrf
            <div class="card-body">
                <h2 class="h6 mb-3">Periksa dan koreksi bila perlu, lalu setujui</h2>
                @if ($s->isNew())
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            @if ($s->photo)
                                <img src="{{ $s->photoUrl() }}" alt="" class="rounded w-100" style="aspect-ratio: 1; object-fit: cover">
                            @else
                                <div class="rounded bg-light d-flex align-items-center justify-content-center text-muted" style="aspect-ratio: 1"><i class="bi bi-image fs-1"></i></div>
                            @endif
                        </div>
                        <div class="col-md-8">
                            <div class="mb-2">
                                <label class="form-label small mb-1" for="name">Nama produk</label>
                                <input class="form-control" id="name" name="name" value="{{ old('name', $s->name) }}" required maxlength="150">
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-8">
                                    <label class="form-label small mb-1" for="category_id">Kategori</label>
                                    <select class="form-select" id="category_id" name="category_id">
                                        <option value="">— Tanpa kategori —</option>
                                        @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('category_id', $s->category_id) == $c->id)>{{ $c->name }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-4">
                                    <label class="form-label small mb-1" for="unit">Satuan</label>
                                    <input class="form-control" id="unit" name="unit" value="{{ old('unit', $s->unit) }}" required maxlength="30">
                                </div>
                            </div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label small mb-1" for="selling_price">{{ $s->event->hasMarkup() ? 'Harga dasar (Rp)' : 'Harga jual (Rp)' }}</label>
                                    <input class="form-control" type="number" min="0" id="selling_price" name="selling_price" value="{{ old('selling_price', $s->selling_price) }}" required>
                                    @if ($s->event->hasMarkup())<div class="form-text">Di kasir = {{ rupiah($s->event->priceFor((int) $s->selling_price)) }} (+{{ $s->event->markupLabel() }})</div>@endif
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-1" for="quantity">Stok awal</label>
                                    <input class="form-control" type="number" min="0" id="quantity" name="quantity" value="{{ old('quantity', $s->quantity) }}" required>
                                </div>
                            </div>
                            @if ($s->description)<div class="small text-muted mt-2"><strong>Deskripsi:</strong> {{ $s->description }}</div>@endif
                        </div>
                    </div>
                @else
                    @php($ep = $s->eventProduct)
                    <dl class="row small mb-3">
                        <dt class="col-5 col-sm-3 fw-normal text-muted">Produk</dt><dd class="col-7 col-sm-9">{{ $ep->product->name }} <span class="text-muted">({{ $ep->product->code }})</span></dd>
                        <dt class="col-5 col-sm-3 fw-normal text-muted">Harga jual</dt><dd class="col-7 col-sm-9">{{ rupiah($ep->selling_price) }}@if ($ep->base_price !== $ep->selling_price) <span class="text-muted">(dasar {{ rupiah($ep->base_price) }})</span>@endif</dd>
                        <dt class="col-5 col-sm-3 fw-normal text-muted">Stok saat ini</dt><dd class="col-7 col-sm-9">{{ $ep->current_stock }} {{ $ep->product->unit }}</dd>
                    </dl>
                    <div class="mb-3" style="max-width: 240px">
                        <label class="form-label small mb-1" for="quantity">Jumlah stok ditambahkan</label>
                        <input class="form-control" type="number" min="1" id="quantity" name="quantity" value="{{ old('quantity', $s->quantity) }}" required>
                    </div>
                @endif
                <div class="mb-3">
                    <label class="form-label small mb-1" for="review_note">Catatan validasi <span class="text-muted">(opsional)</span></label>
                    <input class="form-control" id="review_note" name="review_note" value="{{ old('review_note') }}" maxlength="500" placeholder="Mis. harga disesuaikan, stok dihitung ulang 18">
                </div>
                <button class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>Setujui{{ $s->isNew() ? ' dan tampilkan di kasir' : ' dan tambahkan stok' }}</button>
            </div>
        </form>

        <form method="post" action="{{ route('admin.submissions.reject', $s) }}" class="card border-danger" onsubmit="return confirm('Tolak pengajuan ini?')">
            @csrf
            <div class="card-body">
                <label class="form-label fw-semibold" for="reason">Tolak pengajuan</label>
                <textarea class="form-control mb-2" id="reason" name="reason" rows="2" minlength="5" maxlength="500" required placeholder="Alasan penolakan (dilihat oleh kasir tenant)">{{ old('reason') }}</textarea>
                @error('reason')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                <button class="btn btn-outline-danger"><i class="bi bi-x-circle me-1"></i>Tolak</button>
            </div>
        </form>
    @else
        <div class="card">
            <div class="card-body">
                <dl class="row small mb-0">
                    @if ($s->isNew())
                        <dt class="col-5 col-sm-3 fw-normal text-muted">Kategori</dt><dd class="col-7 col-sm-9">{{ $s->category?->name ?? '—' }}</dd>
                        <dt class="col-5 col-sm-3 fw-normal text-muted">Satuan</dt><dd class="col-7 col-sm-9">{{ $s->unit }}</dd>
                        <dt class="col-5 col-sm-3 fw-normal text-muted">Harga diajukan</dt><dd class="col-7 col-sm-9">{{ rupiah($s->selling_price) }}</dd>
                    @endif
                    <dt class="col-5 col-sm-3 fw-normal text-muted">Jumlah</dt><dd class="col-7 col-sm-9">{{ $s->quantity }}</dd>
                </dl>
            </div>
        </div>
    @endif
</div>
@endsection
