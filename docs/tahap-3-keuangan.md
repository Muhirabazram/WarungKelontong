# Tahap 3 — Keuangan, Piutang, Kulakan, dan Tutup Kasir

Status: **kode dan test otomatis selesai**. Uji di Docker/MySQL menyusul.

## Yang dibangun

### Piutang pelanggan (kasir-warung)

- Tabel `pembayaran_piutang` (ledger): satu pembayaran = satu baris berkode `PAY-...`, menyimpan jumlah,
  penerima, dan catatan. Tidak ada hapus biasa; koreksi harus lewat mekanisme tercatat (belum dibuat).
- `GET /api/v1/piutang`, `GET /api/v1/piutang/{kode}`, `POST /api/v1/piutang/{kode}/bayar`
  (scope `piutang:baca` / `piutang:bayar`, dimiliki kasir & pemilik).
- Pembayaran tidak membuat pesanan baru; total dibatasi sisa piutang (409 bila melebihi).
- Setiap pembayaran menulis event `PembayaranPiutangDiterima` ke outbox (`pembayaran.piutang`).

### Shift & tutup kasir (kasir-warung)

- Tabel `shift_kasir` dan `pengeluaran_kas`.
- `POST /shift/buka`, `GET /shift/aktif`, `POST /shift/{nomor}/tutup`, `POST /shift/{nomor}/setujui`,
  `POST /pengeluaran-kas` (scope `kasir:shift`; persetujuan `kasir:approve` = pemilik).
- Rumus: `kas diharapkan = modal awal + penjualan tunai + pembayaran piutang − pengeluaran`.
- Selisih = kas fisik − kas diharapkan; shift ditutup harus disetujui pemilik.

### Penerimaan kulakan & harga modal (layanan-stok-gudang)

- Tabel `penerimaan_kulakan`, `penerimaan_kulakan_item`, `harga_modal_riwayat`; kolom `stok.harga_modal`.
- `POST /kulakan` (draft), `POST /kulakan/{nomor}/sahkan`, `GET /kulakan*` (scope `stok:kelola`/`stok:baca`).
- Pengesahan menambah stok gudang sejumlah barang layak (diterima − rusak), idempoten per nomor nota,
  dan memperbarui harga modal terakhir.

### Laporan

- `GET /api/v1/laporan/keuangan` (pembukuan): total penjualan, tunai, utang, pembayaran piutang, estimasi kas masuk.
- `GET /api/v1/laporan/persediaan` dan `/laporan/pembelian` (gudang): nilai persediaan memakai harga modal.

### Pembukuan

- `jurnal_pembayaran` + consumer `pembukuan:konsumsi-pembayaran` (antrean `pembukuan.pembayaran`,
  routing key `pembayaran.piutang`, DLQ sendiri).

### UI

- Menu Piutang (kasir & pemilik), Kulakan (pemilik), Tutup Kasir (kasir & pemilik), Laporan (pemilik).

## Pengujian

- `KeuanganTahap3Test` (kasir): cicilan → sisa, pelunasan → lunas, kelebihan bayar ditolak,
  pembayaran bukan penjualan baru + outbox, shift buka/tutup/selisih/setujui, dua shift ditolak.
- `KulakanTahap3Test` (gudang): draft belum menambah stok, pengesahan menambah stok layak + modal,
  idempoten, laporan persediaan, barang rusak > diterima ditolak.
- `CatatPembayaranTest` (pembukuan): valid dicatat, duplikat dilewati, jumlah tidak valid ditolak.

## Catatan

- Laporan laba kotor belum dihitung (HPP butuh metode yang harus disepakati; roadmap bagian 10).
- Bukti pembayaran berupa entri ledger berkode unik; cetak PDF belum dibuat.
- Koreksi/pembatalan pembayaran (dengan approval) belum dibuat.
