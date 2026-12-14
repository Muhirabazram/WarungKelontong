# Perbaikan Desember 2026 (A–F)

Status: **selesai di kode dan teruji otomatis di atas MySQL 8.4**.
Total test lulus: kasir 62, layanan-stok-gudang 61, layanan-pembukuan 21, ui-warung 27.

---

## A. Kelola Barang

1. **SKU otomatis.** Form tambah barang hanya meminta nama dan harga. SKU dibuat sistem
   berurutan (`BRG-001`, `BRG-002`, …) dengan pengulangan aman bila dua permintaan bersamaan.
2. **Ubah barang memakai dropdown.** Pilih SKU → nama dan harga barang itu langsung terisi
   pada kolom isian dan muncul keterangan "Data dari BRG-xxx". Klik **Simpan Perubahan** untuk
   menerapkannya. Arsip tetap memakai konfirmasi dan soft delete.

## B. Stok Gudang

1. Form **Penerimaan Barang (Gudang)** dihapus dari halaman Stok Gudang (penerimaan kini di Kulakan).
2. **Kode transfer** dibuat sistem (`TRF-…`), ditampilkan read-only, tidak dapat diketik.
3. Form penyesuaian/opname lama dihapus dari Stok Gudang. Fungsi penyesuaian dipertahankan melalui
   **Stock Opname baru di menu Pengawasan** (sesuai butir F4.3), sehingga tidak ada dua sistem
   penyesuaian stok yang berjalan bersamaan. Endpoint API `POST /stok/penyesuaian` tetap ada dan
   dipakai oleh proses opname.

## C. Piutang

1. **Mutasi pembayaran hutang** ditambahkan di bawah daftar piutang, dengan filter
   nama pelanggan, kode pesanan/kode pembayaran, dan rentang tanggal. Ringkasan jumlah dan total
   pembayaran ikut ditampilkan.
2. **Identitas pelanggan (Customer ID).**
   - Tabel `pelanggan`: kode otomatis (`CUST-0001`), nama, nomor telepon.
   - Nama yang sama tidak otomatis dianggap orang yang sama: kode pelanggan yang membedakan.
   - POS memiliki tombol **Cari Pelanggan**: hasil pencarian menampilkan kode, nama, telepon, dan
     total hutang; jika nama & nomor cocok persis sistem menandainya.
   - Bila tidak ada hasil: keterangan "Pelanggan baru" + tombol daftar.
   - Data pelanggan terpilih dapat diperbarui (nama/telepon berubah).
   - Mencari dengan nama saja menampilkan semua pelanggan bernama sama beserta nomor dan hutangnya.
   - **Simpan Transaksi** tidak aktif untuk kasbon sampai pelanggan dipilih.
   - Transaksi utang ke API kini wajib membawa `pelanggan_kode`.
3. **Tutup kasir otomatis.** Form tutup shift menampilkan (read-only) penjualan tunai,
   pembayaran hutang, pengeluaran, dan kas yang diharapkan; kas fisik diisi manual lalu selisih dihitung.

## D. Kulakan

1. SKU pada baris barang memakai **dropdown** (bukan ketik manual); nama barang tampil dari pilihan.
2. **Bukti nota/foto** dapat diunggah (jpg, jpeg, png, webp, pdf · maks 5 MB). Nota disimpan di
   `public/nota-kulakan` layanan inventori dan ditautkan ("Lihat nota") pada daftar kulakan.

## E. Tutup Kasir

1. Pembayaran tunai/hutang terisi otomatis dari transaksi (lihat C3).
2. Untuk **peran kasir**, POS Kasir, Stok Gudang, dan Piutang diblokir sampai shift dibuka
   (middleware UI + penjagaan backend pada endpoint penjualan POS). Halaman Tutup Kasir tetap
   dapat dibuka karena di situlah tombol **Buka Shift** berada.

## F. Pengawasan (dirombak & disederhanakan)

### Stock Opname

- Sesi dibuat untuk **satu lokasi** (Gudang atau Rak) oleh pemilik.
- Alur status: **Draft → Dihitung → Menunggu Persetujuan → Disetujui / Ditolak**
  (nilai teknis `draf`, `dihitung`, `menunggu`, `disetujui`, `ditolak`).
- Kasir/pemilik mengisi stok fisik; selisih dihitung otomatis (`fisik − sistem`) dan **alasan wajib**
  bila selisih ≠ 0. Hasil dikirim untuk persetujuan.
- Stok **tidak berubah** saat hitung atau kirim; hanya setelah pemilik menyetujui.
- Penolakan menyimpan catatan dan stok tidak berubah.
- Pengamanan:
  - stok rak yang direservasi WhatsApp tidak boleh dianggap hilang (persetujuan ditolak bila fisik < reservasi);
  - bila saldo berubah selama pemeriksaan (ada penjualan/transfer), persetujuan ditolak dan minta hitung ulang,
    sehingga hasil opname tidak menimpa transaksi;
  - setiap penyesuaian masuk riwayat mutasi dengan referensi unik.

### Retur Barang

- **Asal retur** (dropdown): Pelanggan / Distributor.
- **Alasan retur** (dropdown terpisah): Rusak, Kedaluwarsa, Salah Barang, Tidak Sesuai Pesanan, Lainnya.
- Form: asal, SKU (dropdown), jumlah, alasan, layak jual, nomor referensi (POS asal / nota kulakan),
  keterangan, lokasi asal (distributor), uang dikembalikan (pelanggan).
- Status: **Diajukan → Disetujui / Ditolak → Selesai**.
- Stok baru berubah saat pemilik **menyelesaikan** retur:
  - pelanggan + layak jual → stok rak bertambah (mutasi `retur`);
  - pelanggan + tidak layak jual → hanya dicatat (karantina), stok tidak bertambah;
  - distributor → stok lokasi asal (gudang/rak) berkurang (mutasi `retur-keluar`).
- Retur tidak dapat diproses dua kali (status dikunci di transaksi database).
- Hak akses: kasir hanya dapat mengajukan retur pelanggan; retur distributor, persetujuan, dan
  penyelesaian hanya pemilik (dibatasi scope `stok:kelola` di backend).

### Tampilan

Menu Pengawasan kini hanya berisi **Stock Opname** dan **Retur Barang** dengan gaya hijau/terang
yang sama seperti halaman lain. Audit aktivitas dipindah ke menu tersendiri **Audit Aktivitas**
(khusus pemilik).

---

## Berkas utama yang diubah

### kasir-warung
- `app/Http/Controllers/Api/ProdukController.php` (SKU otomatis), `PesananController.php` (validasi pelanggan + shift), `PiutangController.php` (mutasi pembayaran), `ShiftKasirController.php` (audit), `PelangganController.php` (baru)
- `app/Penjualan/LayananPesanan.php` (pelanggan_kode), `app/Services/InventoryClient.php`
- `app/Models/Pelanggan.php` (baru), `Pesanan.php`
- `database/migrations/2026_12_13_000001_pelanggan_dan_kode_pelanggan_pesanan.php`
- `routes/api.php`, test `KasirPerbaikanTest.php` dan pembaruan test lain

### layanan-stok-gudang
- `app/Gudang/Inventori.php` (`tambahRak`, `kurangiLokasi`, saldo mutasi), `app/Http/Controllers/Api/OpnameController.php` (ditulis ulang), `ReturController.php` (ditulis ulang), `KulakanController.php` (bukti nota)
- `app/Models/Opname.php`, `OpnameItem.php`, `Retur.php`, `PenerimaanKulakan.php`
- `database/migrations/2026_12_13_000001_opname_retur_sederhana.php`, `..._000002_bukti_nota_kulakan.php`
- `routes/api.php`, test `PengawasanTahap5Test.php` (ditulis ulang)

### ui-warung
- Controller: `PosController`, `ProdukController`, `StokController`, `PiutangController`, `KulakanController`, `ShiftController`, `PengawasanController`, `AuditController` (baru)
- Middleware: `WajibShiftTerbuka` (baru), `Services/WarungApi.php` (PUT/DELETE/multipart)
- View: `produk`, `stok`, `pos`, `piutang`, `kulakan`, `shift`, `pengawasan`, `audit`
- `config/warung.php` (menu), `routes/web.php`, `bootstrap/app.php`

### keycloak
- Tidak ada scope baru yang diperlukan; scope `stok:kelola`, `stok:baca`, `audit:baca`, `piutang:*`, `kasir:*` sudah ada dari tahap sebelumnya.

---

## Cara menggunakan

1. **Pemilik membuat shift** di menu Tutup Kasir (Buka Shift) bila kasir akan berjualan.
2. **Kasir** membuka POS Kasir → pilih barang → untuk kasbon klik **Cari Pelanggan** (nama/telepon),
   pilih atau daftarkan pelanggan → barulah **Simpan Transaksi** aktif.
3. **Pemilik** menerima pembayaran hutang di menu Piutang; mutasi pembayaran tampil di bawah dengan filter.
4. **Pemilik** menambah kulakan di menu Kulakan (SKU dropdown + unggah nota), lalu **Sahkan**.
5. **Pemilik** membuat sesi Stock Opname di Pengawasan; **kasir** menghitung; **pemilik** menyetujui
   atau menolak. Perubahan stok hanya terjadi setelah disetujui.
6. **Retur**: siapa pun yang berhak mengajukan; pemilik menyetujui lalu menyelesaikan.
7. **Audit Aktivitas** (menu terpisah) menampilkan jejak tindakan di layanan kasir dan inventori.

## Hasil pengujian

| Layanan | Test lulus |
|---|---:|
| kasir-warung (termasuk `KasirPerbaikanTest`: SKU otomatis, pelanggan, mutasi piutang) | 62 |
| layanan-stok-gudang (termasuk opname 2 lokasi, bentrok stok, reservasi, retur 4 skenario) | 61 |
| layanan-pembukuan | 21 |
| ui-warung (halaman baru + guard shift + alur POS) | 27 |

Uji otomatis mewakili dua peran: token kasir dan token pemilik (401/403) sudah diuji di suite
autentikasi tiap layanan. Uji klik manual di browser disarankan setelah login dengan
`kasir1 / Kasir-12345` dan `pemilik1 / Pemilik-12345`.

## Dampak ke fitur lama

- POS, Kelola Barang, Stok Gudang, Piutang, Kulakan, Tutup Kasir, reservasi WhatsApp tetap berjalan;
  seluruh test lama diperbarui dan lulus.
- Form **stok awal** saat menambah barang dihapus (sengaja): stok masuk lewat Kulakan/transfer/opname.
- Form penyesuaian di Stok Gudang dipindah ke Pengawasan (sengaja), bukan dihapus fungsinya.
- Kasir wajib membuka shift sebelum POS/Stok/Piutang (baru).
- Data lama tidak dihapus; kolom baru ditambahkan dengan migrasi dan data retur lama diisi ulang
  ke kolom asal/alasan.

## Yang masih terbatas

- Antrean prioritas POS vs WhatsApp belum eksplisit (prinsipnya reservasi yang lebih dulu menang).
- Uang kembali pada retur dicatat sebagai angka dan dikaitkan ke transaksi POS asal, belum membuat
  transaksi kas keluar otomatis.
- Bukti retur distributor masih berupa nomor referensi nota, bukan unggahan berkas.
- Koreksi/pembatalan pembayaran piutang dengan persetujuan berlapis belum dibuat.
