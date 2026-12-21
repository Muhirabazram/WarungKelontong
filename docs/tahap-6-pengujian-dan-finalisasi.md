# Tahap 6 — Pengujian Menyeluruh dan Finalisasi

Status: **pengujian otomatis semua layanan hijau**. Uji end-to-end Docker menunggu Docker Desktop/MySQL menyala.

## Hasil pengujian otomatis (12 Des 2026)

| Layanan | Test | Hasil |
|---|---:|---|
| kasir-warung | 75 | lulus |
| layanan-stok-gudang | 65 | lulus |
| layanan-pembukuan | 23 | lulus |
| ui-warung | 31 | lulus |
| **Total** | **194** | **lulus** |

Cakupan penting:

- Autentikasi/otorisasi (401/403/429), scope per peran dan service account.
- Stok gudang/rak, transfer, reservasi, idempotensi, unit terakhir, POS vs WhatsApp.
- Piutang, pembayaran, shift/tutup kasir, kulakan, opname, retur, audit, peringatan.
- Bot WhatsApp: webhook, HMAC, deduplikasi, konfirmasi, stok kurang.
- UI: menu per peran, Bearer token, 401/403/503, halaman baru.

## Yang BELUM dapat dijalankan

- Seluruh tumpukan Sail/UI/Keycloak dalam container sekaligus (yang diuji: MySQL 8.4, RabbitMQ 4.3, dan API lewat test suite dari PHP host).
- Login Keycloak sungguhan lewat browser (JWT sudah diuji dengan kunci uji).
- Kirim pesan ke WhatsApp provider sungguhan (butuh nomor & token).

## Verifikasi runtime tambahan (12 Des 2026)

- Docker Desktop dinyalakan; tiga container MySQL 8.4 dan satu RabbitMQ 4.3 dijalankan.
- Migrasi struktur MySQL sukses di tiga backend dan data SQLite lama diimpor + diverifikasi.
- Seluruh test suite backend diulang di atas MySQL: **kasir 75, gudang 65, pembukuan 23, UI 31 lulus**.
- Integrasi RabbitMQ sungguhan: event `TransaksiTercatat` diproses consumer stok, rekap, dan pembukuan; event duplikat dilewati ketiganya (mutasi/jurnal tidak ganda).

## Arsitektur yang dituju (diperbarui)

```mermaid
flowchart LR
  subgraph Klien
    B[Browser kasir/pemilik]
    WA[WhatsApp Gateway]
  end

  KC[Keycloak realm warung]
  UI[ui-warung :8084]

  subgraph Layanan
    K[kasir-warung :8082]
    G[layanan-stok-gudang :8083]
    P[layanan-pembukuan :8081]
  end

  MQ[(RabbitMQ warung.transaksi)]
  DB[(MySQL per layanan)]

  B -->|login PKCE| KC
  B --> UI
  UI -->|Bearer JWT| K
  UI -->|Bearer JWT| G
  UI -->|Bearer JWT| P

  WA -->|webhook + HMAC| K
  K -->|alokasi/validasi stok| G
  K -->|outbox: TransaksiTercatat / PembayaranPiutangDiterima| MQ
  MQ -->|gudang.stok / gudang.rekap| G
  MQ -->|pembukuan.penjualan / pembukuan.pembayaran| P

  K --- DB
  G --- DB
  P --- DB
```

### Alur stok

```mermaid
flowchart TD
  A[Kuliah kulakan / penerimaan] -->|masuk gudang| G1[Stok Gudang]
  G1 -->|transfer| R1[Stok Rak]
  R1 -->|penjualan POS| J1[Mutasi keluar rak]
  R1 -->|reservasi WhatsApp| RS[Reservasi aktif]
  RS -->|diserahkan| J2[Mutasi keluar rak]
  RS -->|batal/kedaluwarsa| R1
  R1 -->|retur layak jual disetujui| R1
  G1 -->|opname disetujui| G1
  R1 -->|opname disetujui| R1
```

### Event RabbitMQ

```mermaid
sequenceDiagram
  participant K as kasir-warung
  participant O as outbox
  participant MQ as RabbitMQ
  participant G as stok-gudang
  participant P as pembukuan

  K->>O: simpan pesanan + event (satu transaksi DB)
  O->>MQ: outbox:publish (terjadwal)
  MQ->>G: gudang.stok / gudang.rekap
  MQ->>P: pembukuan.penjualan
  K->>MQ: pembayaran.piutang
  MQ->>P: pembukuan.pembayaran
```

## Cara menjalankan semua pengujian

```bash
cd services/kasir-warung && php artisan test        # atau sail artisan test
cd services/layanan-stok-gudang && php artisan test
cd services/layanan-pembukuan && php artisan test
cd services/ui-warung && php artisan test
```

## Kriteria selesai (Roadmap bagian 9)

| Kriteria | Status |
|---|---|
| Fitur ruang lingkup diimplementasikan | Sebagian besar (lihat catatan tiap tahap) |
| MySQL berjalan & data lama terverifikasi | Ya (12 Des 2026, Docker Desktop) |
| Role pemilik/kasir sesuai matriks | Ya (scope Keycloak + 403 backend) |
| Stok gudang/rak konsisten | Ya (mutasi + reservasi + penguncian) |
| Tidak menjual stok sama dua kali | Ya (alokasi tersentral, unit terakhir diuji) |
| Piutang & pembayaran | Ya |
| RabbitMQ tidak menggandakan mutasi/jurnal | Ya (diuji dengan RabbitMQ sungguhan: event duplikat dilewati) |
| Audit aktivitas | Ya |
| Backup dapat dipulihkan | Ya untuk SQLite (diuji); MySQL menunggu |
| Docker menjalankan seluruh layanan | Sebagian: MySQL & RabbitMQ teruji; tumpukan Sail penuh belum |
| Dokumentasi API & diagram | Ya (OpenAPI + Mermaid di sini) |
| Pengujian akhir & demo | Pengujian otomatis + integrasi broker ya; demo UI menunggu |

## Paket akhir

ZIP final: `TA05/warung-kelontong-final.zip` (source tanpa `vendor`, `node_modules`, `.env`, dan folder `backup/` yang berisi kredensial lokal).
