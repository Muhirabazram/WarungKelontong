<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Perbaikan Desember: baris gudang lama belum punya angka kapasitas.
 * Kapasitas adalah batas pemantauan (bukan pemblokir penerimaan), jadi diisi angka bawaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        $kapasitas = (int) env('KAPASITAS_GUDANG_DEFAULT', 1000);
        DB::table('stok')->where('lokasi', 'gudang')->whereNull('kapasitas')->update(['kapasitas' => $kapasitas]);
    }

    public function down(): void
    {
        // Tidak dikembalikan: pengisian angka bawaan tidak berbahaya.
    }
};
