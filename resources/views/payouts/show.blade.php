@extends('layouts.app')
@section('title', 'Pembayaran '.$tenant->name.' — '.$event->code)

@php($isAdmin = auth()->user()->isAdmin())

@section('content')
<div class="mb-3">
    <a href="{{ route('payouts.index') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Pembayaran tenant</a>
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mt-1">
        <div>
            <h1 class="page-title">{{ $tenant->name }} <span class="badge {{ $balance->badge }} fs-6 align-middle">{{ $balance->status_label }}</span></h1>
            <div class="text-muted small">{{ $tenant->code }} · {{ $tenant->typeLabel() }} · {{ $event->name }} ({{ $event->code }}) · <span class="badge {{ $event->statusBadgeClass() }}">{{ $event->statusLabel() }}</span></div>
        </div>
        <div class="btn-group">
            <a href="{{ route('reports.events.tenant', [$event, $tenant]) }}" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>Rekap penjualan</a>
            <a href="{{ route('reports.events.tenant', [$event, $tenant, 'jenis' => 'terjual']) }}" class="btn btn-outline-secondary">Produk terjual</a>
        </div>
    </div>
</div>

@if ($event->isActive())
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i>Kegiatan masih <strong>aktif</strong>: hak bisa bertambah bila masih ada penjualan. Pembayaran sebagian tetap bisa dicatat.</div>
@endif
@if ($balance->status === \App\Services\PayoutService::OVERPAID)
    <div class="alert alert-danger small"><i class="bi bi-exclamation-octagon me-1"></i>Pembayaran <strong>melebihi hak</strong> sebesar {{ rupiah(-$balance->remaining) }} — biasanya karena ada transaksi yang dibatalkan setelah dibayar. Minta pengembalian selisih atau batalkan pembayaran yang salah lalu catat ulang.</div>
@endif

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="stat-label">Hak {{ strtolower($tenant->typeLabel()) }}</div><div class="stat-value num">{{ rupiah($balance->due) }}</div>
        @if ($balance->total !== $balance->due)<div class="small text-muted">Penjualan {{ rupiah($balance->total) }}</div>@endif
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="stat-label">Sudah dibayar</div><div class="stat-value num text-success">{{ rupiah($balance->paid) }}</div>
        <div class="small text-muted">{{ $balance->payments }} pembayaran</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="stat-label">Sisa belum dibayar</div><div class="stat-value num {{ $balance->remaining > 0 ? 'text-danger' : '' }}">{{ rupiah($balance->remaining) }}</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="stat-label">Rekening</div>
        <div class="fw-semibold small">{{ $tenant->bankAccount() ?? '—' }}</div>
        @unless ($tenant->bankAccount())<div class="small text-muted">Belum diisi di data tenant.</div>@endunless
    </div></div></div>
</div>

<div class="row g-3">
    @if ($isAdmin && $balance->remaining > 0)
    <div class="col-12 col-lg-5 order-lg-2">
        <div class="card">
            <div class="card-header bg-transparent fw-semibold"><i class="bi bi-cash-coin me-1"></i>Catat pembayaran</div>
            <div class="card-body">
                <form method="post" action="{{ route('payouts.store', [$event, $tenant]) }}" enctype="multipart/form-data" id="payForm">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label" for="amount">Jumlah dibayar (Rp)</label>
                        <input class="form-control num @error('amount') is-invalid @enderror" type="number" min="1" max="{{ $balance->remaining }}" id="amount" name="amount" value="{{ old('amount', $balance->remaining) }}" required>
                        @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Sisa {{ rupiah($balance->remaining) }}. Isi lebih kecil untuk pembayaran sebagian.</div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label" for="paid_at">Tanggal bayar</label>
                            <input class="form-control @error('paid_at') is-invalid @enderror" type="date" id="paid_at" name="paid_at" max="{{ today()->toDateString() }}" value="{{ old('paid_at', today()->toDateString()) }}" required>
                            @error('paid_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="method">Metode</label>
                            <select class="form-select" id="method" name="method">
                                @foreach (\App\Models\TenantPayout::METHODS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('method', $tenant->bankAccount() ? 'transfer' : 'tunai') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="proof" id="proofLabel">Bukti transfer</label>
                        <input class="form-control @error('proof') is-invalid @enderror" type="file" id="proof" name="proof" required
                               accept="image/jpeg,image/png,image/webp,application/pdf">
                        @error('proof')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text" id="proofHelp">Gambar (JPG/PNG/WEBP) atau PDF, maksimal 2 MB.</div>
                        <img id="proofPreview" class="img-thumbnail mt-2 d-none" style="max-height: 160px" alt="Pratinjau bukti">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="reference">No. referensi / bukti transfer <span class="text-muted small">(opsional)</span></label>
                        <input class="form-control" id="reference" name="reference" maxlength="100" value="{{ old('reference') }}">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="recipient_name">Diterima oleh <span class="text-muted small">(opsional)</span></label>
                        <input class="form-control" id="recipient_name" name="recipient_name" maxlength="100" value="{{ old('recipient_name', $tenant->contact_person ?: $tenant->name) }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="note">Catatan <span class="text-muted small">(opsional)</span></label>
                        <textarea class="form-control" id="note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea>
                    </div>
                    <button class="btn btn-primary w-100" onclick="return confirm('Catat pembayaran ' + Number(document.getElementById('amount').value).toLocaleString('id-ID') + ' rupiah ke {{ addslashes($tenant->name) }}?')"><i class="bi bi-check2-circle me-1"></i>Simpan pembayaran</button>
                </form>
            </div>
        </div>
    </div>
    @endif

    <div class="col-12 {{ $isAdmin && $balance->remaining > 0 ? 'col-lg-7 order-lg-1' : '' }}">
        <div class="card">
            <div class="card-header bg-transparent fw-semibold">Riwayat pembayaran</div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead><tr><th>No. / Tanggal</th><th>Metode</th><th class="text-end">Jumlah</th><th>Dicatat</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($payments as $p)
                        <tr class="{{ $p->isValid() ? '' : 'text-muted' }}">
                            <td>
                                <span class="fw-medium {{ $p->isValid() ? '' : 'text-decoration-line-through' }}">{{ $p->number }}</span>
                                <div class="small">{{ $p->paid_at->format('d/m/Y') }}</div>
                            </td>
                            <td class="small">
                                {{ $p->methodLabel() }}@if ($p->reference)<div class="text-muted">Ref: {{ $p->reference }}</div>@endif
                                @if ($p->hasProof())
                                    <a href="{{ route('payouts.proof', $p) }}" target="_blank" rel="noopener" class="d-inline-block mt-1 text-decoration-none">
                                        @if ($p->proofIsImage())
                                            <img src="{{ route('payouts.proof', $p) }}" class="rounded border" style="height: 44px; width: 44px; object-fit: cover" alt="Bukti {{ $p->number }}" loading="lazy">
                                        @else
                                            <i class="bi bi-file-earmark-pdf me-1"></i>Bukti PDF
                                        @endif
                                    </a>
                                @endif
                            </td>
                            <td class="text-end num fw-semibold {{ $p->isValid() ? '' : 'text-decoration-line-through' }}">{{ rupiah($p->amount) }}</td>
                            <td class="small">
                                {{ $p->payer->name }}
                                @if ($p->note)<div class="text-muted"><i class="bi bi-sticky me-1"></i>{{ $p->note }}</div>@endif
                                @unless ($p->isValid())
                                    <div class="text-danger">Dibatalkan {{ $p->cancelled_at->format('d/m/Y H:i') }} oleh {{ $p->canceller?->name }}: {{ $p->cancel_reason }}</div>
                                @endunless
                            </td>
                            <td class="text-end text-nowrap">
                                @if ($p->isValid())
                                    <a href="{{ route('payouts.receipt', $p) }}" class="btn btn-sm btn-outline-secondary" title="Cetak bukti"><i class="bi bi-printer"></i></a>
                                    @if ($isAdmin)
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelModal" data-action="{{ route('payouts.cancel', $p) }}" data-number="{{ $p->number }}" title="Batalkan"><i class="bi bi-x-circle"></i></button>
                                    @endif
                                @else
                                    <span class="badge text-bg-secondary">Batal</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada pembayaran.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@if ($isAdmin && $balance->remaining > 0)
@push('scripts')
<script>
(() => {
    const MAX = {{ \App\Models\TenantPayout::PROOF_MAX_KB }} * 1024;
    const method = document.getElementById('method');
    const input = document.getElementById('proof');
    const label = document.getElementById('proofLabel');
    const help = document.getElementById('proofHelp');
    const preview = document.getElementById('proofPreview');

    // Transfer: bukti transfer (gambar/PDF). Tunai: foto serah terima uang.
    const syncMethod = () => {
        const cash = method.value === 'tunai';
        label.textContent = cash ? 'Foto bukti pembayaran tunai' : 'Bukti transfer';
        help.textContent = cash
            ? 'Foto saat serah terima uang / kuitansi bertanda tangan (JPG/PNG/WEBP), maksimal 2 MB.'
            : 'Tangkapan layar / foto bukti transfer (JPG/PNG/WEBP) atau PDF, maksimal 2 MB.';
        input.accept = cash ? 'image/jpeg,image/png,image/webp' : 'image/jpeg,image/png,image/webp,application/pdf';
        if (input.files[0] && cash && input.files[0].type === 'application/pdf') clear('Metode tunai memerlukan foto, bukan PDF.');
    };
    const clear = (msg) => {
        input.value = '';
        preview.classList.add('d-none');
        input.setCustomValidity(msg || '');
        if (msg) input.reportValidity();
        input.setCustomValidity('');
    };

    // Foto kamera HP biasanya > 2 MB: perkecil otomatis (maks 1600 px, JPEG) sebelum diunggah
    const shrink = (file) => new Promise((resolve) => {
        const img = new Image();
        img.onload = () => {
            let w = img.naturalWidth, h = img.naturalHeight;
            const scale = Math.min(1, 1600 / Math.max(w, h));
            w = Math.round(w * scale); h = Math.round(h * scale);
            const canvas = document.createElement('canvas');
            canvas.width = w; canvas.height = h;
            canvas.getContext('2d').drawImage(img, 0, 0, w, h);
            const tryQuality = (q) => canvas.toBlob((blob) => {
                if (blob && blob.size > MAX && q > 0.4) return tryQuality(q - 0.15);
                resolve(blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : null);
            }, 'image/jpeg', q);
            tryQuality(0.82);
            URL.revokeObjectURL(img.src);
        };
        img.onerror = () => resolve(null);
        img.src = URL.createObjectURL(file);
    });

    input.addEventListener('change', async () => {
        let file = input.files[0];
        preview.classList.add('d-none');
        if (!file) return;
        const isImage = file.type.startsWith('image/');
        if (method.value === 'tunai' && !isImage) return clear('Metode tunai memerlukan foto.');
        if (isImage && file.size > MAX) {
            help.textContent = 'Memperkecil foto…';
            const small = await shrink(file);
            syncMethod();
            if (!small || small.size > MAX) return clear('Foto terlalu besar dan gagal diperkecil. Pilih foto lain (maks. 2 MB).');
            const dt = new DataTransfer();
            dt.items.add(small);
            input.files = dt.files;
            file = small;
            help.textContent += ` Foto diperkecil otomatis menjadi ${(small.size / 1024).toFixed(0)} KB.`;
        }
        if (file.size > MAX) return clear('Ukuran file maksimal 2 MB.');
        if (isImage) {
            preview.src = URL.createObjectURL(file);
            preview.classList.remove('d-none');
        }
    });
    method.addEventListener('change', syncMethod);
    syncMethod();
})();
</script>
@endpush
@endif

@if ($isAdmin)
<div class="modal fade" id="cancelModal" tabindex="-1" aria-labelledby="cancelTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="post" id="cancelForm">
            @csrf
            <div class="modal-header"><h2 class="modal-title fs-5" id="cancelTitle">Batalkan pembayaran <span id="cancelNumber"></span></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <p class="small text-muted">Gunakan bila pembayaran salah catat. Data tetap tersimpan sebagai riwayat dan jumlahnya kembali menjadi sisa yang belum dibayar.</p>
                <label class="form-label" for="reason">Alasan pembatalan</label>
                <input class="form-control @error('reason') is-invalid @enderror" id="reason" name="reason" minlength="5" maxlength="200" required>
                @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button><button class="btn btn-danger">Batalkan pembayaran</button></div>
        </form>
    </div>
</div>
@push('scripts')
<script>
document.getElementById('cancelModal').addEventListener('show.bs.modal', (e) => {
    document.getElementById('cancelForm').action = e.relatedTarget.dataset.action;
    document.getElementById('cancelNumber').textContent = e.relatedTarget.dataset.number;
});
</script>
@endpush
@endif
@endsection
