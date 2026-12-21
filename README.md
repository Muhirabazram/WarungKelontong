# Warung Kelontong Microservices

Sistem pengelolaan warung kelontong berbasis arsitektur microservices menggunakan
Laravel, MySQL, Docker (Laravel Sail), RabbitMQ, dan Keycloak.
Kelompok **Firewall** — 25IF1504 Integrasi Sistem dan Komputasi Awan, STMIK Bandung.

## 1. Deskripsi Proyek

Warung Kelontong Microservices memisahkan transaksi kasir, stok gudang, dan pembukuan ke
dalam layanan yang berbeda. Setiap layanan menjalankan tanggung jawabnya secara mandiri,
memiliki basis data sendiri, dan berkomunikasi melalui REST API serta message broker.

Sejak **Checkpoint 2**, sistem dipakai lewat antarmuka web: pengguna login lewat Keycloak,
hanya melihat menu sesuai perannya, dan setiap API menolak permintaan tanpa token (401)
atau tanpa hak (403).

Sejak **Tahap 0-5 Roadmap Pengembangan Warung Kelontong**, sistem juga memiliki: stok
gudang/rak terpisah dengan reservasi dan kapasitas, piutang yang terakumulasi per Customer ID,
tutup kasir, penerimaan kulakan + harga modal, bot pesanan WhatsApp (webhook), audit aktivitas,
stock opname, foto produk, dan pengelolaan akun pegawai oleh pemilik.
Rincian tiap tahap ada di folder [`docs/`](docs).

## 2. Arsitektur Sistem

```text
 Browser (kasir / pemilik)
   │  login: Authorization Code + PKCE           ┌──────────────────────────┐
   ├────────────────────────────────────────────►│ Keycloak  realm "warung" │
   │                                             │ peran → scope → JWT      │
   ▼                                             └────────────┬─────────────┘
 ui-warung (Blade)  ── Authorization: Bearer <JWT> ──┐        │ JWKS (kunci publik)
   │                                                 ▼        ▼
   ├── POST /api/v1/penjualan ───────────►  kasir-warung ──(outbox)──► RabbitMQ
   ├── GET  /api/v1/produk, POST /produk ─►  (POS)                    warung.transaksi
   ├── GET  /api/v1/transaksi ────────────►  layanan-pembukuan ◄── pembukuan.penjualan
   └── GET  /api/v1/stok ─────────────────►  layanan-stok-gudang ◄─ gudang.stok, gudang.rekap
                                              ▲
 WhatsApp Gateway ── POST /pesanan-whatsapp ─► kasir-warung ── POST /validasi-stok (token
   (service account)                                            service account kasir-warung)
```

| Layanan | Tanggung jawab |
|---|---|
| **kasir-warung** | Katalog produk, transaksi POS (tunai/utang), pesanan WhatsApp, transactional outbox, penerbit event `TransaksiTercatat` |
| **layanan-stok-gudang** | Stok fisik gudang, validasi stok sinkron, pergerakan stok dari event, rekap, ekspor PO (CSV/PDF) |
| **layanan-pembukuan** | Jurnal penjualan dari event, **API buku transaksi** (daftar, filter tanggal, detail) |
| **ui-warung** | UI login, POS kasir, buku transaksi, kelola barang, stok gudang — hanya lewat API |
| **Keycloak** | Authorization server: akun pegawai, peran, scope, penerbit JWT |

## 3. Teknologi yang Digunakan

| Teknologi | Fungsi |
|---|---|
| PHP 8.5 + Laravel 13 | Bahasa dan framework backend/UI |
| MySQL | Basis data per layanan |
| RabbitMQ 4.3 | Message broker (topic exchange, DLQ) |
| Keycloak 26.7 | OAuth 2.0 / OpenID Connect, JWT RS256 |
| firebase/php-jwt | Verifikasi JWT di setiap API (resource server) |
| Docker / Laravel Sail | Menjalankan layanan |
| OpenAPI 3 + Spectral | Kontrak dan validasi API |

## 4. Arsitektur Komunikasi

### Synchronous (REST)

- UI → API layanan, selalu dengan access token pengguna.
- kasir-warung → layanan-stok-gudang `POST /api/v1/validasi-stok` (pesanan WhatsApp),
  dengan token **service account** `kasir-warung` (grant client credentials, scope `stok:validasi`).

### Asynchronous (RabbitMQ)

1. Kasir menyimpan transaksi di UI → `POST /api/v1/penjualan`.
2. Transaksi dan pesan outbox disimpan dalam satu transaksi basis data (beserta `dicatat_oleh`).
3. `outbox:publish` (dijadwalkan setiap 5 detik) menerbitkan `TransaksiTercatat` ke exchange `warung.transaksi`.
4. RabbitMQ menyalin event ke `gudang.stok`, `gudang.rekap`, dan `pembukuan.penjualan`.
5. Consumer pembukuan mencatat jurnal → transaksi muncul di **Buku Transaksi** pemilik.
6. Pesan yang gagal diproses diteruskan ke dead letter queue.

| Komponen | Nama |
|---|---|
| Exchange | `warung.transaksi` (topic) |
| Routing key | `transaksi.tunai`, `transaksi.utang` |
| Queue | `gudang.stok`, `gudang.rekap`, `pembukuan.penjualan` |
| Dead letter | `warung.dlx` → `gudang.dlq`, `pembukuan.penjualan.dlq` |

## 5. Keamanan (Checkpoint 2)

Konfigurasi Keycloak ada di `keycloak/realm-warung.json` (tidak di-commit; contoh tersanitasi ada di
[`docs/realm-warung.contoh.json`](docs/realm-warung.contoh.json), cara pakai di
[`docs/realm-warung-cara-pakai.md`](docs/realm-warung-cara-pakai.md)) dan diimpor otomatis saat container
Keycloak pertama kali menyala.

| Peran / klien | Scope di token | Boleh |
|---|---|---|
| `kasir` | `produk:baca`, `penjualan:tulis`, `stok:baca`, `piutang:*`, `kasir:shift` | POS: lihat katalog, simpan transaksi, terima pembayaran utang, shift |
| `pemilik` | `produk:baca`, `produk:kelola`, `buku:baca`, `stok:baca`, `stok:kelola`, `piutang:*`, `kasir:shift`, `kasir:approve`, `audit:baca` | Buku transaksi, kelola barang, stok gudang/rak, laporan, persetujuan, audit |
| (tanpa peran) | — | Hanya login dan melihat "Akun Saya" |
| klien `kasir-warung` | `stok:validasi`, `stok:alokasi` | Memanggil validasi/alokasi stok gudang |
| klien `whatsapp-gateway` | `pesanan:whatsapp` | Mengirim pesanan WhatsApp |

- Kata sandi disimpan Keycloak dalam bentuk **hash** (PBKDF2); UI tidak pernah melihatnya.
- Setiap API memeriksa tanda tangan JWT (JWKS), `iss`, `aud`, `exp`, dan scope.
- 401 / 403 / 429 dijawab dengan Problem Details dan header `WWW-Authenticate` / `Retry-After`.
- Rahasia (client secret) dibaca dari `.env`, bukan ditulis di kode.

Akun uji dan peta akses lengkap: [`docs/checkpoint-2.md`](docs/checkpoint-2.md).

## 6. Struktur Repository

```text
warung-kelontong/
├── keycloak/
│   └── realm-warung.json          # lokal (diabaikan git); contoh di docs/
├── openapi/
│   ├── kasir-warung.yaml          # v1.1.0 — dengan skema keamanan
│   ├── layanan-pembukuan.yaml     # v1.0.0 — buku transaksi
│   └── layanan-stok-gudang.yaml   # inventori, kulakan, opname, audit
├── docs/
│   └── checkpoint-2.md            # draf laporan singkat CP2
├── services/
│   ├── kasir-warung/              # + Keycloak & RabbitMQ di compose.yaml
│   ├── layanan-stok-gudang/
│   ├── layanan-pembukuan/
│   └── ui-warung/                 # UI Laravel Blade (baru)
├── .spectral.yaml
├── package.json
└── README.md
```

## 7. Endpoint API

Semua endpoint membutuhkan `Authorization: Bearer <access token>`.

| Layanan | Method | Endpoint | Scope |
|---|---|---|---|
| kasir-warung | GET | /api/v1/saya | (cukup token sah) |
| kasir-warung | GET | /api/v1/produk | `produk:baca` |
| kasir-warung | POST | /api/v1/produk | `produk:kelola` |
| kasir-warung | PUT/DELETE | /api/v1/produk/{sku} | `produk:kelola` |
| kasir-warung | GET | /api/v1/produk/{sku}/riwayat-harga | `produk:baca` |
| kasir-warung | POST | /api/v1/penjualan | `penjualan:tulis` |
| kasir-warung | GET | /api/v1/pesanan | `buku:baca` |
| kasir-warung | GET/POST | /api/v1/piutang/pelanggan, /piutang/pembayaran | `piutang:baca` |
| kasir-warung | GET/POST | /api/v1/pelanggan* | `piutang:baca` / `penjualan:tulis` |
| kasir-warung | GET/PUT | /api/v1/akun, /akun/{id} | `akun:kelola` |
| kasir-warung | GET | /api/v1/kode-berikut | (cukup token sah) |
| kasir-warung | POST | /api/v1/pesanan-whatsapp | `pesanan:whatsapp` |
| kasir-warung | POST | /api/v1/pesanan/{kode}/serahkan, /batalkan | `penjualan:tulis` |
| kasir-warung | GET | /api/v1/piutang, /piutang/{kode} | `piutang:baca` |
| kasir-warung | POST | /api/v1/piutang/{kode}/bayar | `piutang:bayar` |
| kasir-warung | GET/POST | /api/v1/shift*, /api/v1/pengeluaran-kas | `kasir:shift` |
| kasir-warung | POST | /api/v1/shift/{nomor}/setujui | `kasir:approve` |
| kasir-warung | GET | /api/v1/audit | `audit:baca` |
| kasir-warung | GET/POST | /api/v1/webhook/whatsapp | (tanda tangan HMAC, bukan JWT) |
| layanan-pembukuan | GET | /api/v1/transaksi?dari=&sampai=&metode_bayar= | `buku:baca` |
| layanan-pembukuan | GET | /api/v1/transaksi/{kode} | `buku:baca` |
| layanan-pembukuan | GET | /api/v1/laporan/keuangan | `buku:baca` |
| layanan-stok-gudang | GET | /api/v1/stok, /stok/{sku}, /mutasi | `stok:baca` |
| layanan-stok-gudang | POST | /api/v1/stok/masuk, /transfer, /penyesuaian | `stok:kelola` |
| layanan-stok-gudang | POST | /api/v1/stok/alokasi, /reservasi/selesaikan, /reservasi/lepas | `stok:alokasi` |
| layanan-stok-gudang | POST | /api/v1/validasi-stok | `stok:validasi` |
| layanan-stok-gudang | GET/POST | /api/v1/kulakan* | `stok:baca` / `stok:kelola` |
| layanan-stok-gudang | GET | /api/v1/laporan/persediaan, /laporan/pembelian | `stok:baca` |
| layanan-stok-gudang | GET | /api/v1/audit, /peringatan | `audit:baca` |
| layanan-stok-gudang | GET/POST/PUT | /api/v1/opname* | `stok:baca` (hitung) / `stok:kelola` (buat, setujui) |
| layanan-stok-gudang | POST | /api/v1/stok/barang | `stok:daftar` |
| layanan-stok-gudang | PUT | /api/v1/stok/{sku}/batas-aman, /kapasitas | `stok:kelola` |

## 8. Port Layanan

| Layanan | Port | Keterangan |
|---|---:|---|
| ui-warung | 8084 | **Buka ini di browser** |
| Keycloak | 8080 | Admin Console: admin / admin |
| kasir-warung | 8082 | |
| layanan-pembukuan | 8081 | |
| layanan-stok-gudang | 8083 | |
| RabbitMQ AMQP / Management | 5673 / 15673 | warung / rahasia |

Setiap proyek Sail juga membuka port MySQL dan Vite: beri nilai berbeda per proyek di `.env`
(misalnya `FORWARD_DB_PORT=3306/3307/3308`, `VITE_PORT=5173/5174/5175`) agar tidak bentrok.
Bila port 8080 dipakai aplikasi lain (mis. Swagger UI), ubah `FORWARD_KEYCLOAK_PORT` dan
sesuaikan semua nilai `OIDC_*` yang memuat `8080`.

## 9. Menjalankan Semua Layanan (Checkpoint 2)

Jalankan dari terminal Ubuntu (WSL). Urutannya penting: kasir-warung lebih dulu, karena
proyek inilah yang menjalankan RabbitMQ dan Keycloak.

### 9.1 kasir-warung (+ RabbitMQ + Keycloak)

```bash
cd services/kasir-warung
# Salin blok "Checkpoint 2: Keycloak" dari .env.example ke .env, dan pastikan APP_PORT=8082
sail up -d
sail logs -f keycloak            # tunggu: "Realm 'warung' imported" … "started", lalu Ctrl+C
sail artisan migrate             # menambah kolom dicatat_oleh (tambah --seed bila produk masih kosong)
sail artisan schedule:work       # terminal tersendiri: outbox:publish setiap 5 detik
```

### 9.2 layanan-stok-gudang

```bash
cd services/layanan-stok-gudang
# Salin blok "Checkpoint 2" dari .env.example ke .env; APP_PORT=8083, RABBITMQ_PORT=5673
sail up -d && sail artisan migrate   # --seed bila stok masih kosong
sail artisan gudang:konsumsi     # terminal tersendiri
sail artisan gudang:rekap        # terminal tersendiri
```

### 9.3 layanan-pembukuan

```bash
cd services/layanan-pembukuan
# Salin blok "Checkpoint 2" dari .env.example ke .env; APP_PORT=8081, RABBITMQ_PORT=5673
sail up -d && sail artisan migrate
sail artisan pembukuan:konsumsi  # terminal tersendiri
```

### 9.4 ui-warung

```bash
cd services/ui-warung
cp .env.example .env
# Pasang dependensi lewat container (tidak perlu PHP di laptop):
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html \
    laravelsail/php85-composer:latest composer install --ignore-platform-reqs
./vendor/bin/sail up -d
sail artisan key:generate
```

Buka **http://localhost:8084**. Gunakan selalu `localhost` (bukan `127.0.0.1`), karena
issuer token Keycloak adalah `http://localhost:8080/realms/warung`.

### 9.5 Realm Keycloak diperbarui?

Keycloak hanya mengimpor realm yang belum ada. Bila `realm-warung.json` diubah:

```bash
cd services/kasir-warung && sail up -d --force-recreate keycloak
```

### 9.6 Proses latar tambahan (Roadmap Tahap 1–5)

```bash
# kasir-warung: penerbit outbox ke RabbitMQ (jadwalkan tiap 5 detik)
cd services/kasir-warung && sail artisan schedule:work

# layanan-stok-gudang: pelepasan reservasi WhatsApp kedaluwarsa (tiap menit)
cd services/layanan-stok-gudang && sail artisan schedule:work

# layanan-pembukuan: consumer pembayaran piutang
cd services/layanan-pembukuan && sail artisan pembukuan:konsumsi-pembayaran

# pemulihan pesan dari dead letter queue
cd services/layanan-stok-gudang && sail artisan gudang:replay-dlq --hapus
```

## 10. Pengujian

```bash
cd services/<layanan> && sail artisan test
npm run lint:api                 # Spectral untuk kedua kontrak OpenAPI
```

| Layanan | Test | Termasuk |
|---|---:|---|
| kasir-warung | 75 | 401/403/429, peran kasir vs pemilik, `dicatat_oleh`, token service account, alokasi/kompensasi stok, piutang terakumulasi, shift/tutup kasir, arsip & foto produk, audit, bot WhatsApp |
| layanan-stok-gudang | 65 | 401/403, validasi stok, lokasi gudang/rak, transfer, reservasi, idempotensi, kulakan, opname, kapasitas, audit/peringatan |
| layanan-pembukuan | 23 | API buku transaksi, filter tanggal WIB, 401/403/404/422, jurnal pembayaran piutang, laporan rinci |
| ui-warung | 31 | Login PKCE, logout, menu per peran, Bearer token, stok kurang, token kedaluwarsa, 403, halaman piutang/kulakan/shift/laporan/pengawasan, foto produk |

Test tidak membutuhkan Keycloak: token ditandatangani kunci RSA khusus test
(`tests/Fixtures/*.pem`, bukan kunci sungguhan) dan JWKS dipalsukan dengan `Http::fake()`.

## 11. Repository

GitHub: https://github.com/zaky573/warung-kelontong
