<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventProduct extends Model
{
    protected $fillable = ['event_id', 'product_id', 'base_price', 'selling_price', 'min_stock', 'is_active'];

    protected function casts(): array
    {
        return [
            'base_price' => 'integer',
            'selling_price' => 'integer',
            'opening_stock' => 'integer',
            'current_stock' => 'integer',
            'min_stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * base_price = harga yang diinput (hak tenant/pemilik), selling_price = harga jual di kasir
     * = base_price + up harga kegiatan. Mengisi base_price selalu menghitung ulang selling_price.
     * Kode lama yang hanya mengisi selling_price tetap jalan: base_price disamakan.
     */
    protected static function booted(): void
    {
        static::saving(function (EventProduct $ep) {
            if ($ep->isDirty('base_price') && $ep->base_price !== null) {
                $event = Event::whereKey($ep->event_id)->first(['id', 'price_markup', 'price_rounding']);
                $ep->selling_price = $event ? $event->priceFor((int) $ep->base_price) : (int) $ep->base_price;
            } elseif (! $ep->exists && $ep->base_price === null) {
                $ep->base_price = $ep->selling_price;
            }
        });
    }

    /** Selisih up harga per unit (pendapatan pengelola). */
    public function markupAmount(): int
    {
        return $this->selling_price - $this->base_price;
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function transactionDetails(): HasMany
    {
        return $this->hasMany(TransactionDetail::class);
    }

    public function isLowStock(): bool
    {
        return $this->current_stock <= $this->min_stock;
    }
}
