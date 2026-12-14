<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Http\Middleware\VerifikasiJwt;
use Tests\TestCase;

/** Tahap 5 Roadmap: audit aktivitas di layanan kasir. */
class AuditTahap5Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifikasiJwt::class);
    }

    public function test_perubahan_harga_mencatat_audit_dengan_data_sebelum_dan_sesudah(): void
    {
        Produk::create(['sku' => 'BRG-001', 'nama' => 'Beras', 'harga' => 10000, 'stok' => 0]);

        $this->putJson('/api/v1/produk/BRG-001', ['harga' => 12000, 'alasan' => 'Naik'])->assertOk();

        $audit = AuditLog::where('aktivitas', 'produk.ubah')->sole();
        $this->assertSame(10000, $audit->data_sebelum['harga']);
        $this->assertSame(12000, $audit->data_sesudah['harga']);
        $this->assertSame('Naik', $audit->alasan);
    }

    public function test_penjualan_mencatat_audit(): void
    {
        Produk::create(['sku' => 'BRG-001', 'nama' => 'Beras', 'harga' => 10000, 'stok' => 5]);

        Http::fake([
            '*/api/v1/stok/alokasi' => Http::response(['data' => ['status' => 'dikonsumsi', 'kode' => 'POS-1', 'sumber' => 'pos', 'kedaluwarsa_pada' => null, 'detail' => []]]),
        ]);

        $this->postJson('/api/v1/penjualan', [
            'metode_bayar' => 'tunai', 'items' => [['sku' => 'BRG-001', 'jumlah' => 1]],
        ])->assertCreated();

        $this->assertTrue(AuditLog::where('aktivitas', 'penjualan.pos')->exists());
    }

    public function test_audit_dapat_dibaca_dan_tidak_ada_endpoint_hapus(): void
    {
        AuditLog::create([
            'pengguna' => 'pemilik1', 'aktivitas' => 'uji', 'hasil' => 'berhasil', 'terjadi_pada' => now(),
        ]);

        $this->getJson('/api/v1/audit')->assertOk()->assertJsonPath('data.0.aktivitas', 'uji');

        $adaHapusAudit = collect(app('router')->getRoutes())->contains(
            fn ($r) => str_contains($r->uri(), 'audit') && in_array('DELETE', $r->methods(), true)
        );

        $this->assertFalse($adaHapusAudit, 'Audit tidak boleh dapat dihapus lewat API.');
    }
}
