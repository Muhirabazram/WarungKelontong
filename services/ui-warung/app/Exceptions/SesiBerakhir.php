<?php

namespace App\Exceptions;

use RuntimeException;

/** API menjawab 401: token tidak ada, tidak valid, atau kedaluwarsa. Pengguna harus login ulang. */
class SesiBerakhir extends RuntimeException
{
    public function __construct(public readonly string $alasanApi)
    {
        parent::__construct($alasanApi);
    }

    /** Pesan yang dibaca manusia, dibedakan antara token kedaluwarsa dan token tidak sah. */
    public function pesan(): string
    {
        return str_contains(strtolower($this->alasanApi), 'expired')
            ? 'Sesi Anda berakhir karena access token sudah kedaluwarsa. Silakan masuk kembali.'
            : 'Sesi Anda tidak lagi diterima layanan (token tidak valid). Silakan masuk kembali.';
    }
}
