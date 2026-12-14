<?php

namespace App\Pembukuan;

use App\Models\JurnalPembayaran;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Tahap 3: mencatat event PembayaranPiutangDiterima dari kasir.
 * Idempoten berdasarkan message_id RabbitMQ.
 */
class CatatPembayaran
{
    public function __invoke(array $event, string $messageId): bool
    {
        if (trim($messageId) === '') {
            throw new PesanTidakValid('Message ID kosong.');
        }

        foreach (['kode', 'pesanan_kode', 'jumlah', 'total_transaksi', 'terjadi_pada'] as $field) {
            if (! array_key_exists($field, $event)) {
                throw new PesanTidakValid("Field {$field} tidak ada.");
            }
        }

        if (! is_int($event['jumlah']) || $event['jumlah'] < 1) {
            throw new PesanTidakValid('Jumlah pembayaran tidak valid.');
        }

        if (! is_int($event['total_transaksi']) || $event['total_transaksi'] < 0) {
            throw new PesanTidakValid('Total transaksi tidak valid.');
        }

        try {
            $terjadiPada = Carbon::parse($event['terjadi_pada'])->utc();
        } catch (Throwable) {
            throw new PesanTidakValid('Waktu pembayaran tidak valid.');
        }

        $jurnal = JurnalPembayaran::firstOrCreate(
            ['message_id' => $messageId],
            [
                'kode' => (string) $event['kode'],
                'pesanan_kode' => (string) $event['pesanan_kode'],
                'pelanggan' => is_string($event['pelanggan'] ?? null) ? $event['pelanggan'] : null,
                'jumlah' => $event['jumlah'],
                'total_transaksi' => $event['total_transaksi'],
                'diterima_oleh' => is_string($event['diterima_oleh'] ?? null) ? $event['diterima_oleh'] : null,
                'terjadi_pada' => $terjadiPada,
            ],
        );

        return $jurnal->wasRecentlyCreated;
    }
}
