<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Pengajuan produk baru atau tambah stok dari kasir tenant/dosen, menunggu validasi admin. */
class ProductSubmission extends Model
{
    public const NEW = 'new';
    public const RESTOCK = 'restock';

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    public const TYPES = [self::NEW => 'Produk baru', self::RESTOCK => 'Tambah stok'];
    public const STATUSES = [self::PENDING => 'Menunggu validasi', self::APPROVED => 'Disetujui', self::REJECTED => 'Ditolak'];

    protected $fillable = [
        'event_id', 'tenant_id', 'submitted_by', 'type', 'event_product_id', 'product_id',
        'name', 'category_id', 'unit', 'description', 'photo', 'selling_price', 'quantity', 'note',
    ];

    protected function casts(): array
    {
        return ['selling_price' => 'integer', 'quantity' => 'integer', 'reviewed_at' => 'datetime'];
    }

    public function scopePending(Builder $q): Builder
    {
        return $q->where('status', self::PENDING);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function eventProduct(): BelongsTo
    {
        return $this->belongsTo(EventProduct::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function isNew(): bool
    {
        return $this->type === self::NEW;
    }

    /** Nama produk untuk tampilan: produk baru memakai nama yang diajukan, tambah stok memakai nama produk. */
    public function productName(): string
    {
        return $this->isNew() ? (string) $this->name : (string) $this->eventProduct?->product?->name;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::APPROVED => 'text-bg-success',
            self::REJECTED => 'text-bg-danger',
            default => 'text-bg-warning',
        };
    }

    public function photoUrl(): ?string
    {
        return $this->photo ? Storage::disk('public')->url($this->photo) : null;
    }
}
