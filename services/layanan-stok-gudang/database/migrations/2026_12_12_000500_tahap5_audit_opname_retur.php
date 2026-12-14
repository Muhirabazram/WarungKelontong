<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 5 Roadmap: audit aktivitas, stock opname, retur/barang rusak.
 * Mutasi stok ditambah saldo sebelum/sesudah agar perubahan dapat ditelusuri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stok_movemen', function (Blueprint $table) {
            $table->unsignedInteger('saldo_sebelum')->nullable()->after('jumlah');
            $table->unsignedInteger('saldo_sesudah')->nullable()->after('saldo_sebelum');
        });

        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->string('pengguna', 64)->nullable();
            $table->string('peran', 64)->nullable();
            $table->string('aktivitas', 120);
            $table->string('referensi', 120)->nullable();
            $table->json('data_sebelum')->nullable();
            $table->json('data_sesudah')->nullable();
            $table->string('alasan', 255)->nullable();
            $table->string('hasil', 16)->default('berhasil');
            $table->unsignedSmallInteger('status_http')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('terjadi_pada');
            $table->timestamps();

            $table->index(['terjadi_pada'], 'audit_waktu_index');
            $table->index(['aktivitas'], 'audit_aktivitas_index');
            $table->index(['pengguna'], 'audit_pengguna_index');
        });

        Schema::create('opname', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 40)->unique();
            $table->string('status', 16)->default('draf'); // draf | dihitung | disetujui
            $table->string('dibuat_oleh', 64);
            $table->string('disetujui_oleh', 64)->nullable();
            $table->timestamp('disetujui_pada')->nullable();
            $table->string('catatan', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('opname_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opname_id')->constrained('opname')->cascadeOnDelete();
            $table->string('sku', 16);
            $table->string('lokasi', 10);
            $table->unsignedInteger('stok_sistem');
            $table->unsignedInteger('stok_fisik')->nullable();
            $table->integer('selisih')->nullable();
            $table->timestamps();

            $table->unique(['opname_id', 'sku', 'lokasi'], 'opname_item_unique');
        });

        Schema::create('retur', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 40)->unique();
            $table->string('jenis', 16); // pelanggan | rusak | kedaluwarsa
            $table->string('pesanan_kode', 32)->nullable();
            $table->string('sku', 16);
            $table->unsignedInteger('jumlah');
            $table->boolean('layak_jual')->default(false);
            $table->string('alasan', 255);
            $table->string('status', 16)->default('diajukan'); // diajukan | disetujui | ditolak
            $table->string('diajukan_oleh', 64);
            $table->string('disetujui_oleh', 64)->nullable();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->timestamps();

            $table->index(['status', 'id'], 'retur_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retur');
        Schema::dropIfExists('opname_item');
        Schema::dropIfExists('opname');
        Schema::dropIfExists('audit_log');

        Schema::table('stok_movemen', function (Blueprint $table) {
            $table->dropColumn(['saldo_sebelum', 'saldo_sesudah']);
        });
    }
};
