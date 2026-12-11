<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pembulatan harga jual ke atas (0 = tanpa pembulatan, 100/500/1000).
        // Kegiatan yang sudah ada: 0 → harga tidak berubah.
        Schema::table('events', function (Blueprint $table) {
            $table->unsignedInteger('price_rounding')->default(0)->after('price_markup');
        });
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('price_rounding'));
    }
};
