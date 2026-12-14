<?php

use App\Exceptions\AksesDitolak;
use App\Exceptions\LayananTidakTerjangkau;
use App\Exceptions\SesiBerakhir;
use App\Http\Middleware\HarusMasuk;
use App\Http\Middleware\WajibShiftTerbuka;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['masuk' => HarusMasuk::class, 'wajib-shift' => WajibShiftTerbuka::class]);
        // Callback Keycloak datang dengan GET, jadi tidak perlu dikecualikan dari CSRF.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([SesiBerakhir::class, AksesDitolak::class]);

        // API menjawab 401 (mis. token kedaluwarsa): hapus sesi dan minta login ulang dengan pesan jelas.
        $exceptions->render(function (SesiBerakhir $e, Request $request) {
            $request->session()->forget(['oidc', 'pengguna']);

            return redirect()->route('login')
                ->with('galat', $e->pesan())
                ->with('galat_teknis', "HTTP 401 dari API: {$e->alasanApi}");
        });

        // API menjawab 403: tampilkan halaman "Akses ditolak" beserta jawaban API-nya.
        $exceptions->render(fn (AksesDitolak $e) => response()->view('errors.akses-ditolak', ['e' => $e], 403));

        $exceptions->render(fn (LayananTidakTerjangkau $e) => response()->view('errors.layanan', ['e' => $e], 503));
    })->create();
