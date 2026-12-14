# Menyambungkan WhatsApp ke Warung Kelontong

Status saat ini: **kode siap, provider belum dihubungkan**. Bot, webhook, deduplikasi,
dan reservasi stok sudah berjalan dan teruji. Yang belum hanya kredensial provider.

## Yang sudah ada di aplikasi

- Webhook `GET/POST /api/v1/webhook/whatsapp` (layanan kasir, port 8082).
- Verifikasi `hub.challenge` untuk Meta dan validasi tanda tangan `X-Hub-Signature-256` (HMAC).
- Adapter pesan masuk: `generik` dan `meta` (WhatsApp Cloud API).
- Bot: membaca nama barang + jumlah, membalas ringkasan, pelanggan mengetik `YA`,
  stok rak direservasi, pesanan `WA-…` disimpan.
- Balasan dikirim lewat `Whatsapp\Pengirim` sesuai driver.

## Pilihan provider

### Opsi A (resmi) — WhatsApp Cloud API dari Meta

Cocok bila nomor bisnis Anda akan dipakai penuh oleh aplikasi.

1. Buka <https://developers.facebook.com> → buat App bertipe **Business**.
2. Tambahkan produk **WhatsApp** → **API Setup**.
3. Daftarkan nomor WhatsApp Business Anda. Nomor yang masih aktif di aplikasi
   WhatsApp Business harus dilepas/migrasi dulu (Meta akan memandu).
4. Catat **Phone number ID** dan **WhatsApp Business Account ID**, lalu buat
   **access token** (token sementara 24 jam untuk uji, token permanen lewat System User untuk produksi).
5. Isi `.env` layanan kasir:

   ```env
   WHATSAPP_DRIVER=meta
   WHATSAPP_TOKEN=<access token Meta>
   # Graph API: ganti <PHONE_NUMBER_ID>
   WHATSAPP_KIRIM_URL=https://graph.facebook.com/v23.0/<PHONE_NUMBER_ID>/messages
   WHATSAPP_VERIFY_TOKEN=warung-verify
   WHATSAPP_WEBHOOK_SECRET=<App Secret Meta>
   ```

6. Webhook: **WhatsApp → Configuration → Webhook**.
   - Callback URL: `https://<alamat-publik>/api/v1/webhook/whatsapp`
   - Verify token: sama dengan `WHATSAPP_VERIFY_TOKEN`.
   - Subscribe field **messages**.
7. Tambahkan nomor penerima uji di **API Setup** (mode uji), lalu kirim pesan
   "beras 2" ke nomor bisnis tadi.

> Di luar jendela 24 jam sejak pesan pelanggan terakhir, Meta mewajibkan template pesan.
> Bot ini membalas dalam jendela tersebut (pelanggan yang menghubungi lebih dulu), jadi aman.

### Opsi B (mudah, populer di Indonesia) — Gateway seperti Fonnte/Wablas/dll.

1. Daftar di gateway, hubungkan nomor WhatsApp Anda (biasanya scan QR).
2. Isi `.env`:

   ```env
   WHATSAPP_DRIVER=generik
   WHATSAPP_TOKEN=<token gateway>
   WHATSAPP_KIRIM_URL=<URL kirim pesan dari gateway>
   WHATSAPP_VERIFY_TOKEN=<secret webhook dari gateway>
   ```

3. Atur webhook gateway ke `https://<alamat-publik>/api/v1/webhook/whatsapp`.
4. Format pesan masuk gateway berbeda-beda. Kirimkan contoh payload webhook dari
   dokumentasi gateway Anda, nanti saya tambahkan adapter-nya (cukup satu kelas di
   `app/Whatsapp/Adapter*.php`).

## Agar webhook bisa diakses provider

Provider di internet tidak bisa memanggil `localhost`. Untuk uji di laptop, buka tunnel:

```powershell
# pilih salah satu
winget install --id Cloudflare.cloudflared
cloudflared tunnel --url http://localhost:8082
# atau
winget install ngrok
ngrok http 8082
```

Alamat `https://xxxx.trycloudflare.com` menjadi Callback URL webhook provider.
Untuk pemakaian sehari-hari, webhook sebaiknya dipasang di server/VPS yang selalu menyala.

## Menguji tanpa provider

```bash
cd services/kasir-warung
php artisan whatsapp:uji "beras 2 dan minyak 1"
php artisan whatsapp:uji "YA"          # konfirmasi (layanan inventori harus menyala)
php artisan whatsapp:uji "batal"
```

Uji webhook lokal (verifikasi challenge):

```
http://localhost:8082/api/v1/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=warung-verify&hub.challenge=tes123
```

## Batasan yang perlu diketahui

- Nomor yang dipakai Cloud API tidak bisa dipakai bersamaan di aplikasi WhatsApp Business.
- Bot saat ini hanya memproses pesan teks.
- Di mode uji provider, balasan bot hanya ditulis ke `storage/logs/laravel.log`.
