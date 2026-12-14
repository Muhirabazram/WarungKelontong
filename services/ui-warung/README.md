# ui-warung — UI Warung Kelontong (Checkpoint 2)

Aplikasi web (Laravel Blade) untuk **kasir** (POS) dan **pemilik** (buku transaksi, kelola
barang, stok gudang). UI ini **tidak punya basis data bisnis**: semua data diambil dan
disimpan lewat API layanan dengan header `Authorization: Bearer <access token>`.

- Login: Keycloak realm `warung`, Authorization Code + PKCE (klien confidential `ui-warung`).
- Token disimpan di sesi server, tidak pernah dikirim ke JavaScript browser.
- Menu disembunyikan sesuai peran, tetapi keputusan akses tetap di API (403).
- 401 dari API (mis. token kedaluwarsa) → sesi dihapus, pesan jelas di halaman login.

| Berkas | Isi |
|---|---|
| `app/Auth/KeycloakOidc.php` | URL login (PKCE, state, nonce), tukar code → token, URL logout |
| `app/Services/WarungApi.php` | Pemanggil API layanan + penerjemah 401/403/galat koneksi |
| `app/Http/Controllers/*` | Login/logout, POS, buku transaksi, kelola barang, stok gudang, akun |
| `config/warung.php` | Alamat Keycloak & API, menu per peran |
| `tests/Feature/*` | 20 test: login/logout, menu per peran, Bearer token, 401/403, stok kurang |

Cara menjalankan ada di README utama repositori (bagian Checkpoint 2).
