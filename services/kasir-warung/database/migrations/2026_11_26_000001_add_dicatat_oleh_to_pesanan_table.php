<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Checkpoint 2 — jejak pelaku: siapa yang mencatat transaksi.
 * Berisi username pegawai dari token (preferred_username), atau klien:<azp>
 * bila pesanan dikirim service account (misalnya klien:whatsapp-gateway).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pesanan', function (Blueprint $table) {
            $table->string('dicatat_oleh', 120)->nullable()->after('pelanggan');
        });
    }

    public function down(): void
    {
        Schema::table('pesanan', function (Blueprint $table) {
            $table->dropColumn('dicatat_oleh');
        });
    }
};
