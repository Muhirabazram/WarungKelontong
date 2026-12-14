<?php

namespace Tests\Concerns;

/** Membuat sesi seolah pengguna sudah login lewat Keycloak. */
trait SesiPengguna
{
    /** JWT tiruan (tanda tangan tidak diperiksa UI; yang memeriksa adalah API). */
    protected function jwt(array $klaim): string
    {
        $b64 = fn ($x) => rtrim(strtr(base64_encode(json_encode($x)), '+/', '-_'), '=');

        return $b64(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$b64($klaim).'.tanda-tangan-uji';
    }

    protected function masukSebagai(string $username, array $peran, string $token = 'token-uji'): static
    {
        return $this->withSession([
            'oidc' => ['access_token' => $token, 'id_token' => 'id-token-uji'],
            'pengguna' => ['username' => $username, 'nama' => ucfirst($username), 'peran' => $peran, 'scope' => [], 'kedaluwarsa' => time() + 300],
        ]);
    }

    protected function masukSebagaiKasir(): static
    {
        return $this->masukSebagai('kasir1', ['kasir'], 'token-kasir');
    }

    protected function masukSebagaiPemilik(): static
    {
        return $this->masukSebagai('pemilik1', ['pemilik'], 'token-pemilik');
    }
}
