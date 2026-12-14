<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan Desember: kapasitas maksimum rak.
 * Transfer gudang -> rak tidak boleh melebihi sisa kapasitas rak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stok', function (Blueprint $table) {
            $table->unsignedInteger('kapasitas')->nullable()->after('direservasi');
        });

        // Baris rak lama diberi kapasitas awal dari konfigurasi.
        $kapasitas = (int) env('KAPASITAS_RAK_DEFAULT', 100);
        DB::table('stok')->where('lokasi', 'rak')->whereNull('kapasitas')->update(['kapasitas' => $kapasitas]);
    }

    public function down(): void
    {
        Schema::table('stok', function (Blueprint $table) {
            $table->dropColumn('kapasitas');
        });
    }
};
