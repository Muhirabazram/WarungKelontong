<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 3 Roadmap: keuangan.
 * - pembayaran piutang (cicilan/pelunasan) sebagai ledger terpisah dari penjualan;
 * - shift kasir + tutup kasir (rekonsiliasi uang tunai);
 * - pengeluaran kas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pembayaran_piutang', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pesanan_id')->constrained('pesanan');
            $table->string('kode', 40)->unique();
            $table->unsignedBigInteger('jumlah');
            $table->string('diterima_oleh', 64);
            $table->string('catatan', 255)->nullable();
            $table->timestamps();

            $table->index('pesanan_id', 'pembayaran_pesanan_index');
        });

        Schema::create('shift_kasir', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 40)->unique();
            $table->string('status', 16)->default('terbuka'); // terbuka | ditutup | disetujui
            $table->unsignedBigInteger('modal_awal');
            $table->timestamp('dibuka_pada');
            $table->string('dibuka_oleh', 64);
            $table->timestamp('ditutup_pada')->nullable();
            $table->unsignedBigInteger('penjualan_tunai')->default(0);
            $table->unsignedBigInteger('pembayaran_piutang')->default(0);
            $table->unsignedBigInteger('pengeluaran')->default(0);
            $table->unsignedBigInteger('kas_diharapkan')->default(0);
            $table->unsignedBigInteger('kas_fisik')->nullable();
            $table->bigInteger('selisih')->nullable();
            $table->string('catatan', 255)->nullable();
            $table->string('disetujui_oleh', 64)->nullable();
            $table->timestamp('disetujui_pada')->nullable();
            $table->timestamps();
        });

        Schema::create('pengeluaran_kas', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 40)->unique();
            $table->foreignId('shift_kasir_id')->nullable()->constrained('shift_kasir');
            $table->unsignedBigInteger('jumlah');
            $table->string('keterangan', 255);
            $table->string('dicatat_oleh', 64);
            $table->timestamp('terjadi_pada');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengeluaran_kas');
        Schema::dropIfExists('shift_kasir');
        Schema::dropIfExists('pembayaran_piutang');
    }
};
