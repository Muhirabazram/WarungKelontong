<?php

return [
    // Zona waktu warung: filter "tanggal" di buku transaksi dibaca menurut jam warung, bukan UTC.
    'zona_waktu' => env('PEMBUKUAN_ZONA_WAKTU', 'Asia/Jakarta'),

    // Batas baris jurnal yang dibaca untuk satu permintaan daftar transaksi.
    'batas_baris' => 2000,
];
