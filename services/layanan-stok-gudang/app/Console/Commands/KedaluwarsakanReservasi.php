<?php

namespace App\Console\Commands;

use App\Gudang\Inventori;
use Illuminate\Console\Command;

class KedaluwarsakanReservasi extends Command
{
    protected $signature = 'stok:kedaluwarsakan';

    protected $description = 'Melepas reservasi pesanan WhatsApp yang sudah melewati batas waktu';

    public function handle(Inventori $inventori): int
    {
        $jumlah = $inventori->kedaluwarsakan();

        $this->info($jumlah === 0
            ? 'Tidak ada reservasi kedaluwarsa.'
            : "{$jumlah} reservasi kedaluwarsa dilepas.");

        return self::SUCCESS;
    }
}
