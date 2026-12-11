<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Event;
use App\Models\EventProduct;
use App\Models\ProductSubmission;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * "Produk saya" untuk kasir tenant/dosen: melihat produk & stok miliknya di kegiatan,
 * mengajukan produk baru atau tambah stok. Semua pengajuan menunggu validasi admin.
 */
class TenantProductController extends Controller
{
    public function index(Request $request, StockService $stock)
    {
        $user = $this->tenantCashier($request);

        $events = $user->visibleEvents()->orderByRaw("FIELD(status, 'active', 'draft', 'closed')")->orderByDesc('start_date')->get();
        $event = $request->filled('event')
            ? $events->firstWhere('id', (int) $request->event)
            : $events->first();
        abort_if($request->filled('event') && ! $event, 403, 'Anda tidak ditugaskan pada kegiatan ini.');

        $products = collect();
        $submissions = collect();
        $summary = [];
        if ($event) {
            $products = EventProduct::with('product.category')
                ->where('event_id', $event->id)
                ->whereHas('product', fn ($q) => $q->where('tenant_id', $user->tenant_id))
                ->get()
                ->sortBy('product.name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
            $summary = $stock->summaryForEvent($event->id);
            $submissions = ProductSubmission::with(['eventProduct.product', 'submitter:id,name', 'reviewer:id,name'])
                ->where('event_id', $event->id)
                ->where('tenant_id', $user->tenant_id)
                ->latest()
                ->get();
        }

        return view('tenant-products.index', [
            'user' => $user,
            'events' => $events,
            'event' => $event,
            'products' => $products,
            'summary' => $summary,
            'submissions' => $submissions,
        ]);
    }

    public function create(Request $request, Event $event)
    {
        $user = $this->tenantCashier($request);
        $this->ensureOpen($user, $event);

        return view('tenant-products.create', [
            'event' => $event,
            'tenant' => $user->tenant,
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, Event $event)
    {
        $user = $this->tenantCashier($request);
        $this->ensureOpen($user, $event);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'unit' => ['required', 'string', 'max:30'],
            'selling_price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'image', 'max:2048'],
        ], [], ['name' => 'nama produk', 'selling_price' => 'harga jual', 'quantity' => 'jumlah stok', 'unit' => 'satuan']);

        $data['photo'] = $request->file('photo')?->store('products', 'public');

        ProductSubmission::create($data + [
            'event_id' => $event->id,
            'tenant_id' => $user->tenant_id,
            'submitted_by' => $user->id,
            'type' => ProductSubmission::NEW,
        ]);

        return redirect()->route('tenant-products.index', ['event' => $event->id])
            ->with('success', 'Pengajuan produk terkirim. Produk akan tampil di kasir setelah divalidasi admin.');
    }

    public function restock(Request $request, Event $event, EventProduct $eventProduct)
    {
        $user = $this->tenantCashier($request);
        $this->ensureOpen($user, $event);
        abort_unless($eventProduct->event_id === $event->id && $eventProduct->product->tenant_id === $user->tenant_id, 403);

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['quantity' => 'jumlah stok']);

        ProductSubmission::create($data + [
            'event_id' => $event->id,
            'tenant_id' => $user->tenant_id,
            'submitted_by' => $user->id,
            'type' => ProductSubmission::RESTOCK,
            'event_product_id' => $eventProduct->id,
        ]);

        return back()->with('success', "Pengajuan tambah stok {$eventProduct->product->name} sebanyak {$data['quantity']} terkirim. Menunggu validasi admin.");
    }

    /** Batalkan pengajuan sendiri yang belum divalidasi. */
    public function destroy(Request $request, ProductSubmission $submission)
    {
        $user = $this->tenantCashier($request);
        abort_unless($submission->submitted_by === $user->id, 403);

        if (! $submission->isPending()) {
            return back()->with('error', 'Pengajuan yang sudah divalidasi tidak dapat dibatalkan.');
        }

        if ($submission->photo) {
            Storage::disk('public')->delete($submission->photo);
        }
        $submission->delete();

        return back()->with('success', 'Pengajuan dibatalkan.');
    }

    private function tenantCashier(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isTenantCashier(), 403, 'Menu ini khusus kasir tenant/dosen.');

        return $user;
    }

    private function ensureOpen($user, Event $event): void
    {
        abort_unless($user->canViewEvent($event), 403, 'Anda tidak ditugaskan pada kegiatan ini.');
        abort_if($event->isClosed(), 403, 'Kegiatan sudah ditutup.');
    }
}
