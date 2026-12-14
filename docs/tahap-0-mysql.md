# Tahap 0 — Persiapan, Audit, Backup, dan MySQL

Status: **selesai dan terverifikasi di laptop (Docker Desktop + MySQL 8.4 + RabbitMQ 4.3).**

## Hasil verifikasi runtime (12 Des 2026)

| Butir roadmap | Hasil |
|---|---|
| Audit source code dan Compose | Empat layanan Laravel (kasir-warung, layanan-stok-gudang, layanan-pembukuan, ui-warung). Compose tiap backend sudah berisi MySQL 8.4 + healthcheck. |
| Backup source code | `backup/tahap0-2026-12-12/source-tanpa-vendor.zip` |
| Backup SQLite | `backup/tahap0-2026-12-12/database/*.sqlite` (+ salinan `.env` lokal) |
| Konfigurasi MySQL per layanan | `.env` ketiga backend: `warung_kasir` (3306), `warung_gudang` (3307), `warung_pembukuan` (3308); `DB_HOST=127.0.0.1` untuk PHP di Windows. |
| Siapkan MySQL 8.4 | Tiga container MySQL 8.4 sehat (`wk-kasir-mysql-1`, `wk-gudang-mysql-1`, `wk-pembukuan-mysql-1`). |
| Migrasi struktur | `php artisan migrate` sukses di ketiga layanan (semua migration). |
| Migrasi data SQLite → MySQL | `scripts/impor-sqlite-ke-mysql.php` sukses: kasir 15 pesanan/24 item/6 produk/15 outbox; gudang 6 stok/24 mutasi/15 rekap; pembukuan 18 jurnal. Semua baris diverifikasi. |
| Integrasi RabbitMQ | Event `TransaksiTercatat` diterbitkan sungguhan: consumer gudang (stok & rekap) dan pembukuan memprosesnya; event duplikat dengan `message_id` sama dilewati ketiganya (tidak ada mutasi/jurnal ganda). |
| Uji API | Seluruh test suite backend diulang di atas MySQL: kasir 55, gudang 55, pembukuan 21 lulus. |
| Keycloak sungguhan | Belum (login browser tidak dijalankan; JWT diuji dengan kunci uji). |

## Temuan saat uji MySQL

- Kolom `stok_movemen.sumber` (32 karakter) terlalu pendek untuk referensi retur; SQLite tidak menegakkan batas panjang, MySQL menolaknya. Diperbaiki dengan memotong nilai tampilan `sumber` (kunci idempotensi tetap di `referensi` 64 karakter).

## Prosedur migrasi ke MySQL (terbukti)

```bash
# 1. Nyalakan MySQL tiap layanan (port host 3306/3307/3308)
cd services/kasir-warung && docker compose -p wk-kasir up -d mysql
cd services/layanan-stok-gudang && docker compose -p wk-gudang up -d mysql
cd services/layanan-pembukuan && docker compose -p wk-pembukuan up -d mysql

# 2. Pastikan blok DB di .env sesuai .env.example, lalu migrasi struktur
php artisan migrate

# 3. Impor data lama (idempoten; aman diulang)
php scripts/impor-sqlite-ke-mysql.php \
  services/kasir-warung/database/database.sqlite \
  "mysql:host=127.0.0.1;port=3306;dbname=warung_kasir" sail password

# 4. Ulangi untuk warung_gudang (3307) dan warung_pembukuan (3308)

# 5. Uji
php artisan test
```

## Catatan penggunaan

- `.env` saat ini memakai MySQL dengan `DB_HOST=127.0.0.1` agar PHP di Windows dapat menghubungi container.
  Bila seluruh layanan dijalankan lewat Sail (PHP di dalam container), ubah `DB_HOST=mysql`.
- Container MySQL uji masih menyala. Hentikan dengan:
  `docker stop wk-kasir-mysql-1 wk-gudang-mysql-1 wk-pembukuan-mysql-1`
  dan nyalakan lagi dengan `docker start ...` (data tersimpan di volume).
- Salinan `.env` SQLite asli ada di `backup/tahap0-2026-12-12/database/`.
- Jangan memindahkan volume Docker (`D:\aplikasi\DockerData`).
- Port 8080 dipakai Keycloak; bila bentrok (Swagger UI), ubah `FORWARD_KEYCLOAK_PORT` dan semua `OIDC_*` yang memuat 8080.

## Temuan audit awal (ringkas)

1. Stok dicatat di dua tempat: `kasir-warung.produk.stok` (salinan rak) dan `layanan-stok-gudang.stok.jumlah` (gudang) → ditangani Tahap 1.
2. Penjualan mengurangi stok gudang lewat event → Tahap 1 mengubahnya menjadi stok rak.
3. Pemeriksaan + pengurangan stok kasir belum dikunci → Tahap 1 menambah `lockForUpdate()`.
4. Kasir belum read-only terhadap produk/stok → Tahap 1.
5. Form produk menerima stok awal → Tahap 2 menghapusnya (stok lewat penerimaan/penyesuaian).
6. Belum ada arsip produk, histori harga, piutang, kulakan, tutup kasir, audit, opname → Tahap 2–5.
7. Test baseline kasir gagal karena `.env` berisi `OIDC_CLIENT_SECRET` → dikosongkan di `phpunit.xml`.
8. ui-warung belum punya folder `tests/Unit` → ditambahkan `tests/Unit/ExampleTest.php`.
