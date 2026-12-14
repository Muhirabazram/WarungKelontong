<?php

/*
 * Checkpoint 2 — kasir-warung sebagai resource server (pola Praktikum 3 & 3B).
 * Semua nilai dibaca dari .env; tidak ada rahasia yang ditulis di kode.
 */
return [
    // Nilai klaim "iss" yang diharapkan: alamat realm sebagaimana dilihat browser/klien.
    'issuer' => env('OIDC_ISSUER', 'http://localhost:8080/realms/warung'),

    // Alamat JWKS (kunci publik Keycloak). Dari dalam Sail, Keycloak dihubungi lewat nama layanannya.
    'jwks_url' => env('OIDC_JWKS_URL', 'http://keycloak:8080/realms/warung/protocol/openid-connect/certs'),

    // Nilai klaim "aud" yang harus ada: token harus ditujukan untuk layanan ini.
    'audience' => env('OIDC_AUDIENCE', 'kasir-warung'),

    // Toleransi selisih jam antarserver, dalam detik.
    'leeway' => 30,

    // Peran (realm role) yang bermakna bagi warung. Peran bawaan Keycloak dibuang.
    'peran' => ['kasir', 'pemilik'],

    // Batas permintaan per pengguna (atau per klien untuk service account) per menit.
    'batas_per_menit' => (int) env('BATAS_PERMINTAAN_PER_MENIT', 60),

    /*
     * Token milik layanan ini sendiri (client credentials) untuk memanggil
     * POST /api/v1/validasi-stok di layanan stok gudang.
     * Bila client_secret kosong (misalnya saat test), panggilan dikirim tanpa token.
     */
    'token_url' => env('OIDC_TOKEN_URL', 'http://keycloak:8080/realms/warung/protocol/openid-connect/token'),
    'client_id' => env('OIDC_CLIENT_ID', 'kasir-warung'),
    'client_secret' => env('OIDC_CLIENT_SECRET'),
];
