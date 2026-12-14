<?php

namespace App\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Manajemen akun pegawai lewat Keycloak Admin API.
 * Token service account di-cache sebentar; hak aksesnya dibatasi scope route.
 */
class ManajemenAkun
{
    public function daftar(): array
    {
        $users = $this->http()->get('/users', ['max' => 100])->throw()->json();

        return collect($users)
            ->map(fn (array $u) => $this->ringkas($u))
            ->sortBy('username')
            ->values()
            ->all();
    }

    public function perbarui(string $id, array $data): array
    {
        $this->http()->put('/users/'.$id, array_filter([
            'firstName' => $data['nama_depan'],
            'lastName' => $data['nama_belakang'] ?? '',
            'email' => $data['email'] ?? null,
            'enabled' => array_key_exists('aktif', $data) ? (bool) $data['aktif'] : true,
        ], fn ($v) => $v !== null))->throw();

        if (array_key_exists('peran', $data)) {
            $this->aturPeran($id, $data['peran']);
        }

        if (! empty($data['password'])) {
            $this->http()->put('/users/'.$id.'/reset-password', [
                'type' => 'password', 'value' => $data['password'], 'temporary' => false,
            ])->throw();
        }

        return $this->ringkas($this->http()->get('/users/'.$id)->throw()->json());
    }

    private function ringkas(array $u): array
    {
        $peran = $this->http()->get('/users/'.$u['id'].'/role-mappings/realm')->throw()->json();

        return [
            'id' => $u['id'],
            'username' => $u['username'],
            'nama' => trim(($u['firstName'] ?? '').' '.($u['lastName'] ?? '')),
            'nama_depan' => $u['firstName'] ?? '',
            'nama_belakang' => $u['lastName'] ?? '',
            'email' => $u['email'] ?? null,
            'aktif' => (bool) ($u['enabled'] ?? true),
            'peran' => collect($peran)->pluck('name')->intersect(['kasir', 'pemilik'])->values()->all(),
        ];
    }

    private function aturPeran(string $id, ?string $peran): void
    {
        $dimiliki = collect($this->http()->get('/users/'.$id.'/role-mappings/realm')->throw()->json())
            ->whereIn('name', ['kasir', 'pemilik'])
            ->values();

        if ($dimiliki->isNotEmpty()) {
            $this->http()->delete('/users/'.$id.'/role-mappings/realm', $dimiliki->all())->throw();
        }

        if ($peran !== null && $peran !== '') {
            $role = $this->http()->get('/roles/'.$peran)->throw()->json();
            $this->http()->post('/users/'.$id.'/role-mappings/realm', [$role])->throw();
        }
    }

    private function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withToken($this->token())
            ->acceptJson()
            ->timeout(10)
            ->baseUrl($this->adminUrl());
    }

    private function adminUrl(): string
    {
        $c = config('keycloak-admin');

        return rtrim($c['base_url'], '/').'/admin/realms/'.$c['realm'];
    }

    private function token(): string
    {
        return Cache::remember('keycloak.admin.token', 240, function () {
            $c = config('keycloak-admin');

            $jawaban = Http::asForm()->timeout(10)->post(
                rtrim($c['base_url'], '/').'/realms/'.$c['realm'].'/protocol/openid-connect/token',
                [
                    'grant_type' => 'client_credentials',
                    'client_id' => $c['client_id'],
                    'client_secret' => $c['client_secret'],
                ],
            )->throw()->json();

            return $jawaban['access_token'];
        });
    }
}
