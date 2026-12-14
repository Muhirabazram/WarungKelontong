<?php

namespace App\Penjualan;

use App\Events\TransaksiTercatat;
use App\Exceptions\StokTidakTerjangkau;
use App\Exceptions\StokTidakTersedia;
use App\Models\OutboxMessage;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Services\InventoryClient;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Inti pencatatan pesanan (dipakai endpoint HTTP dan bot WhatsApp):
 * alokasi stok rak -> simpan pesanan + item + outbox -> kompensasi bila gagal.
 */
class LayananPesanan
{
    public function __construct(private InventoryClient $inventory) {}

    /**
     * @param  array{kode: string, pelanggan?: ?string, metode_bayar: string, items: array<int, array{sku: string, jumlah: int}>}  $in
     * @return array{pesanan: Pesanan, ringkas: array<int, array<string, mixed>>, total: int}
     *
     * @throws StokTidakTerjangkau|StokTidakTersedia
     */
    public function catat(array $in, string $sumber, string $oleh): array
    {
        $kode = $in['kode'];

        $this->inventory->alokasi($kode, $in['items'], $sumber === 'whatsapp' ? 'whatsapp' : 'pos');

        try {
            return $this->simpan($in, $sumber, $oleh);
        } catch (Throwable $e) {
            try {
                $this->inventory->lepas($kode, 'Kompensasi: pesanan gagal disimpan');
            } catch (Throwable $abaikan) {
                report($abaikan);
            }

            throw $e;
        }
    }

    /**
     * @return array{pesanan: Pesanan, ringkas: array<int, array<string, mixed>>, total: int}
     */
    private function simpan(array $in, string $sumber, string $oleh): array
    {
        return DB::transaction(function () use ($in, $sumber, $oleh) {
            $total = 0;
            $ringkas = [];

            // Urutkan SKU agar penguncian proyeksi konsisten.
            $items = collect($in['items'])->sortBy('sku')->values();

            foreach ($items as $item) {
                // Kunci baris proyeksi; sumber kebenaran tetap layanan inventori.
                $produk = Produk::where('sku', $item['sku'])->lockForUpdate()->firstOrFail();
                $subtotal = $produk->harga * $item['jumlah'];

                $ringkas[] = [
                    'sku' => $produk->sku,
                    'jumlah' => $item['jumlah'],
                    'harga' => $produk->harga,
                    'subtotal' => $subtotal,
                ];

                $total += $subtotal;

                // produk.stok hanyalah proyeksi/cache stok rak untuk tampilan.
                $produk->stok = max(0, $produk->stok - $item['jumlah']);
                $produk->save();
            }

            $pesanan = Pesanan::create([
                'kode' => $in['kode'],
                'sumber' => $sumber,
                'metode_bayar' => $in['metode_bayar'],
                'pelanggan' => $in['pelanggan'] ?? null,
                'pelanggan_kode' => $in['pelanggan_kode'] ?? null,
                'dicatat_oleh' => $oleh,
                'status' => 'dikonfirmasi',
                'total' => $total,
                'terjadi_pada' => now(),
            ]);

            foreach ($ringkas as $baris) {
                $pesanan->items()->create([
                    'sku' => $baris['sku'],
                    'jumlah' => $baris['jumlah'],
                    'harga_satuan' => $baris['harga'],
                    'subtotal' => $baris['subtotal'],
                ]);
            }

            $event = new TransaksiTercatat(
                kode: $in['kode'],
                sumber: $sumber,
                metodeBayar: $in['metode_bayar'],
                pelanggan: $in['pelanggan'] ?? null,
                items: collect($ringkas)->map(fn ($b) => [
                    'sku' => $b['sku'],
                    'jumlah' => $b['jumlah'],
                    'harga' => $b['harga'],
                ])->all(),
                total: $total,
                dicatatOleh: $oleh,
                stokDialokasikan: true,
            );

            OutboxMessage::create([
                'message_id' => $event->id,
                'event_type' => 'TransaksiTercatat',
                'exchange' => config('rabbitmq.exchange'),
                'routing_key' => $event->routingKey(),
                'payload' => $event->payload(),
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => now(),
            ]);

            return ['pesanan' => $pesanan, 'ringkas' => $ringkas, 'total' => $total];
        });
    }
}
