<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tahap 3 Roadmap: jurnal pembayaran piutang (ledger terpisah dari penjualan). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jurnal_pembayaran', function (Blueprint $table) {
            $table->id();
            $table->string('message_id', 36)->unique();
            $table->string('kode', 40);
            $table->string('pesanan_kode', 32);
            $table->string('pelanggan')->nullable();
            $table->unsignedBigInteger('jumlah');
            $table->unsignedBigInteger('total_transaksi');
            $table->string('diterima_oleh', 64)->nullable();
            $table->timestamp('terjadi_pada');
            $table->timestamps();

            $table->index('terjadi_pada', 'pembayaran_terjadi_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jurnal_pembayaran');
    }
};
