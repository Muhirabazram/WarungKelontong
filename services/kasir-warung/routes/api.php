<?php

use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\AkunController;
use App\Http\Controllers\Api\KodeController;
use App\Http\Controllers\Api\PesananController;
use App\Http\Controllers\Api\PelangganController;
use App\Http\Controllers\Api\PiutangController;
use App\Http\Controllers\Api\ProdukController;
use App\Http\Controllers\Api\ProfilSayaController;
use App\Http\Controllers\Api\ShiftKasirController;
use App\Http\Controllers\Api\WebhookWhatsappController;
use Illuminate\Support\Facades\Route;

// Semua endpoint memakai versi: /api/v1/...
// Checkpoint 2: setiap route wajib membawa access token Keycloak (realm warung)
// dengan scope yang sesuai, lalu dibatasi jumlah permintaannya per pengguna.
// Peta peran → scope ada di keycloak/realm-warung.json (scopeMappings).
Route::prefix('v1')->middleware('throttle:per-pengguna')->group(function () {
    // Siapa saya menurut token ini? Cukup token yang sah.
    Route::get('/saya', ProfilSayaController::class)->middleware('jwt');

    // Pratinjau kode berikutnya (hanya ditampilkan, tidak memakai nomor).
    Route::get('/kode-berikut', [KodeController::class, 'index'])->middleware('jwt');

    // Katalog: dibaca kasir & pemilik, dikelola pemilik.
    Route::get('/produk', [ProdukController::class, 'index'])->middleware('jwt:produk:baca');
    Route::post('/produk', [ProdukController::class, 'store'])->middleware('jwt:produk:kelola');
    Route::get('/produk/{sku}/riwayat-harga', [ProdukController::class, 'riwayatHarga'])->middleware('jwt:produk:baca');
    Route::put('/produk/{sku}', [ProdukController::class, 'update'])->middleware('jwt:produk:kelola');
    Route::post('/produk/{sku}/gambar', [ProdukController::class, 'unggahGambar'])->middleware('jwt:produk:kelola');
    Route::delete('/produk/{sku}/gambar', [ProdukController::class, 'hapusGambar'])->middleware('jwt:produk:kelola');
    Route::delete('/produk/{sku}', [ProdukController::class, 'arsip'])->middleware('jwt:produk:kelola');

    // Riwayat pesanan: dibaca kasir & pemilik (kasir perlu untuk serah-terima).
    Route::get('/pesanan', [PesananController::class, 'index'])->middleware('jwt');
    Route::get('/pesanan/{kode}/status', [PesananController::class, 'status'])->middleware('jwt');

    // Titik Integrasi 1: WhatsApp -> POS (REST / RPC), dipanggil service account whatsapp-gateway.
    Route::post('/pesanan-whatsapp', [PesananController::class, 'whatsapp'])->middleware('jwt:pesanan:whatsapp');

    // Titik Integrasi 2: POS -> Inventory (asynchronous messaging), dipanggil kasir lewat ui-warung.
    Route::post('/penjualan', [PesananController::class, 'kasir'])->middleware('jwt:penjualan:tulis');

    // Tahap 1: serah-terima pesanan. Reservasi WhatsApp diselesaikan saat diserahkan,
    // dilepas saat dibatalkan.
    Route::post('/pesanan/{kode}/serahkan', [PesananController::class, 'serahkan'])->middleware('jwt:pesanan:serah');
    Route::post('/pesanan/{kode}/batalkan', [PesananController::class, 'batalkan'])->middleware('jwt:pesanan:serah');

    // Tahap 3: piutang pelanggan (ledger pembayaran terpisah dari penjualan).
    Route::get('/piutang', [PiutangController::class, 'index'])->middleware('jwt:piutang:baca');
    // Perbaikan Desember (C1): harus dideklarasikan sebelum /piutang/{kode}.
    Route::get('/piutang/pembayaran', [PiutangController::class, 'pembayaran'])->middleware('jwt:piutang:baca');
    Route::get('/piutang/pelanggan', [PiutangController::class, 'pelanggan'])->middleware('jwt:piutang:baca');
    Route::get('/piutang/{kode}', [PiutangController::class, 'show'])->middleware('jwt:piutang:baca');
    Route::post('/piutang/{kode}/bayar', [PiutangController::class, 'bayar'])->middleware('jwt:piutang:bayar');

    // Perbaikan Desember (C2): identitas pelanggan untuk transaksi utang.
    Route::get('/pelanggan', [PelangganController::class, 'index'])->middleware('jwt:piutang:baca');
    Route::get('/pelanggan/{kode}', [PelangganController::class, 'show'])->middleware('jwt:piutang:baca');
    Route::post('/pelanggan', [PelangganController::class, 'store'])->middleware('jwt:penjualan:tulis');

    // Tahap 3: shift dan tutup kasir.
    Route::get('/shift', [ShiftKasirController::class, 'index'])->middleware('jwt:kasir:shift');
    Route::get('/shift/aktif', [ShiftKasirController::class, 'aktif'])->middleware('jwt:kasir:shift');
    Route::post('/shift/buka', [ShiftKasirController::class, 'buka'])->middleware('jwt:kasir:shift');
    Route::post('/shift/{nomor}/tutup', [ShiftKasirController::class, 'tutup'])->middleware('jwt:kasir:shift');
    Route::post('/shift/{nomor}/setujui', [ShiftKasirController::class, 'setujui'])->middleware('jwt:kasir:approve');
    Route::post('/pengeluaran-kas', [ShiftKasirController::class, 'pengeluaran'])->middleware('jwt:kasir:shift');

    // Tahap 5: audit aktivitas (khusus pemilik).
    Route::get('/audit', [AuditController::class, 'index'])->middleware('jwt:audit:baca');

    // Perbaikan Desember (6): pemilik mengelola akun pegawai.
    Route::get('/akun', [AkunController::class, 'index'])->middleware('jwt:akun:kelola');
    Route::put('/akun/{id}', [AkunController::class, 'update'])->middleware('jwt:akun:kelola');
});

// Tahap 4: webhook WhatsApp dipanggil gateway/provider (bukan pengguna),
// diamankan dengan tanda tangan HMAC, bukan JWT.
Route::prefix('v1')->group(function () {
    Route::get('/webhook/whatsapp', [WebhookWhatsappController::class, 'verifikasi']);
    Route::post('/webhook/whatsapp', [WebhookWhatsappController::class, 'terima'])->middleware('throttle:60,1');
});
