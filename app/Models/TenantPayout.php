<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pembayaran hasil penjualan (hak tenant/dosen) untuk satu kegiatan. */
class TenantPayout extends Model
{
    public const VALID = 'valid';
    public const CANCELLED = 'cancelled';

    public const METHODS = [
        'transfer' => 'Transfer bank',
        'tunai' => 'Tunai',
    ];

    protected $fillable = [
        'number', 'event_id', 'tenant_id', 'amount', 'paid_at', 'method', 'reference',
        'recipient_name', 'note', 'paid_by', 'proof_path', 'proof_name', 'proof_mime',
    ];

    /** Batas ukuran bukti pembayaran (KB). */
    public const PROOF_MAX_KB = 2048;

    /** Jenis file bukti per metode: transfer boleh gambar/PDF, tunai harus foto. */
    public const PROOF_MIMES = [
        'transfer' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        'tunai' => ['jpg', 'jpeg', 'png', 'webp'],
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_at' => 'date',
            'cancelled_at' => 'datetime',
        ];
    }

    public function scopeValid(Builder $query): Builder
    {
        return $query->where('status', self::VALID);
    }

    public function isValid(): bool
    {
        return $this->status === self::VALID;
    }

    public function hasProof(): bool
    {
        return filled($this->proof_path);
    }

    public function proofIsImage(): bool
    {
        return str_starts_with((string) $this->proof_mime, 'image/');
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
