<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as PermintaanHttp;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SesiPengguna;
use Tests\TestCase;

/**
 * Checkpoint 2 (A) — login & logout lewat Keycloak: Authorization Code + PKCE.
 */
class LoginTest extends TestCase
{
    use SesiPengguna;

    public function test_halaman_aplikasi_tanpa_login_diarahkan_ke_halaman_login(): void
    {
        $this->get('/pos')->assertRedirect('/login');
        $this->get('/buku')->assertRedirect('/login');
    }

    public function test_halaman_login_tampil(): void
    {
        $this->get('/login')->assertOk()->assertSee('Masuk dengan akun pegawai');
    }

    public function test_tombol_masuk_mengarah_ke_keycloak_dengan_pkce_dan_state(): void
    {
        $respons = $this->post('/login');

        $url = $respons->headers->get('Location');
        $this->assertStringStartsWith('http://localhost:8080/realms/warung/protocol/openid-connect/auth?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        $this->assertSame('ui-warung', $q['client_id']);
        $this->assertSame('code', $q['response_type']);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame('http://localhost:8084/auth/callback', $q['redirect_uri']);

        $login = session('oidc.login');
        $this->assertSame($login['state'], $q['state']);
        // code_challenge = BASE64URL(SHA-256(code_verifier))
        $this->assertSame(rtrim(strtr(base64_encode(hash('sha256', $login['code_verifier'], true)), '+/', '-_'), '='), $q['code_challenge']);
    }

    public function test_callback_menukar_kode_lalu_kasir_diarahkan_ke_pos(): void
    {
        $this->post('/login');
        $login = session('oidc.login');

        Http::fake(['*/protocol/openid-connect/token' => Http::response([
            'access_token' => $this->jwt([
                'preferred_username' => 'kasir1', 'name' => 'Siti Aminah', 'exp' => time() + 300,
                'realm_access' => ['roles' => ['default-roles-warung', 'kasir']], 'scope' => 'openid produk:baca penjualan:tulis',
            ]),
            'id_token' => $this->jwt(['nonce' => $login['nonce']]),
            'expires_in' => 300,
        ])]);

        $this->get('/auth/callback?code=kode-uji&state='.$login['state'])->assertRedirect('/pos');

        $this->assertSame('kasir1', session('pengguna.username'));
        $this->assertSame(['kasir'], session('pengguna.peran'));
        $this->assertNotEmpty(session('oidc.access_token'));

        Http::assertSent(fn (PermintaanHttp $r) => $r['grant_type'] === 'authorization_code'
            && $r['code'] === 'kode-uji'
            && $r['code_verifier'] === $login['code_verifier']
            && $r['client_id'] === 'ui-warung');
    }

    public function test_pemilik_diarahkan_ke_buku_transaksi(): void
    {
        $this->post('/login');
        $login = session('oidc.login');
        Http::fake(['*/protocol/openid-connect/token' => Http::response([
            'access_token' => $this->jwt(['preferred_username' => 'pemilik1', 'realm_access' => ['roles' => ['pemilik']]]),
            'id_token' => $this->jwt(['nonce' => $login['nonce']]),
        ])]);

        $this->get('/auth/callback?code=x&state='.$login['state'])->assertRedirect('/buku');
    }

    public function test_callback_dengan_state_palsu_ditolak(): void
    {
        $this->post('/login');
        Http::fake();

        $this->get('/auth/callback?code=x&state=state-palsu')
            ->assertRedirect('/login')
            ->assertSessionHas('galat');

        Http::assertNothingSent();
        $this->assertNull(session('oidc.access_token'));
    }

    public function test_kata_sandi_salah_di_keycloak_dikembalikan_sebagai_pesan(): void
    {
        $this->post('/login');
        $login = session('oidc.login');
        Http::fake(['*/protocol/openid-connect/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Code not valid'], 400)]);

        $this->get('/auth/callback?code=x&state='.$login['state'])
            ->assertRedirect('/login')
            ->assertSessionHas('galat', fn ($p) => str_contains($p, 'Code not valid'));
    }

    public function test_logout_menghapus_sesi_dan_mengakhiri_sesi_keycloak(): void
    {
        $respons = $this->masukSebagaiKasir()->post('/logout');

        $this->assertStringStartsWith('http://localhost:8080/realms/warung/protocol/openid-connect/logout?', $respons->headers->get('Location'));
        $this->assertStringContainsString('id_token_hint=id-token-uji', $respons->headers->get('Location'));
        $this->assertNull(session('oidc.access_token'));
        $this->get('/pos')->assertRedirect('/login');
    }
}
