<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as PermintaanHttp;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SesiPengguna;
use Tests\TestCase;

/** Uji asap halaman Desember: piutang, kulakan, shift, laporan, pengawasan, audit. */
class HalamanBaruTest extends TestCase
{
    use SesiPengguna;

    private function fake(array $tambahan = []): void
    {
        Http::fake($tambahan + [
            '*/api/v1/shift/aktif' => Http::response(['data' => [
                'shift' => ['nomor' => 'SHIFT-UJI', 'modal_awal' => 100000],
                'penjualan_tunai' => 50000, 'pembayaran_piutang' => 30000,
                'pengeluaran' => 20000, 'kas_diharapkan' => 160000,
            ]]),
            '*/api/v1/kode-berikut' => Http::response(['data' => [
                'produk' => 'BRG-001', 'trf' => 'TRF-001', 'kul' => 'KUL-001', 'opn' => 'OPN-001',
                'ret' => 'RET-001', 'pay' => 'PAY-001', 'shift' => 'SHIFT-001',
            ]]),
            '*/api/v1/piutang/pembayaran*' => Http::response(['data' => [[
                'kode' => 'PAY-AAA', 'pesanan_kode' => 'POS-0001', 'pelanggan' => 'Pak Udin', 'pelanggan_kode' => 'CUST-0001',
                'jumlah' => 50000, 'diterima_oleh' => 'kasir1', 'catatan' => null, 'tanggal' => '2026-12-11T10:00:00+07:00',
            ]], 'ringkasan' => ['jumlah_pembayaran' => 1, 'total' => 50000]]),
            '*/api/v1/piutang/pelanggan*' => Http::response([
                'data' => [[
                    'pelanggan_kode' => 'CUST-0001', 'pelanggan' => 'Pak Udin', 'telepon' => '0811',
                    'jumlah_transaksi' => 2, 'total_hutang' => 180000, 'total_dibayar' => 50000, 'sisa' => 130000,
                ]],
                'ringkasan' => ['jumlah_pelanggan' => 1, 'total_sisa_hutang' => 130000],
            ]),
            '*/api/v1/piutang' => Http::response(['data' => [
                [
                    'kode' => 'POS-0001', 'pelanggan' => 'Pak Udin', 'pelanggan_kode' => 'CUST-0001',
                    'tanggal' => '2026-12-01T10:00:00+07:00',
                    'total_transaksi' => 150000, 'total_dibayar' => 50000, 'sisa' => 100000, 'status' => 'sebagian',
                ],
                [
                    'kode' => 'POS-0002', 'pelanggan' => 'Bu Ani', 'pelanggan_kode' => 'CUST-0002',
                    'tanggal' => '2026-12-02T10:00:00+07:00',
                    'total_transaksi' => 80000, 'total_dibayar' => 0, 'sisa' => 80000, 'status' => 'belum-dibayar',
                ],
                [
                    'kode' => 'POS-0003', 'pelanggan' => 'Pak Udin', 'pelanggan_kode' => 'CUST-0001',
                    'tanggal' => '2026-12-03T10:00:00+07:00',
                    'total_transaksi' => 30000, 'total_dibayar' => 0, 'sisa' => 30000, 'status' => 'belum-dibayar',
                ],
            ]]),
            '*/api/v1/kulakan' => Http::response(['data' => [[
                'nomor' => 'KUL-0001', 'pemasok' => 'CV Sumber Rejeki', 'tanggal' => '2026-12-10',
                'nomor_faktur' => 'FJ-1', 'bukti_nota' => null, 'total' => 500000, 'status' => 'draft',
            ]]]),
            '*/api/v1/shift' => Http::response(['data' => [[
                'nomor' => 'SHIFT-0001', 'status' => 'ditutup', 'dibuka_pada' => '2026-12-11T08:00:00+07:00',
                'modal_awal' => 100000, 'kas_diharapkan' => 250000, 'kas_fisik' => 245000,
                'selisih' => -5000, 'disetujui_oleh' => null,
            ]]]),
            '*/api/v1/laporan/keuangan*' => Http::response(['data' => [
                'penjualan' => ['jumlah_transaksi' => 2, 'total' => 200000, 'tunai' => 150000, 'utang' => 50000],
                'pembayaran_piutang' => ['jumlah_pembayaran' => 1, 'total' => 50000],
                'kas_masuk_estimasi' => 200000,
            ]]),
            '*/api/v1/laporan/persediaan' => Http::response(['data' => [
                'items' => [], 'total_nilai_persediaan' => 1000000, 'item_di_bawah_minimum' => ['BRG-003'],
            ]]),
            '*/api/v1/laporan/pembelian*' => Http::response(['data' => [
                'pembelian' => [], 'jumlah_nota' => 0, 'total_pembelian' => 0,
            ]]),
            '*/api/v1/laporan/rincian*' => Http::response(['data' => [
                'rincian' => [], 'ringkasan' => ['jumlah_baris' => 0, 'total_penjualan' => 0, 'total_pembayaran_piutang' => 0],
            ]]),
            '*/api/v1/mutasi*' => Http::response(['data' => []]),
            '*/api/v1/stok' => Http::response(['data' => [
                ['sku' => 'BRG-001', 'nama' => 'Beras', 'lokasi' => 'gudang', 'jumlah' => 10, 'direservasi' => 0, 'tersedia' => 10, 'stok_minimum' => 2, 'kritis' => false],
            ]]),
            '*/api/v1/audit*' => Http::response(['data' => [[
                'pengguna' => 'pemilik1', 'aktivitas' => 'stok.transfer', 'hasil' => 'berhasil',
                'status_http' => 201, 'terjadi_pada' => '2026-12-11T09:00:00+07:00',
                'data_sebelum' => ['jumlah' => 5], 'data_sesudah' => ['jumlah' => 7], 'referensi' => 'stok/BRG-001',
            ]]]),
            '*/api/v1/peringatan' => Http::response(['data' => []]),
            '*/api/v1/opname' => Http::response(['data' => [[
                'nomor' => 'OPN-0001', 'lokasi' => 'rak', 'status' => 'disetujui', 'items_count' => 2,
            ]]]),
                    ]);
    }

    public function test_halaman_piutang_kulakan_shift_dan_laporan_tampil(): void
    {
        $this->fake();

        $this->masukSebagaiPemilik()->get('/piutang')->assertOk()
            ->assertSee('Pak Udin')->assertSee('Rp100.000')->assertSee('PAY-AAA')
            // Total hutang pelanggan diakumulasi (bukan jumlah pesanan).
            ->assertSee('Ringkasan Hutang per Pelanggan')->assertSee('Rp130.000')
            // Setiap baris harus punya id unik agar isian uang tidak saling menimpa.
            ->assertSee('uang-jumlah-POS-0001')->assertSee('uang-jumlah-POS-0002');
        $this->masukSebagaiPemilik()->get('/kulakan')->assertOk()->assertSee('CV Sumber Rejeki')->assertSee('KUL-0001');
        $this->masukSebagaiPemilik()->get('/shift')->assertOk()->assertSee('SHIFT-0001')->assertSee('Rp250.000');
        $this->masukSebagaiPemilik()->get('/laporan')->assertOk()->assertSee('Rp1.000.000')->assertSee('BRG-003');
    }

    public function test_pemilik_melihat_opname_di_pengawasan(): void
    {
        $this->fake();

        $this->masukSebagaiPemilik()->get('/pengawasan')
            ->assertOk()
            ->assertSee('Stock Opname')
            ->assertSee('OPN-0001');
    }

    public function test_kasir_melihat_pengawasan_tanpa_memanggil_audit(): void
    {
        $this->fake();

        $this->masukSebagaiKasir()->get('/pengawasan')
            ->assertOk()
            ->assertDontSee('Audit Layanan')
            ->assertSee('OPN-0001');

        Http::assertNotSent(fn (PermintaanHttp $r) => str_contains($r->url(), '/api/v1/audit'));
    }

    public function test_halaman_audit_khusus_pemilik(): void
    {
        $this->fake();

        $this->masukSebagaiPemilik()->get('/audit')
            ->assertOk()
            ->assertSee('Audit Layanan Kasir')
            ->assertSee('Audit Layanan Inventori')
            ->assertSee('Transfer gudang ke rak');
    }


    public function test_pos_kasir_diarahkan_ke_halaman_shift_bila_belum_buka_shift(): void
    {
        Http::fake([
            '*/api/v1/shift/aktif' => Http::response(['data' => null]),
            '*/api/v1/shift' => Http::response(['data' => []]),
        ]);

        $this->masukSebagaiKasir()->get('/pos')->assertRedirect('/shift');
    }

    public function test_halaman_pesanan_hanya_menampilkan_pesanan_whatsapp(): void
    {
        $this->fake(['*/api/v1/pesanan*' => function ($request) {
            $semua = [
                ['kode' => 'WA-001', 'sumber' => 'whatsapp', 'pelanggan' => '628111', 'metode_bayar' => 'tunai',
                    'status' => 'dikonfirmasi', 'total' => 72000, 'terjadi_pada' => '2026-12-14T10:00:00+07:00',
                    'dicatat_oleh' => 'klien:whatsapp-gateway', 'items' => []],
                ['kode' => 'POS-009', 'sumber' => 'kasir', 'pelanggan' => null, 'metode_bayar' => 'tunai',
                    'status' => 'dikonfirmasi', 'total' => 5000, 'terjadi_pada' => '2026-12-14T10:05:00+07:00',
                    'dicatat_oleh' => 'kasir1', 'items' => []],
            ];

            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $q);
            $sumber = $q['sumber'] ?? null;

            return Http::response(['data' => $sumber ? array_values(array_filter($semua, fn ($x) => $x['sumber'] === $sumber)) : $semua]);
        }]);

        $this->masukSebagaiKasir()->get('/pesanan')
            ->assertOk()
            ->assertSee('WA-001')
            ->assertDontSee('POS-009')
            ->assertSee('Serahkan / Sudah Diambil');

        Http::assertSent(fn (PermintaanHttp $r) => str_contains($r->url(), '/api/v1/pesanan')
            && str_contains($r->url(), 'sumber=whatsapp'));
    }

    public function test_serah_terima_pesanan_memanggil_api(): void
    {
        $this->fake(['*/api/v1/pesanan/WA-001/serahkan' => Http::response(['data' => ['kode' => 'WA-001', 'status' => 'diserahkan']])]);

        $this->masukSebagaiKasir()->post('/pesanan/WA-001/serahkan')
            ->assertRedirect('/pesanan')
            ->assertSessionHas('sukses');

        Http::assertSent(fn (PermintaanHttp $r) => $r->method() === 'POST'
            && str_ends_with($r->url(), '/api/v1/pesanan/WA-001/serahkan'));
    }
}
