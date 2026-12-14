<?php

namespace Tests\Feature;

use App\Gudang\Inventori;
use App\Models\AuditLog;
use App\Models\Opname;
use App\Models\Stok;
use App\Models\StokMovemen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Http\Middleware\VerifikasiJwt;
use Tests\TestCase;

/** Perbaikan Desember (F): opname sederhana per lokasi dan audit. */
class PengawasanTahap5Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifikasiJwt::class);

        Stok::create(['sku' => 'BRG-001', 'lokasi' => 'gudang', 'nama' => 'Beras', 'jumlah' => 10, 'stok_minimum' => 5]);
        Stok::create(['sku' => 'BRG-001', 'lokasi' => 'rak', 'nama' => 'Beras', 'jumlah' => 5, 'direservasi' => 0, 'stok_minimum' => 0]);
    }

    private function rak(): Stok
    {
        return Stok::where('sku', 'BRG-001')->where('lokasi', 'rak')->sole();
    }

    private function gudang(): Stok
    {
        return Stok::where('sku', 'BRG-001')->where('lokasi', 'gudang')->sole();
    }

    // --- Audit -----------------------------------------------------------------

    public function test_audit_tercatat_saat_stok_diubah_dan_dapat_dibaca_pemilik(): void
    {
        $this->postJson('/api/v1/stok/transfer', ['sku' => 'BRG-001', 'jumlah' => 2, 'referensi' => 'TRF-AUDIT-1'])
            ->assertCreated();

        $audit = AuditLog::where('aktivitas', 'stok.transfer')->sole();
        $this->assertSame('berhasil', $audit->hasil);

        $this->getJson('/api/v1/audit')->assertOk()->assertJsonPath('data.0.aktivitas', 'stok.transfer');
    }

    public function test_mutasi_menyimpan_saldo_sebelum_dan_sesudah(): void
    {
        $this->postJson('/api/v1/stok/transfer', ['sku' => 'BRG-001', 'jumlah' => 2, 'referensi' => 'TRF-AUDIT-2'])
            ->assertCreated();

        $rak = StokMovemen::where('lokasi', 'rak')->sole();
        $this->assertSame(5, $rak->saldo_sebelum);
        $this->assertSame(7, $rak->saldo_sesudah);
    }

    // --- Stock opname ----------------------------------------------------------

    public function test_opname_hanya_memotret_lokasi_yang_dipilih(): void
    {
        $nomor = $this->postJson('/api/v1/opname', ['lokasi' => 'rak'])->assertCreated()->json('data.nomor');

        $items = Opname::where('nomor', $nomor)->sole()->items;
        $this->assertCount(1, $items);
        $this->assertSame('rak', $items->first()->lokasi);
    }

    public function test_opname_menghitung_selisih_dan_menunggu(): void
    {
        $nomor = $this->postJson('/api/v1/opname', ['lokasi' => 'rak'])->assertCreated()->json('data.nomor');

        // Selisih tanpa alasan ditolak.
        $this->putJson("/api/v1/opname/{$nomor}/hitung", ['items' => [
            ['sku' => 'BRG-001', 'stok_fisik' => 3],
        ]])->assertStatus(409);

        $this->putJson("/api/v1/opname/{$nomor}/hitung", ['items' => [
            ['sku' => 'BRG-001', 'stok_fisik' => 3, 'alasan' => 'Pecah 2'],
        ]])->assertOk()->assertJsonPath('data.status', 'dihitung')
            ->assertJsonPath('data.items.0.selisih', -2);

        // Belum boleh disetujui sebelum dikirim.
        $this->postJson("/api/v1/opname/{$nomor}/setujui")->assertStatus(409);

        $this->postJson("/api/v1/opname/{$nomor}/kirim")
            ->assertOk()->assertJsonPath('data.status', 'menunggu');

        // Stok belum berubah.
        $this->assertSame(5, $this->rak()->jumlah);

        $this->postJson("/api/v1/opname/{$nomor}/setujui")
            ->assertOk()->assertJsonPath('data.status', 'disetujui');

        $this->assertSame(3, $this->rak()->jumlah);
        $this->assertSame('penyesuaian', StokMovemen::where('lokasi', 'rak')->sole()->jenis);
    }

    public function test_opname_ditolak_tidak_mengubah_stok(): void
    {
        $nomor = $this->postJson('/api/v1/opname', ['lokasi' => 'rak'])->assertCreated()->json('data.nomor');
        $this->putJson("/api/v1/opname/{$nomor}/hitung", ['items' => [
            ['sku' => 'BRG-001', 'stok_fisik' => 1, 'alasan' => 'Ragu'],
        ]])->assertOk();
        $this->postJson("/api/v1/opname/{$nomor}/kirim")->assertOk();

        $this->postJson("/api/v1/opname/{$nomor}/tolak", ['catatan' => 'Hitung ulang'])
            ->assertOk()->assertJsonPath('data.status', 'ditolak');

        $this->assertSame(5, $this->rak()->jumlah);
        $this->assertSame(0, StokMovemen::count());
    }

    public function test_opname_ditolak_bila_stok_berubah_selama_pemeriksaan(): void
    {
        $nomor = $this->postJson('/api/v1/opname', ['lokasi' => 'rak'])->assertCreated()->json('data.nomor');
        $this->putJson("/api/v1/opname/{$nomor}/hitung", ['items' => [
            ['sku' => 'BRG-001', 'stok_fisik' => 4, 'alasan' => 'Hitung'],
        ]])->assertOk();
        $this->postJson("/api/v1/opname/{$nomor}/kirim")->assertOk();

        // Ada penjualan setelah hitungan.
        app(Inventori::class)->alokasi('POS-SELA', [['sku' => 'BRG-001', 'jumlah' => 1]], 'pos', null, null);

        $this->postJson("/api/v1/opname/{$nomor}/setujui")
            ->assertStatus(409)
            ->assertJsonPath('type', 'urn:warung-kelontong:masalah:opname-stok-berubah');

        $this->assertSame(4, $this->rak()->jumlah, 'Stok hanya berubah karena penjualan, bukan opname.');
    }

    public function test_opname_tidak_boleh_menganggap_stok_reservasi_hilang(): void
    {
        app(Inventori::class)->alokasi('WA-RES', [['sku' => 'BRG-001', 'jumlah' => 4]], 'whatsapp', 1800, null);

        $nomor = $this->postJson('/api/v1/opname', ['lokasi' => 'rak'])->assertCreated()->json('data.nomor');
        $this->putJson("/api/v1/opname/{$nomor}/hitung", ['items' => [
            ['sku' => 'BRG-001', 'stok_fisik' => 3, 'alasan' => 'Kelihatan 3'],
        ]])->assertOk();
        $this->postJson("/api/v1/opname/{$nomor}/kirim")->assertOk();

        $this->postJson("/api/v1/opname/{$nomor}/setujui")
            ->assertStatus(409)
            ->assertJsonPath('type', 'urn:warung-kelontong:masalah:opname-reservasi');

        $this->assertSame(5, $this->rak()->jumlah);
        $this->assertSame(4, $this->rak()->direservasi);
    }

    // --- Peringatan ------------------------------------------------------------

    public function test_peringatan_penyesuaian_berulang_muncul(): void
    {
        $inventori = app(Inventori::class);

        foreach (range(1, 3) as $i) {
            $inventori->penyesuaian('BRG-001', 'gudang', 10 + $i, 'Koreksi', "ADJ-PERINGATAN-{$i}", 'pemilik1');
        }

        $this->getJson('/api/v1/peringatan')
            ->assertOk()
            ->assertJsonPath('data.0.jenis', 'penyesuaian-berulang');
    }
}
