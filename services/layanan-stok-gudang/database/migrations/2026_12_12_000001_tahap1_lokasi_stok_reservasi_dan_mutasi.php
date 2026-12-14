<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 1 Roadmap Warung Kelontong:
 * - saldo stok dipisah per lokasi: gudang dan rak;
 * - kolom direservasi untuk pesanan WhatsApp yang menahan barang;
 * - tabel reservasi sebagai catatan alokasi;
 * - mutasi stok diperkaya (lokasi, jenis, referensi, keterangan, pelaku).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stok', function (Blueprint $table) {
            $table->string('lokasi', 10)->default('gudang')->after('sku');
            $table->unsignedInteger('direservasi')->default(0)->after('jumlah');
        });

        Schema::table('stok', function (Blueprint $table) {
            $table->dropUnique(['sku']);
            $table->unique(['sku', 'lokasi'], 'stok_sku_lokasi_unique');
        });

        Schema::table('stok_movemen', function (Blueprint $table) {
            $table->string('lokasi', 10)->default('gudang')->after('sku');
            $table->string('jenis', 24)->default('penjualan')->after('arah');
            $table->string('referensi', 64)->nullable()->after('sumber');
            $table->string('keterangan', 255)->nullable()->after('referensi');
            $table->string('dicatat_oleh', 64)->nullable()->after('keterangan');
            $table->index(['referensi'], 'mutasi_referensi_index');
        });

        Schema::create('reservasi', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 64);                 // kode pesanan / idempotency key
            $table->string('sku', 16);
            $table->unsignedInteger('jumlah');
            $table->string('sumber', 16);               // whatsapp | pos
            $table->string('status', 16)->default('aktif'); // aktif | selesai | dilepas | kedaluwarsa
            $table->string('referensi', 64)->nullable();
            $table->timestamp('kedaluwarsa_pada')->nullable();
            $table->string('catatan', 255)->nullable();
            $table->timestamps();

            $table->unique(['kode', 'sku'], 'reservasi_kode_sku_unique');
            $table->index(['status', 'kedaluwarsa_pada'], 'reservasi_status_kedaluwarsa_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservasi');

        Schema::table('stok_movemen', function (Blueprint $table) {
            $table->dropIndex('mutasi_referensi_index');
            $table->dropColumn(['lokasi', 'jenis', 'referensi', 'keterangan', 'dicatat_oleh']);
        });

        Schema::table('stok', function (Blueprint $table) {
            $table->dropUnique('stok_sku_lokasi_unique');
            $table->unique('sku');
            $table->dropColumn(['lokasi', 'direservasi']);
        });
    }
};
