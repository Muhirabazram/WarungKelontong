<?php

namespace Tests\Feature;

use App\Models\OutboxMessage;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\ShiftKasir;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PermintaanHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Checkpoint 2 — autentikasi (401), otorisasi berbasis peran/scope (403), dan rate limiting (429).
 *
 * Test tidak membutuhkan Keycloak: token ditandatangani pasangan kunci RSA khusus test
 * dan JWKS dipalsukan dengan Http::fake() (pola Praktikum 3 & 3B).
 */
class AutentikasiTest extends TestCase
{
    use RefreshDatabase;

    private static $kunci;

    private static $kunciPenyerang;

    /** Respons palsu validasi stok gudang (titik integrasi 1). */
    private array $palsuan = [];

    protected function setUp(): void
    {
        parent::setUp();

        self::$kunci ??= openssl_pkey_get_private(file_get_contents(base_path('tests/Fixtures/kunci-keycloak-uji.pem')));
        self::$kunciPenyerang ??= openssl_pkey_get_private(file_get_contents(base_path('tests/Fixtures/kunci-penyerang-uji.pem')));

        $rsa = openssl_pkey_get_details(self::$kunci)['rsa'];
        $b64 = fn ($x) => rtrim(strtr(base64_encode($x), '+/', '-_'), '=');

        $this->palsuan = [
            config('oidc.jwks_url') => Http::response(['keys' => [
                ['kty' => 'RSA', 'kid' => 'kunci-uji', 'use' => 'sig', 'alg' => 'RS256', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])],
            ]]),
            '*/api/v1/stok/alokasi' => Http::response(['data' => [
                'status' => 'dikonsumsi', 'kode' => 'POS-1', 'sumber' => 'pos',
                'kedaluwarsa_pada' => null, 'detail' => [],
            ]]),
            '*/api/v1/stok/barang' => Http::response(['data' => ['status' => 'terdaftar']]),
        ];
        Http::fake($this->palsuan);

        Produk::create(['sku' => 'BRG-001', 'nama' => 'Beras Ramas 5 kg', 'harga' => 72000, 'stok' => 10]);
    }

    /** Token seperti buatan Keycloak realm warung; klaim dapat ditimpa per test. */
    private function token(array $timpa = [], $kunci = null): string
    {
        return JWT::encode(array_merge([
            'iss' => config('oidc.issuer'),
            'aud' => ['kasir-warung', 'layanan-pembukuan', 'layanan-stok-gudang'],
            'azp' => 'ui-warung',
            'sub' => 'id-kasir1',
            'preferred_username' => 'kasir1',
            'name' => 'Siti Aminah',
            'realm_access' => ['roles' => ['default-roles-warung', 'offline_access', 'kasir']],
            'scope' => 'openid produk:baca penjualan:tulis',
            'iat' => time(),
            'exp' => time() + 300,
        ], $timpa), $kunci ?? self::$kunci, 'RS256', 'kunci-uji');
    }

    private function kasir(): string
    {
        return $this->token();
    }

    private function pemilik(): string
    {
        return $this->token([
            'sub' => 'id-pemilik1', 'preferred_username' => 'pemilik1', 'name' => 'Ratna Jaya',
            'realm_access' => ['roles' => ['pemilik']],
            'scope' => 'openid produk:baca produk:kelola buku:baca stok:baca',
        ]);
    }

    private function jual(string $token, int $jumlah = 2)
    {
        return $this->withToken($token)->postJson('/api/v1/penjualan', [
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRG-001', 'jumlah' => $jumlah]],
        ]);
    }

    // --- Autentikasi: siapa Anda? (401) -------------------------------------

    public function test_tanpa_token_ditolak_401_problem_details_dengan_tantangan_bearer(): void
    {
        $this->getJson('/api/v1/produk')
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertHeader('WWW-Authenticate', 'Bearer realm="kasir-warung"')
            ->assertJsonPath('type', 'urn:warung-kelontong:masalah:token-tidak-ada');
    }

    public function test_token_yang_ditandatangani_kunci_lain_ditolak_401(): void
    {
        $this->withToken($this->token([], self::$kunciPenyerang))->getJson('/api/v1/produk')
            ->assertStatus(401)
            ->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"');
    }

    public function test_token_kedaluwarsa_ditolak_401(): void
    {
        $this->withToken($this->token(['iat' => time() - 900, 'exp' => time() - 600]))
            ->getJson('/api/v1/produk')
            ->assertStatus(401)
            ->assertJsonPath('type', 'urn:warung-kelontong:masalah:token-tidak-valid')
            ->assertJsonPath('detail', 'Expired token');
    }

    public function test_token_untuk_layanan_lain_ditolak_401(): void
    {
        $this->withToken($this->token(['aud' => 'layanan-pembukuan']))->getJson('/api/v1/produk')->assertStatus(401);
    }

    public function test_token_dari_penerbit_lain_ditolak_401(): void
    {
        $this->withToken($this->token(['iss' => 'http://penyerang.test/realms/warung']))
            ->getJson('/api/v1/produk')->assertStatus(401);
    }

    public function test_penjualan_tanpa_token_ditolak_dan_tidak_tercatat(): void
    {
        $this->postJson('/api/v1/penjualan', ['metode_bayar' => 'tunai', 'items' => [['sku' => 'BRG-001', 'jumlah' => 1]]])
            ->assertStatus(401);

        $this->assertSame(0, Pesanan::count());
        $this->assertSame(10, Produk::first()->stok);
    }

    // --- Otorisasi berbasis peran (403) -------------------------------------

    public function test_kasir_boleh_membaca_produk(): void
    {
        $this->withToken($this->kasir())->getJson('/api/v1/produk')->assertOk();
    }

    public function test_kasir_tidak_boleh_menambah_produk(): void
    {
        $this->withToken($this->kasir())->postJson('/api/v1/produk', [
            'sku' => 'BRG-009', 'nama' => 'Gula 1 kg', 'harga' => 17000, 'stok' => 5,
        ])
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertHeader('WWW-Authenticate', 'Bearer error="insufficient_scope", scope="produk:kelola"');

        $this->assertNull(Produk::where('sku', 'BRG-009')->first());
    }

    public function test_kasir_tidak_boleh_mengubah_atau_mengarsipkan_produk(): void
    {
        $this->withToken($this->kasir())->putJson('/api/v1/produk/BRG-001', ['harga' => 500])->assertStatus(403);
        $this->withToken($this->kasir())->deleteJson('/api/v1/produk/BRG-001')->assertStatus(403);

        $this->assertSame(72000, Produk::where('sku', 'BRG-001')->sole()->harga);
        $this->assertNull(Produk::where('sku', 'BRG-001')->sole()->deleted_at);
    }

    public function test_pemilik_boleh_menambah_produk(): void
    {
        $this->withToken($this->pemilik())->postJson('/api/v1/produk', [
            'sku' => 'BRG-009', 'nama' => 'Gula 1 kg', 'harga' => 17000, 'stok' => 5,
        ])->assertCreated();
    }

    public function test_pemilik_tidak_boleh_mencatat_penjualan(): void
    {
        $this->jual($this->pemilik())
            ->assertStatus(403)
            ->assertJsonPath('type', 'urn:warung-kelontong:masalah:izin-tidak-cukup');

        $this->assertSame(10, Produk::first()->stok);
        $this->assertSame(0, OutboxMessage::count());
    }

    public function test_kasir_dapat_membaca_daftar_pesanan_untuk_serah_terima(): void
    {
        // Perbaikan Desember: kasir perlu melihat pesanan untuk mengonfirmasi pengambilan.
        $this->withToken($this->kasir())->getJson('/api/v1/pesanan')->assertOk();
    }

    public function test_pegawai_tanpa_peran_dapat_login_tetapi_tidak_boleh_membaca_produk(): void
    {
        $tanpaPeran = $this->token(['preferred_username' => 'pegawai-baru', 'realm_access' => ['roles' => []], 'scope' => 'openid']);

        $this->withToken($tanpaPeran)->getJson('/api/v1/saya')->assertOk()->assertJsonPath('data.peran', []);
        $this->withToken($tanpaPeran)->getJson('/api/v1/produk')->assertStatus(403);
    }

    public function test_kasir_tidak_boleh_memakai_jalur_whatsapp_gateway(): void
    {
        $this->withToken($this->kasir())->postJson('/api/v1/pesanan-whatsapp', [
            'kode' => 'WA-0001', 'metode_bayar' => 'tunai', 'items' => [['sku' => 'BRG-001', 'jumlah' => 1]],
        ])->assertStatus(403);
    }

    // --- Identitas pelaku tercatat -------------------------------------------

    public function test_penjualan_kasir_tercatat_atas_nama_kasir_yang_login(): void
    {
        // Perbaikan E2: kasir wajib membuka shift sebelum transaksi.
        ShiftKasir::create([
            'nomor' => 'SHIFT-UJI-1', 'status' => 'terbuka', 'modal_awal' => 0,
            'dibuka_pada' => now(), 'dibuka_oleh' => 'kasir1',
        ]);

        $this->jual($this->kasir())
            ->assertCreated()
            ->assertJsonPath('dicatat_oleh', 'kasir1');

        $this->assertSame('kasir1', Pesanan::sole()->dicatat_oleh);
        $this->assertSame('kasir1', OutboxMessage::sole()->payload['dicatat_oleh']);
        $this->assertSame(8, Produk::first()->stok);
    }

    public function test_pesanan_whatsapp_tercatat_atas_nama_klien_gateway(): void
    {
        $gateway = $this->token([
            'azp' => 'whatsapp-gateway', 'aud' => 'kasir-warung', 'scope' => 'pesanan:whatsapp',
            'preferred_username' => null, 'sub' => 'id-sa-wa', 'realm_access' => ['roles' => ['gateway-whatsapp']],
        ]);
        // Service account tidak membawa preferred_username sama sekali.
        $klaim = json_decode(base64_decode(strtr(explode('.', $gateway)[1], '-_', '+/')), true);
        unset($klaim['preferred_username']);
        $gateway = JWT::encode($klaim, self::$kunci, 'RS256', 'kunci-uji');

        $this->withToken($gateway)->postJson('/api/v1/pesanan-whatsapp', [
            'kode' => 'WA-0001', 'pelanggan' => 'Bu Ani', 'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRG-001', 'jumlah' => 1]],
        ])->assertCreated();

        $this->assertSame('klien:whatsapp-gateway', Pesanan::sole()->dicatat_oleh);
    }

    public function test_profil_saya_menampilkan_identitas_dari_token(): void
    {
        $this->withToken($this->kasir())->getJson('/api/v1/saya')
            ->assertOk()
            ->assertJsonPath('data.jenis', 'pengguna')
            ->assertJsonPath('data.username', 'kasir1')
            ->assertJsonPath('data.peran', ['kasir'])
            ->assertJsonPath('data.klien', 'ui-warung');
    }

    // --- Panggilan antarlayanan memakai token service account ----------------

    public function test_validasi_stok_ke_gudang_membawa_token_service_account(): void
    {
        config(['oidc.client_secret' => 'rahasia-uji']);
        Http::fake([
            config('oidc.token_url') => Http::response(['access_token' => 'token-layanan-kasir', 'expires_in' => 300]),
        ] + $this->palsuan);

        $gateway = $this->token(['azp' => 'whatsapp-gateway', 'scope' => 'pesanan:whatsapp']);
        $this->withToken($gateway)->postJson('/api/v1/pesanan-whatsapp', [
            'kode' => 'WA-0002', 'metode_bayar' => 'tunai', 'items' => [['sku' => 'BRG-001', 'jumlah' => 1]],
        ])->assertCreated();

        Http::assertSent(fn (PermintaanHttp $r) => str_ends_with($r->url(), '/api/v1/stok/alokasi')
            && $r->hasHeader('Authorization', 'Bearer token-layanan-kasir'));
        Http::assertSent(fn (PermintaanHttp $r) => $r->url() === config('oidc.token_url')
            && $r['grant_type'] === 'client_credentials' && $r['client_id'] === 'kasir-warung');
    }

    // --- Rate limiting (429) --------------------------------------------------

    public function test_pengguna_yang_melewati_batas_mendapat_429_dan_pengguna_lain_tidak_terdampak(): void
    {
        config(['oidc.batas_per_menit' => 3]);

        foreach (range(1, 3) as $_) {
            $this->withToken($this->kasir())->getJson('/api/v1/produk')->assertOk();
        }

        $this->withToken($this->kasir())->getJson('/api/v1/produk')
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 429);

        $this->withToken($this->pemilik())->getJson('/api/v1/produk')->assertOk();
    }
}
