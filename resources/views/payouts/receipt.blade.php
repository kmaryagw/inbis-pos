@extends('layouts.app')
@section('title', 'Bukti '.$payout->number)

@php($tenant = $payout->tenant)

@section('content')
<div class="mx-auto" style="max-width: 760px">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <a href="{{ route('payouts.show', [$payout->event, $tenant]) }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Pembayaran {{ $tenant->name }}</a>
        <button type="button" class="btn btn-success" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
    </div>

    @unless ($payout->isValid())
        <div class="alert alert-danger">Pembayaran ini <strong>DIBATALKAN</strong> {{ $payout->cancelled_at->format('d/m/Y H:i') }} oleh {{ $payout->canceller?->name }}: {{ $payout->cancel_reason }}</div>
    @endunless

    <div class="card">
        <div class="card-body">
            <div class="text-center mb-3">
                <div class="fw-bold">INKUBATOR BISNIS UNIVERSITAS UDAYANA</div>
                <h1 class="h5 mb-0">BUKTI PEMBAYARAN HASIL PENJUALAN</h1>
                <div class="small">No. {{ $payout->number }}@unless ($payout->isValid()) · <strong class="text-danger">BATAL</strong>@endunless</div>
            </div>

            <table class="table table-sm table-borderless mb-3">
                <tr><td class="text-muted ps-0" style="width: 32%">Telah dibayarkan kepada</td><td class="fw-semibold">{{ $tenant->name }} ({{ $tenant->typeLabel() }}, {{ $tenant->code }})</td></tr>
                @if ($tenant->unit)<tr><td class="text-muted ps-0">Unit</td><td>{{ $tenant->unit }}</td></tr>@endif
                <tr><td class="text-muted ps-0">Sejumlah</td><td class="fw-bold fs-5 num">{{ rupiah($payout->amount) }}</td></tr>
                <tr><td class="text-muted ps-0">Terbilang</td><td class="fst-italic">{{ ucfirst(terbilang($payout->amount)) }}</td></tr>
                <tr><td class="text-muted ps-0">Untuk</td><td>Hasil penjualan produk pada kegiatan <strong>{{ $payout->event->name }}</strong> ({{ $payout->event->code }}), {{ $payout->event->start_date->format('d/m/Y') }} – {{ $payout->event->end_date->format('d/m/Y') }}</td></tr>
                <tr><td class="text-muted ps-0">Tanggal bayar</td><td>{{ $payout->paid_at->locale('id')->translatedFormat('d F Y') }}</td></tr>
                <tr><td class="text-muted ps-0">Metode</td><td>{{ $payout->methodLabel() }}@if ($payout->method === 'transfer' && $tenant->bankAccount()) ke {{ $tenant->bankAccount() }}@endif @if ($payout->reference)· Ref: {{ $payout->reference }}@endif</td></tr>
                @if ($payout->note)<tr><td class="text-muted ps-0">Catatan</td><td>{{ $payout->note }}</td></tr>@endif
                @if ($payout->hasProof())
                    <tr><td class="text-muted ps-0">Bukti</td><td>
                        @if ($payout->proofIsImage())
                            <a href="{{ route('payouts.proof', $payout) }}" target="_blank" rel="noopener"><img src="{{ route('payouts.proof', $payout) }}" alt="Bukti {{ $payout->number }}" class="border rounded" style="max-height: 180px; max-width: 100%"></a>
                        @else
                            <a href="{{ route('payouts.proof', $payout) }}" target="_blank" rel="noopener" class="text-decoration-none"><i class="bi bi-file-earmark-pdf me-1"></i>{{ $payout->proof_name }}</a> <span class="small text-muted">(terlampir terpisah)</span>
                        @endif
                    </td></tr>
                @endif
            </table>

            <table class="table table-sm mb-3 ms-auto" style="max-width: 380px">
                <tr><td>Total hak {{ strtolower($tenant->typeLabel()) }}</td><td class="text-end num">{{ rupiah($balance->due) }}</td></tr>
                <tr><td>Total sudah dibayar</td><td class="text-end num">{{ rupiah($balance->paid) }}</td></tr>
                <tr class="fw-bold"><td>Sisa</td><td class="text-end num">{{ rupiah($balance->remaining) }}</td></tr>
            </table>
            <p class="small text-muted">Rincian produk terjual terlampir pada rekap penjualan tenant/dosen kegiatan ini. Ringkasan di atas sesuai data per {{ now()->format('d/m/Y H:i') }}.</p>

            <div class="row text-center small mt-4 break-avoid">
                <div class="col-6">
                    Dibayar oleh,<br>Pengelola INBIS
                    <div style="height: 64px"></div>
                    ({{ $payout->payer->name }})
                </div>
                <div class="col-6">
                    Diterima oleh,<br>{{ $tenant->typeLabel() }}
                    <div style="height: 64px"></div>
                    ({{ $payout->recipient_name ?: ($tenant->contact_person ?: $tenant->name) }})
                </div>
            </div>
            <div class="small text-muted text-end mt-4">Dicetak {{ now()->format('d/m/Y H:i') }} oleh {{ auth()->user()->name }} · INBIS POS</div>
        </div>
    </div>
</div>
@endsection
