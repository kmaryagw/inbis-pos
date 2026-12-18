<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventProduct;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\TenantPayout;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cashier;
    private Tenant $kopi;
    private Tenant $batik;
    private Event $event;
    private EventProduct $epKopi;
    private EventProduct $epBatik;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->cashier = User::factory()->create();
        $this->kopi = Tenant::create(['name' => 'Dosen Kopi', 'type' => Tenant::DOSEN, 'is_active' => true, 'bank_name' => 'BPD', 'bank_account_number' => '123']);
        $this->batik = Tenant::create(['name' => 'Tenant Batik', 'type' => Tenant::TENANT, 'is_active' => true]);

        $this->event = Event::create([
            'code' => 'EXPO', 'name' => 'Expo', 'location' => 'Unud', 'person_in_charge' => 'PJ',
            'start_date' => today(), 'end_date' => today(), 'price_markup' => 10,
        ]);
        $this->epKopi = $this->allocate($this->kopi, 18000);    // jual 19.800
        $this->epBatik = $this->allocate($this->batik, 100000); // jual 110.000
        $this->event->cashiers()->attach($this->cashier);
        $this->actingAs($this->admin)->post(route('admin.events.activate', $this->event))->assertSessionHas('success');
    }

    private function allocate(Tenant $tenant, int $base): EventProduct
    {
        $product = Product::create(['name' => 'P '.$tenant->name, 'unit' => 'pcs', 'is_active' => true, 'tenant_id' => $tenant->id]);
        $this->actingAs($this->admin)->post(route('admin.event-products.store', $this->event), [
            'product_id' => $product->id, 'base_price' => $base, 'opening_stock' => 50,
        ])->assertSessionHas('success');

        return EventProduct::where('product_id', $product->id)->firstOrFail();
    }

    private function sell(EventProduct $ep, int $qty): Transaction
    {
        $id = $this->actingAs($this->cashier)->postJson(route('pos.checkout', $this->event), [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['id' => $ep->id, 'qty' => $qty]],
            'payment_method' => 'qris',
        ])->assertOk()->json('transaction.id');

        return Transaction::findOrFail($id);
    }

    private function pay(Tenant $tenant, int $amount, string $method = 'transfer', ?UploadedFile $proof = null, bool $withProof = true)
    {
        return $this->actingAs($this->admin)->post(route('payouts.store', [$this->event, $tenant]), array_filter([
            'amount' => $amount, 'paid_at' => today()->toDateString(), 'method' => $method, 'reference' => 'TRF-1',
            'proof' => $withProof ? ($proof ?? UploadedFile::fake()->image('bukti.jpg', 800, 600)->size(300)) : null,
        ]));
    }

    public function test_balances_use_tenant_share_and_track_partial_and_full_payment(): void
    {
        $this->sell($this->epKopi, 3);   // hak 54.000 (jual 59.400)
        $this->sell($this->epBatik, 1);  // hak 100.000

        $service = app(PayoutService::class);
        $kopi = $service->balance($this->event, $this->kopi);
        $this->assertSame([54000, 59400, 0, 54000, PayoutService::UNPAID], [$kopi->due, $kopi->total, $kopi->paid, $kopi->remaining, $kopi->status]);

        $this->actingAs($this->admin)->get(route('payouts.index'))->assertOk()
            ->assertSee('Dosen Kopi')->assertSee('Tenant Batik')->assertSee('Rp154.000')->assertSee('Belum dibayar');

        // Bayar sebagian, lalu lunas
        $this->pay($this->kopi, 20000)->assertSessionHas('success');
        $this->assertSame(PayoutService::PARTIAL, $service->balance($this->event, $this->kopi)->status);
        $this->pay($this->kopi, 34000)->assertSessionHas('success');
        $kopi = $service->balance($this->event, $this->kopi);
        $this->assertSame([54000, 0, PayoutService::PAID, 2], [$kopi->paid, $kopi->remaining, $kopi->status, $kopi->payments]);
        $this->assertSame(['BYR-EXPO-0001', 'BYR-EXPO-0002'], TenantPayout::orderBy('id')->pluck('number')->all());

        // Tab "Belum lunas" hanya batik; tab Lunas berisi kopi
        $kopiLink = route('payouts.show', [$this->event, $this->kopi]);
        $batikLink = route('payouts.show', [$this->event, $this->batik]);
        $this->get(route('payouts.index'))->assertSee($batikLink)->assertDontSee($kopiLink);
        $this->get(route('payouts.index', ['status' => 'lunas']))->assertSee($kopiLink)->assertDontSee($batikLink);

        // Tidak boleh bayar melebihi sisa / setelah lunas
        $this->pay($this->kopi, 1)->assertSessionHasErrors('amount');
        $this->pay($this->batik, 100001)->assertSessionHasErrors('amount');
        $this->assertSame(2, TenantPayout::count());

        // Halaman detail, bukti (terbilang), laporan kegiatan & detail tenant menampilkan status
        $this->get(route('payouts.show', [$this->event, $this->kopi]))->assertOk()->assertSee('Lunas')->assertSee('BYR-EXPO-0002');
        $this->get(route('payouts.receipt', TenantPayout::first()))->assertOk()
            ->assertSee('BUKTI PEMBAYARAN')->assertSee('Dua puluh ribu rupiah')->assertSee('BPD 123');
        $this->get(route('reports.events.show', $this->event))->assertOk()->assertSee('Lunas')->assertSee('Belum dibayar');
        $this->get(route('admin.tenants.show', $this->kopi))->assertOk()->assertSee('Semua sudah dibayar');
    }

    public function test_cancel_payment_restores_remaining(): void
    {
        $this->sell($this->epKopi, 1);
        $this->pay($this->kopi, 18000)->assertSessionHas('success');
        $payout = TenantPayout::firstOrFail();

        $this->post(route('payouts.cancel', $payout), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('payouts.cancel', $payout), ['reason' => 'Salah nominal'])->assertSessionHas('success');

        $this->assertSame(TenantPayout::CANCELLED, $payout->fresh()->status);
        $balance = app(PayoutService::class)->balance($this->event, $this->kopi);
        $this->assertSame([0, 18000, PayoutService::UNPAID], [$balance->paid, $balance->remaining, $balance->status]);
        $this->get(route('payouts.show', [$this->event, $this->kopi]))->assertSee('Salah nominal');
        $this->post(route('payouts.cancel', $payout), ['reason' => 'Batal lagi'])->assertSessionHasErrors('reason');
    }

    public function test_void_after_payment_flags_overpaid(): void
    {
        $this->sell($this->epKopi, 1);
        $trx = $this->sell($this->epKopi, 1);
        $this->pay($this->kopi, 36000)->assertSessionHas('success');

        $this->post(route('transactions.void', $trx), ['reason' => 'Salah input'])
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'Dosen Kopi') && str_contains($m, 'Rp18.000'));

        $balance = app(PayoutService::class)->balance($this->event, $this->kopi);
        $this->assertSame([18000, 36000, -18000, PayoutService::OVERPAID], [$balance->due, $balance->paid, $balance->remaining, $balance->status]);
        $this->get(route('payouts.index'))->assertSee('Lebih bayar');
    }

    public function test_access_rules(): void
    {
        $this->sell($this->epKopi, 1);
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $this->actingAs($manager)->get(route('payouts.index'))->assertOk();
        $this->get(route('payouts.show', [$this->event, $this->kopi]))->assertOk()->assertDontSee('Simpan pembayaran');
        $this->post(route('payouts.store', [$this->event, $this->kopi]), ['amount' => 1000, 'paid_at' => today()->toDateString(), 'method' => 'tunai'])->assertForbidden();

        $this->actingAs($this->cashier)->get(route('payouts.index'))->assertForbidden();
        $this->assertSame(0, TenantPayout::count());
    }

    public function test_sidebar_menu_per_role(): void
    {
        $this->actingAs($this->admin)->get(route('admin.events.index'))->assertOk()
            ->assertSee('Pembayaran tenant')->assertSee('Kepemilikan produk')->assertSee('Pengguna');

        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $this->actingAs($manager)->get(route('reports.index'))->assertOk()
            ->assertSee('Pembayaran tenant')->assertDontSee('Kepemilikan produk');

        $this->actingAs($this->cashier)->get(route('transactions.index'))->assertOk()
            ->assertSee('Laporan kegiatan')->assertDontSee('Pembayaran tenant');
    }

    public function test_proof_upload_rules_per_method(): void
    {
        $this->sell($this->epKopi, 5); // hak 90.000

        // Wajib ada bukti
        $this->pay($this->kopi, 1000, withProof: false)->assertSessionHasErrors('proof');
        // Maks 2 MB
        $this->pay($this->kopi, 1000, 'transfer', UploadedFile::fake()->image('besar.jpg')->size(2049))->assertSessionHasErrors('proof');
        $this->pay($this->kopi, 1000, 'transfer', UploadedFile::fake()->create('besar.pdf', 2049, 'application/pdf'))->assertSessionHasErrors('proof');
        // Tunai harus foto (PDF ditolak), file lain ditolak
        $this->pay($this->kopi, 1000, 'tunai', UploadedFile::fake()->create('kuitansi.pdf', 100, 'application/pdf'))->assertSessionHasErrors('proof');
        $this->pay($this->kopi, 1000, 'transfer', UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream'))->assertSessionHasErrors('proof');
        $this->assertSame(0, TenantPayout::count());

        // Transfer boleh PDF tepat 2 MB; tunai dengan foto
        $this->pay($this->kopi, 40000, 'transfer', UploadedFile::fake()->create('bukti-transfer.pdf', 2048, 'application/pdf'))->assertSessionHas('success');
        $this->pay($this->kopi, 50000, 'tunai', UploadedFile::fake()->image('serah-terima.png', 1200, 900)->size(900))->assertSessionHas('success');

        [$transfer, $cash] = TenantPayout::orderBy('id')->get()->all();
        Storage::disk('local')->assertExists([$transfer->proof_path, $cash->proof_path]);
        $this->assertSame(['bukti-transfer.pdf', 'application/pdf'], [$transfer->proof_name, $transfer->proof_mime]);
        $this->assertTrue($cash->proofIsImage());
        $this->assertStringStartsWith('payout-proofs/', $cash->proof_path);

        // File hanya bisa dibuka lewat aplikasi (admin/pimpinan), tampil di detail & bukti cetak
        $this->get(route('payouts.proof', $cash))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('payouts.show', [$this->event, $this->kopi]))->assertSee(route('payouts.proof', $transfer))->assertSee('Bukti PDF');
        $this->get(route('payouts.receipt', $transfer))->assertSee('bukti-transfer.pdf');
        $this->actingAs($this->cashier)->get(route('payouts.proof', $cash))->assertForbidden();
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $this->actingAs($manager)->get(route('payouts.proof', $cash))->assertOk();
        auth()->logout();
        $this->get(route('payouts.proof', $cash))->assertRedirect(route('login'));

        // Pembayaran ditolak (melebihi sisa) → file yang terlanjur diunggah dihapus lagi
        $this->pay($this->kopi, 999999)->assertSessionHasErrors('amount');
        $this->assertCount(2, Storage::disk('local')->allFiles('payout-proofs'));
    }
}
