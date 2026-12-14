<?php

namespace App\Http\Middleware;

use App\Services\WarungApi;
use App\Support\Pengguna;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Perbaikan Desember (E2): kasir harus membuka shift sebelum membuka
 * POS, Stok Gudang, dan Piutang. Pemilik tidak dibatasi.
 * Halaman Tutup Kasir sengaja tetap dapat dibuka karena di situlah tombol buka shift.
 */
class WajibShiftTerbuka
{
    public function __construct(private WarungApi $api) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (Pengguna::punyaPeran('kasir') && ! Pengguna::punyaPeran('pemilik')) {
            $aktif = $this->api->get('kasir', '/api/v1/shift/aktif')->json('data');

            if (! $aktif) {
                return redirect()->route('shift.index')->with('masalah', [
                    'title' => 'Shift Belum Dibuka',
                    'detail' => 'Buka shift terlebih dahulu sebelum membuka POS Kasir, Stok Gudang, atau Piutang.',
                ]);
            }
        }

        return $next($request);
    }
}
