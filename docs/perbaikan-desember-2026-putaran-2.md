# Perbaikan Desember 2026 — Putaran 2

Status: selesai di kode, teruji otomatis di MySQL 8.4.
Test lulus: kasir-warung 62, layanan-stok-gudang 62, layanan-pembukuan 21, ui-warung 27.

## 1. Kasir dapat memindahkan barang gudang → rak

- Scope baru `stok:transfer` (Keycloak) diberikan ke peran `kasir` dan `pemilik`.
- Endpoint `POST /api/v1/stok/transfer` di layanan inventori memakai scope tersebut,
  sehingga kasir boleh transfer tetapi tetap **tidak** boleh penyesuaian/penerimaan (`stok:kelola`).
- Form transfer di halaman Stok Gudang tampil untuk kasir dan pemilik.
- Kode transfer dibuat otomatis oleh layanan inventori (`TRF-001`, ...) dan tidak dapat diketik.

## 2. Kode pendek

Semua kode baru dibuat pendek berurutan (tabel `nomor_urut`, aman untuk permintaan bersamaan):

| Dokumen | Contoh baru |
|---|---|
| Pesanan POS | `POS-001` |
| Pesanan WhatsApp | `WA-001` |
| Pembayaran piutang | `PAY-001` |
| Shift kasir | `SHIFT-001` |
| Pengeluaran kas | `OUT-001` |
| Kulakan | `KUL-001` |
| Stock opname | `OPN-001` |
| Retur | `RET-001` |
| Transfer stok | `TRF-001` |
| Pelanggan | `CUST-0001` |
| Produk | `BRG-001` |
| Mutasi/penyesuaian opname | `OPN-001-BRG-001-rak` |

Catatan: data lama tetap memakai kode lamanya (tidak ada data yang dihapus/ditulis ulang).
Hanya dokumen baru yang mendapat kode pendek.

## 3. Filter piutang

Filter (nama pelanggan, kode, tanggal dari/sampai) kini berlaku untuk **daftar piutang pelanggan**
dan **mutasi pembayaran hutang** sekaligus.

## 4. Kotak isian uang rupiah

- Komponen `partials/uang.blade.php`: tampilan berformat ribuan (`1.000.000`), nilai asli dikirim lewat
  hidden input. Tidak ada lagi panah naik/turun untuk uang.
- Diterapkan pada: pembayaran piutang, modal awal shift, kas fisik, pengeluaran kas, harga produk
  (tambah/ubah), harga beli kulakan, dan uang kembali retur.
- Jumlah barang tetap memakai input angka biasa (panah cocok untuk menghitung unit).

## 5. Audit aktivitas dirapikan

- Filter **Pengguna** dan **Aktivitas** berupa dropdown (pilihan dari data audit kedua layanan).
- Aktivitas ditampilkan dengan label manusiawi (mis. `stok.transfer` → "Transfer gudang ke rak").
- Kolom "Sebelum → Sesudah" tidak lagi menampilkan JSON mentah: hanya perubahan yang berarti,
  dengan format rupiah untuk harga/total/kas (mis. "Harga: Rp10.000 → Rp12.000").

## 6. Angka aman stok

Kolom **Batas aman** ditampilkan untuk gudang dan rak:
- gudang: nilai `stok_minimum` barang;
- rak: `stok_minimum` rak, atau ambang `BATAS_AMAN_RAK` (default 5) bila belum diisi.
Status "aman / menipis / perlu kulakan" dihitung dari angka tersebut.

## 7. Cetak laporan

Halaman Laporan punya tombol **Cetak Laporan** dengan CSS cetak: menu, tombol, dan form disembunyikan,
kartu tidak terpotong antar halaman, dan judul + rentang tanggal ikut tercetak.

## 8. Menu atas

Bila menu lebih dari 4 item, empat item pertama tampil langsung dan sisanya masuk dropdown
**Lainnya ▾** (menutup otomatis saat klik di luar).

## Berkas utama

- kasir-warung: `app/Support/Penomoran.php`, `app/Http/Controllers/Api/{Pesanan,Piutang,ShiftKasir,Produk,Pelanggan,Audit}Controller.php`,
  `app/Whatsapp/BotWarung.php`, migration `nomor_urut`.
- layanan-stok-gudang: `app/Support/Penomoran.php`, `app/Gudang/Inventori.php`, `app/Models/Stok.php`,
  `app/Http/Controllers/Api/{MutasiStok,Kulakan,Opname,Retur,Audit}Controller.php`, `config/warung.php`, migration `nomor_urut`.
- ui-warung: `layouts/app.blade.php`, `partials/uang.blade.php`, `Support/Aktivitas.php`,
  controller `Stok`, `Piutang`, `Pos`, `Audit`, view `stok`, `piutang`, `produk`, `kulakan`, `shift`, `laporan`, `audit`.
- keycloak: `realm-warung.json` (scope `stok:transfer`).

## Dampak ke fitur lama

- Semua test lama tetap lulus setelah disesuaikan (kode pendek, scope transfer).
- Kasir mendapat hak tambahan **hanya** untuk transfer gudang → rak.
- Data lama tidak dihapus; kode panjang lama tetap dapat dibaca.
- Realm Keycloak diimpor ulang (container dibuat ulang) agar scope baru berlaku; sesi login lama perlu login ulang.

## Putaran 3 (13 Des 2026)

### Pratinjau kode otomatis

- Endpoint baru `GET /api/v1/kode-berikut` (kasir & gudang) mengembalikan nomor berikutnya **tanpa memakainya**.
- Ditampilkan pada form: tambah produk (`BRG-…`), transfer stok (`TRF-…`), kulakan (`KUL-…`),
  stock opname (`OPN-…`), retur (`RET-…`), pembayaran piutang (`PAY-…`), dan buka shift (`SHIFT-…`).
- Nomor final tetap dibuat saat menyimpan; bila ada transaksi lain pada saat yang sama, nomornya dapat berbeda.

### Perbaikan pembayaran piutang

- **Penyebab:** setiap baris form pembayaran memakai id HTML yang sama (`uang-jumlah-raw`).
  Saat kasir mengetik jumlah di baris kedua/ketiga, JavaScript memperbarui hidden input baris pertama;
  baris yang dipilih tetap bernilai 0 sehingga ditolak validasi 422 **tanpa pesan yang terlihat**.
- **Perbaikan:** id unik per baris (`uang-jumlah-<kode pesanan>`), pesan validasi kini tampil di bagian atas
  halaman, dan test regresi memastikan id tiap baris unik.
## Putaran 4 (14 Des 2026)

1. **Piutang:** ditambah kotak pencarian `cari` (nama pelanggan atau kode) dan filter yang sama berlaku
   untuk daftar piutang maupun mutasi pembayaran.
2. **Transfer stok:** rak kini punya `kapasitas`; jumlah transfer dibatasi
   `min(stok gudang, kapasitas rak − isi rak)`. Form menampilkan isi/kapasitas/sisa dan memasang atribut `max`.
   Backend menolak dengan 409 bila melebihi.
3. **Barang baru langsung terdaftar di inventori:** menambah produk di kasir memanggil
   `POST /api/v1/stok/barang` (scope `stok:daftar`) sehingga baris gudang & rak langsung ada.
   Form tambah barang meminta batas aman gudang, batas aman rak, dan kapasitas rak.
   Bila inventori tidak terjangkau, produk tidak dibuat (503) agar tidak ada data menggantung.
4. **Pemilik mengubah batas aman:** `PUT /api/v1/stok/{sku}/batas-aman` + kartu "Atur Batas Aman" di halaman Stok.
5. **Batas baris:** tabel stok maksimal ±10 baris dan mutasi ±12 baris; sisanya digulir
   (header tabel tetap terlihat).
6. **Filter & pencarian stok:** `GET /stok?cari=&lokasi=&kritis=`; halaman Stok punya filter untuk stok
   (pencarian, lokasi, status) dan untuk mutasi (jenis, tanggal dari/sampai).
7. **Cek nomor transaksi retur:** saat kode transaksi POS / nota kulakan diketik, UI memanggil
   `GET /cek-referensi` dan menampilkan keterangan kecil di bawah kolom: ditemukan (dengan total) atau tidak.
8. **Detail persetujuan & audit:** tombol setujui kulakan, retur, tutup kasir memakai konfirmasi berisi angka
   penting; baris retur punya detail (referensi, layak jual, uang kembali, pemohon, keterangan);
   audit menampilkan tabel detail sebelum → sesudah per medan, referensi, dan IP.

Test akhir: kasir-warung 63, layanan-stok-gudang 66, layanan-pembukuan 21, ui-warung 27.

## Putaran 5 (14 Des 2026)

1. **Semua tabel >10 baris** otomatis dapat digulir (skrip global di layout; header tabel tetap terlihat saat digulir).
2. **POS:** keranjang disimpan di `sessionStorage`, jadi tidak hilang saat menekan Cari Pelanggan, Daftar, Pilih, atau Ganti Pelanggan. Keranjang dihapus setelah transaksi berhasil.
3. **Detail transaksi:** tombol "detail" ditambahkan pada piutang pelanggan, mutasi pembayaran hutang, riwayat shift, penerimaan kulakan, mutasi stok, dan audit (tabel sebelum → sesudah, referensi, IP).
4. **Sistem Retur Barang dihapus** dari semua role (UI, rute, controller, model, test). Tabel `retur` dan data lamanya tetap ada di database.
5. **Kelola akun pegawai oleh pemilik:** halaman Akun Saya menampilkan daftar akun Keycloak; pemilik dapat mengubah nama, email, status aktif, peran (kasir/pemilik), dan mereset kata sandi. Diimplementasikan lewat Keycloak Admin API dengan service account `manajemen-warung`; setiap perubahan masuk `audit_log`.
6. **Arsip produk diperbaiki:** pesan kegagalan kini tampil di halaman, dan stok fisik tidak lagi memblokir arsip (yang diblokir hanya reservasi aktif atau pesanan aktif).
7. **Kapasitas gudang & rak** dapat diatur pemilik lewat form "Atur Kapasitas" (kapasitas rak tetap membatasi transfer).
8. **Kulakan oleh kasir:** kasir boleh membuat nota (scope `kulakan:ajukan`); pengesahan tetap khusus pemilik (`stok:kelola`).
9. **Laporan lebih rinci:** `GET /api/v1/laporan/rincian` (pembukuan) menggabungkan tiap transaksi penjualan dan pembayaran piutang secara kronologis; halaman Laporan juga menampilkan rincian mutasi stok. Semuanya ikut tercetak.

Tambahan scope Keycloak: `kulakan:ajukan`, `akun:kelola` (pemilik), `stok:daftar` (service account kasir).
Test akhir: kasir-warung 66, layanan-stok-gudang 64, layanan-pembukuan 23, ui-warung 26.

## Putaran 6 (14 Des 2026)

1. **Kapasitas gudang bernilai angka:** baris gudang lama diisi kapasitas bawaan (1000, dapat diubah pemilik lewat "Atur Kapasitas"); kolom kapasitas kini menampilkan angka untuk gudang dan rak.
2. **Audit:** kolom "Perubahan" hanya menampilkan tombol **detail**; seluruh isi perubahan ada di dalamnya.
3. **Arsip barang diperbaiki**: penyebab sebenarnya adalah service account kasir tidak memiliki scope `stok:baca` untuk memeriksa reservasi, sehingga arsip gagal dengan 503. Scope ditambahkan. Stok fisik tidak memblokir arsip; yang memblokir hanya reservasi aktif atau pesanan aktif. Setelah keduanya kosong, arsip berhasil.
4. **Laporan ditulis sebagai laporan biasa**: baris "label ........ nilai" per bagian (penjualan, penerimaan kas, persediaan, pembelian), bukan kotak-kotak tabel. Bagian rincian dihapus dari halaman laporan.

## Putaran 7 (14 Des 2026)

- **Halaman Pesanan baru** di UI (menu Pesanan, kasir & pemilik): daftar pesanan dengan tombol
  **Serahkan / Sudah Diambil** dan **Batalkan**.
  - Serah terima pesanan WhatsApp menyelesaikan reservasi: stok fisik rak berkurang dan reservasi dilepas.
  - Bila reservasi sudah kedaluwarsa/dilepas tetapi barang tetap diambil, serah terima tetap mengurangi
    stok fisik (sekali saja) agar stok tidak dihitung dua kali; bila stok rak tidak cukup, ditolak dengan pesan jelas.
  - Pembatalan melepas reservasi (atau mengompensasi konsumsi POS).
- `GET /api/v1/pesanan` kini dapat dibaca kasir juga, agar kasir dapat melakukan serah terima.
- Scope baru `pesanan:serah` (kasir & pemilik) untuk serah/batal.
- Adapter WhatsApp generik diperluas (Fonnte/Wablas) dan driver pengiriman `fonnte` ditambahkan.

Test akhir: kasir-warung 68, layanan-stok-gudang 65, layanan-pembukuan 23, ui-warung 28.





