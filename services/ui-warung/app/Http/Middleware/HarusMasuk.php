<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman aplikasi hanya untuk pengguna yang sudah login (punya access token di sesi).
 * Masa berlaku token TIDAK diperiksa di sini: biar API yang menolak (401) dan UI
 * menampilkan pesan "token kedaluwarsa" — persis seperti yang diminta Checkpoint 2.
 */
class HarusMasuk
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->has('oidc.access_token')) {
            return redirect()->route('login')->with('info', 'Silakan masuk terlebih dahulu.');
        }

        return $next($request);
    }
}
