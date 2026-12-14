<?php

/*
 * Checkpoint 2 — layanan-stok-gudang sebagai resource server (pola Praktikum 3).
 * Semua nilai dibaca dari .env; tidak ada rahasia yang ditulis di kode.
 */
return [
    // Nilai klaim "iss" yang diharapkan: alamat realm sebagaimana dilihat browser/klien.
    'issuer' => env('OIDC_ISSUER', 'http://localhost:8080/realms/warung'),

    // JWKS diambil dari container. Keycloak berjalan di proyek Sail kasir-warung,
    // sehingga dari proyek ini dihubungi lewat host.docker.internal.
    'jwks_url' => env('OIDC_JWKS_URL', 'http://host.docker.internal:8080/realms/warung/protocol/openid-connect/certs'),

    // Token harus ditujukan untuk layanan ini (klaim aud).
    'audience' => env('OIDC_AUDIENCE', 'layanan-stok-gudang'),

    'leeway' => 30,

    'batas_per_menit' => (int) env('BATAS_PERMINTAAN_PER_MENIT', 60),
];
