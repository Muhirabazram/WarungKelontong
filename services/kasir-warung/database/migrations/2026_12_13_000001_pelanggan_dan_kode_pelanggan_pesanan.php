<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan Desember (C2): identitas pelanggan (Customer ID) dan nomor telepon.
 * Kode pelanggan dibuat sistem; pesanan menyimpan kode tersebut agar piutang
 * dapat ditelusuri meskipun nama pelanggan sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pelanggan', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama', 100);
            $table->string('telepon', 20)->nullable();
            $table->timestamps();

            $table->index('nama', 'pelanggan_nama_index');
            $table->index('telepon', 'pelanggan_telepon_index');
        });

        Schema::table('pesanan', function (Blueprint $table) {
            $table->string('pelanggan_kode', 20)->nullable()->after('pelanggan');
            $table->index('pelanggan_kode', 'pesanan_pelanggan_kode_index');
        });
    }

    public function down(): void
    {
        Schema::table('pesanan', function (Blueprint $table) {
            $table->dropIndex('pesanan_pelanggan_kode_index');
            $table->dropColumn('pelanggan_kode');
        });

        Schema::dropIfExists('pelanggan');
    }
};
