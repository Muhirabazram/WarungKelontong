<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class Format
{
    public static function rupiah(int|float|null $nilai): string
    {
        return 'Rp'.number_format((int) $nilai, 0, ',', '.');
    }

    /** Waktu ISO 8601 dari API → jam warung (WIB), mis. "2 Nov 2026, 23.30". */
    public static function waktu(?string $iso): string
    {
        return $iso ? Carbon::parse($iso)->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y, H.i') : '—';
    }
}
