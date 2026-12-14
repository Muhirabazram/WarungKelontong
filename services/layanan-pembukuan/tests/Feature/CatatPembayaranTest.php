<?php

namespace Tests\Feature;

use App\Models\JurnalPembayaran;
use App\Pembukuan\CatatPembayaran;
use App\Pembukuan\PesanTidakValid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tahap 3: consumer pembayaran piutang di layanan pembukuan. */
class CatatPembayaranTest extends TestCase
{
    use RefreshDatabase;

    private function event(array $ubah = []): array
    {
        return array_merge([
            'kode' => 'PAY-001',
            'pesanan_kode' => 'POS-UTANG-1',
            'pelanggan' => 'Pak Udin',
            'jumlah' => 50000,
            'total_transaksi' => 150000,
            'diterima_oleh' => 'kasir1',
            'terjadi_pada' => '2026-12-12T09:00:00+07:00',
        ], $ubah);
    }

    public function test_pembayaran_valid_dicatat(): void
    {
        $baru = app(CatatPembayaran::class)($this->event(), 'pesan-bayar-1');

        $this->assertTrue($baru);
        $jurnal = JurnalPembayaran::sole();
        $this->assertSame(50000, $jurnal->jumlah);
        $this->assertSame('POS-UTANG-1', $jurnal->pesanan_kode);
    }

    public function test_pesan_duplikat_dilewati(): void
    {
        $catat = app(CatatPembayaran::class);

        $this->assertTrue($catat($this->event(), 'pesan-bayar-1'));
        $this->assertFalse($catat($this->event(), 'pesan-bayar-1'));
        $this->assertSame(1, JurnalPembayaran::count());
    }

    public function test_jumlah_tidak_valid_ditolak(): void
    {
        $this->expectException(PesanTidakValid::class);

        app(CatatPembayaran::class)($this->event(['jumlah' => -1]), 'pesan-rusak');
    }
}
