# Tahap 4 — Integrasi WhatsApp Bot

Status: **alur backend dan test selesai; provider WhatsApp sungguhan belum dipilih**.

## Keputusan yang belum dikunci

Roadmap bagian 10 menetapkan provider WhatsApp harus dipilih bersama. Karena kredensial provider
belum ada, integrasi dibuat **provider-agnostik**:

- `Whatsapp\Adapter` menerjemahkan payload webhook menjadi `PesanMasuk`.
  - `AdapterGenerik` untuk gateway lokal (`messages[]` atau satu pesan).
  - `AdapterMeta` untuk WhatsApp Cloud API (Meta).
  - Dipilih lewat `WHATSAPP_DRIVER=generik|meta`.
- `Whatsapp\Pengirim` mengirim balasan ke `WHATSAPP_KIRIM_URL`; bila kosong, balasan hanya ditulis ke log
  sehingga alur bot dapat diuji tanpa kredensial.

## Alur bot

1. Webhook `POST /api/v1/webhook/whatsapp` (bukan JWT; opsional HMAC `X-Hub-Signature-256`
   dengan `WHATSAPP_WEBHOOK_SECRET`).
2. Pesan dideduplikasi berdasarkan ID pesan provider (`whatsapp_pesan.provider_message_id` unik).
3. Bot mem-parsing nama barang + jumlah dari teks (mis. "beras 2 dan minyak 1"), menyimpan draf di
   `whatsapp_percakapan`, dan membalas ringkasan + total.
4. Pelanggan mengetik `YA` → stok rak **direservasi** lewat layanan inventori, pesanan disimpan
   (`WA-<ULID>`), balasan konfirmasi dikirim. `BATAL` melepas percakapan.
5. Reservasi kedaluwarsa otomatis (`stok:kedaluwarsakan`, default 30 menit) atau dilepas saat pesanan
   dibatalkan; reservasi diselesaikan saat pesanan diserahkan.
6. Provider bisa mengirim ulang pesan; karena deduplikasi, pesanan tidak dibuat dua kali.

Verifikasi webhook Meta: `GET /api/v1/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=...&hub.challenge=...`
(bentuk `hub_mode` juga diterima karena PHP mengubah titik menjadi garis bawah).

## Pengujian (`WhatsappBotTahap4Test`)

- verifikasi challenge Meta (benar/salah token);
- wajib tanda tangan HMAC saat secret diisi (401 tanpa tanda tangan);
- bot membaca dua barang → konfirmasi YA membuat satu pesanan + reservasi;
- pesan duplikat tidak diproses dua kali;
- barang tidak dikenal dijawab sopan;
- konfirmasi saat stok kurang dijawab jelas dan tidak membuat pesanan.

## Yang belum

- Koneksi ke nomor WhatsApp Business sungguhan (butuh nomor, provider, token).
- Antrean prioritas POS vs WhatsApp yang eksplisit; saat ini prinsipnya "reservasi yang lebih dulu menang"
  dengan penguncian baris di database.
- Pengiriman status otomatis ke pelanggan saat pesanan diserahkan (bisa ditambah pada `Pengirim`).
