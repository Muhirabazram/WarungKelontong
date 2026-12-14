<?php

namespace App\Support;

/** Label manusiawi untuk aktivitas audit (bukan kode mentah). */
class Aktivitas
{
    private const LABEL = [
        'produk.buat' => 'Tambah produk',
        'produk.ubah' => 'Ubah produk',
        'produk.arsip' => 'Arsipkan produk',
        'penjualan.pos' => 'Penjualan POS',
        'pesanan.whatsapp' => 'Pesanan WhatsApp',
        'pesanan.serahkan' => 'Serahkan pesanan',
        'pesanan.batalkan' => 'Batalkan pesanan',
        'piutang.bayar' => 'Pembayaran piutang',
        'shift.buka' => 'Buka shift',
        'shift.tutup' => 'Tutup shift',
        'shift.setujui' => 'Setujui tutup kasir',
        'kas.pengeluaran' => 'Pengeluaran kas',
        'stok.masuk' => 'Stok masuk',
        'stok.transfer' => 'Transfer gudang ke rak',
        'stok.penyesuaian' => 'Penyesuaian stok',
        'stok.batas-aman' => 'Ubah batas aman',
        'barang.daftar' => 'Daftarkan barang ke inventori',
        'kulakan.buat' => 'Nota kulakan dibuat',
        'kulakan.sahkan' => 'Kulakan disahkan',
        'opname.buat' => 'Sesi opname dibuat',
        'opname.hitung' => 'Hitung opname',
        'opname.kirim' => 'Kirim opname',
        'opname.setujui' => 'Setujui opname',
        'opname.tolak' => 'Tolak opname',
        'retur.ajukan' => 'Ajukan retur',
        'retur.putuskan' => 'Putuskan retur',
        'retur.selesaikan' => 'Selesaikan retur',
    ];

    private const LABEL_KUNCI = [
        'nama' => 'Nama', 'harga' => 'Harga', 'stok' => 'Stok', 'aktif' => 'Aktif',
        'status' => 'Status', 'jumlah' => 'Jumlah', 'total' => 'Total',
        'modal_awal' => 'Modal awal', 'kas_fisik' => 'Kas fisik',
        'kas_diharapkan' => 'Kas diharapkan', 'selisih' => 'Selisih',
        'pemasok' => 'Pemasok', 'lokasi' => 'Lokasi', 'referensi' => 'Referensi',
        'diterima_oleh' => 'Diterima oleh', 'pembayaran' => 'Kode pembayaran',
        'gudang' => 'Gudang', 'rak' => 'Rak', 'batas_aman_gudang' => 'Batas aman gudang',
        'batas_aman_rak' => 'Batas aman rak', 'kapasitas_rak' => 'Kapasitas rak',
    ];

    private const KUNCI_UANG = ['harga', 'total', 'modal_awal', 'kas_fisik', 'kas_diharapkan', 'selisih'];

    public static function label(?string $kode): string
    {
        if ($kode === null || $kode === '') {
            return '—';
        }

        return self::LABEL[$kode] ?? ucfirst(str_replace(['.', '_'], ' ', $kode));
    }

    /** Ringkasan "sebelum → sesudah" tanpa sintaks JSON. */
    public static function ringkas(?array $sebelum, ?array $sesudah, ?string $referensi = null): string
    {
        $pasangan = self::pasangan($sebelum, $sesudah);

        if ($pasangan === []) {
            return $referensi ?? '—';
        }

        return implode('; ', array_map(
            fn ($p) => $p['kunci'].': '.$p['sebelum'].' → '.$p['sesudah'],
            $pasangan,
        ));
    }

    /**
     * Rincian perubahan untuk ditampilkan sebagai tabel detail.
     *
     * @return array<int, array{kunci: string, sebelum: string, sesudah: string}>
     */
    public static function rincian(?array $sebelum, ?array $sesudah): array
    {
        return self::pasangan($sebelum, $sesudah);
    }

    private static function pasangan(?array $sebelum, ?array $sesudah): array
    {
        $sebelum ??= [];
        $sesudah ??= [];
        $kunci = array_unique(array_merge(array_keys($sebelum), array_keys($sesudah)));
        $hasil = [];

        foreach ($kunci as $k) {
            $a = $sebelum[$k] ?? null;
            $b = $sesudah[$k] ?? null;

            if ($a === $b) {
                continue;
            }

            $hasil[] = [
                'kunci' => self::LABEL_KUNCI[$k] ?? ucfirst(str_replace('_', ' ', $k)),
                'sebelum' => self::nilai($k, $a),
                'sesudah' => self::nilai($k, $b),
            ];
        }

        return $hasil;
    }

    private static function nilai(string $kunci, mixed $nilai): string
    {
        if ($nilai === null) {
            return '—';
        }

        if (in_array($kunci, self::KUNCI_UANG, true) && is_numeric($nilai)) {
            return 'Rp'.number_format((int) $nilai, 0, ',', '.');
        }

        if (is_bool($nilai)) {
            return $nilai ? 'ya' : 'tidak';
        }

        if (is_array($nilai)) {
            return '['.count($nilai).' data]';
        }

        return (string) $nilai;
    }
}
