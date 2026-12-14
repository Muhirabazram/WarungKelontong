<?php

namespace App\Services;

use App\Exceptions\AksesDitolak;
use App\Exceptions\LayananTidakTerjangkau;
use App\Exceptions\SesiBerakhir;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Satu-satunya jalan UI ke data: memanggil API layanan dengan access token pengguna.
 *
 *   - 401 dari API (token tidak ada / tidak valid / kedaluwarsa) → SesiBerakhir:
 *     sesi UI dihapus dan pengguna diminta login ulang dengan pesan yang jelas.
 *   - 403 dari API (scope/peran tidak cukup) → AksesDitolak: halaman "Akses ditolak".
 *   - Layanan mati → LayananTidakTerjangkau.
 *   - Status lain (200/201/404/409/422) dikembalikan ke controller untuk ditampilkan.
 */
class WarungApi
{
    public function get(string $layanan, string $path, array $query = []): Response
    {
        return $this->kirim($layanan, fn ($http, $url) => $http->get($url, $query), $path);
    }

    public function post(string $layanan, string $path, array $data = []): Response
    {
        return $this->kirim($layanan, fn ($http, $url) => $http->asJson()->post($url, $data), $path);
    }

    /**
     * Kirim data + satu berkas (multipart). Data harus sudah diratakan
     * (mis. "items[0][sku]" => "BRG-001") karena multipart tidak mendukung array bersarang.
     */
    public function postBerkas(string $layanan, string $path, array $data, string $field, \Illuminate\Http\UploadedFile $berkas): Response
    {
        return $this->kirim($layanan, fn ($http, $url) => $http
            ->attach($field, file_get_contents($berkas->getRealPath()), $berkas->getClientOriginalName())
            ->post($url, $data), $path);
    }

    public function put(string $layanan, string $path, array $data = []): Response
    {
        return $this->kirim($layanan, fn ($http, $url) => $http->asJson()->put($url, $data), $path);
    }

    public function delete(string $layanan, string $path, array $data = []): Response
    {
        return $this->kirim($layanan, fn ($http, $url) => $http->asJson()->delete($url, $data), $path);
    }

    private function kirim(string $layanan, callable $panggil, string $path): Response
    {
        $url = rtrim(config("warung.layanan.{$layanan}"), '/').$path;
        $http = Http::timeout(config('warung.timeout'))
            ->acceptJson()
            ->withToken((string) session('oidc.access_token'));

        try {
            /** @var Response $respons */
            $respons = $panggil($http, $url);
        } catch (ConnectionException $e) {
            throw new LayananTidakTerjangkau($layanan);
        }

        return match ($respons->status()) {
            401 => throw new SesiBerakhir($respons->json('detail') ?? 'Token tidak valid.'),
            403 => throw new AksesDitolak($layanan, $path, $respons->json() ?? [], $respons->header('WWW-Authenticate')),
            default => $respons->serverError() && ! $respons->json('type')
                ? throw new LayananTidakTerjangkau($layanan, $respons->status())
                : $respons,
        };
    }
}
