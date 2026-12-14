<?php

use App\Http\Controllers\Api\BukuTransaksiController;
use App\Http\Controllers\Api\LaporanController;
use Illuminate\Support\Facades\Route;

// Checkpoint 2: buku transaksi dibaca pemilik lewat ui-warung, dengan access token scope buku:baca.
Route::prefix('v1')->middleware(['jwt:buku:baca', 'throttle:per-pengguna'])->group(function () {
    Route::get('/transaksi', [BukuTransaksiController::class, 'index']);
    Route::get('/transaksi/{kode}', [BukuTransaksiController::class, 'show']);

    // Tahap 3: laporan keuangan ringkas.
    Route::get('/laporan/keuangan', [LaporanController::class, 'keuangan']);

    // Perbaikan Desember (10): rincian tiap perubahan.
    Route::get('/laporan/rincian', [LaporanController::class, 'rincian']);
});
