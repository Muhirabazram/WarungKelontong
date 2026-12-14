<?php

namespace App\Http\Middleware;

use App\Exceptions\ProblemDetails;
use Closure;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Checkpoint 2 — resource server (pola Praktikum 3 & 3B).
 *
 * Permintaan hanya diterima bila membawa access token (JWT) yang ditandatangani
 * Keycloak realm warung, ditujukan untuk layanan ini (aud), masih berlaku, dan
 * memiliki scope yang diminta route. Peran (kasir/pemilik) diterjemahkan Keycloak
 * menjadi scope saat token diterbitkan, sehingga layanan cukup memeriksa scope.
 *
 * Pemakaian di route: ->middleware('jwt:penjualan:tulis'), atau ->middleware('jwt')
 * bila cukup token yang sah tanpa scope tertentu.
 */
class VerifikasiJwt
{
    public function handle(Request $request, Closure $next, ?string $scopeWajib = null): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            return $this->tolak($request, 401, ProblemDetails::TOKEN_TIDAK_ADA, 'Token Tidak Ada',
                'Sertakan header Authorization: Bearer <access token>.', 'Bearer realm="kasir-warung"');
        }

        try {
            JWT::$leeway = config('oidc.leeway');
            // Memeriksa tanda tangan (kunci publik dari JWKS), exp, nbf, dan iat.
            $klaim = JWT::decode($token, JWK::parseKeySet($this->jwks()));
        } catch (Throwable $e) {
            return $this->tolak($request, 401, ProblemDetails::TOKEN_TIDAK_VALID, 'Token Tidak Valid',
                $e->getMessage(), 'Bearer error="invalid_token"');
        }

        // php-jwt tidak memeriksa iss dan aud; layanan wajib memeriksanya sendiri.
        if (($klaim->iss ?? null) !== config('oidc.issuer')
            || ! in_array(config('oidc.audience'), (array) ($klaim->aud ?? []), true)) {
            return $this->tolak($request, 401, ProblemDetails::TOKEN_TIDAK_VALID, 'Token Tidak Valid',
                'Token tidak diterbitkan oleh penerbit yang dipercaya atau tidak ditujukan untuk layanan ini.',
                'Bearer error="invalid_token"');
        }

        $scope = array_values(array_filter(explode(' ', $klaim->scope ?? '')));

        if ($scopeWajib !== null && ! in_array($scopeWajib, $scope, true)) {
            return $this->tolak($request, 403, ProblemDetails::IZIN_TIDAK_CUKUP, 'Izin Tidak Cukup',
                "Operasi ini membutuhkan scope {$scopeWajib}. Peran Anda tidak memilikinya.",
                "Bearer error=\"insufficient_scope\", scope=\"{$scopeWajib}\"");
        }

        // azp = aplikasi yang meminta token (ui-warung, whatsapp-gateway, ...).
        $request->attributes->set('klien', $klaim->azp ?? null);
        $request->attributes->set('scope', $scope);

        // Token pengguna yang login membawa preferred_username; token service account tidak.
        $request->attributes->set('pengguna', isset($klaim->preferred_username) ? [
            'sub' => $klaim->sub ?? null,
            'username' => $klaim->preferred_username,
            'nama' => $klaim->name ?? null,
            'peran' => array_values(array_intersect(config('oidc.peran'), $klaim->realm_access->roles ?? [])),
        ] : null);

        return $next($request);
    }

    private function jwks(): array
    {
        // JWKS disimpan 10 menit agar Keycloak tidak dihubungi pada setiap permintaan.
        $jwks = Cache::remember('oidc.jwks', 600,
            fn () => Http::timeout(5)->get(config('oidc.jwks_url'))->throw()->json());

        // Keycloak juga menerbitkan kunci enkripsi (use=enc); yang dipakai hanya kunci tanda tangan.
        $jwks['keys'] = array_values(array_filter($jwks['keys'] ?? [], fn ($k) => ($k['use'] ?? 'sig') === 'sig'));

        return $jwks;
    }

    private function tolak(Request $request, int $status, string $type, string $judul, string $detail,
        string $tantangan): Response
    {
        return response()->json([
            'type' => $type,
            'title' => $judul,
            'status' => $status,
            'detail' => $detail,
            'instance' => $request->getRequestUri(),
        ], $status, [
            'Content-Type' => 'application/problem+json',
            'WWW-Authenticate' => $tantangan,
        ]);
    }
}
