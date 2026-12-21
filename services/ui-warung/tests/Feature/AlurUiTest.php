<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as PermintaanHttp;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SesiPengguna;
use Tests\TestCase;

/**
 * Checkpoint 2 (B, C, D) — menu per peran, UI memanggil API dengan Bearer token,
 * 403 dari API tampil sebagai "Akses ditolak", galat (stok kurang, token kedaluwarsa) tampil jelas.
 */
class AlurUiTest extends TestCase
{
    use SesiPengguna;

    protected function setUp(): void
    {
        parent::setUp();
        // Perbaikan E2: halaman kasir memeriksa shift; anggap shift sedang terbuka.
        Http::fake([
            '*/api/v1/shift/aktif' => Http::response(['data' => ['shift' => ['nomor' => 'SHIFT-UJI']]]),
            '*/api/v1/kode-berikut' => Http::response(['data' => ['produk' => 'BRG-001', 'trf' => 'TRF-001', 'kul' => 'KUL-001', 'opn' => 'OPN-001', 'ret' => 'RET-001', 'pay' => 'PAY-001', 'shift' => 'SHIFT-001']]),
        ]);
    }

    private function katalog(): array
    {
        return ['data' => [
            ['sku' => 'BRG-001', 'nama' => 'Beras Ramas 5 kg', 'harga' => 72000, 'stok' => 18],
            ['sku' => 'BRG-002', 'nama' => 'Minyak Goreng 1 L', 'harga' => 18000, 'stok' => 2],
        ]];
    }

    // --- Menu sesuai peran ------------------------------------------------------

    public function test_kasir_melihat_menu_pos_tetapi_tidak_melihat_menu_pemilik(): void
    {
        Http::fake(['*/api/v1/produk' => Http::response($this->katalog())]);

        $this->masukSebagaiKasir()->get('/pos')
            ->assertOk()
            ->assertSee('POS Kasir')
            ->assertSee('Beras Ramas 5 kg')
            ->assertDontSee('Buku Transaksi')
            ->assertDontSee('Kelola Barang');
    }

    public function test_pemilik_melihat_menu_pemilik_tetapi_tidak_melihat_pos(): void
    {
        Http::fake(['*/api/v1/transaksi*' => Http::response(['data' => [], 'ringkasan' => ['jumlah_transaksi' => 0, 'total' => 0, 'total_tunai' => 0, 'total_utang' => 0]])]);

        $this->masukSebagaiPemilik()->get('/buku')
            ->assertOk()
            ->assertSee('Buku Transaksi')
            ->assertSee('Kelola Barang')
            ->assertDontSee('POS Kasir');
    }

    // --- UI memakai API dengan Bearer token --------------------------------------

    public function test_pos_mengambil_katalog_dari_api_kasir_dengan_bearer_token(): void
    {
        Http::fake(['*/api/v1/produk' => Http::response($this->katalog())]);

        $this->masukSebagaiKasir()->get('/pos')->assertOk();

        Http::assertSent(fn (PermintaanHttp $r) => $r->url() === 'http://host.docker.internal:8082/api/v1/produk'
            && $r->hasHeader('Authorization', 'Bearer token-kasir'));
    }

    public function test_transaksi_pos_dikirim_ke_api_dan_struk_ditampilkan(): void
    {
        Http::fake([
            '*/api/v1/penjualan' => Http::response([
                'status' => 'dikonfirmasi', 'kode' => 'POS-0007', 'sumber' => 'kasir', 'metode_bayar' => 'tunai',
                'pelanggan' => null, 'dicatat_oleh' => 'kasir1', 'total' => 162000,
                'items' => [['sku' => 'BRG-001', 'jumlah' => 2, 'harga' => 72000, 'subtotal' => 144000], ['sku' => 'BRG-002', 'jumlah' => 1, 'harga' => 18000, 'subtotal' => 18000]],
            ], 201),
            '*/api/v1/produk' => Http::response($this->katalog()),
        ]);

        $this->masukSebagaiKasir()->post('/pos', [
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRG-001', 'jumlah' => 2], ['sku' => 'BRG-002', 'jumlah' => 1]],
        ])->assertRedirect('/pos');

        Http::assertSent(fn (PermintaanHttp $r) => $r->method() === 'POST'
            && str_ends_with($r->url(), '/api/v1/penjualan')
            && $r->hasHeader('Authorization', 'Bearer token-kasir')
            && $r['items'] === [['sku' => 'BRG-001', 'jumlah' => 2], ['sku' => 'BRG-002', 'jumlah' => 1]]);

        $this->get('/pos')->assertSee('Transaksi POS-0007 tersimpan')->assertSee('Rp162.000');
    }

    public function test_stok_kurang_tampil_jelas_di_pos(): void
    {
        Http::fake([
            '*/api/v1/penjualan' => Http::response([
                'type' => 'urn:warung-kelontong:masalah:stok-rak-kasir-kurang', 'title' => 'Stok Rak di Kasir Tidak Cukup',
                'status' => 409, 'detail' => 'Stok rak di kasir tidak mencukupi untuk memenuhi pesanan ini.',
                'sisa_stok' => [['sku' => 'BRG-002', 'stok_kasir' => 2, 'diminta' => 5]],
            ], 409, ['Content-Type' => 'application/problem+json']),
            '*/api/v1/produk' => Http::response($this->katalog()),
        ]);

        $this->masukSebagaiKasir()->post('/pos', ['metode_bayar' => 'tunai', 'items' => [['sku' => 'BRG-002', 'jumlah' => 5]]])
            ->assertRedirect('/pos');

        $this->get('/pos')
            ->assertSee('Stok Rak di Kasir Tidak Cukup')
            ->assertSee('diminta 5', false)
            ->assertSee('HTTP 409');
    }

    public function test_pos_menampilkan_stok_rak_dari_layanan_inventori(): void
    {
        Http::fake([
            '*/api/v1/produk' => Http::response($this->katalog()),
            '*/api/v1/stok*' => Http::response(['data' => [
                ['sku' => 'BRG-001', 'nama' => 'Beras', 'lokasi' => 'rak', 'jumlah' => 4, 'direservasi' => 0, 'tersedia' => 4, 'kapasitas' => 50, 'stok_minimum' => 2],
            ]]),
            '*/api/v1/shift/aktif' => Http::response(['data' => ['shift' => ['nomor' => 'SHIFT-UJI']]]),
        ]);

        // Katalog lokal menyebut 18, tetapi layanan inventori (sumber kebenaran) menyebut 4.
        $this->masukSebagaiKasir()->get('/pos')
            ->assertOk()
            ->assertSee('stok 4')
            ->assertSee('data-ikon="beras"', false)
            ->assertDontSee('stok 18');
    }

    public function test_pos_menampilkan_foto_produk_bila_ada(): void
    {
        Http::fake([
            '*/api/v1/produk' => Http::response(['data' => [
                ['sku' => 'BRG-001', 'nama' => 'Beras Ramas 5 kg', 'harga' => 72000, 'stok' => 18, 'gambar' => 'gambar-produk/beras.jpg'],
            ]]),
            '*/api/v1/stok*' => Http::response(['data' => [
                ['sku' => 'BRG-001', 'nama' => 'Beras Ramas 5 kg', 'lokasi' => 'rak', 'jumlah' => 18, 'direservasi' => 0, 'tersedia' => 18, 'kapasitas' => 100],
            ]]),
            '*/api/v1/shift/aktif' => Http::response(['data' => ['shift' => ['nomor' => 'SHIFT-UJI']]]),
        ]);

        $this->masukSebagaiKasir()->get('/pos')
            ->assertOk()
            ->assertSee('http://localhost:8082/gambar-produk/beras.jpg')
            ->assertDontSee('data-ikon="beras"', false);
    }

    public function test_pemilik_mengunggah_foto_produk(): void
    {
        Http::fake(['*/api/v1/produk/BRG-001/gambar' => Http::response(['data' => ['sku' => 'BRG-001', 'gambar' => 'gambar-produk/baru.png']])]);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $berkas = \Illuminate\Http\UploadedFile::fake()->createWithContent('foto.png', $png);

        $this->masukSebagaiPemilik()->post('/produk/BRG-001/gambar', ['gambar' => $berkas])
            ->assertRedirect('/produk')
            ->assertSessionHas('sukses');

        Http::assertSent(fn (PermintaanHttp $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/api/v1/produk/BRG-001/gambar'));
    }

    public function test_kasbon_tanpa_pelanggan_dipilih_ditolak_di_ui(): void
    {
        $this->masukSebagaiKasir()->post('/pos', ['metode_bayar' => 'utang', 'items' => [['sku' => 'BRG-001', 'jumlah' => 1]]])
            ->assertSessionHasErrors('pelanggan');

        Http::assertNotSent(fn (PermintaanHttp $r) => str_contains($r->url(), '/api/v1/penjualan'));
    }

    // --- Token kedaluwarsa (401) --------------------------------------------------

    public function test_token_kedaluwarsa_menghapus_sesi_dan_menampilkan_pesan_jelas(): void
    {
        Http::fake(['*/api/v1/produk' => Http::response([
            'type' => 'urn:warung-kelontong:masalah:token-tidak-valid', 'title' => 'Token Tidak Valid', 'status' => 401, 'detail' => 'Expired token',
        ], 401, ['WWW-Authenticate' => 'Bearer error="invalid_token"'])]);

        $this->masukSebagaiKasir()->get('/pos')->assertRedirect('/login');

        $this->assertNull(session('oidc.access_token'));
        $this->get('/login')
            ->assertSee('access token sudah kedaluwarsa')
            ->assertSee('HTTP 401 dari API: Expired token');
    }

    // --- Akses tanpa hak (403) dari API ----------------------------------------------

    public function test_kasir_membuka_buku_lewat_url_ditolak_api_dengan_403(): void
    {
        Http::fake(['*/api/v1/transaksi*' => Http::response([
            'type' => 'urn:warung-kelontong:masalah:izin-tidak-cukup', 'title' => 'Izin Tidak Cukup', 'status' => 403,
            'detail' => 'Operasi ini membutuhkan scope buku:baca. Peran Anda tidak memilikinya.',
        ], 403, ['WWW-Authenticate' => 'Bearer error="insufficient_scope", scope="buku:baca"'])]);

        $this->masukSebagaiKasir()->get('/buku')
            ->assertStatus(403)
            ->assertSee('Akses ditolak')
            ->assertSee('membutuhkan scope buku:baca')
            ->assertSee('insufficient_scope', false);

        // UI tidak memutuskan sendiri: permintaan tetap dikirim, dan API yang menolak.
        Http::assertSent(fn (PermintaanHttp $r) => str_contains($r->url(), '/api/v1/transaksi')
            && $r->hasHeader('Authorization', 'Bearer token-kasir'));
    }

    // --- Buku transaksi ----------------------------------------------------------------

    public function test_buku_transaksi_menampilkan_data_dari_layanan_pembukuan_dengan_filter_tanggal(): void
    {
        Http::fake(['*/api/v1/transaksi*' => Http::response([
            'data' => [[
                'kode' => 'POS-0007', 'id_event' => 'e5350b44', 'sumber' => 'kasir', 'metode_bayar' => 'tunai',
                'pelanggan' => null, 'dicatat_oleh' => 'kasir1', 'jumlah_item' => 3, 'total' => 162000,
                'terjadi_pada' => '2026-11-26T10:15:00+07:00',
            ]],
            'ringkasan' => ['jumlah_transaksi' => 1, 'total' => 162000, 'total_tunai' => 162000, 'total_utang' => 0],
        ])]);

        $this->masukSebagaiPemilik()->get('/buku?dari=2026-11-26&sampai=2026-11-26')
            ->assertOk()
            ->assertSee('POS-0007')
            ->assertSee('kasir1')
            ->assertSee('Rp162.000')
            ->assertSee('26 Nov 2026, 10.15');

        Http::assertSent(fn (PermintaanHttp $r) => str_starts_with($r->url(), 'http://host.docker.internal:8081/api/v1/transaksi?')
            && $r['dari'] === '2026-11-26' && $r['sampai'] === '2026-11-26'
            && $r->hasHeader('Authorization', 'Bearer token-pemilik'));
    }

    public function test_detail_transaksi_yang_belum_tercatat_menampilkan_penjelasan(): void
    {
        Http::fake(['*/api/v1/transaksi/POS-0099' => Http::response([
            'type' => 'urn:warung-kelontong:masalah:tidak-ditemukan', 'title' => 'Sumber Daya Tidak Ditemukan', 'status' => 404,
            'detail' => 'Transaksi POS-0099 belum tercatat di buku.',
        ], 404)]);

        $this->masukSebagaiPemilik()->get('/buku/POS-0099')->assertOk()->assertSee('belum tercatat di buku');
    }

    // --- Lain-lain ---------------------------------------------------------------------

    public function test_layanan_mati_menampilkan_halaman_layanan_tidak_tersedia(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Connection refused'));

        $this->masukSebagaiPemilik()->get('/stok-gudang')->assertStatus(503)->assertSee('Layanan gudang tidak dapat dihubungi');
    }

    public function test_pemilik_menambah_barang_lewat_api_kasir(): void
    {
        Http::fake([
            '*/api/v1/produk' => Http::response(['data' => ['sku' => 'BRG-010', 'nama' => 'Gula Pasir 1 kg', 'harga' => 17000, 'stok' => 12]], 201),
        ]);

        $this->masukSebagaiPemilik()->post('/produk', ['sku' => 'brg-010', 'nama' => 'Gula Pasir 1 kg', 'harga' => 17000])
            ->assertRedirect('/produk')
            ->assertSessionHas('sukses');

        // SKU tidak lagi dikirim UI: dibuat otomatis oleh layanan kasir (perbaikan A1).
        Http::assertSent(fn (PermintaanHttp $r) => $r->method() === 'POST'
            && $r['nama'] === 'Gula Pasir 1 kg'
            && ! isset($r['sku'])
            && ! isset($r['stok'])
            && $r->hasHeader('Authorization', 'Bearer token-pemilik'));
    }
}
