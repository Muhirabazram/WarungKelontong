<?php

namespace App\Whatsapp;

/** Menerjemahkan payload webhook provider menjadi PesanMasuk. */
interface Adapter
{
    /**
     * @return array<int, PesanMasuk>
     */
    public function urai(array $payload): array;
}
