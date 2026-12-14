<?php

namespace App\Gudang;

use RuntimeException;

/** Hasil opname tidak dapat diterapkan (stok berubah / reservasi bentrok). */
class OpnameTidakDapatDiterapkan extends RuntimeException
{
    public function __construct(
        public readonly string $slug,
        public readonly string $judul,
        string $pesan,
        public readonly array $tambahan = [],
    ) {
        parent::__construct($pesan);
    }
}
