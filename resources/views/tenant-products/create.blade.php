@extends('layouts.app')
@section('title', 'Ajukan Produk Baru')

@section('content')
<div class="card mx-auto" style="max-width: 720px">
    <div class="card-body">
        <a href="{{ route('tenant-products.index', ['event' => $event->id]) }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Produk saya</a>
        <h1 class="page-title mt-1 mb-1">Ajukan produk baru</h1>
        <p class="text-muted small mb-3">
            Kegiatan <strong>{{ $event->name }}</strong> · Pemilik <strong>{{ $tenant->name }}</strong>.
            Produk tampil di kasir setelah divalidasi admin.
        </p>

        <form method="post" enctype="multipart/form-data" action="{{ route('tenant-products.store', $event) }}">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="name">Nama produk</label>
                <input class="form-control" id="name" name="name" value="{{ old('name') }}" required maxlength="150">
            </div>
            <div class="row g-3 mb-3">
                <div class="col-sm-8">
                    <label class="form-label" for="category_id">Kategori</label>
                    <select class="form-select" id="category_id" name="category_id">
                        <option value="">— Tanpa kategori —</option>
                        @foreach ($categories as $c)
                            <option value="{{ $c->id }}" @selected(old('category_id') == $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-4">
                    <label class="form-label" for="unit">Satuan</label>
                    <input class="form-control" id="unit" name="unit" value="{{ old('unit', 'pcs') }}" required maxlength="30" list="units">
                    <datalist id="units"><option value="pcs"><option value="botol"><option value="paket"><option value="unit"><option value="pack"><option value="box"></datalist>
                </div>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <label class="form-label" for="selling_price">{{ $event->hasMarkup() ? 'Harga dasar / hak Anda (Rp)' : 'Harga jual (Rp)' }}</label>
                    <input class="form-control" type="number" inputmode="numeric" min="0" id="selling_price" name="selling_price" value="{{ old('selling_price') }}" required>
                    @if ($event->hasMarkup())<div class="form-text">Di kasir dijual +{{ $event->markupLabel() }} (up harga kegiatan).</div>@endif
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="quantity">Jumlah stok yang dibawa</label>
                    <input class="form-control" type="number" inputmode="numeric" min="1" id="quantity" name="quantity" value="{{ old('quantity') }}" required>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="description">Deskripsi <span class="text-muted">(opsional)</span></label>
                <textarea class="form-control" id="description" name="description" rows="2" maxlength="2000">{{ old('description') }}</textarea>
            </div>
            <div class="mb-3">
                <label class="form-label" for="photo">Foto <span class="text-muted">(opsional, maks. 2 MB)</span></label>
                <input class="form-control" type="file" id="photo" name="photo" accept="image/*">
            </div>
            <div class="mb-4">
                <label class="form-label" for="note">Catatan untuk admin <span class="text-muted">(opsional)</span></label>
                <input class="form-control" id="note" name="note" value="{{ old('note') }}" maxlength="500">
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-primary"><i class="bi bi-send me-1"></i>Kirim pengajuan</button>
                <a href="{{ route('tenant-products.index', ['event' => $event->id]) }}" class="btn btn-light">Batal</a>
            </div>
        </form>
    </div>
</div>
@endsection
