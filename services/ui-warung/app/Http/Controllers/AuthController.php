<?php

namespace App\Http\Controllers;

use App\Auth\KeycloakOidc;
use App\Support\Pengguna;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Login & logout lewat Keycloak (OpenID Connect, Authorization Code + PKCE).
 * Kata sandi pegawai hanya diketik di halaman login Keycloak dan disimpan Keycloak
 * dalam bentuk hash; ui-warung tidak pernah melihat maupun menyimpannya.
 */
class AuthController extends Controller
{
    public function __construct(private KeycloakOidc $oidc) {}

    /** GET /login — halaman login warung. */
    public function halamanLogin(Request $request): View|RedirectResponse
    {
        if ($request->session()->has('oidc.access_token')) {
            return redirect(Pengguna::beranda());
        }

        return view('auth.login');
    }

    /** POST /login — arahkan browser ke halaman login Keycloak. */
    public function mulai(Request $request): RedirectResponse
    {
        $login = $this->oidc->mulaiLogin();

        $request->session()->put('oidc.login', [
            'state' => $login['state'],
            'code_verifier' => $login['code_verifier'],
            'nonce' => $login['nonce'],
        ]);

        return redirect()->away($login['url']);
    }

    /** GET /auth/callback — Keycloak mengembalikan authorization code ke sini. */
    public function callback(Request $request): RedirectResponse
    {
        $login = $request->session()->pull('oidc.login');

        if ($request->filled('error')) {
            return $this->gagal('Login dibatalkan atau ditolak Keycloak: '.$request->input('error_description', $request->input('error')));
        }

        // state mencegah CSRF pada alur login: harus sama dengan yang kita kirim.
        if (! $login || ! hash_equals($login['state'], (string) $request->input('state'))) {
            return $this->gagal('Permintaan login tidak sah atau sudah kedaluwarsa. Silakan coba lagi.');
        }

        try {
            $token = $this->oidc->tukarKode((string) $request->input('code'), $login['code_verifier']);
        } catch (Throwable $e) {
            report($e);

            return $this->gagal('Tidak dapat menyelesaikan login: '.$e->getMessage());
        }

        $klaim = KeycloakOidc::isiToken($token['access_token']);
        $idToken = $token['id_token'] ? KeycloakOidc::isiToken($token['id_token']) : [];

        // nonce mengikat id_token dengan permintaan login ini (mencegah replay).
        if ($idToken && ($idToken['nonce'] ?? null) !== $login['nonce']) {
            return $this->gagal('Token identitas tidak cocok dengan permintaan login. Silakan coba lagi.');
        }

        // Sesi baru setelah login (mencegah session fixation).
        $request->session()->regenerate();
        $request->session()->put('oidc', [
            'access_token' => $token['access_token'],
            'id_token' => $token['id_token'],
        ]);
        $request->session()->put('pengguna', [
            'username' => $klaim['preferred_username'] ?? null,
            'nama' => $klaim['name'] ?? ($klaim['preferred_username'] ?? null),
            'peran' => array_values(array_intersect(['kasir', 'pemilik'], $klaim['realm_access']['roles'] ?? [])),
            'scope' => array_values(array_filter(explode(' ', $klaim['scope'] ?? ''))),
            'kedaluwarsa' => $klaim['exp'] ?? null,
        ]);

        return redirect(Pengguna::beranda());
    }

    /** POST /logout — hapus sesi UI, lalu akhiri juga sesi SSO di Keycloak. */
    public function logout(Request $request): RedirectResponse
    {
        $idToken = $request->session()->get('oidc.id_token');

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->flash('info', 'Anda sudah keluar.');

        return redirect()->away($this->oidc->urlLogout($idToken));
    }

    private function gagal(string $pesan): RedirectResponse
    {
        return redirect()->route('login')->with('galat', $pesan);
    }
}
