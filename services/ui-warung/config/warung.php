<?php

/*
 * Checkpoint 2 — konfigurasi UI Warung Kelontong.
 *
 * UI tidak punya basis data bisnis sendiri: semua data diambil dan disimpan lewat
 * API layanan (kasir-warung, layanan-pembukuan, layanan-stok-gudang) dengan header
 * Authorization: Bearer <access token milik pengguna yang login>.
 */
return [
    'keycloak' => [
        // Alamat realm sebagaimana dilihat BROWSER (dipakai untuk redirect login/logout).
        'issuer' => env('OIDC_ISSUER', 'http://localhost:8080/realms/warung'),

        // Alamat realm sebagaimana dilihat CONTAINER ui-warung (dipakai menukar code → token).
        'internal_url' => env('OIDC_INTERNAL_URL', 'http://host.docker.internal:8080/realms/warung'),

        'client_id' => env('OIDC_CLIENT_ID', 'ui-warung'),
        'client_secret' => env('OIDC_CLIENT_SECRET'),

        // Harus sama persis dengan redirectUris klien ui-warung di realm-warung.json.
        'redirect_uri' => env('OIDC_REDIRECT_URI', 'http://localhost:8084/auth/callback'),
        'post_logout_redirect_uri' => env('OIDC_POST_LOGOUT_REDIRECT_URI', 'http://localhost:8084/login'),
    ],

    // Alamat API tiap layanan, dilihat dari container ui-warung.
    'layanan' => [
        'kasir' => env('KASIR_API_URL', 'http://host.docker.internal:8082'),
        'pembukuan' => env('PEMBUKUAN_API_URL', 'http://host.docker.internal:8081'),
        'gudang' => env('GUDANG_API_URL', 'http://host.docker.internal:8083'),
    ],

    'timeout' => (int) env('API_TIMEOUT', 5),

    // Alamat layanan kasir dari sudut BROWSER (untuk menampilkan foto produk).
    'publik' => [
        'kasir' => env('KASIR_PUBLIK_URL', 'http://localhost:8082'),
    ],

    // Menu per peran. Menyembunyikan menu hanya kenyamanan: API tetap menolak dengan 403.
    'menu' => [
        ['rute' => 'pos', 'label' => 'POS Kasir', 'peran' => ['kasir']],
        ['rute' => 'pesanan.index', 'label' => 'Pesanan', 'peran' => ['kasir', 'pemilik']],
        ['rute' => 'buku.index', 'label' => 'Buku Transaksi', 'peran' => ['pemilik']],
        ['rute' => 'produk.index', 'label' => 'Kelola Barang', 'peran' => ['pemilik']],
        ['rute' => 'stok.index', 'label' => 'Stok Gudang', 'peran' => ['pemilik', 'kasir']],
        ['rute' => 'piutang.index', 'label' => 'Piutang', 'peran' => ['pemilik', 'kasir']],
        ['rute' => 'kulakan.index', 'label' => 'Kulakan', 'peran' => ['pemilik', 'kasir']],
        ['rute' => 'shift.index', 'label' => 'Tutup Kasir', 'peran' => ['pemilik', 'kasir']],
        ['rute' => 'laporan.index', 'label' => 'Laporan', 'peran' => ['pemilik']],
        ['rute' => 'pengawasan.index', 'label' => 'Pengawasan', 'peran' => ['pemilik', 'kasir']],
        ['rute' => 'audit.index', 'label' => 'Audit Aktivitas', 'peran' => ['pemilik']],
        ['rute' => 'akun', 'label' => 'Akun Saya', 'peran' => ['kasir', 'pemilik', '*']],
    ],
];
