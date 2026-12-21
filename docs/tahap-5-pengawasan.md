# Tahap 5 — Audit, Pengawasan, dan Pencegahan Kecurangan

Status: **kode dan test otomatis selesai**.

## Audit aktivitas

- Tabel `audit_log` di kasir-warung dan layanan-stok-gudang: pengguna, peran, aktivitas, referensi,
  data sebelum/sesudah, alasan, hasil, status HTTP, IP, waktu.
- Dicatat eksplisit pada aksi penting: produk (buat/ubah/arsip + histori harga), penjualan/pesanan WhatsApp,
  serah/batal pesanan, pembayaran piutang, shift/pengeluaran, stok masuk/transfer/penyesuaian,
  kulakan, opname, retur.
- `GET /api/v1/audit` (scope `audit:baca`, khusus pemilik) di kedua layanan. **Tidak ada endpoint hapus.**
- Mutasi stok menyimpan `saldo_sebelum` dan `saldo_sesudah`, melengkapi jejak perubahan stok.

## Stock opname

- Tabel `opname` + `opname_item`; `POST /opname` memotret saldo sistem semua SKU/lokasi.
- Pengisian hitung fisik (`PUT /opname/{nomor}/hitung`) oleh pemilik atau kasir yang ditugaskan.
- Selisih **tidak** mengubah stok sampai `POST /opname/{nomor}/setujui` (pemilik) yang membuat mutasi
  penyesuaian ber-alasan dan ber-referensi unik.

## Retur dan barang rusak/kedaluwarsa

> **Catatan (Desember 2026):** sistem retur dihapus atas permintaan pengguna. Tabel `retur` dan
> datanya tetap tersimpan di database, tetapi tidak ada lagi menu, rute, atau controller retur.
> Bagian di bawah adalah catatan sejarah implementasinya.

- Tabel `retur`; pengajuan (jenis pelanggan/rusak/kedaluwarsa, layak jual atau tidak).
- Keputusan pemilik: retur layak jual yang disetujui menambah stok rak lewat mutasi; barang rusak hanya dicatat.
- Satu retur hanya dapat diputuskan sekali.

## Peringatan aktivitas tidak wajar

`GET /api/v1/peringatan` (pemilik) menandai: penyesuaian stok berulang oleh pengguna yang sama dalam sehari,
retur berulang per SKU, total selisih opname besar, dan lonjakan harga modal > 20%.

## Keamanan akun dan data

- Akun individual di Keycloak; password di-hash provider; role diperiksa backend.
- Secret hanya di `.env` (tidak di Git/ZIP).
- Backup/restore: `scripts/cadangkan-database.php` dan `scripts/pulihkan-database.php` (SQLite terbukti
  dapat dipulihkan; MySQL memakai mysqldump bila tersedia).
- Akses audit melalui aplikasi dibatasi scope; tidak ada penghapusan dari aplikasi.

## Pengujian

- `PengawasanTahap5Test` (gudang): audit tercatat & terbaca, saldo sebelum/sesudah, opname butuh persetujuan,
  retur layak jual menambah rak, retur rusak tidak menambah stok, peringatan penyesuaian berulang.
- `AuditTahap5Test` (kasir): audit perubahan harga menyimpan sebelum/sesudah dan alasan, audit penjualan,
  tidak ada endpoint DELETE audit.

## Belum / catatan

- Peringatan selisih kas dan login gagal berulang belum dihitung (data tersebar antar layanan).
- Persetujuan bertingkat dengan batas nominal belum dibuat; saat ini tindakan berisiko dibatasi scope pemilik
  dan tercatat di audit.
- Uji pemulihan backup MySQL belum dapat dijalankan tanpa MySQL.
