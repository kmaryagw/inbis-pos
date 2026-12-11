<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kasir tenant/dosen: tenant_id terisi. Kasir umum (super kasir): tenant_id kosong.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('role')->constrained()->restrictOnDelete();
        });

        // Pengajuan produk baru / tambah stok oleh kasir tenant; baru berlaku setelah divalidasi admin
        Schema::create('product_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->string('type', 10);                                   // new | restock
            $table->foreignId('event_product_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 150)->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('unit', 30)->nullable();
            $table->text('description')->nullable();
            $table->string('photo')->nullable();
            $table->unsignedBigInteger('selling_price')->nullable();
            $table->unsignedInteger('quantity');
            $table->string('note', 500)->nullable();
            $table->string('status', 10)->default('pending');             // pending | approved | rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['event_id', 'tenant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_submissions');
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('tenant_id'));
    }
};
