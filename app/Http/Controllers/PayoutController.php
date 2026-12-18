<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Tenant;
use App\Models\TenantPayout;
use App\Services\PayoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Pembayaran hasil penjualan ke tenant/dosen. Admin mencatat; pimpinan hanya melihat. */
class PayoutController extends Controller
{
    public function __construct(private PayoutService $payouts)
    {
    }

    public function index(Request $request)
    {
        $filter = $request->validate([
            'event' => ['nullable', 'integer'],
            'tenant' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['open', 'all', ...array_keys(PayoutService::STATUSES)])],
        ]);
        $status = $filter['status'] ?? 'open';

        $all = $this->payouts->balances($filter['event'] ?? null, $filter['tenant'] ?? null);
        $open = fn ($b) => $b->status !== PayoutService::PAID;

        $rows = match ($status) {
            'all' => $all,
            'open' => $all->filter($open)->values(),
            default => $all->where('status', $status)->values(),
        };

        return view('payouts.index', [
            'rows' => $rows,
            'status' => $status,
            'counts' => [
                'open' => $all->filter($open)->count(),
                PayoutService::PAID => $all->where('status', PayoutService::PAID)->count(),
                'all' => $all->count(),
            ],
            'totals' => (object) [
                'due' => $all->sum('due'),
                'paid' => $all->sum('paid'),
                'remaining' => $all->sum(fn ($b) => max(0, $b->remaining)),
                'unpaid_tenants' => $all->filter(fn ($b) => $b->remaining > 0)->pluck('tenant.id')->unique()->count(),
            ],
            'events' => Event::whereIn('status', [Event::ACTIVE, Event::CLOSED])->orderByDesc('start_date')->get(['id', 'name', 'code']),
            'tenants' => Tenant::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Event $event, Tenant $tenant)
    {
        return view('payouts.show', [
            'event' => $event,
            'tenant' => $tenant,
            'balance' => $this->payouts->balance($event, $tenant),
            'payments' => TenantPayout::with(['payer:id,name', 'canceller:id,name'])
                ->where('event_id', $event->id)->where('tenant_id', $tenant->id)
                ->orderByDesc('paid_at')->orderByDesc('id')->get(),
        ]);
    }

    public function store(Request $request, Event $event, Tenant $tenant)
    {
        $method = (string) $request->input('method');
        $isCash = $method === 'tunai';

        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(array_keys(TenantPayout::METHODS))],
            // Transfer: bukti transfer (gambar/PDF). Tunai: foto serah terima. Maks 2 MB.
            'proof' => ['required', 'file', $isCash ? 'image' : 'file',
                'mimes:'.implode(',', TenantPayout::PROOF_MIMES[$method] ?? TenantPayout::PROOF_MIMES['transfer']),
                'max:'.TenantPayout::PROOF_MAX_KB],
            'reference' => ['nullable', 'string', 'max:100'],
            'recipient_name' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], [
            'amount' => 'jumlah dibayar',
            'paid_at' => 'tanggal bayar',
            'method' => 'metode',
            'reference' => 'no. referensi',
            'recipient_name' => 'nama penerima',
            'proof' => $isCash ? 'foto bukti pembayaran tunai' : 'bukti transfer',
        ], [
            'proof.max' => 'Ukuran :attribute maksimal 2 MB.',
            'proof.uploaded' => 'Gagal mengunggah :attribute (maksimal 2 MB).',
        ]);

        $file = $request->file('proof');
        $data['proof_path'] = $file->store('payout-proofs/'.now()->format('Y/m'), 'local');
        $data['proof_name'] = mb_substr($file->getClientOriginalName(), 0, 150);
        $data['proof_mime'] = $file->getMimeType();

        try {
            $payout = $this->payouts->record($event, $tenant, $data, $request->user());
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($data['proof_path']);
            throw $e;
        }

        return redirect()->route('payouts.show', [$event, $tenant])
            ->with('success', "Pembayaran {$payout->number} sebesar ".rupiah($payout->amount).' tercatat.');
    }

    public function cancel(Request $request, TenantPayout $payout)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:200']], [], ['reason' => 'alasan pembatalan']);

        $this->payouts->cancel($payout, $request->user(), $data['reason']);

        return redirect()->route('payouts.show', [$payout->event_id, $payout->tenant_id])
            ->with('success', "Pembayaran {$payout->number} dibatalkan. Sisa hak dihitung ulang.");
    }

    /** File bukti (foto/PDF) — hanya untuk pengguna yang login dengan akses menu ini. */
    public function proof(TenantPayout $payout)
    {
        abort_unless($payout->hasProof() && Storage::disk('local')->exists($payout->proof_path), 404);

        return Storage::disk('local')->response($payout->proof_path, $payout->proof_name, [
            'Content-Type' => $payout->proof_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    /** Bukti pembayaran siap cetak (A4/A5). */
    public function receipt(TenantPayout $payout)
    {
        $payout->load(['event', 'tenant', 'payer:id,name', 'canceller:id,name']);

        return view('payouts.receipt', [
            'payout' => $payout,
            'balance' => $this->payouts->balance($payout->event, $payout->tenant),
        ]);
    }
}
