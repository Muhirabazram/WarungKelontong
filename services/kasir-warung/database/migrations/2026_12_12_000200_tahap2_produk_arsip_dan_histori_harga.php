<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 2 Roadmap: kelola barang
 * - stok awal tidak lagi diisi lewat form produk (stok masuk lewat penerimaan/penyesuaian);
 * - produk diarsipkan (soft delete), bukan dihapus permanen;
 * - histori perubahan harga.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produk', function (Blueprint $table) {
            $table->boolean('aktif')->default(true)->after('stok');
            $table->string('alasan_arsip', 255)->nullable()->after('aktif');
            $table->softDeletes();
        });

        Schema::create('produk_harga_riwayat', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 16);
            $table->unsignedInteger('harga_lama');
            $table->unsignedInteger('harga_baru');
            $table->string('alasan', 255)->nullable();
            $table->string('diubah_oleh', 64)->nullable();
            $table->timestamps();

            $table->index(['sku', 'id'], 'harga_riwayat_sku_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produk_harga_riwayat');

        Schema::table('produk', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['aktif', 'alasan_arsip']);
        });
    }
};
