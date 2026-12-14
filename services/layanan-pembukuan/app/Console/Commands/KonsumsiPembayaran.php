<?php

namespace App\Console\Commands;

use App\Messaging\RabbitMQ;
use App\Pembukuan\CatatPembayaran;
use App\Pembukuan\PesanTidakValid;
use Illuminate\Console\Command;
use JsonException;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

class KonsumsiPembayaran extends Command
{
    protected $signature = 'pembukuan:konsumsi-pembayaran';

    protected $description = 'Mengonsumsi event pembayaran piutang dan mencatatnya ke jurnal pembayaran';

    public function handle(CatatPembayaran $catat): int
    {
        $koneksi = RabbitMQ::koneksi();
        $channel = $koneksi->channel();
        RabbitMQ::siapkanTopologi($channel);
        $channel->basic_qos(0, 1, false);

        $this->info('Menunggu pesan di queue pembukuan.pembayaran. Tekan Ctrl+C untuk berhenti.');

        $channel->basic_consume('pembukuan.pembayaran', '', false, false, false, false,
            function (AMQPMessage $pesan) use ($catat) {
                try {
                    $event = json_decode($pesan->getBody(), true, 512, JSON_THROW_ON_ERROR);
                    $messageId = $pesan->has('message_id') ? $pesan->get('message_id') : '';

                    $baru = $catat($event, $messageId);
                    $this->line(($baru ? 'Dicatat  : ' : 'Dilewati : ').$pesan->getBody());
                    $pesan->ack();
                } catch (PesanTidakValid|JsonException $e) {
                    $this->error('Ditolak ke DLQ: '.$e->getMessage());
                    $pesan->nack(false);
                } catch (Throwable $e) {
                    $this->error('Gagal: '.$e->getMessage());
                    $pesan->nack(! $pesan->isRedelivered());
                }
            });

        $channel->consume();

        return self::SUCCESS;
    }
}
