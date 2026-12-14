<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan Desember (F): penyederhanaan Stock Opname dan Retur.
 * - Opname per lokasi (gudang ATAU rak), alasan selisih, status persetujuan.
 * - Retur memisahkan asal (pelanggan/distributor) dari alasan (rusak, ...).
 * Data lama dipertahankan dan diisi ulang ke kolom baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opname', function (Blueprint $table) {
            $table->string('lokasi', 10)->default('gudang')->after('status');
            $table->timestamp('dikirim_pada')->nullable()->after('disetujui_pada');
            $table->string('catatan_penolakan', 255)->nullable()->after('catatan');
        });

        Schema::table('opname_item', function (Blueprint $table) {
            $table->string('alasan', 255)->nullable()->after('selisih');
        });

        Schema::table('retur', function (Blueprint $table) {
            $table->string('asal_retur', 16)->default('pelanggan')->after('jenis');
            $table->string('alasan_kategori', 24)->default('lainnya')->after('asal_retur');
            $table->string('referensi', 64)->nullable()->after('pesanan_kode');
            $table->string('keterangan', 255)->nullable()->after('alasan');
            $table->string('lokasi_asal', 10)->nullable()->after('layak_jual');
            $table->unsignedBigInteger('uang_kembali')->default(0)->after('lokasi_asal');
            $table->timestamp('selesai_pada')->nullable()->after('diputuskan_pada');
        });

        // Isi data lama: retur "pelanggan" berasal dari pelanggan, sisanya distributor.
        DB::table('retur')->where('jenis', 'pelanggan')->update(['asal_retur' => 'pelanggan']);
        DB::table('retur')->whereIn('jenis', ['rusak', 'kedaluwarsa'])->update([
            'asal_retur' => 'distributor',
            'alasan_kategori' => DB::raw('jenis'),
        ]);
        DB::table('retur')->whereNull('referensi')->update(['referensi' => DB::raw('pesanan_kode')]);
    }

    public function down(): void
    {
        Schema::table('retur', function (Blueprint $table) {
            $table->dropColumn(['asal_retur', 'alasan_kategori', 'referensi', 'keterangan', 'lokasi_asal', 'uang_kembali', 'selesai_pada']);
        });

        Schema::table('opname_item', function (Blueprint $table) {
            $table->dropColumn('alasan');
        });

        Schema::table('opname', function (Blueprint $table) {
            $table->dropColumn(['lokasi', 'dikirim_pada', 'catatan_penolakan']);
        });
    }
};
