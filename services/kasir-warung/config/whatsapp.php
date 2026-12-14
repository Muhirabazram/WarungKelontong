<?php

return [
    // Adapter format pesan masuk: generik (dokumentasi kita) atau meta (WhatsApp Cloud API).
    'driver' => env('WHATSAPP_DRIVER', 'generik'),

    // Bila diisi, webhook wajib membawa tanda tangan HMAC-SHA256 dari isi permintaan.
    'webhook_secret' => env('WHATSAPP_WEBHOOK_SECRET'),

    // Token verifikasi webhook Meta (hub.verify_token).
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN', 'warung-verify'),

    // Endpoint pengiriman balasan milik gateway/provider. Bila kosong, balasan hanya ditulis ke log.
    'kirim_url' => env('WHATSAPP_KIRIM_URL'),
    'token' => env('WHATSAPP_TOKEN'),

    // Percakapan bot kedaluwarsa bila pelanggan tidak mengonfirmasi.
    'ttl_percakapan_detik' => (int) env('WHATSAPP_TTL_PERCAKAPAN', 600),
];
