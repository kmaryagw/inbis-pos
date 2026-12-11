<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Up harga per kegiatan (persen). Kegiatan yang sudah ada: 0 → harga tidak berubah.
        Schema::table('events', function (Blueprint $table) {
            $table->decimal('price_markup', 5, 2)->default(0)->after('person_in_charge');
        });

        // base_price = harga yang diinput (hak tenant); selling_price = harga jual akhir di kasir
        Schema::table('event_products', function (Blueprint $table) {
            $table->unsignedBigInteger('base_price')->default(0)->after('product_id');
        });
        DB::table('event_products')->update(['base_price' => DB::raw('selling_price')]);

        // Snapshot harga dasar saat terjual, untuk memisahkan hak tenant dan up harga di laporan
        Schema::table('transaction_details', function (Blueprint $table) {
            $table->unsignedBigInteger('base_unit_price')->default(0)->after('unit_price');
            $table->unsignedBigInteger('base_subtotal')->default(0)->after('subtotal');
        });
        DB::table('transaction_details')->update([
            'base_unit_price' => DB::raw('unit_price'),
            'base_subtotal' => DB::raw('subtotal'),
        ]);
    }

    public function down(): void
    {
        Schema::table('transaction_details', fn (Blueprint $table) => $table->dropColumn(['base_unit_price', 'base_subtotal']));
        Schema::table('event_products', fn (Blueprint $table) => $table->dropColumn('base_price'));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('price_markup'));
    }
};
