<?php

namespace App\Support;

/** Identitas pengguna yang sedang login, diambil dari sesi (diisi saat callback login). */
class Pengguna
{
    public static function data(): array
    {
        return session('pengguna', ['username' => null, 'nama' => null, 'peran' => []]);
    }

    public static function punyaPeran(string $peran): bool
    {
        return in_array($peran, self::data()['peran'] ?? [], true);
    }

    /** Menu sesuai peran (config warung.menu). '*' = semua pengguna yang login. */
    public static function menu(): array
    {
        $peran = self::data()['peran'] ?? [];

        return array_values(array_filter(config('warung.menu'),
            fn ($m) => in_array('*', $m['peran'], true) || array_intersect($m['peran'], $peran) !== []));
    }

    /** Halaman awal sesuai peran. */
    public static function beranda(): string
    {
        return match (true) {
            self::punyaPeran('kasir') => route('pos'),
            self::punyaPeran('pemilik') => route('buku.index'),
            default => route('akun'),
        };
    }
}
