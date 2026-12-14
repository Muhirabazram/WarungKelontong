<?php

namespace App\Exceptions;

use RuntimeException;

/** Layanan API tidak bisa dihubungi atau mengalami galat server. */
class LayananTidakTerjangkau extends RuntimeException
{
    public function __construct(public readonly string $layanan, public readonly ?int $status = null)
    {
        parent::__construct("Layanan {$layanan} tidak dapat dihubungi".($status ? " (HTTP {$status})" : '').'.');
    }
}
