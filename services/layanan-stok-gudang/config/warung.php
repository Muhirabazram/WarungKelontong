<?php

return [
    // Batas waktu reservasi pesanan WhatsApp sebelum stok dilepas otomatis.
    'reservasi_ttl_detik' => (int) env('RESERVASI_TTL_DETIK', 1800),

    // Prioritas alokasi: POS dilayani lebih dulu daripada WhatsApp.
    'prioritas' => ['pos', 'whatsapp'],

    // Ambang aman stok rak bila baris rak belum punya stok_minimum.
    'batas_aman_rak' => (int) env('BATAS_AMAN_RAK', 5),

    // Ambang aman bawaan gudang untuk barang baru.
    'batas_aman_gudang' => (int) env('BATAS_AMAN_GUDANG', 5),

    // Kapasitas maksimum rak untuk barang baru.
    'kapasitas_rak' => (int) env('KAPASITAS_RAK_DEFAULT', 100),

    // Kapasitas bawaan gudang (batas pemantauan).
    'kapasitas_gudang' => (int) env('KAPASITAS_GUDANG_DEFAULT', 1000),
];
