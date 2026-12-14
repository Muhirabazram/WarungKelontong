<?php

return [
    // Alamat Keycloak yang dapat dihubungi layanan kasir (host saat dijalankan di Windows).
    'base_url' => env('KEYCLOAK_ADMIN_URL', 'http://localhost:8080'),
    'realm' => env('KEYCLOAK_REALM', 'warung'),

    // Klien service account dengan hak melihat/mengelola pengguna di realm warung.
    'client_id' => env('KEYCLOAK_ADMIN_CLIENT_ID', 'manajemen-warung'),
    'client_secret' => env('KEYCLOAK_ADMIN_CLIENT_SECRET', 'rahasia-manajemen-warung-ganti-di-produksi'),
];
