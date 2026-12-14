<?php

namespace App\Console\Commands;

use App\Messaging\RabbitMQ;
use Illuminate\Console\Command;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

/**
 * Tahap 1: prosedur replay/pemulihan pesan dari dead letter queue.
 * Pesan diambil dari gudang.dlq lalu diterbitkan ulang ke exchange warung.transaksi.
 */
class ReplayDlq extends Command
{
    protected $signature = 'gudang:replay-dlq {antrean=gudang.dlq} {--hapus : Hapus pesan dari DLQ setelah diterbitkan ulang} {--batas=50}';

    protected $description = 'Menerbitkan ulang pesan dari dead letter queue ke exchange transaksi';

    public function handle(): int
    {
        $antrean = (string) $this->argument('antrean');
        $batas = (int) $this->option('batas');
        $koneksi = RabbitMQ::koneksi();
        $channel = $koneksi->channel();
        RabbitMQ::siapkanTopologi($channel);

        $diterima = 0;

        while ($diterima < $batas && ($pesan = $channel->basic_get($antrean)) !== null) {
            /** @var AMQPMessage $pesan */
            try {
                $channel->basic_publish(
                    new AMQPMessage($pesan->getBody(), $pesan->get_properties()),
                    'warung.transaksi',
                    $pesan->has('routing_key') ? $pesan->get('routing_key') : 'transaksi.tunai',
                );

                if ($this->option('hapus')) {
                    $pesan->ack();
                } else {
                    // Tanpa --hapus pesan tetap di DLQ (hanya dicoba ulang).
                    $pesan->nack(true);
                }

                $diterima++;
            } catch (Throwable $e) {
                $this->error('Gagal menerbitkan ulang: '.$e->getMessage());
                $pesan->nack(true);
            }
        }

        $channel->close();
        $koneksi->close();

        $this->info("{$diterima} pesan diterbitkan ulang dari {$antrean}.");

        return self::SUCCESS;
    }
}
