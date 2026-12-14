<?php

namespace App\Auth;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Klien OpenID Connect sederhana untuk Keycloak (Authorization Code + PKCE).
 *
 * ui-warung adalah klien confidential: kode otorisasi ditukar di sisi server,
 * memakai client_secret dari .env DAN code_verifier PKCE. Access token tidak
 * pernah dikirim ke JavaScript browser; ia disimpan di sesi server dan hanya
 * dipakai ui-warung saat memanggil API layanan.
 */
class KeycloakOidc
{
    /**
     * Langkah 1: susun URL halaman login Keycloak.
     *
     * @return array{url: string, state: string, code_verifier: string, nonce: string}
     */
    public function mulaiLogin(): array
    {
        $state = Str::random(40);
        $nonce = Str::random(40);
        // PKCE (RFC 7636): verifier acak, challenge = BASE64URL(SHA-256(verifier)).
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $query = http_build_query([
            'client_id' => config('warung.keycloak.client_id'),
            'response_type' => 'code',
            'scope' => 'openid',
            'redirect_uri' => config('warung.keycloak.redirect_uri'),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            // Selalu tampilkan halaman login, agar pergantian akun saat demo jelas.
            'prompt' => 'login',
        ]);

        return [
            'url' => config('warung.keycloak.issuer').'/protocol/openid-connect/auth?'.$query,
            'state' => $state,
            'code_verifier' => $verifier,
            'nonce' => $nonce,
        ];
    }

    /**
     * Langkah 2: tukar authorization code dengan token (back-channel, server ke server).
     *
     * @return array{access_token: string, id_token: ?string, expires_in: int}
     */
    public function tukarKode(string $kode, string $verifier): array
    {
        $respons = Http::timeout(config('warung.timeout'))->asForm()->post($this->tokenUrl(), [
            'grant_type' => 'authorization_code',
            'code' => $kode,
            'redirect_uri' => config('warung.keycloak.redirect_uri'),
            'client_id' => config('warung.keycloak.client_id'),
            'client_secret' => config('warung.keycloak.client_secret'),
            'code_verifier' => $verifier,
        ]);

        if ($respons->failed() || ! $respons->json('access_token')) {
            throw new RuntimeException('Keycloak menolak penukaran kode: '.($respons->json('error_description') ?? 'HTTP '.$respons->status()));
        }

        return [
            'access_token' => $respons->json('access_token'),
            'id_token' => $respons->json('id_token'),
            'expires_in' => (int) $respons->json('expires_in', 300),
        ];
    }

    /** URL logout Keycloak (RP-initiated logout) agar sesi SSO di Keycloak ikut berakhir. */
    public function urlLogout(?string $idToken): string
    {
        return config('warung.keycloak.issuer').'/protocol/openid-connect/logout?'.http_build_query(array_filter([
            'client_id' => config('warung.keycloak.client_id'),
            'id_token_hint' => $idToken,
            'post_logout_redirect_uri' => config('warung.keycloak.post_logout_redirect_uri'),
        ]));
    }

    /**
     * Membaca isi (payload) access token untuk tampilan UI: nama, username, peran.
     *
     * Token tidak diverifikasi di sini karena diterima langsung dari endpoint token
     * Keycloak lewat back-channel. Yang memverifikasi tanda tangan, iss, aud, exp, dan
     * scope adalah setiap API (middleware VerifikasiJwt) — keputusan akses ada di sana.
     */
    public static function isiToken(string $jwt): array
    {
        $bagian = explode('.', $jwt);
        if (count($bagian) !== 3) {
            return [];
        }
        $payload = strtr($bagian[1], '-_', '+/');

        return json_decode(base64_decode($payload.str_repeat('=', (4 - strlen($payload) % 4) % 4)), true) ?: [];
    }

    private function tokenUrl(): string
    {
        return config('warung.keycloak.internal_url').'/protocol/openid-connect/token';
    }
}
