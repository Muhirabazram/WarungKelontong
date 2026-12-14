<?php

namespace Tests\Concerns;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;

/**
 * Checkpoint 2 — token uji seperti buatan Keycloak realm warung, tanpa Keycloak sungguhan:
 * ditandatangani kunci RSA khusus test, dan JWKS dipalsukan dengan Http::fake().
 */
trait TokenUji
{
    private static $kunciUji;

    private static $kunciPenyerang;

    protected function palsukanJwks(): void
    {
        self::$kunciUji ??= openssl_pkey_get_private(file_get_contents(base_path('tests/Fixtures/kunci-keycloak-uji.pem')));
        self::$kunciPenyerang ??= openssl_pkey_get_private(file_get_contents(base_path('tests/Fixtures/kunci-penyerang-uji.pem')));

        $rsa = openssl_pkey_get_details(self::$kunciUji)['rsa'];
        $b64 = fn ($x) => rtrim(strtr(base64_encode($x), '+/', '-_'), '=');

        Http::fake([config('oidc.jwks_url') => Http::response(['keys' => [
            ['kty' => 'RSA', 'kid' => 'kunci-uji', 'use' => 'sig', 'alg' => 'RS256', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])],
        ]])]);
    }

    /** Token pengguna ui-warung; klaim dapat ditimpa. Kunci null = kunci Keycloak uji. */
    protected function token(array $timpa = [], bool $kunciPenyerang = false): string
    {
        return JWT::encode(array_merge([
            'iss' => config('oidc.issuer'),
            'aud' => ['kasir-warung', 'layanan-pembukuan', 'layanan-stok-gudang'],
            'azp' => 'ui-warung',
            'sub' => 'id-pemilik1',
            'preferred_username' => 'pemilik1',
            'scope' => 'openid produk:baca produk:kelola buku:baca stok:baca',
            'iat' => time(),
            'exp' => time() + 300,
        ], $timpa), $kunciPenyerang ? self::$kunciPenyerang : self::$kunciUji, 'RS256', 'kunci-uji');
    }

    protected function tokenPemilik(): string
    {
        return $this->token();
    }

    protected function tokenKasir(): string
    {
        return $this->token(['sub' => 'id-kasir1', 'preferred_username' => 'kasir1', 'scope' => 'openid produk:baca penjualan:tulis stok:baca stok:transfer kulakan:ajukan']);
    }
}
