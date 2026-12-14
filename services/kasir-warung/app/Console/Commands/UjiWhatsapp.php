<?php

namespace App\Console\Commands;

use App\Whatsapp\BotWarung;
use App\Whatsapp\PesanMasuk;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Menguji bot WhatsApp tanpa provider:
 *   php artisan whatsapp:uji "beras 2 dan minyak 1"
 * Balasan bot ditampilkan di terminal. Untuk konfirmasi ("YA"), layanan inventori
 * harus menyala seperti transaksi biasa.
 */
class UjiWhatsapp extends Command
{
    protected $signature = 'whatsapp:uji {teks} {--nomor=628000000000}';

    protected $description = 'Mengirim pesan tiruan ke bot WhatsApp dan menampilkan balasannya';

    public function handle(BotWarung $bot): int
    {
        $teks = (string) $this->argument('teks');
        $nomor = (string) $this->option('nomor');

        $balasan = $bot->tangani(new PesanMasuk('uji-'.Str::uuid(), $nomor, $teks));

        $this->line("Pelanggan ({$nomor}): {$teks}");
        $this->info("Bot: {$balasan}");

        return self::SUCCESS;
    }
}
