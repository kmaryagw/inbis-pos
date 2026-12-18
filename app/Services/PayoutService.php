<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Tenant;
use App\Models\TenantPayout;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hak tenant/dosen per kegiatan dan status pembayarannya.
 * Hak = SUM(base_subtotal) transaksi berhasil (snapshot saat terjual; transaksi batal tidak dihitung).
 * Dibayar = SUM(amount) pembayaran yang tidak dibatalkan.
 */
class PayoutService
{
    public const UNPAID = 'belum';
    public const PARTIAL = 'sebagian';
    public const PAID = 'lunas';
    public const OVERPAID = 'lebih';

    public const STATUSES = [
        self::UNPAID => 'Belum dibayar',
        self::PARTIAL => 'Dibayar sebagian',
        self::PAID => 'Lunas',
        self::OVERPAID => 'Lebih bayar',
    ];

    public const BADGES = [
        self::UNPAID => 'text-bg-danger',
        self::PARTIAL => 'text-bg-warning',
        self::PAID => 'text-bg-success',
        self::OVERPAID => 'text-bg-dark',
    ];

    /**
     * Satu baris per (kegiatan, tenant) yang punya penjualan atau pembayaran.
     *
     * @return Collection<int, object{event: Event, tenant: Tenant, quantity: int, total: int, due: int, paid: int, remaining: int, payments: int, last_paid_at: ?string, status: string}>
     */
    public function balances(?int $eventId = null, ?int $tenantId = null): Collection
    {
        $sales = DB::table('transaction_details as td')
            ->join('transactions as t', 't.id', '=', 'td.transaction_id')
            ->where('t.status', Transaction::PAID)
            ->whereNotNull('td.tenant_id')
            ->when($eventId, fn ($q, $id) => $q->where('t.event_id', $id))
            ->when($tenantId, fn ($q, $id) => $q->where('td.tenant_id', $id))
            ->groupBy('t.event_id', 'td.tenant_id')
            ->selectRaw('t.event_id, td.tenant_id, SUM(td.quantity) as quantity, SUM(td.subtotal) as total, SUM(td.base_subtotal) as due')
            ->get()
            ->keyBy(fn ($r) => $r->event_id.'-'.$r->tenant_id);

        $paid = TenantPayout::valid()
            ->when($eventId, fn ($q, $id) => $q->where('event_id', $id))
            ->when($tenantId, fn ($q, $id) => $q->where('tenant_id', $id))
            ->groupBy('event_id', 'tenant_id')
            ->selectRaw('event_id, tenant_id, SUM(amount) as paid, COUNT(*) as payments, MAX(paid_at) as last_paid_at')
            ->toBase()
            ->get()
            ->keyBy(fn ($r) => $r->event_id.'-'.$r->tenant_id);

        $keys = $sales->keys()->merge($paid->keys())->unique();
        $events = Event::whereIn('id', $keys->map(fn ($k) => (int) explode('-', $k)[0])->unique())->get()->keyBy('id');
        $tenants = Tenant::whereIn('id', $keys->map(fn ($k) => (int) explode('-', $k)[1])->unique())->get()->keyBy('id');

        return $keys->map(function (string $key) use ($sales, $paid, $events, $tenants) {
            [$e, $t] = array_map('intval', explode('-', $key));
            $s = $sales->get($key);
            $p = $paid->get($key);

            return $this->row($events[$e], $tenants[$t], (int) ($s->due ?? 0), (int) ($p->paid ?? 0), [
                'quantity' => (int) ($s->quantity ?? 0),
                'total' => (int) ($s->total ?? 0),
                'payments' => (int) ($p->payments ?? 0),
                'last_paid_at' => $p->last_paid_at ?? null,
            ]);
        })
            ->sortBy([
                fn ($a, $b) => ($b->event->start_date <=> $a->event->start_date) ?: ($b->event->id <=> $a->event->id),
                fn ($a, $b) => strcasecmp($a->tenant->name, $b->tenant->name),
            ])
            ->values();
    }

    public function balance(Event $event, Tenant $tenant): object
    {
        return $this->balances($event->id, $tenant->id)->first()
            ?? $this->row($event, $tenant, 0, 0, ['quantity' => 0, 'total' => 0, 'payments' => 0, 'last_paid_at' => null]);
    }

    public static function statusFor(int $due, int $paid): string
    {
        return match (true) {
            $paid > $due => self::OVERPAID,
            $paid === 0 => self::UNPAID,
            $paid < $due => self::PARTIAL,
            default => self::PAID,
        };
    }

    /** Catat pembayaran; tidak boleh melebihi sisa hak. Dikunci per kegiatan agar dua admin tidak membayar ganda. */
    public function record(Event $event, Tenant $tenant, array $data, User $user): TenantPayout
    {
        return DB::transaction(function () use ($event, $tenant, $data, $user) {
            Event::whereKey($event->id)->lockForUpdate()->first();

            $balance = $this->balance($event, $tenant);
            if ($balance->remaining <= 0) {
                throw ValidationException::withMessages(['amount' => 'Hak '.$tenant->name.' pada kegiatan ini sudah lunas.']);
            }
            if ($data['amount'] > $balance->remaining) {
                throw ValidationException::withMessages(['amount' => 'Jumlah melebihi sisa yang belum dibayar ('.rupiah($balance->remaining).').']);
            }

            $sequence = TenantPayout::where('event_id', $event->id)->count() + 1;

            return TenantPayout::create([
                'number' => sprintf('BYR-%s-%04d', $event->code, $sequence),
                'event_id' => $event->id,
                'tenant_id' => $tenant->id,
                'amount' => $data['amount'],
                'paid_at' => $data['paid_at'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'recipient_name' => $data['recipient_name'] ?? null,
                'note' => $data['note'] ?? null,
                'proof_path' => $data['proof_path'] ?? null,
                'proof_name' => $data['proof_name'] ?? null,
                'proof_mime' => $data['proof_mime'] ?? null,
                'paid_by' => $user->id,
            ]);
        });
    }

    public function cancel(TenantPayout $payout, User $user, string $reason): void
    {
        DB::transaction(function () use ($payout, $user, $reason) {
            $locked = TenantPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isValid()) {
                throw ValidationException::withMessages(['reason' => 'Pembayaran ini sudah dibatalkan.']);
            }
            $locked->forceFill([
                'status' => TenantPayout::CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => $reason,
            ])->save();
        });
    }

    /**
     * Tenant yang menjadi "lebih bayar" pada kegiatan ini (mis. setelah transaksi dibatalkan).
     *
     * @return Collection<int, object>
     */
    public function overpaid(Event $event, array $tenantIds): Collection
    {
        if ($tenantIds === []) {
            return collect();
        }

        return $this->balances($event->id)
            ->filter(fn ($b) => in_array($b->tenant->id, $tenantIds, true) && $b->status === self::OVERPAID)
            ->values();
    }

    private function row(Event $event, Tenant $tenant, int $due, int $paid, array $extra): object
    {
        $status = self::statusFor($due, $paid);

        return (object) ([
            'event' => $event,
            'tenant' => $tenant,
            'due' => $due,
            'paid' => $paid,
            'remaining' => $due - $paid,
            'status' => $status,
            'status_label' => self::STATUSES[$status],
            'badge' => self::BADGES[$status],
        ] + $extra);
    }
}
