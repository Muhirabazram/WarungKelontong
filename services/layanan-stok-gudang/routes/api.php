<?php

use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\KodeController;
use App\Http\Controllers\Api\KulakanController;
use App\Http\Controllers\Api\LaporanController;
use App\Http\Controllers\Api\MutasiController;
use App\Http\Controllers\Api\MutasiStokController;
use App\Http\Controllers\Api\OpnameController;
use App\Http\Controllers\Api\PeringatanController;
use App\Http\Controllers\Api\ReservasiController;
use App\Http\Controllers\Api\StokController;
use Illuminate\Support\Facades\Route;

// Checkpoint 2: semua route membawa access token Keycloak (realm warung) dengan scope yang sesuai.
Route::prefix('v1')->middleware('throttle:per-pengguna')->group(function () {
    // Baca stok dan mutasi: pemilik dan kasir (kasir hanya boleh membaca).
    Route::get('/stok', [StokController::class, 'index'])->middleware('jwt:stok:baca');
    Route::get('/mutasi', [MutasiController::class, 'index'])->middleware('jwt:stok:baca');
    Route::get('/stok/{sku}', [StokController::class, 'show'])->middleware('jwt:stok:baca');

    // Pendaftaran barang baru dari layanan kasir (service account kasir-warung).
    Route::post('/stok/barang', [StokController::class, 'daftar'])->middleware('jwt:stok:daftar');

    // Pemilik mengatur batas aman gudang & rak.
    Route::put('/stok/{sku}/batas-aman', [StokController::class, 'batasAman'])->middleware('jwt:stok:kelola');

    // Pemilik mengatur kapasitas gudang & rak.
    Route::put('/stok/{sku}/kapasitas', [StokController::class, 'kapasitas'])->middleware('jwt:stok:kelola');

    // Pratinjau kode berikutnya (hanya ditampilkan, tidak memakai nomor).
    Route::get('/kode-berikut', [KodeController::class, 'index'])->middleware('jwt:stok:baca');

    // Tahap 1: perubahan saldo stok hanya untuk pemilik.
    Route::post('/stok/masuk', [MutasiStokController::class, 'masuk'])->middleware('jwt:stok:kelola');
    Route::post('/stok/transfer', [MutasiStokController::class, 'transfer'])->middleware('jwt:stok:transfer');
    Route::post('/stok/penyesuaian', [MutasiStokController::class, 'penyesuaian'])->middleware('jwt:stok:kelola');

    // Tahap 1: alokasi rak (dipakai kasir-warung dengan service account).
    Route::post('/stok/alokasi', [ReservasiController::class, 'alokasi'])->middleware('jwt:stok:alokasi');
    Route::post('/stok/reservasi/selesaikan', [ReservasiController::class, 'selesaikan'])->middleware('jwt:stok:alokasi');
    Route::post('/stok/reservasi/lepas', [ReservasiController::class, 'lepas'])->middleware('jwt:stok:alokasi');

    // Tahap 3: kulakan, harga modal, dan laporan.
    Route::get('/kulakan', [KulakanController::class, 'index'])->middleware('jwt:stok:baca');
    Route::get('/kulakan/{nomor}', [KulakanController::class, 'show'])->middleware('jwt:stok:baca');
    Route::post('/kulakan', [KulakanController::class, 'store'])->middleware('jwt:kulakan:ajukan');
    Route::post('/kulakan/{nomor}/sahkan', [KulakanController::class, 'sahkan'])->middleware('jwt:stok:kelola');
    Route::get('/laporan/persediaan', [LaporanController::class, 'persediaan'])->middleware('jwt:stok:baca');
    Route::get('/laporan/pembelian', [LaporanController::class, 'pembelian'])->middleware('jwt:stok:baca');

    // Tahap 5: audit, opname, retur, peringatan.
    Route::get('/audit', [AuditController::class, 'index'])->middleware('jwt:audit:baca');
    Route::get('/peringatan', [PeringatanController::class, 'index'])->middleware('jwt:audit:baca');

    Route::get('/opname', [OpnameController::class, 'index'])->middleware('jwt:stok:baca');
    Route::get('/opname/{nomor}', [OpnameController::class, 'show'])->middleware('jwt:stok:baca');
    Route::post('/opname', [OpnameController::class, 'store'])->middleware('jwt:stok:kelola');
    Route::put('/opname/{nomor}/hitung', [OpnameController::class, 'hitung'])->middleware('jwt:stok:baca');
    Route::post('/opname/{nomor}/kirim', [OpnameController::class, 'kirim'])->middleware('jwt:stok:baca');
    Route::post('/opname/{nomor}/setujui', [OpnameController::class, 'setujui'])->middleware('jwt:stok:kelola');
    Route::post('/opname/{nomor}/tolak', [OpnameController::class, 'tolak'])->middleware('jwt:stok:kelola');

    // TITIK INTEGRASI 1 (lama) — dipanggil SINKRON oleh kasir-warung dengan token service account-nya.
    Route::post('/validasi-stok', [StokController::class, 'validasi'])->middleware('jwt:stok:validasi');
});
