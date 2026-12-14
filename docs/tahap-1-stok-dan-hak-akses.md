# Tahap 1 — Stok Gudang/Rak, Reservasi, dan Hak Akses

Status: **inti selesai dan diuji** (test otomatis hijau). Uji Docker/RabbitMQ menyusul saat lingkungan menyala.

## Ringkasan perubahan

### layanan-stok-gudang (sumber kebenaran inventori)

- Tabel `stok` kini per lokasi: kolom `lokasi` (`gudang`/`rak`) + unique `(sku, lokasi)`, serta `direservasi`.
  `tersedia = jumlah - direservasi`.
- Tabel `reservasi`: alokasi pesanan WhatsApp dengan kedaluwarsa.
- `stok_movemen` diperkaya: `lokasi`, `jenis` (masuk, transfer-keluar/masuk, penjualan, penyesuaian, kompensasi), `referensi`, `keterangan`, `dicatat_oleh`.
- `App\Gudang\Inventori`:
  - `masuk`, `transfer` (gudang → rak), `penyesuaian` (alasan wajib);
  - `alokasi` POS (langsung dikonsumsi) dan WhatsApp (reservasi);
  - `selesaikan`, `lepas`, `kedaluwarsakan`;
  - semua perubahan memakai transaksi + `lockForUpdate()` + pemeriksaan ulang saldo;
  - idempoten berdasarkan nomor referensi/kode.
- Endpoint baru: `POST /stok/masuk`, `/stok/transfer`, `/stok/penyesuaian` (scope `stok:kelola`),
  `/stok/alokasi`, `/stok/reservasi/selesaikan`, `/stok/reservasi/lepas` (scope `stok:alokasi`),
  `GET /mutasi` (scope `stok:baca`).
- `POST /validasi-stok` sekarang memeriksa stok **rak** yang tersedia.
- Consumer `gudang.stok` tidak lagi mengurangi stok gudang saat penjualan; event ber-flag
  `stok_dialokasikan` dilewati (stok sudah ditangani saat alokasi), event lama tetap diproses ke **rak**.
- Perintah baru: `stok:kedaluwarsakan` (dijadwalkan tiap menit), `gudang:replay-dlq`.

### kasir-warung

- Sebelum pesanan disimpan, stok rak dialokasikan ke layanan inventori:
  - POS → dikonsumsi langsung (dua transaksi tidak bisa mengambil unit terakhir bersama-sama);
  - WhatsApp → reservasi (TTL, default 30 menit).
- Bila penyimpanan gagal setelah alokasi, stok dikompensasi (`/stok/reservasi/lepas`).
- Event `TransaksiTercatat` membawa `stok_dialokasikan: true`.
- Endpoint `POST /pesanan/{kode}/serahkan` (menyelesaikan reservasi) dan `/batalkan` (melepas reservasi).
- Kolom `pesanan.diserahkan_pada`, `dibatalkan_pada`, `alasan_batal`.
- Perintah `produk:selaras-stok` untuk menyelaraskan proyeksi `produk.stok` dengan inventori.
- `produk.stok` kini hanya proyeksi/cache stok rak; keputusan stok ada di layanan inventori.

### Keycloak & UI

- Scope baru: `stok:kelola` (pemilik), `stok:alokasi` (service account kasir-warung).
- `stok:baca` kini juga dimiliki kasir (hanya baca).
- UI Stok Gudang: tabel gudang/rak/tersedia + form masuk, transfer, penyesuaian (hanya tampil untuk pemilik);
  daftar mutasi terakhir. Kasir hanya melihat.
- Form tambah barang di Kelola Barang disembunyikan untuk kasir.

## Pengujian otomatis

| Layanan | Hasil |
|---|---|
| kasir-warung | 34 lulus |
| layanan-stok-gudang | 43 lulus (termasuk `InventoriTahap1Test`: 15 skenario) |
| layanan-pembukuan | 18 lulus |
| ui-warung | 21 lulus |

Skenario Tahap 1 yang diuji: penerimaan gudang, idempotensi referensi, transfer dua lokasi,
transfer melebihi stok, penyesuaian ber-alasan, alokasi POS, unit terakhir, reservasi WhatsApp,
webhook ganda, penyelesaian, pelepasan, kedaluwarsa, kompensasi POS, penjualan tidak mengurangi gudang,
403 kasir saat mengubah stok.

## Yang belum dapat diverifikasi di sesi ini

- Uji nyata dengan MySQL + Docker + RabbitMQ (Docker Desktop tidak berjalan).
- Uji beban konkurensi sungguhan (SQLite test tidak punya row lock; logika memakai `lockForUpdate()` yang berlaku di MySQL).
- Koneksi WhatsApp sungguhan (Tahap 4).

## Catatan keputusan

- **Prioritas POS vs WhatsApp:** reservasi yang lebih dulu berhasil dihormati; permintaan berikutnya ditolak bila
  stok tersedia habis. Antrean prioritas eksplisit belum dibuat karena membutuhkan broker/penjadwal tambahan.
- Setelah migrasi, stok rak awal bernilai 0 untuk data lama; pemilik harus melakukan transfer gudang → rak
  (proses bisnis yang memang diatur roadmap) atau menjalankan seeder demo.
