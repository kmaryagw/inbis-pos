<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventProduct;
use App\Models\Product;
use App\Models\ProductSubmission;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ReportService;
use App\Support\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class PriceMarkupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cashier;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->cashier = User::factory()->create();
        $this->tenant = Tenant::create(['name' => 'Dosen Kopi', 'type' => Tenant::DOSEN, 'is_active' => true]);
    }

    private function createEvent(?string $markup): Event
    {
        $this->actingAs($this->admin)->post(route('admin.events.store'), array_filter([
            'code' => 'EXPO', 'name' => 'Expo', 'location' => 'Unud', 'person_in_charge' => 'PJ',
            'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(), 'price_markup' => $markup,
        ], fn ($v) => $v !== null))->assertRedirect();

        return Event::firstOrFail();
    }

    private function allocate(Event $event, int $basePrice, int $stock = 20): EventProduct
    {
        $product = Product::create(['name' => 'Kopi', 'unit' => 'pcs', 'is_active' => true, 'tenant_id' => $this->tenant->id]);
        $this->actingAs($this->admin)->post(route('admin.event-products.store', $event), [
            'product_id' => $product->id, 'base_price' => $basePrice, 'opening_stock' => $stock,
        ])->assertSessionHas('success');

        return EventProduct::where('product_id', $product->id)->firstOrFail();
    }

    private function activate(Event $event): void
    {
        $event->cashiers()->attach($this->cashier);
        $this->actingAs($this->admin)->post(route('admin.events.activate', $event))->assertSessionHas('success');
    }

    private function sell(Event $event, EventProduct $ep, int $qty): Transaction
    {
        $id = $this->actingAs($this->cashier)->postJson(route('pos.checkout', $event), [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['id' => $ep->id, 'qty' => $qty]],
            'payment_method' => 'qris',
        ])->assertOk()->json('transaction.id');

        return Transaction::with('details')->findOrFail($id);
    }

    public function test_markup_calculation_rounds_to_rupiah(): void
    {
        $this->assertSame(19800, Event::applyMarkup(18000, 10));
        $this->assertSame(18000, Event::applyMarkup(18000, 0));
        $this->assertSame(18000, Event::applyMarkup(18000, null));
        $this->assertSame(16125, Event::applyMarkup(15000, '7.50'));
        $this->assertSame(10999, Event::applyMarkup(9999, 10));   // 10.998,9 → 10.999
        $this->assertSame(36000, Event::applyMarkup(18000, 100));
    }

    public function test_event_without_markup_defaults_to_zero_and_keeps_price(): void
    {
        $event = $this->createEvent(null);
        $this->assertSame('0.00', (string) $event->price_markup);
        $this->assertFalse($event->hasMarkup());

        $ep = $this->allocate($event, 18000);
        $this->assertSame(18000, $ep->selling_price);
        $this->assertSame(18000, $ep->base_price);
    }

    public function test_markup_applies_to_cashier_price_and_reports_split_owner_share(): void
    {
        $event = $this->createEvent('10');
        $this->assertSame('10%', $event->markupLabel());
        $ep = $this->allocate($event, 18000);
        $this->assertSame(19800, $ep->selling_price);
        $this->assertSame(18000, $ep->base_price);
        $this->activate($event);

        $prices = collect($this->actingAs($this->cashier)->getJson(route('pos.products', $event))->json('products'))->pluck('price');
        $this->assertSame([19800], $prices->all());

        $trx = $this->sell($event, $ep, 2);
        $this->assertSame(39600, $trx->total);
        $d = $trx->details->first();
        $this->assertSame([19800, 18000, 39600, 36000], [$d->unit_price, $d->base_unit_price, $d->subtotal, $d->base_subtotal]);

        // Struk menampilkan harga jual
        $this->get(route('receipts.show', $trx))->assertSee('19.800')->assertDontSee('18.000');

        $summary = app(ReportService::class)->summary(new ReportFilters(eventId: $event->id));
        $this->assertSame([39600, 3600, 36000], [$summary['revenue'], $summary['markup'], $summary['owner_share']]);

        $this->actingAs($this->admin)->get(route('reports.events.show', $event))
            ->assertOk()->assertSee('Pendapatan up harga (10%)')->assertSee('Rp3.600')->assertSee('Rp36.000');
        $this->get(route('reports.events.tenant', [$event, $this->tenant]))
            ->assertOk()->assertSee('Hak dosen yang diterima')->assertSee('Rp36.000')->assertSee('− Rp3.600');
        $this->get(route('reports.events.tenant', [$event, $this->tenant, 'jenis' => 'terjual']))->assertOk()->assertSee('Rp36.000');
        $this->get(route('reports.index', ['tab' => 'tenants', 'event' => $event->id]))->assertOk()->assertSee('Up harga')->assertSee('Rp3.600');
        $this->get(route('admin.tenants.show', $this->tenant))->assertOk()->assertSee('Rp36.000');

        // Excel per kegiatan: kolom hak tenant & up harga
        $response = $this->get(route('reports.events.export', $event))->assertOk();
        $reader = new Reader();
        $reader->open($response->baseResponse->getFile()->getPathname());
        foreach ($reader->getSheetIterator() as $sheet) {
            if ($sheet->getName() === 'Per Tenant') {
                $rows = collect(iterator_to_array($sheet->getRowIterator(), false))->map(fn ($r) => $r->toArray());
                $row = $rows->firstWhere(1, 'Dosen Kopi');
                $this->assertEquals([39600, 36000, 3600], [$row[8], $row[9], $row[10]]);
            }
        }
        $reader->close();
    }

    public function test_changing_markup_recalculates_prices_but_not_past_transactions(): void
    {
        $event = $this->createEvent('10');
        $ep = $this->allocate($event, 18000);
        $this->activate($event);
        $old = $this->sell($event, $ep, 1);

        $this->actingAs($this->admin)->put(route('admin.events.update', $event), [
            'code' => 'EXPO', 'name' => 'Expo', 'location' => 'Unud', 'person_in_charge' => 'PJ',
            'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(), 'price_markup' => '20',
        ])->assertSessionHas('success');

        $this->assertSame(21600, $ep->fresh()->selling_price);
        $this->assertSame(18000, $ep->fresh()->base_price);
        $this->assertSame(19800, $old->fresh()->total);

        // Kasir dengan harga lama di layar ditolak (expected_total), lalu transaksi baru memakai harga baru
        $this->actingAs($this->cashier)->postJson(route('pos.checkout', $event), [
            'idempotency_key' => (string) Str::uuid(), 'items' => [['id' => $ep->id, 'qty' => 1]],
            'payment_method' => 'qris', 'expected_total' => 19800,
        ])->assertStatus(422);
        $this->assertSame(21600, $this->sell($event, $ep, 1)->total);

        $summary = app(ReportService::class)->summary(new ReportFilters(eventId: $event->id));
        $this->assertSame(1800 + 3600, $summary['markup']);
        $this->assertSame(36000, $summary['owner_share']);

        // Ubah harga dasar: harga jual ikut + up harga
        $this->actingAs($this->admin)->put(route('admin.event-products.update', [$event, $ep]), ['base_price' => 20000, 'is_active' => 1])->assertSessionHas('success');
        $this->assertSame(24000, $ep->fresh()->selling_price);

        // Kembali ke 0: harga jual = harga dasar
        $this->put(route('admin.events.update', $event), [
            'code' => 'EXPO', 'name' => 'Expo', 'location' => 'Unud', 'person_in_charge' => 'PJ',
            'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(), 'price_markup' => '',
        ])->assertSessionHas('success');
        $this->assertSame(20000, $ep->fresh()->selling_price);

        $this->put(route('admin.events.update', $event), [
            'code' => 'EXPO', 'name' => 'Expo', 'location' => 'Unud', 'person_in_charge' => 'PJ',
            'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(), 'price_markup' => '-5',
        ])->assertSessionHasErrors('price_markup');
    }

    public function test_tenant_submission_price_is_base_price(): void
    {
        $event = $this->createEvent('10');
        $this->allocate($event, 18000);
        $tenantCashier = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $event->cashiers()->attach($tenantCashier);

        $this->actingAs($tenantCashier)->get(route('tenant-products.create', $event))->assertOk()->assertSee('Harga dasar / hak Anda');
        $this->post(route('tenant-products.store', $event), ['name' => 'Cold Brew', 'unit' => 'botol', 'selling_price' => 30000, 'quantity' => 5])->assertRedirect();

        $sub = ProductSubmission::firstOrFail();
        $this->actingAs($this->admin)->get(route('admin.submissions.show', $sub))->assertOk()->assertSee('Rp33.000');
        $this->post(route('admin.submissions.approve', $sub), ['name' => 'Cold Brew', 'unit' => 'botol', 'selling_price' => 30000, 'quantity' => 5])->assertRedirect();

        $ep = EventProduct::where('product_id', $sub->fresh()->product_id)->firstOrFail();
        $this->assertSame([30000, 33000], [$ep->base_price, $ep->selling_price]);
    }

    public function test_rounding_up_to_thousands(): void
    {
        $this->assertSame(20000, Event::applyMarkup(18000, 10, 1000));   // 19.800 → 20.000
        $this->assertSame(19800, Event::applyMarkup(18000, 10, 100));
        $this->assertSame(20000, Event::applyMarkup(18000, 10, 500));
        $this->assertSame(16500, Event::applyMarkup(15000, '7.50', 500)); // 16.125 → 16.500
        $this->assertSame(20000, Event::applyMarkup(20000, 0, 1000));     // sudah kelipatan: tetap
        $this->assertSame(13000, Event::applyMarkup(12500, 0, 1000));     // tanpa up harga tetap dibulatkan

        $event = $this->createEvent('10');
        $this->assertSame(0, $event->price_rounding);
        $ep = $this->allocate($event, 18000);
        $this->assertSame(19800, $ep->selling_price);

        $this->actingAs($this->admin)->put(route('admin.events.update', $event), [
            'code' => 'EXPO', 'name' => 'Expo', 'location' => 'Unud', 'person_in_charge' => 'PJ',
            'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(),
            'price_markup' => '10', 'price_rounding' => '1000',
        ])->assertSessionHas('success');
        $this->assertSame(20000, $ep->fresh()->selling_price);
        $this->assertSame('10% (bulat ke atas Rp1.000)', $event->fresh()->markupLabel());

        $this->activate($event);
        $trx = $this->sell($event, $ep, 2);
        $this->assertSame(40000, $trx->total);
        $summary = app(ReportService::class)->summary(new ReportFilters(eventId: $event->id));
        $this->assertSame(4000, $summary['markup']);       // 2 × (20.000 − 18.000)
        $this->assertSame(36000, $summary['owner_share']);

        $this->actingAs($this->admin)->put(route('admin.events.update', $event), [
            'code' => 'EXPO', 'name' => 'Expo', 'location' => 'Unud', 'person_in_charge' => 'PJ',
            'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(),
            'price_markup' => '10', 'price_rounding' => '250',
        ])->assertSessionHasErrors('price_rounding');
    }
}
