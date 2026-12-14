<?php

namespace App\Whatsapp;

use App\Exceptions\StokTidakTerjangkau;
use App\Exceptions\StokTidakTersedia;
use App\Models\PercakapanWhatsapp;
use App\Models\Produk;
use App\Penjualan\LayananPesanan;
use Illuminate\Support\Str;
use Throwable;

/**
 * Bot pemesanan WhatsApp sederhana:
 * pelanggan menulis daftar barang -> bot mengirim ringkasan -> pelanggan mengetik YA
 * -> stok rak direservasi dan pesanan disimpan.
 */
class BotWarung
{
    public function __construct(private LayananPesanan $pesanan) {}

    public function tangani(PesanMasuk $pesan): string
    {
        $percakapan = PercakapanWhatsapp::firstOrCreate(['nomor' => $pesan->nomor]);
        $teks = trim($pesan->teks);

        if ($percakapan->status === 'menunggu_konfirmasi') {
            if ($percakapan->kedaluwarsa_pada?->isPast()) {
                $percakapan->update(['status' => 'idle', 'draft' => null, 'kedaluwarsa_pada' => null]);

                return 'Waktu konfirmasi habis. Silakan kirim ulang pesanan.';
            }

            if (preg_match('/^(ya|yes|ok)$/i', $teks)) {
                return $this->konfirmasi($percakapan);
            }

            if (preg_match('/^(batal|cancel|tidak)$/i', $teks)) {
                $percakapan->update(['status' => 'idle', 'draft' => null, 'kedaluwarsa_pada' => null]);

                return 'Pesanan dibatalkan.';
            }
        }

        $items = $this->uraiBarang($teks);

        if ($items === []) {
            return 'Halo! Tulis pesanan seperti: "beras 2, minyak 1". Ketik BATAL untuk membatalkan.';
        }

        $percakapan->update([
            'status' => 'menunggu_konfirmasi',
            'draft' => ['items' => $items],
            'kedaluwarsa_pada' => now()->addSeconds((int) config('whatsapp.ttl_percakapan_detik', 600)),
        ]);

        return $this->ringkasan($items)."\n\nKetik YA untuk konfirmasi atau BATAL.";
    }

    private function konfirmasi(PercakapanWhatsapp $percakapan): string
    {
        $draft = $percakapan->draft ?? ['items' => []];
        $kode = \App\Support\Penomoran::berikut('WA');

        try {
            $hasil = $this->pesanan->catat([
                'kode' => $kode,
                'pelanggan' => $percakapan->nomor,
                'metode_bayar' => 'tunai',
                'items' => $draft['items'],
            ], 'whatsapp', 'klien:whatsapp-gateway');
        } catch (StokTidakTersedia $e) {
            $percakapan->update(['status' => 'idle', 'draft' => null, 'kedaluwarsa_pada' => null]);

            return 'Maaf, stok rak tidak mencukupi untuk pesanan ini. Silakan pesan jumlah lain.';
        } catch (StokTidakTerjangkau) {
            return 'Sistem stok sedang sibuk. Ketik YA lagi beberapa saat lagi.';
        } catch (Throwable $e) {
            report($e);

            return 'Terjadi kesalahan saat memproses pesanan. Silakan coba lagi.';
        }

        $percakapan->update(['status' => 'idle', 'draft' => null, 'kedaluwarsa_pada' => null]);

        return "Pesanan {$hasil['pesanan']->kode} diterima. Total Rp".number_format($hasil['total'], 0, ',', '.')
            .'. Barang disiapkan dan stok rak sudah direservasi.';
    }

    /**
     * @return array<int, array{sku: string, jumlah: int}>
     */
    private function uraiBarang(string $teks): array
    {
        $teks = strtolower($teks);
        $hasil = [];

        foreach (Produk::orderBy('sku')->get() as $produk) {
            $kata = strtok(strtolower($produk->nama), ' ');

            if ($kata === false || $kata === '') {
                continue;
            }

            $posisi = strpos($teks, $kata);

            if ($posisi === false) {
                continue;
            }

            $sisa = substr($teks, $posisi + strlen($kata));
            $jumlah = preg_match('/(\d+)/', $sisa, $cocok) ? max(1, (int) $cocok[1]) : 1;

            $hasil[$produk->sku] = [
                'sku' => $produk->sku,
                'jumlah' => ($hasil[$produk->sku]['jumlah'] ?? 0) + $jumlah,
            ];
        }

        return array_values($hasil);
    }

    /**
     * @param  array<int, array{sku: string, jumlah: int}>  $items
     */
    private function ringkasan(array $items): string
    {
        $baris = [];
        $total = 0;

        foreach ($items as $item) {
            $produk = Produk::where('sku', $item['sku'])->first();

            if (! $produk) {
                continue;
            }

            $subtotal = $produk->harga * $item['jumlah'];
            $total += $subtotal;
            $baris[] = "• {$produk->nama} × {$item['jumlah']} = Rp".number_format($subtotal, 0, ',', '.');
        }

        return "Ringkasan pesanan:\n".implode("\n", $baris)."\nTotal: Rp".number_format($total, 0, ',', '.');
    }
}
