<?php

namespace App\Gudang;

use RuntimeException;

/** Stok tidak mencukupi untuk permintaan yang diajukan. */
class StokTidakCukup extends RuntimeException
{
    /**
     * @param  array<int, array<string, mixed>>  $rincian
     */
    public function __construct(string $pesan, public readonly array $rincian = [])
    {
        parent::__construct($pesan);
    }
}
