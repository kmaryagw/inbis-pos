<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pembayaran hasil penjualan (hak tenant/dosen) per kegiatan. Boleh dicicil; pembatalan disimpan, tidak dihapus.
        Schema::create('tenant_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->date('paid_at');
            $table->string('method', 20);
            $table->string('reference', 100)->nullable();
            $table->string('recipient_name', 100)->nullable();
            $table->string('note', 500)->nullable();
            // Bukti pembayaran (transfer: gambar/PDF, tunai: foto), disimpan privat di storage/app/private
            $table->string('proof_path')->nullable();
            $table->string('proof_name', 150)->nullable();
            $table->string('proof_mime', 100)->nullable();
            $table->foreignId('paid_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('valid');
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestamps();

            $table->index(['event_id', 'tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_payouts');
    }
};
