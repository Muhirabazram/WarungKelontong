<?php

use App\Http\Controllers\AkunController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BukuController;
use App\Http\Controllers\KulakanController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\PiutangController;
use App\Http\Controllers\PengawasanController;
use App\Http\Controllers\PesananController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProdukController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StokController;
use App\Support\Pengguna;
use Illuminate\Support\Facades\Route;

// --- Login & logout (Keycloak, Authorization Code + PKCE) --------------------
Route::get('/login', [AuthController::class, 'halamanLogin'])->name('login');
Route::post('/login', [AuthController::class, 'mulai'])->name('login.mulai');
Route::get('/auth/callback', [AuthController::class, 'callback'])->name('login.callback');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// --- Halaman aplikasi: wajib login ------------------------------------------
// Halaman TIDAK memeriksa peran sendiri: menu disembunyikan sesuai peran,
// tetapi bila halaman dibuka langsung lewat URL, API layanan yang menolak (403).
Route::middleware('masuk')->group(function () {
    Route::get('/', fn () => redirect(Pengguna::beranda()))->name('beranda');

    Route::get('/pos', [PosController::class, 'index'])->middleware('wajib-shift')->name('pos');    Route::post('/pos', [PosController::class, 'simpan'])->middleware('wajib-shift')->name('pos.simpan');
    Route::post('/pos/pelanggan', [PosController::class, 'pelanggan'])->name('pos.pelanggan');
    Route::post('/pos/pelanggan/lupakan', [PosController::class, 'lupakanPelanggan'])->name('pos.lupakan');

    // Serah terima pesanan (konfirmasi pelanggan sudah mengambil barang).
    Route::get('/pesanan', [PesananController::class, 'index'])->name('pesanan.index');
    Route::post('/pesanan/{kode}/serahkan', [PesananController::class, 'serahkan'])->name('pesanan.serahkan');
    Route::post('/pesanan/{kode}/batalkan', [PesananController::class, 'batalkan'])->name('pesanan.batalkan');

    Route::get('/buku', [BukuController::class, 'index'])->name('buku.index');
    Route::get('/buku/{kode}', [BukuController::class, 'show'])->name('buku.show');

    Route::get('/produk', [ProdukController::class, 'index'])->name('produk.index');
    Route::post('/produk', [ProdukController::class, 'simpan'])->name('produk.simpan');
    Route::put('/produk/{sku}', [ProdukController::class, 'ubah'])->name('produk.ubah');
    Route::delete('/produk/{sku}', [ProdukController::class, 'arsip'])->name('produk.arsip');
    Route::post('/produk/{sku}/gambar', [ProdukController::class, 'unggahGambar'])->name('produk.gambar');
    Route::delete('/produk/{sku}/gambar', [ProdukController::class, 'hapusGambar'])->name('produk.gambar.hapus');

    Route::get('/stok-gudang', [StokController::class, 'index'])->middleware('wajib-shift')->name('stok.index');
    Route::post('/stok-gudang/transfer', [StokController::class, 'transfer'])->name('stok.transfer');
    Route::put('/stok-gudang/{sku}/batas-aman', [StokController::class, 'batasAman'])->name('stok.batas-aman');
    Route::put('/stok-gudang/{sku}/kapasitas', [StokController::class, 'kapasitas'])->name('stok.kapasitas');

    // Tahap 3: keuangan.
    Route::get('/piutang', [PiutangController::class, 'index'])->middleware('wajib-shift')->name('piutang.index');
    Route::post('/piutang/{kode}/bayar', [PiutangController::class, 'bayar'])->name('piutang.bayar');
    Route::get('/kulakan', [KulakanController::class, 'index'])->name('kulakan.index');
    Route::post('/kulakan', [KulakanController::class, 'simpan'])->name('kulakan.simpan');
    Route::post('/kulakan/{nomor}/sahkan', [KulakanController::class, 'sahkan'])->name('kulakan.sahkan');
    Route::get('/shift', [ShiftController::class, 'index'])->name('shift.index');
    Route::post('/shift/buka', [ShiftController::class, 'buka'])->name('shift.buka');
    Route::post('/shift/{nomor}/tutup', [ShiftController::class, 'tutup'])->name('shift.tutup');
    Route::post('/shift/{nomor}/setujui', [ShiftController::class, 'setujui'])->name('shift.setujui');
    Route::post('/pengeluaran-kas', [ShiftController::class, 'pengeluaran'])->name('pengeluaran.simpan');
    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');

    // Tahap 5: pengawasan, opname, retur.
    Route::get('/pengawasan', [PengawasanController::class, 'index'])->name('pengawasan.index');
    Route::post('/pengawasan/opname', [PengawasanController::class, 'opnameBuat'])->name('pengawasan.opname.buat');
    Route::put('/pengawasan/opname/{nomor}/hitung', [PengawasanController::class, 'opnameHitung'])->name('pengawasan.opname.hitung');
    Route::post('/pengawasan/opname/{nomor}/kirim', [PengawasanController::class, 'opnameKirim'])->name('pengawasan.opname.kirim');
    Route::post('/pengawasan/opname/{nomor}/setujui', [PengawasanController::class, 'opnameSetujui'])->name('pengawasan.opname.setujui');
    Route::post('/pengawasan/opname/{nomor}/tolak', [PengawasanController::class, 'opnameTolak'])->name('pengawasan.opname.tolak');

    // Audit aktivitas: khusus pemilik.
    Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');

    Route::get('/akun', [AkunController::class, 'index'])->name('akun');
    Route::put('/akun/{id}', [AkunController::class, 'update'])->name('akun.ubah');
});
