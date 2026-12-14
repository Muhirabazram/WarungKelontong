# CP2 — Firewall: Autentikasi dan UI Layanan Utama

> Draf laporan singkat Checkpoint 2 (1–2 halaman). Lengkapi bagian bertanda **[isi]**,
> tempel tangkapan layar dari laptop demo, lalu ekspor menjadi `CP2 - Firewall.pdf`.

## 1. Identitas Kelompok

| | |
|---|---|
| Nama kelompok | Firewall |
| Topik / mitra | Aplikasi Kasir Digital Warung Kelontong (UMKM retail sembako) |
| Anggota | Hafizh Zidan Handrian (1224002) · Lutfiana Faisal Patah (3224018) · Muhammad Irfan Abdul Aziz Ramdani (1224014) · Zaky Permana Sidiq (1224015) |
| Repositori | https://github.com/zaky573/warung-kelontong |

## 2. Akun Uji

Akun dibuat otomatis dari `keycloak/realm-warung.json` saat Keycloak pertama kali menyala
(berperan sebagai seeder). Kata sandi khusus demo, disimpan Keycloak sebagai hash.

| Username | Kata sandi demo | Peran | Untuk menunjukkan |
|---|---|---|---|
| `kasir1` (Siti Aminah) | `Kasir-12345` | kasir | POS, simpan transaksi |
| `pemilik1` (Ratna Jaya) | `Pemilik-12345` | pemilik | Buku transaksi, kelola barang, stok gudang |
| `pegawai-baru` (Budi Santoso) | `Pegawai-12345` | — (tanpa peran) | Bisa login, tetapi semua data ditolak 403 |

## 3. Peta Akses

| Halaman UI | Endpoint API yang dipanggil | Scope | kasir | pemilik |
|---|---|---|:-:|:-:|
| POS Kasir `/pos` | GET kasir-warung `/api/v1/produk` | `produk:baca` | ✓ | ✓ |
| POS Kasir (simpan) | POST kasir-warung `/api/v1/penjualan` | `penjualan:tulis` | ✓ | 403 |
| Buku Transaksi `/buku` | GET pembukuan `/api/v1/transaksi` | `buku:baca` | 403 | ✓ |
| Detail transaksi `/buku/{kode}` | GET pembukuan `/api/v1/transaksi/{kode}` | `buku:baca` | 403 | ✓ |
| Kelola Barang `/produk` | GET/POST kasir-warung `/api/v1/produk` | `produk:kelola` (POST) | 403 | ✓ |
| Stok Gudang `/stok-gudang` | GET stok-gudang `/api/v1/stok` | `stok:baca` | 403 | ✓ |
| Akun Saya `/akun` | GET kasir-warung `/api/v1/saya` | (token sah) | ✓ | ✓ |
| — | POST kasir-warung `/api/v1/pesanan-whatsapp` | `pesanan:whatsapp` | 403 | 403 (hanya klien `whatsapp-gateway`) |
| — | POST stok-gudang `/api/v1/validasi-stok` | `stok:validasi` | 403 | 403 (hanya klien `kasir-warung`) |

Tanpa token, semua endpoint menjawab **401**. Menu UI disembunyikan sesuai peran; bila
halaman dibuka langsung lewat URL, UI tetap meneruskan permintaan dan **API** yang menolak 403.

## 4. Tangkapan Layar

**[isi]** Tempel dari laptop demo:

1. Halaman login (dan halaman login Keycloak).
2. POS kasir dengan keranjang dan struk setelah transaksi tersimpan.
3. Buku transaksi pemilik (filter tanggal) dan halaman detail.
4. Respons 401: `curl -i http://localhost:8082/api/v1/produk` tanpa token.
5. Respons 403: kasir membuka `http://localhost:8084/buku` → halaman "Akses ditolak".
6. Pesan galat di UI: stok kurang (409) dan sesi berakhir karena token kedaluwarsa.

## 5. Alur Data

Kasir menyimpan transaksi di UI → `POST /api/v1/penjualan` (kasir-warung) dengan token kasir →
transaksi dan pesan outbox tersimpan dalam satu transaksi basis data → `outbox:publish` setiap
5 detik menerbitkan `TransaksiTercatat` ke RabbitMQ (`warung.transaksi`) → consumer
`pembukuan:konsumsi` mencatat jurnal → pemilik melihatnya di Buku Transaksi lewat
`GET /api/v1/transaksi` (layanan-pembukuan), lengkap dengan nama kasir yang mencatat.

## 6. Pembagian Tugas

**[isi sesuai pekerjaan sebenarnya]**

| Anggota | Pekerjaan |
|---|---|
| Hafizh Zidan Handrian | |
| Lutfiana Faisal Patah | |
| Muhammad Irfan Abdul Aziz Ramdani | |
| Zaky Permana Sidiq | |

---

## Lampiran: Skenario Demo (± 5 menit)

1. **Login kasir** — `http://localhost:8084` → Masuk → `kasir1`. Menu hanya POS Kasir & Akun Saya.
2. **POS** — pilih 2 Beras + 1 Minyak → Simpan → struk tampil, "dicatat oleh kasir1".
3. **Error stok** — tambah Minyak Goreng melebihi stok rak (UI memberi peringatan merah) → Simpan → pesan "Stok Rak di Kasir Tidak Cukup" (409) dari API.
4. **403** — sebagai kasir, ketik `http://localhost:8084/buku` → "Akses ditolak (HTTP 403)".
5. **401** — terminal: `curl -i http://localhost:8082/api/v1/produk` → 401 + `WWW-Authenticate`.
6. **Logout → login pemilik** (`pemilik1`) → Buku Transaksi: transaksi dari langkah 2 sudah ada.
   Tunjukkan juga RabbitMQ Management (`http://localhost:15673`) bila ditanya alurnya.
7. **Token kedaluwarsa** — biarkan sesi > 5 menit (atau ubah *Access Token Lifespan* realm menjadi
   1 menit di Admin Console), lalu muat ulang halaman → pesan "access token sudah kedaluwarsa".
8. **Hash kata sandi** — Admin Console Keycloak → Users → kasir1 → Credentials: hanya tersimpan hash.

### Checklist sebelum demo

- [ ] Semua container menyala: kasir-warung (+ mysql, rabbitmq, keycloak), stok-gudang, pembukuan, ui-warung.
- [ ] Terminal berjalan: `schedule:work` (kasir), `gudang:konsumsi`, `gudang:rekap`, `pembukuan:konsumsi`.
- [ ] Login `kasir1`, `pemilik1`, `pegawai-baru` berhasil.
- [ ] Transaksi POS muncul di buku transaksi.
- [ ] `.env` tiap layanan berisi blok Checkpoint 2; tidak ada secret di kode.
- [ ] Laporan `CP2 - Firewall.pdf` diunggah ke Google Classroom sebelum sesi demo.
