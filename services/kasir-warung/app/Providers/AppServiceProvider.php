<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // php.ini di laptop ini menunjuk berkas CA yang tidak ada, sehingga HTTPS keluar
        // (mis. ke Fonnte) gagal. Bila CA_BUNDLE diisi, pakai berkas itu.
        if ($ca = config('services.ca_bundle')) {
            if (is_file($ca)) {
                Http::globalOptions(['verify' => $ca]);
            }
        }

        // Checkpoint 2: batas dihitung per PENGGUNA (sub) bila token milik orang yang login,
        // per klien (azp) bila token milik service account, dan per IP sebagai cadangan.
        // Dengan begitu dua kasir yang memakai ui-warung tidak saling menghabiskan jatah.
        RateLimiter::for('per-pengguna', function (Request $request) {
            $sub = $request->attributes->get('pengguna')['sub'] ?? null;
            $klien = $request->attributes->get('klien');

            $kunci = match (true) {
                $sub !== null => "pengguna:{$sub}",
                $klien !== null => "klien:{$klien}",
                default => 'ip:'.$request->ip(),
            };

            return Limit::perMinute(config('oidc.batas_per_menit'))->by($kunci);
        });
    }
}
