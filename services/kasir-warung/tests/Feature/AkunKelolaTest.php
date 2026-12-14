<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Http\Middleware\VerifikasiJwt;
use Tests\TestCase;

/** Perbaikan Desember (6): pemilik mengelola akun pegawai lewat Keycloak Admin API. */
class AkunKelolaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifikasiJwt::class);
        config(['keycloak-admin.base_url' => 'http://keycloak.test']);
    }

    private function fakeKeycloak(): void
    {
        Http::fake([
            'http://keycloak.test/realms/warung/protocol/openid-connect/token' => Http::response(['access_token' => 'token-admin']),
            'http://keycloak.test/admin/realms/warung/users/u1/role-mappings/realm' => Http::response([['id' => 'r1', 'name' => 'kasir']]),
            'http://keycloak.test/admin/realms/warung/users/u1/reset-password' => Http::response([], 204),
            'http://keycloak.test/admin/realms/warung/users/u1' => Http::response([
                'id' => 'u1', 'username' => 'kasir1', 'firstName' => 'Siti', 'lastName' => 'Baru',
                'email' => 'kasir1@warung.test', 'enabled' => true,
            ]),
            'http://keycloak.test/admin/realms/warung/users*' => Http::response([[
                'id' => 'u1', 'username' => 'kasir1', 'firstName' => 'Siti', 'lastName' => 'Aminah',
                'email' => 'kasir1@warung.test', 'enabled' => true,
            ]]),
            'http://keycloak.test/admin/realms/warung/roles/pemilik' => Http::response(['id' => 'r2', 'name' => 'pemilik']),
        ]);
    }

    public function test_daftar_akun_menampilkan_pengguna_dan_perannya(): void
    {
        $this->fakeKeycloak();

        $this->getJson('/api/v1/akun')
            ->assertOk()
            ->assertJsonPath('data.0.username', 'kasir1')
            ->assertJsonPath('data.0.peran.0', 'kasir');
    }

    public function test_pemilik_mengubah_nama_peran_dan_sandi(): void
    {
        $this->fakeKeycloak();

        $this->putJson('/api/v1/akun/u1', [
            'nama_depan' => 'Siti', 'nama_belakang' => 'Baru', 'email' => 'baru@warung.test',
            'aktif' => true, 'peran' => 'pemilik', 'password' => 'rahasia123',
        ])->assertOk();

        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/users/u1') && $r['lastName'] === 'Baru');
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), '/role-mappings/realm'));
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/reset-password') && $r['value'] === 'rahasia123');

        $audit = AuditLog::where('aktivitas', 'akun.ubah')->sole();
        $this->assertSame('pemilik', $audit->data_sesudah['peran']);
        $this->assertTrue($audit->data_sesudah['password_diubah']);
    }

    public function test_keycloak_tidak_terjangkau_menghasilkan_503(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('refused'));

        $this->getJson('/api/v1/akun')
            ->assertStatus(503)
            ->assertJsonPath('type', 'urn:warung-kelontong:masalah:layanan-tidak-terjangkau');
    }
}
