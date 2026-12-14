<?php

namespace App\Whatsapp;

/** Satu pesan masuk yang sudah dinormalisasi dari bentuk provider apa pun. */
final class PesanMasuk
{
    public function __construct(
        public readonly string $id,
        public readonly string $nomor,
        public readonly string $teks,
    ) {}
}
