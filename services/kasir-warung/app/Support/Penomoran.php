<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Penomoran pendek berurutan per awalan (POS-001, PAY-001, ...).
 * Baris penghitung dikunci di dalam transaksi agar dua permintaan tidak mendapat nomor sama.
 */
class Penomoran
{
    public static function berikut(string $awalan, int $lebar = 3): string
    {
        $nilai = DB::transaction(function () use ($awalan) {
            DB::table('nomor_urut')->insertOrIgnore([
                'nama' => $awalan, 'nilai' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $baris = DB::table('nomor_urut')->where('nama', $awalan)->lockForUpdate()->first();
            $nilai = (int) $baris->nilai + 1;

            DB::table('nomor_urut')->where('nama', $awalan)->update(['nilai' => $nilai, 'updated_at' => now()]);

            return $nilai;
        });

        return $awalan.'-'.str_pad((string) $nilai, $lebar, '0', STR_PAD_LEFT);
    }

    /**
     * Pratinjau nomor berikutnya TANPA memakainya.
     * Hanya untuk ditampilkan; nomor final tetap dibuat saat data disimpan.
     */
    public static function lihat(string $awalan, int $lebar = 3): string
    {
        $nilai = (int) (DB::table('nomor_urut')->where('nama', $awalan)->value('nilai') ?? 0) + 1;

        return $awalan.'-'.str_pad((string) $nilai, $lebar, '0', STR_PAD_LEFT);
    }
}
