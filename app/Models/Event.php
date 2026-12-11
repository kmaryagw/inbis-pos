<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    public const DRAFT = 'draft';
    public const ACTIVE = 'active';
    public const CLOSED = 'closed';

    public const STATUSES = [
        self::DRAFT => 'Draft',
        self::ACTIVE => 'Aktif',
        self::CLOSED => 'Selesai',
    ];

    protected $fillable = [
        'code', 'name', 'location', 'start_date', 'end_date', 'description',
        'person_in_charge', 'price_markup', 'price_rounding', 'receipt_header', 'receipt_footer',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'activated_at' => 'datetime',
            'closed_at' => 'datetime',
            'price_markup' => 'decimal:2',
            'price_rounding' => 'integer',
        ];
    }

    /** Pilihan pembulatan harga jual (selalu ke atas agar hak tenant dan up harga tidak berkurang). */
    public const ROUNDINGS = [
        0 => 'Tanpa pembulatan',
        100 => 'Ke atas per Rp100',
        500 => 'Ke atas per Rp500',
        1000 => 'Ke atas per Rp1.000',
    ];

    /**
     * Harga jual = harga dasar + up harga (dibulatkan ke rupiah terdekat), lalu dibulatkan ke atas
     * ke kelipatan $rounding bila diatur. Hitungan bilangan bulat (basis poin) agar bebas galat pecahan:
     * 18.000 + 10% = 19.800; dengan pembulatan Rp1.000 → 20.000.
     */
    public static function applyMarkup(int $basePrice, float|string|null $markup, int|string|null $rounding = 0): int
    {
        $bp = (int) round(((float) $markup) * 100);   // 10% → 1000 basis poin
        $price = intdiv($basePrice * (10000 + $bp) + 5000, 10000);

        $unit = (int) $rounding;
        if ($unit > 0) {
            $price = intdiv($price + $unit - 1, $unit) * $unit;
        }

        return $price;
    }

    public function priceFor(int $basePrice): int
    {
        return self::applyMarkup($basePrice, $this->price_markup, $this->price_rounding);
    }

    /** Harga jual bisa berbeda dari harga dasar (ada up harga atau pembulatan). */
    public function hasMarkup(): bool
    {
        return (float) $this->price_markup > 0 || (int) $this->price_rounding > 0;
    }

    /** "10%" / "7,5%" / "10% (bulat ke atas Rp1.000)" */
    public function markupLabel(): string
    {
        $label = rtrim(rtrim(number_format((float) $this->price_markup, 2, ',', '.'), '0'), ',').'%';

        return $label.($this->price_rounding ? ' (bulat ke atas '.rupiah((int) $this->price_rounding).')' : '');
    }

    /** Hitung ulang harga jual semua produk kegiatan setelah up harga diubah. */
    public function recalculatePrices(): int
    {
        $count = 0;
        foreach ($this->eventProducts()->get() as $ep) {
            $price = $this->priceFor($ep->base_price);
            if ($price !== $ep->selling_price) {
                $ep->forceFill(['selling_price' => $price])->save();
                $count++;
            }
        }

        return $count;
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ProductSubmission::class);
    }

    public function eventProducts(): HasMany
    {
        return $this->hasMany(EventProduct::class);
    }

    public function cashiers(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function isClosed(): bool
    {
        return $this->status === self::CLOSED;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::ACTIVE => 'text-bg-success',
            self::CLOSED => 'text-bg-secondary',
            default => 'text-bg-warning',
        };
    }

    /** Alasan kegiatan belum bisa diaktifkan (EV-06); kosong berarti siap. */
    public function activationBlockers(): array
    {
        $blockers = [];

        if (! $this->eventProducts()->where('is_active', true)->exists()) {
            $blockers[] = 'Belum ada produk aktif yang dialokasikan.';
        }

        if (! $this->cashiers()->exists()) {
            $blockers[] = 'Belum ada kasir yang ditugaskan.';
        }

        return $blockers;
    }
}
