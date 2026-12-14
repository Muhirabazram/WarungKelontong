<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Checkpoint 2:
 * - dicatat_oleh: username kasir (atau klien:<azp>) yang dibawa event TransaksiTercatat.
 * - sku diperlebar ke 16 karakter agar sama dengan katalog kasir-warung
 *   (sebelumnya 7, sehingga produk baru dengan SKU lebih panjang ditolak ke DLQ).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jurnal_penjualan', function (Blueprint $table) {
            $table->string('dicatat_oleh', 120)->nullable()->after('pelanggan');
            $table->string('sku', 16)->change();
            $table->index('terjadi_pada');
            $table->index('kode');
        });
    }

    public function down(): void
    {
        Schema::table('jurnal_penjualan', function (Blueprint $table) {
            $table->dropIndex(['kode']);
            $table->dropIndex(['terjadi_pada']);
            $table->string('sku', 7)->change();
            $table->dropColumn('dicatat_oleh');
        });
    }
};
