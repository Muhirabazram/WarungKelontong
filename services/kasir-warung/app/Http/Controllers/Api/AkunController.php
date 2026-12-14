<?php

namespace App\Http\Controllers\Api;

use App\Audit\CatatAudit;
use App\Auth\ManajemenAkun;
use App\Exceptions\ProblemDetails;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Perbaikan Desember (6): pemilik mengelola akun pegawai (kasir & pemilik)
 * lewat Keycloak. Setiap perubahan dicatat di audit.
 */
class AkunController extends Controller
{
    public function __construct(private ManajemenAkun $akun) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->bungkus(fn () => $this->akun->daftar())]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $in = $request->validate([
            'nama_depan' => ['required', 'string', 'max:100'],
            'nama_belakang' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:150'],
            'aktif' => ['nullable', 'boolean'],
            'peran' => ['nullable', 'in:kasir,pemilik'],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
        ]);

        $data = $this->bungkus(fn () => $this->akun->perbarui($id, $in));

        CatatAudit::catat($request, 'akun.ubah', $id, [], [
            'nama' => trim(($in['nama_depan'] ?? '').' '.($in['nama_belakang'] ?? '')),
            'email' => $in['email'] ?? null,
            'aktif' => $in['aktif'] ?? null,
            'peran' => $in['peran'] ?? null,
            'password_diubah' => ! empty($in['password']),
        ]);

        return response()->json(['data' => $data]);
    }

    private function bungkus(callable $aksi): mixed
    {
        try {
            return $aksi();
        } catch (Throwable $e) {
            throw new ProblemDetails(
                status: 503,
                type: ProblemDetails::LAYANAN_TIDAK_TERJANGKAU,
                title: 'Keycloak Tidak Terjangkau',
                detail: 'Gagal mengelola akun: '.$e->getMessage(),
            );
        }
    }
}
