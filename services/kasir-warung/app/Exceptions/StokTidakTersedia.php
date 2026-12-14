<?php

namespace App\Exceptions;

use RuntimeException;

/** Layanan inventori menolak alokasi karena stok rak tidak mencukupi (HTTP 409). */
class StokTidakTersedia extends RuntimeException
{
    /**
     * @param  array<int, array<string, mixed>>  $rincian
     */
    public function __construct(string $pesan, public readonly array $rincian = [])
    {
        parent::__construct($pesan);
    }
}
