<?php

namespace App\Exceptions;

use RuntimeException;

/** API menjawab 403: token sah, tetapi peran/scope pengguna tidak cukup untuk operasi ini. */
class AksesDitolak extends RuntimeException
{
    public function __construct(
        public readonly string $layanan,
        public readonly string $path,
        public readonly array $problem,
        public readonly ?string $tantangan,
    ) {
        parent::__construct($problem['detail'] ?? 'Akses ditolak.');
    }
}
