<?php

use App\Gudang\PesanTidakValid;
use App\Gudang\StokTidakCukup;
use App\Gudang\StokTidakDikenal;
use App\Http\Middleware\VerifikasiJwt;
use App\Http\Problem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Checkpoint 2: nama pendek untuk middleware verifikasi access token.
        $middleware->alias(['jwt' => VerifikasiJwt::class]);

        // Token diperiksa sebelum rate limiting dan route model binding,
        // agar tanpa token tidak ada data yang bocor (termasuk 404).
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: VerifikasiJwt::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // 422 — isian (query/body) tidak sesuai kontrak.
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return Problem::response($request, 422, 'isian-tidak-valid', 'Isian Permintaan Tidak Valid',
                    'Beberapa isian tidak memenuhi aturan. Periksa medan `errors`.', ['errors' => $e->errors()]);
            }
        });

        // 404 — sumber daya tidak ada.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return Problem::response($request, 404, 'tidak-ditemukan', 'Sumber Daya Tidak Ditemukan',
                    $e->getMessage() ?: 'Tidak ada sumber daya pada alamat ini.');
            }
        });

        // 429 — batas permintaan terlampaui; header Retry-After ikut dikirim.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            return Problem::response($request, 429, 'terlalu-banyak-permintaan', 'Terlalu Banyak Permintaan',
                "Batas permintaan terlampaui. Coba lagi setelah {$e->getHeaders()['Retry-After']} detik.")
                ->withHeaders($e->getHeaders());
        });

        // Tahap 1 — galat domain inventori.
        $exceptions->render(function (StokTidakCukup $e, Request $request) {
            if ($request->is('api/*')) {
                return Problem::response($request, 409, 'stok-tidak-cukup', 'Stok Tidak Mencukupi',
                    $e->getMessage(), ['rincian' => $e->rincian]);
            }
        });

        $exceptions->render(function (StokTidakDikenal $e, Request $request) {
            if ($request->is('api/*')) {
                return Problem::response($request, 404, 'sku-tidak-dikenal', 'SKU Tidak Dikenal', $e->getMessage());
            }
        });

        $exceptions->render(function (PesanTidakValid $e, Request $request) {
            if ($request->is('api/*')) {
                return Problem::response($request, 422, 'isian-tidak-valid', 'Isian Tidak Valid', $e->getMessage());
            }
        });
    })->create();
