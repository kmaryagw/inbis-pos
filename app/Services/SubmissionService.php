<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Event;
use App\Models\EventProduct;
use App\Models\Product;
use App\Models\ProductSubmission;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Validasi pengajuan kasir tenant. Produk & stok baru dibuat/ditambahkan hanya saat disetujui,
 * sehingga pengajuan yang menunggu atau ditolak tidak pernah muncul di kasir maupun laporan.
 */
class SubmissionService
{
    public function __construct(private StockService $stock)
    {
    }

    /**
     * @param  array{name?: string, category_id?: ?int, unit?: string, selling_price?: int, quantity?: int, review_note?: ?string}  $changes
     *         Nilai yang dikoreksi admin sebelum menyetujui.
     */
    public function approve(ProductSubmission $submission, User $admin, array $changes = []): ProductSubmission
    {
        return DB::transaction(function () use ($submission, $admin, $changes) {
            $sub = ProductSubmission::lockForUpdate()->findOrFail($submission->id);
            $this->ensureReviewable($sub);

            $sub->fill(array_intersect_key($changes, array_flip(['name', 'category_id', 'unit', 'selling_price', 'quantity'])));
            $note = "Pengajuan #{$sub->id} oleh ".$sub->submitter()->value('name');

            if ($sub->isNew()) {
                $product = Product::create([
                    'name' => $sub->name,
                    'category_id' => $sub->category_id,
                    'tenant_id' => $sub->tenant_id,
                    'unit' => $sub->unit,
                    'description' => $sub->description,
                    'photo' => $sub->photo,
                    'is_active' => true,
                ]);
                $ep = EventProduct::create([
                    'event_id' => $sub->event_id,
                    'product_id' => $product->id,
                    // Harga yang diajukan tenant = harga dasar; harga jual mengikuti up harga kegiatan
                    'base_price' => $sub->selling_price,
                    'min_stock' => 0,
                    'is_active' => true,
                ]);
                $ep->setRelation('product', $product);

                if ($sub->quantity > 0) {
                    $this->stock->move($ep, StockMovement::OPENING, $sub->quantity, $admin, $note, 'submission', $sub->id);
                }
                $sub->product_id = $product->id;
                $sub->event_product_id = $ep->id;
            } else {
                $ep = EventProduct::with('product')->lockForUpdate()->findOrFail($sub->event_product_id);
                if ($ep->event_id !== $sub->event_id || $ep->product->tenant_id !== $sub->tenant_id) {
                    throw new BusinessRuleException('Produk pada pengajuan ini tidak lagi dimiliki tenant/dosen tersebut.');
                }
                $this->stock->move($ep, StockMovement::IN, $sub->quantity, $admin, $note, 'submission', $sub->id);
                $sub->product_id = $ep->product_id;
            }

            $sub->forceFill([
                'status' => ProductSubmission::APPROVED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $changes['review_note'] ?? null,
            ])->save();

            return $sub;
        });
    }

    public function reject(ProductSubmission $submission, User $admin, string $reason): ProductSubmission
    {
        $sub = DB::transaction(function () use ($submission, $admin, $reason) {
            $sub = ProductSubmission::lockForUpdate()->findOrFail($submission->id);
            if (! $sub->isPending()) {
                throw new BusinessRuleException('Pengajuan ini sudah divalidasi.');
            }

            $sub->forceFill([
                'status' => ProductSubmission::REJECTED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $reason,
            ])->save();

            return $sub;
        });

        // Foto pengajuan yang ditolak tidak dipakai produk mana pun
        if ($sub->photo) {
            Storage::disk('public')->delete($sub->photo);
        }

        return $sub;
    }

    private function ensureReviewable(ProductSubmission $sub): void
    {
        if (! $sub->isPending()) {
            throw new BusinessRuleException('Pengajuan ini sudah divalidasi.');
        }
        if (Event::whereKey($sub->event_id)->value('status') === Event::CLOSED) {
            throw new BusinessRuleException('Kegiatan sudah ditutup; pengajuan tidak dapat disetujui. Tolak pengajuan ini.');
        }
    }
}
