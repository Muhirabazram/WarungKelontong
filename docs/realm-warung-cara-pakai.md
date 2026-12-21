# Contoh realm Keycloak (tanpa rahasia)

Berkas ini adalah contoh `keycloak/realm-warung.json` dengan seluruh *client secret* dan
kata sandi akun demo diganti penanda.

## Cara memakai

1. Salin contoh menjadi berkas asli yang diabaikan git:
   ```
   copy docs\realm-warung.contoh.json keycloak\realm-warung.json
   ```
2. Ganti setiap `GANTI-DENGAN-RAHASIA-ANDA` (client secret) dan `GANTI-SANDI-DEMO-ANDA`
   (kata sandi akun) dengan nilai Anda sendiri. Samakan dengan isi `.env` tiap layanan.
3. Nyalakan ulang Keycloak agar realm diimpor:
   `docker compose -p wk-kasir up -d --force-recreate keycloak`

Catatan: berkas `keycloak/realm-warung.json` tidak boleh di-commit. Bila pernah ter-push,
rahasia di dalamnya harus dianggap bocor dan sebaiknya diganti.
