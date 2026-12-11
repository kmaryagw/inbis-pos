<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventProduct;
use App\Models\Product;
use App\Models\ProductSubmission;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantCashierTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $general;
    private User $kopiCashier;
    private Tenant $kopi;
    private Tenant $kriya;
    private Event $event;
    private EventProduct $kopiEp;
    private EventProduct $tasEp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->kopi = Tenant::create(['name' => 'Dosen Kopi', 'type' => Tenant::DOSEN, 'is_active' => true]);
        $this->kriya = Tenant::create(['name' => 'UMKM Kriya', 'type' => Tenant::TENANT, 'is_active' => true]);
        $this->general = User::factory()->create(['name' => 'Kasir Umum']);
        $this->kopiCashier = User::factory()->create(['name' => 'Kasir Kopi', 'tenant_id' => $this->kopi->id]);

        $this->event = new Event(['code' => 'UIE26', 'name' => 'Expo', 'location' => 'Unud', 'start_date' => today(), 'end_date' => today(), 'person_in_charge' => 'PJ']);
        $this->event->status = Event::ACTIVE;
        $this->event->save();
        $this->event->cashiers()->attach([$this->general->id, $this->kopiCashier->id]);

        $this->kopiEp = $this->allocate('Kopi Arabika', 25000, 10, $this->kopi);
        $this->tasEp = $this->allocate('Tas Anyaman', 100000, 5, $this->kriya);
    }

    private function allocate(string $name, int $price, int $stock, Tenant $owner): EventProduct
    {
        $product = Product::create(['name' => $name, 'unit' => 'pcs', 'is_active' => true, 'tenant_id' => $owner->id]);
        $ep = $this->event->eventProducts()->create(['product_id' => $product->id, 'selling_price' => $price, 'min_stock' => 0, 'is_active' => true]);
        $ep->setRelation('product', $product);
        app(StockService::class)->move($ep, StockMovement::OPENING, $stock, $this->admin);

        return $ep->fresh();
    }

    private function checkout(User $as, EventProduct $ep, int $qty = 1)
    {
        return $this->actingAs($as)->postJson(route('pos.checkout', $this->event), [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['id' => $ep->id, 'qty' => $qty]],
            'payment_method' => 'qris',
        ]);
    }

    public function test_tenant_cashier_sees_and_sells_only_own_products(): void
    {
        $names = fn (User $u) => collect($this->actingAs($u)->getJson(route('pos.products', $this->event))->assertOk()->json('products'))->pluck('name')->all();

        $this->assertSame(['Kopi Arabika'], $names($this->kopiCashier));
        $this->assertEqualsCanonicalizing(['Kopi Arabika', 'Tas Anyaman'], $names($this->general));
        $this->assertEqualsCanonicalizing(['Kopi Arabika', 'Tas Anyaman'], $names($this->admin));

        $this->checkout($this->kopiCashier, $this->kopiEp)->assertOk();
        $this->checkout($this->kopiCashier, $this->tasEp)->assertStatus(422)->assertJsonFragment(['message' => 'Tas Anyaman bukan produk tenant/dosen Anda.']);
        $this->assertSame(5, $this->tasEp->fresh()->current_stock);
        $this->checkout($this->general, $this->tasEp)->assertOk();
    }

    public function test_transaction_history_scope_per_cashier_type(): void
    {
        $own = Transaction::findOrFail($this->checkout($this->kopiCashier, $this->kopiEp)->json('transaction.id'));
        $other = Transaction::findOrFail($this->checkout($this->general, $this->tasEp)->json('transaction.id'));

        // Kasir tenant: hanya transaksi buatannya sendiri
        $this->actingAs($this->kopiCashier)->get(route('transactions.index'))->assertOk()->assertSee($own->number)->assertDontSee($other->number);
        $this->get(route('transactions.index', ['cashier' => $this->general->id]))->assertOk()->assertDontSee($other->number);
        $this->get(route('transactions.show', $own))->assertOk();
        $this->get(route('transactions.show', $other))->assertForbidden();
        $this->get(route('receipts.show', $other))->assertForbidden();
        $this->put(route('transactions.note', $other), ['note' => 'x'])->assertForbidden();

        // Kasir umum: semua transaksi di kegiatannya
        $this->actingAs($this->general)->get(route('transactions.index'))->assertOk()->assertSee($own->number)->assertSee($other->number);
        $this->get(route('transactions.show', $own))->assertOk();
    }

    public function test_tenant_cashier_event_report_limited_to_own_tenant(): void
    {
        $this->checkout($this->kopiCashier, $this->kopiEp, 2);
        $this->checkout($this->general, $this->tasEp);

        $this->actingAs($this->kopiCashier)->get(route('reports.events.index'))
            ->assertOk()->assertSee('Rp50.000')->assertDontSee('Rp150.000');
        $this->get(route('reports.events.show', $this->event))->assertRedirect(route('reports.events.tenant', [$this->event, $this->kopi]));
        $this->get(route('reports.events.tenant', [$this->event, $this->kopi]))->assertOk()->assertSee('Kopi Arabika')->assertDontSee('Tas Anyaman');
        $this->get(route('reports.events.tenant', [$this->event, $this->kriya]))->assertForbidden();
        $this->get(route('reports.events.export', $this->event))->assertForbidden();

        // Kasir umum tetap melihat laporan lengkap
        $this->actingAs($this->general)->get(route('reports.events.show', $this->event))->assertOk()->assertSee('UMKM Kriya')->assertSee('Dosen Kopi');
    }

    public function test_new_product_submission_appears_only_after_admin_approval(): void
    {
        $this->actingAs($this->kopiCashier)->get(route('tenant-products.index'))->assertOk()->assertSee('Kopi Arabika')->assertDontSee('Tas Anyaman');
        $this->get(route('tenant-products.create', $this->event))->assertOk();
        $this->post(route('tenant-products.store', $this->event), [
            'name' => 'Cold Brew', 'unit' => 'botol', 'selling_price' => 35000, 'quantity' => 12, 'note' => 'Dibawa besok',
        ])->assertRedirect(route('tenant-products.index', ['event' => $this->event->id]));

        $sub = ProductSubmission::firstOrFail();
        $this->assertTrue($sub->isPending());
        $this->assertDatabaseMissing('products', ['name' => 'Cold Brew']);
        $this->assertNotContains('Cold Brew', collect($this->getJson(route('pos.products', $this->event))->json('products'))->pluck('name'));

        // Admin melihat badge & daftar, koreksi harga lalu setujui
        $this->actingAs($this->admin)->get(route('admin.submissions.index'))->assertOk()->assertSee('Cold Brew');
        $this->get(route('admin.submissions.show', $sub))->assertOk()->assertSee('Dibawa besok');
        $this->post(route('admin.submissions.approve', $sub), [
            'name' => 'Kopi Cold Brew', 'unit' => 'botol', 'selling_price' => 30000, 'quantity' => 10, 'review_note' => 'Harga disesuaikan',
        ])->assertRedirect(route('admin.submissions.index'));

        $sub->refresh();
        $product = Product::where('name', 'Kopi Cold Brew')->firstOrFail();
        $this->assertSame(ProductSubmission::APPROVED, $sub->status);
        $this->assertSame($this->kopi->id, $product->tenant_id);
        $this->assertSame(Product::codeFor($product->id), $product->code);
        $ep = EventProduct::where('product_id', $product->id)->firstOrFail();
        $this->assertSame(30000, $ep->selling_price);
        $this->assertSame(10, $ep->current_stock);
        $this->assertDatabaseHas('stock_movements', ['event_product_id' => $ep->id, 'type' => 'opening', 'quantity' => 10, 'reference_type' => 'submission']);

        $this->assertContains('Kopi Cold Brew', collect($this->actingAs($this->kopiCashier)->getJson(route('pos.products', $this->event))->json('products'))->pluck('name'));
        $this->get(route('tenant-products.index'))->assertSee('Disetujui')->assertSee('Harga disesuaikan');

        // Tidak bisa disetujui dua kali
        $this->actingAs($this->admin)->post(route('admin.submissions.approve', $sub), ['name' => 'x', 'unit' => 'x', 'selling_price' => 1, 'quantity' => 1])->assertSessionHas('error');
        $this->assertSame(1, Product::where('name', 'Kopi Cold Brew')->count());
    }

    public function test_restock_reject_and_cancel_flow(): void
    {
        $this->actingAs($this->kopiCashier)->post(route('tenant-products.restock', [$this->event, $this->kopiEp]), ['quantity' => 6])->assertSessionHas('success');
        $this->assertSame(10, $this->kopiEp->fresh()->current_stock);

        // Tidak boleh mengajukan stok untuk produk tenant lain
        $this->post(route('tenant-products.restock', [$this->event, $this->tasEp]), ['quantity' => 6])->assertForbidden();

        $restock = ProductSubmission::firstOrFail();
        $this->actingAs($this->admin)->post(route('admin.submissions.approve', $restock), ['quantity' => 5])->assertRedirect();
        $this->assertSame(15, $this->kopiEp->fresh()->current_stock);
        $this->assertDatabaseHas('stock_movements', ['event_product_id' => $this->kopiEp->id, 'type' => 'in', 'quantity' => 5]);

        // Tolak
        $this->actingAs($this->kopiCashier)->post(route('tenant-products.store', $this->event), ['name' => 'Kopi Robusta', 'unit' => 'pack', 'selling_price' => 20000, 'quantity' => 5]);
        $rejected = ProductSubmission::where('name', 'Kopi Robusta')->firstOrFail();
        $this->actingAs($this->admin)->post(route('admin.submissions.reject', $rejected), ['reason' => 'Belum ada izin edar'])->assertRedirect();
        $this->assertSame(ProductSubmission::REJECTED, $rejected->fresh()->status);
        $this->assertDatabaseMissing('products', ['name' => 'Kopi Robusta']);
        $this->actingAs($this->kopiCashier)->get(route('tenant-products.index'))->assertSee('Belum ada izin edar');

        // Batalkan pengajuan sendiri yang masih menunggu
        $this->post(route('tenant-products.restock', [$this->event, $this->kopiEp]), ['quantity' => 2]);
        $pending = ProductSubmission::pending()->firstOrFail();
        $this->delete(route('tenant-products.destroy', $rejected))->assertSessionHas('error');
        $this->delete(route('tenant-products.destroy', $pending))->assertSessionHas('success');
        $this->assertModelMissing($pending);
    }

    public function test_submission_access_rules(): void
    {
        // Kasir umum, pimpinan: tidak punya menu produk saya; kasir tidak bisa memvalidasi
        $this->actingAs($this->general)->get(route('tenant-products.index'))->assertForbidden();
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $this->actingAs($manager)->get(route('tenant-products.index'))->assertForbidden();
        $this->actingAs($this->kopiCashier)->get(route('admin.submissions.index'))->assertForbidden();

        // Kegiatan yang tidak ditugaskan / sudah ditutup
        $other = new Event(['code' => 'OTH', 'name' => 'Lain', 'location' => 'x', 'start_date' => today(), 'end_date' => today(), 'person_in_charge' => 'y']);
        $other->save();
        $this->actingAs($this->kopiCashier)->get(route('tenant-products.create', $other))->assertForbidden();
        $this->get(route('tenant-products.index', ['event' => $other->id]))->assertForbidden();

        $this->post(route('tenant-products.store', $this->event), ['name' => 'Kopi Susu', 'unit' => 'cup', 'selling_price' => 15000, 'quantity' => 5]);
        $this->event->forceFill(['status' => Event::CLOSED])->save();
        $this->post(route('tenant-products.store', $this->event), ['name' => 'X', 'unit' => 'pcs', 'selling_price' => 1, 'quantity' => 1])->assertForbidden();

        // Pengajuan pada kegiatan yang sudah ditutup tidak dapat disetujui
        $sub = ProductSubmission::firstOrFail();
        $this->actingAs($this->admin)->post(route('admin.submissions.approve', $sub), ['name' => 'Kopi Susu', 'unit' => 'cup', 'selling_price' => 15000, 'quantity' => 5])
            ->assertSessionHas('error');
        $this->assertTrue($sub->fresh()->isPending());
    }

    public function test_admin_sets_cashier_type_on_user_form(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.create', ['tenant' => $this->kopi->id]))->assertOk()->assertSee('Kasir umum (super kasir)');
        $this->post(route('admin.users.store'), [
            'name' => 'Kasir Kriya', 'username' => 'kasirkriya', 'role' => 'kasir', 'tenant_id' => $this->kriya->id,
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123', 'is_active' => 1,
        ])->assertRedirect();
        $u = User::where('username', 'kasirkriya')->firstOrFail();
        $this->assertTrue($u->isTenantCashier());
        $this->assertSame('Kasir tenant', $u->roleLabel());

        // Role selain kasir tidak boleh terikat tenant
        $this->put(route('admin.users.update', $u), ['name' => 'Kasir Kriya', 'username' => 'kasirkriya', 'role' => 'pimpinan', 'tenant_id' => $this->kriya->id, 'is_active' => 1]);
        $this->assertNull($u->fresh()->tenant_id);

        $this->get(route('admin.tenants.show', $this->kopi))->assertOk()->assertSee('Kasir Kopi');
        $this->get(route('admin.events.show', $this->event))->assertOk()->assertSee('Kasir tenant: Dosen Kopi');
    }
}
