<?php

/** Fungsi bersama skrip cadangkan/pulihkan database. */

/** @return array{0: string, 1: array<string, mixed>} */
function uraiArgumen(array $argv, array $opsiDikenal): array
{
    $posisi = [];
    $opsi = [];

    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--')) {
            [$k, $v] = array_pad(explode('=', substr($arg, 2), 2), 2, true);
            if (in_array($k, $opsiDikenal, true)) {
                $opsi[$k] = $v;
            }
        } else {
            $posisi[] = $arg;
        }
    }

    $opsi['_posisi'] = $posisi;

    return [$posisi[0] ?? '', $opsi];
}

/** @return array<string, string> */
function bacaEnv(string $berkas): array
{
    if (! is_file($berkas)) {
        return [];
    }

    $env = [];

    foreach (file($berkas, FILE_IGNORE_NEW_LINES) as $baris) {
        $baris = trim($baris);

        if ($baris === '' || str_starts_with($baris, '#') || ! str_contains($baris, '=')) {
            continue;
        }

        [$k, $v] = explode('=', $baris, 2);
        $k = trim($k);

        if (array_key_exists($k, $env)) {
            continue; // nilai pertama yang aktif menang
        }

        $env[$k] = trim(trim($v), '"\'');
    }

    return $env;
}
