<?php

namespace App\Gudang;

use App\Models\Reservasi;
use App\Models\Stok;
use App\Models\StokMovemen;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tahap 1 Roadmap Warung Kelontong — sumber kebenaran stok per lokasi.
 *
 * Aturan yang dijaga:
 * - penjualan hanya mengurangi stok rak, tidak pernah stok gudang;
 * - transfer gudang -> rak mengurangi gudang dan menambah rak dalam satu transaksi;
 * - setiap perubahan saldo meninggalkan mutasi (dengan referensi unik);
 * - stok dalam transaksi dikunci (lockForUpdate) dan diperiksa ulang;
 * - alokasi POS langsung mengurangi rak; alokasi WhatsApp menahan (reservasi)
 *   sampai pesanan diserahkan, dibatalkan, atau kedaluwarsa;
 * - operasi yang sama tidak diproses dua kali (idempoten berdasarkan referensi/kode).
 */
class Inventori
{
    public const GUDANG = 'gudang';

    public const RAK = 'rak';

    /**
     * Normalisasi item: gabungkan SKU yang sama, urutkan SKU untuk mengurangi deadlock.
     *
     * @param  array<int, array{sku?: mixed, jumlah?: mixed}>  $items
     * @return array<string, int>
     */
    public static function normalisasiItems(array $items): array
    {
        if ($items === []) {
            throw new PesanTidakValid('Daftar item tidak boleh kosong.');
        }

        $hasil = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['sku'], $item['jumlah'])) {
                throw new PesanTidakValid('Item tanpa sku/jumlah.');
            }

            if (! is_string($item['sku']) || trim($item['sku']) === '' || strlen($item['sku']) > 16) {
                throw new PesanTidakValid('SKU tidak valid.');
            }

            $jumlah = $item['jumlah'];

            if (! is_numeric($jumlah) || (int) $jumlah != $jumlah || (int) $jumlah < 1) {
                throw new PesanTidakValid("Jumlah barang untuk SKU {$item['sku']} harus bilangan bulat positif.");
            }

            $sku = $item['sku'];
            $hasil[$sku] = ($hasil[$sku] ?? 0) + (int) $jumlah;
        }

        ksort($hasil);

        return $hasil;
    }

    /**
     * @return array{status: string, sku: string, jumlah: int}
     */
    public function masuk(string $sku, int $jumlah, string $referensi, ?string $keterangan, ?string $oleh): array
    {
        if ($jumlah < 1) {
            throw new PesanTidakValid('Jumlah barang masuk harus bilangan bulat positif.');
        }
        if (trim($referensi) === '') {
            throw new PesanTidakValid('Referensi penerimaan wajib diisi.');
        }

        return DB::transaction(function () use ($sku, $jumlah, $referensi, $keterangan, $oleh) {
            $gudang = $this->barisGudangTerkunci($sku);

            if ($this->pernahTercatat($referensi, 'masuk')) {
                return ['status' => 'duplikat', 'sku' => $sku, 'jumlah' => $jumlah];
            }

            $gudang->jumlah += $jumlah;
            $gudang->save();

            $this->catatMutasi(
                sku: $sku, lokasi: self::GUDANG, jumlah: $jumlah, arah: 'masuk',
                jenis: 'masuk', sumber: $referensi, referensi: $referensi,
                keterangan: $keterangan, oleh: $oleh,
                saldoSebelum: $gudang->jumlah - $jumlah, saldoSesudah: $gudang->jumlah,
            );

            return ['status' => 'tercatat', 'sku' => $sku, 'jumlah' => $jumlah];
        });
    }

    /**
     * Transfer stok gudang -> rak.
     *
     * @return array{status: string, sku: string, jumlah: int}
     */
    public function transfer(string $sku, int $jumlah, string $referensi, ?string $oleh): array
    {
        if ($jumlah < 1) {
            throw new PesanTidakValid('Jumlah transfer harus bilangan bulat positif.');
        }
        if (trim($referensi) === '') {
            $referensi = \App\Support\Penomoran::berikut('TRF');
        }

        return DB::transaction(function () use ($sku, $jumlah, $referensi, $oleh) {
            $gudang = $this->barisGudangTerkunci($sku);
            $rak = $this->barisRakTerkunci($sku, $gudang->nama);

            if ($this->pernahTercatat($referensi, 'transfer-keluar')) {
                return ['status' => 'duplikat', 'sku' => $sku, 'jumlah' => $jumlah];
            }

            if ($gudang->jumlah < $jumlah) {
                throw new StokTidakCukup(
                    "Stok gudang {$sku} tidak mencukupi. Tersedia {$gudang->jumlah}, diminta {$jumlah}.",
                    [['sku' => $sku, 'lokasi' => self::GUDANG, 'tersedia' => $gudang->jumlah, 'diminta' => $jumlah]],
                );
            }

            if ($rak->kapasitas !== null && $rak->jumlah + $jumlah > $rak->kapasitas) {
                throw new StokTidakCukup(
                    "Kapasitas rak {$sku} tidak mencukupi. Terisi {$rak->jumlah} dari {$rak->kapasitas}, diminta {$jumlah}.",
                    [[
                        'sku' => $sku, 'lokasi' => self::RAK, 'kapasitas' => $rak->kapasitas,
                        'terisi' => $rak->jumlah, 'sisa' => max(0, $rak->kapasitas - $rak->jumlah), 'diminta' => $jumlah,
                    ]],
                );
            }

            $gudang->jumlah -= $jumlah;
            $gudang->save();

            $rak->jumlah += $jumlah;
            $rak->save();

            $this->catatMutasi(
                sku: $sku, lokasi: self::GUDANG, jumlah: $jumlah, arah: 'keluar',
                jenis: 'transfer-keluar', sumber: $referensi, referensi: $referensi,
                keterangan: 'Transfer ke rak', oleh: $oleh,
                saldoSebelum: $gudang->jumlah + $jumlah, saldoSesudah: $gudang->jumlah,
            );
            $this->catatMutasi(
                sku: $sku, lokasi: self::RAK, jumlah: $jumlah, arah: 'masuk',
                jenis: 'transfer-masuk', sumber: $referensi, referensi: $referensi,
                keterangan: 'Transfer dari gudang', oleh: $oleh,
                saldoSebelum: $rak->jumlah - $jumlah, saldoSesudah: $rak->jumlah,
            );

            return ['status' => 'tercatat', 'sku' => $sku, 'jumlah' => $jumlah];
        });
    }

    /**
     * Penyesuaian saldo dengan alasan wajib (stock opname / koreksi).
     *
     * @return array{status: string, sku: string, selisih: int}
     */
    public function penyesuaian(string $sku, string $lokasi, int $jumlahBaru, string $alasan, string $referensi, ?string $oleh): array
    {
        if (! in_array($lokasi, [self::GUDANG, self::RAK], true)) {
            throw new PesanTidakValid('Lokasi harus gudang atau rak.');
        }
        if ($jumlahBaru < 0) {
            throw new PesanTidakValid('Jumlah stok tidak boleh negatif.');
        }
        if (trim($alasan) === '') {
            throw new PesanTidakValid('Alasan penyesuaian wajib diisi.');
        }
        if (trim($referensi) === '') {
            throw new PesanTidakValid('Referensi penyesuaian wajib diisi.');
        }

        return DB::transaction(function () use ($sku, $lokasi, $jumlahBaru, $alasan, $referensi, $oleh) {
            $gudang = $this->barisGudangTerkunci($sku);
            $baris = $lokasi === self::GUDANG
                ? $gudang
                : $this->barisRakTerkunci($sku, $gudang->nama);

            if ($this->pernahTercatat($referensi, 'penyesuaian')) {
                return ['status' => 'duplikat', 'sku' => $sku, 'selisih' => 0];
            }

            if ($lokasi === self::RAK && $jumlahBaru < $baris->direservasi) {
                throw new StokTidakCukup(
                    "Stok rak {$sku} tidak boleh di bawah jumlah direservasi ({$baris->direservasi}).",
                    [['sku' => $sku, 'lokasi' => self::RAK, 'direservasi' => $baris->direservasi, 'diminta' => $jumlahBaru]],
                );
            }

            $selisih = $jumlahBaru - $baris->jumlah;

            if ($selisih === 0) {
                return ['status' => 'tanpa-perubahan', 'sku' => $sku, 'selisih' => 0];
            }

            $baris->jumlah = $jumlahBaru;
            $baris->save();

            $this->catatMutasi(
                sku: $sku, lokasi: $lokasi, jumlah: abs($selisih),
                arah: $selisih > 0 ? 'masuk' : 'keluar',
                jenis: 'penyesuaian', sumber: $referensi, referensi: $referensi,
                keterangan: $alasan, oleh: $oleh,
                saldoSebelum: $baris->jumlah - $selisih, saldoSesudah: $baris->jumlah,
            );

            return ['status' => 'tercatat', 'sku' => $sku, 'selisih' => $selisih];
        });
    }

    /**
     * Alokasi stok rak.
     * - sumber "pos": langsung dikonsumsi (stok rak berkurang).
     * - sumber "whatsapp": direservasi sampai pesanan diserahkan/dibatalkan/kedaluwarsa.
     *
     * @param  array<int, array{sku?: mixed, jumlah?: mixed}>  $items
     * @return array{status: string, kode: string, sumber: string, kedaluwarsa_pada: ?string, detail: array<int, array<string, mixed>>}
     */
    public function alokasi(string $kode, array $items, string $sumber, ?int $ttlDetik, ?string $oleh): array
    {
        if (trim($kode) === '') {
            throw new PesanTidakValid('Kode alokasi wajib diisi.');
        }
        if (! in_array($sumber, ['pos', 'whatsapp'], true)) {
            throw new PesanTidakValid('Sumber alokasi harus pos atau whatsapp.');
        }

        $diminta = self::normalisasiItems($items);

        return DB::transaction(function () use ($kode, $diminta, $sumber, $ttlDetik, $oleh) {
            if ($sumber === 'whatsapp') {
                $lama = Reservasi::where('kode', $kode)->orderBy('sku')->get();

                if ($lama->isNotEmpty()) {
                    // Idempotensi webhook: permintaan yang sama tidak membuat reservasi ganda.
                    return [
                        'status' => $lama->first()->status === 'aktif' ? 'direservasi' : $lama->first()->status,
                        'kode' => $kode,
                        'sumber' => $sumber,
                        'kedaluwarsa_pada' => $lama->first()->kedaluwarsa_pada?->toIso8601String(),
                        'detail' => $lama->map(fn (Reservasi $r) => ['sku' => $r->sku, 'jumlah' => $r->jumlah, 'status' => $r->status])->all(),
                    ];
                }
            } else {
                // Idempotensi POS: kode yang sama tidak dikonsumsi dua kali.
                if (StokMovemen::where('referensi', $kode)->where('jenis', 'penjualan')->exists()) {
                    return [
                        'status' => 'duplikat', 'kode' => $kode, 'sumber' => $sumber,
                        'kedaluwarsa_pada' => null,
                        'detail' => [['kode' => $kode, 'keterangan' => 'Alokasi sudah pernah diproses.']],
                    ];
                }
            }

            // Kunci semua baris rak dengan urutan SKU yang sama di semua proses.
            $baris = [];
            $detail = [];

            foreach (array_keys($diminta) as $sku) {
                $baris[$sku] = $this->barisRakTerkunci($sku);
            }

            // Periksa ulang ketersediaan SETELAH semua baris terkunci.
            $kurang = [];

            foreach ($diminta as $sku => $jumlah) {
                $tersedia = $baris[$sku]->tersedia();

                if ($tersedia < $jumlah) {
                    $kurang[] = ['sku' => $sku, 'lokasi' => self::RAK, 'tersedia' => $tersedia, 'diminta' => $jumlah];
                }
            }

            if ($kurang !== []) {
                throw new StokTidakCukup(
                    'Stok rak tidak mencukupi untuk dialokasikan.',
                    $kurang,
                );
            }

            $kedaluwarsa = null;

            if ($sumber === 'whatsapp') {
                $ttl = $ttlDetik ?? (int) config('warung.reservasi_ttl_detik', 1800);
                $kedaluwarsa = now()->addSeconds($ttl);

                foreach ($diminta as $sku => $jumlah) {
                    $baris[$sku]->direservasi += $jumlah;
                    $baris[$sku]->save();

                    Reservasi::create([
                        'kode' => $kode,
                        'sku' => $sku,
                        'jumlah' => $jumlah,
                        'sumber' => $sumber,
                        'status' => 'aktif',
                        'referensi' => $kode,
                        'kedaluwarsa_pada' => $kedaluwarsa,
                    ]);

                    $detail[] = ['sku' => $sku, 'jumlah' => $jumlah, 'status' => 'aktif'];
                }
            } else {
                foreach ($diminta as $sku => $jumlah) {
                    $baris[$sku]->jumlah -= $jumlah;
                    $baris[$sku]->save();

                    $this->catatMutasi(
                        sku: $sku, lokasi: self::RAK, jumlah: $jumlah, arah: 'keluar',
                        jenis: 'penjualan', sumber: $kode, referensi: $kode,
                        keterangan: 'Penjualan POS', oleh: $oleh,
                        saldoSebelum: $baris[$sku]->jumlah + $jumlah, saldoSesudah: $baris[$sku]->jumlah,
                    );

                    $detail[] = ['sku' => $sku, 'jumlah' => $jumlah, 'status' => 'dikonsumsi'];
                }
            }

            return [
                'status' => $sumber === 'whatsapp' ? 'direservasi' : 'dikonsumsi',
                'kode' => $kode,
                'sumber' => $sumber,
                'kedaluwarsa_pada' => $kedaluwarsa?->toIso8601String(),
                'detail' => $detail,
            ];
        });
    }

    /**
     * Selesaikan reservasi WhatsApp: stok fisik rak berkurang, reservasi dilepas.
     *
     * @return array{status: string, kode: string, detail: array<int, array<string, mixed>>}
     */
    public function selesaikan(string $kode, ?string $oleh): array
    {
        return DB::transaction(function () use ($kode, $oleh) {
            $reservasi = Reservasi::where('kode', $kode)
                ->where('status', 'aktif')
                ->orderBy('sku')
                ->lockForUpdate()
                ->get();

            if ($reservasi->isEmpty()) {
                $semua = Reservasi::where('kode', $kode)->orderBy('sku')->lockForUpdate()->get();

                if ($semua->isEmpty()) {
                    // Tidak pernah ada reservasi (mis. pesanan POS): tidak ada aksi stok.
                    return ['status' => 'tidak-ada', 'kode' => $kode, 'detail' => []];
                }

                if ($semua->every(fn (Reservasi $r) => $r->status === 'selesai')) {
                    return ['status' => 'sudah-selesai', 'kode' => $kode, 'detail' => []];
                }

                // Reservasi sudah dilepas/kedaluwarsa tetapi barang tetap diambil pelanggan:
                // kurangi stok fisik saat serah terima agar stok tidak dihitung dua kali.
                $detail = [];

                foreach ($semua as $r) {
                    if ($r->status === 'selesai') {
                        continue;
                    }

                    $rak = $this->barisRakTerkunci($r->sku);

                    if ($rak->tersedia() < $r->jumlah) {
                        throw new StokTidakCukup(
                            "Stok rak {$r->sku} tidak mencukupi saat serah terima. Tersedia {$rak->tersedia()}, dibutuhkan {$r->jumlah}.",
                            [['sku' => $r->sku, 'tersedia' => $rak->tersedia(), 'diminta' => $r->jumlah]],
                        );
                    }

                    $rak->jumlah -= $r->jumlah;
                    $rak->save();

                    $this->catatMutasi(
                        sku: $r->sku, lokasi: self::RAK, jumlah: $r->jumlah, arah: 'keluar',
                        jenis: 'penjualan', sumber: $kode, referensi: $kode,
                        keterangan: 'Serah terima setelah reservasi dilepas', oleh: $oleh,
                        saldoSebelum: $rak->jumlah + $r->jumlah, saldoSesudah: $rak->jumlah,
                    );

                    $r->status = 'selesai';
                    $r->catatan = 'Dikonsumsi saat serah terima';
                    $r->save();

                    $detail[] = ['sku' => $r->sku, 'jumlah' => $r->jumlah, 'status' => 'dikonsumsi'];
                }

                return ['status' => 'dikonsumsi', 'kode' => $kode, 'detail' => $detail];
            }

            $detail = [];

            foreach ($reservasi as $r) {
                $rak = $this->barisRakTerkunci($r->sku);

                if ($rak->jumlah < $r->jumlah || $rak->direservasi < $r->jumlah) {
                    throw new StokTidakCukup(
                        "Stok rak {$r->sku} tidak konsisten saat menyelesaikan reservasi.",
                        [['sku' => $r->sku, 'fisik' => $rak->jumlah, 'direservasi' => $rak->direservasi, 'diminta' => $r->jumlah]],
                    );
                }

                $rak->jumlah -= $r->jumlah;
                $rak->direservasi -= $r->jumlah;
                $rak->save();

                $this->catatMutasi(
                    sku: $r->sku, lokasi: self::RAK, jumlah: $r->jumlah, arah: 'keluar',
                    jenis: 'penjualan', sumber: $kode, referensi: $kode,
                    keterangan: 'Penyelesaian pesanan WhatsApp', oleh: $oleh,
                    saldoSebelum: $rak->jumlah + $r->jumlah, saldoSesudah: $rak->jumlah,
                );

                $r->status = 'selesai';
                $r->save();

                $detail[] = ['sku' => $r->sku, 'jumlah' => $r->jumlah, 'status' => 'selesai'];
            }

            return ['status' => 'selesai', 'kode' => $kode, 'detail' => $detail];
        });
    }

    /**
     * Lepas reservasi (pembatalan/kedaluwarsa) atau kompensasi penjualan POS.
     *
     * @return array{status: string, kode: string, detail: array<int, array<string, mixed>>}
     */
    public function lepas(string $kode, string $alasan, ?string $oleh, string $statusReservasi = 'dilepas'): array
    {
        return DB::transaction(function () use ($kode, $alasan, $oleh, $statusReservasi) {
            $reservasi = Reservasi::where('kode', $kode)
                ->where('status', 'aktif')
                ->orderBy('sku')
                ->lockForUpdate()
                ->get();

            $detail = [];

            foreach ($reservasi as $r) {
                $rak = $this->barisRakTerkunci($r->sku);
                $rak->direservasi = max(0, $rak->direservasi - $r->jumlah);
                $rak->save();

                $r->status = $statusReservasi;
                $r->catatan = $alasan;
                $r->save();

                $detail[] = ['sku' => $r->sku, 'jumlah' => $r->jumlah, 'status' => $statusReservasi];
            }

            if ($detail !== []) {
                return ['status' => $statusReservasi, 'kode' => $kode, 'detail' => $detail];
            }

            // Kompensasi POS: kembalikan stok yang sudah dikonsumsi bila belum dikompensasi.
            $penjualan = StokMovemen::where('referensi', $kode)->where('jenis', 'penjualan')->get();

            foreach ($penjualan->groupBy('sku') as $sku => $mutasi) {
                $sudah = StokMovemen::where('referensi', $kode)->where('jenis', 'kompensasi')->where('sku', $sku)->exists();

                if ($sudah) {
                    continue;
                }

                $jumlah = (int) $mutasi->sum('jumlah');
                $rak = $this->barisRakTerkunci($sku);
                $rak->jumlah += $jumlah;
                $rak->save();

                $this->catatMutasi(
                    sku: $sku, lokasi: self::RAK, jumlah: $jumlah, arah: 'masuk',
                    jenis: 'kompensasi', sumber: $kode, referensi: $kode,
                    keterangan: $alasan, oleh: $oleh,
                    saldoSebelum: $rak->jumlah - $jumlah, saldoSesudah: $rak->jumlah,
                );

                $detail[] = ['sku' => $sku, 'jumlah' => $jumlah, 'status' => 'dikompensasi'];
            }

            return ['status' => $detail === [] ? 'tidak-ada' : 'dikompensasi', 'kode' => $kode, 'detail' => $detail];
        });
    }

    /** Lepas reservasi yang melewati batas waktu. */
    public function kedaluwarsakan(): int
    {
        $kode = Reservasi::where('status', 'aktif')
            ->whereNotNull('kedaluwarsa_pada')
            ->where('kedaluwarsa_pada', '<=', now())
            ->distinct()
            ->pluck('kode');

        foreach ($kode as $k) {
            $this->lepas($k, 'Reservasi kedaluwarsa', null, 'kedaluwarsa');
        }

        return $kode->count();
    }

    private function barisGudangTerkunci(string $sku): Stok
    {
        $baris = Stok::where('sku', $sku)->where('lokasi', self::GUDANG)->lockForUpdate()->first();

        if (! $baris) {
            throw new StokTidakDikenal("SKU {$sku} tidak terdaftar di layanan inventori.");
        }

        return $baris;
    }

    private function barisRakTerkunci(string $sku, ?string $nama = null): Stok
    {
        $baris = Stok::where('sku', $sku)->where('lokasi', self::RAK)->lockForUpdate()->first();

        if ($baris) {
            return $baris;
        }

        $gudang = Stok::where('sku', $sku)->where('lokasi', self::GUDANG)->first();

        if (! $gudang) {
            throw new StokTidakDikenal("SKU {$sku} tidak terdaftar di layanan inventori.");
        }

        try {
            Stok::create([
                'sku' => $sku,
                'lokasi' => self::RAK,
                'nama' => $nama ?? $gudang->nama,
                'jumlah' => 0,
                'direservasi' => 0,
                'stok_minimum' => 0,
            ]);
        } catch (QueryException) {
            // Balapan pembuatan baris rak: baris sudah dibuat proses lain.
        }

        return Stok::where('sku', $sku)->where('lokasi', self::RAK)->lockForUpdate()->firstOrFail();
    }

    private function pernahTercatat(string $referensi, string $jenis): bool
    {
        return StokMovemen::where('referensi', $referensi)->where('jenis', $jenis)->exists();
    }

    private function catatMutasi(
        string $sku,
        string $lokasi,
        int $jumlah,
        string $arah,
        string $jenis,
        string $sumber,
        ?string $referensi,
        ?string $keterangan,
        ?string $oleh,
        ?int $saldoSebelum = null,
        ?int $saldoSesudah = null,
    ): StokMovemen {
        return StokMovemen::create([
            'message_id' => (string) Str::uuid(),
            'sku' => $sku,
            'lokasi' => $lokasi,
            'jumlah' => $jumlah,
            'saldo_sebelum' => $saldoSebelum,
            'saldo_sesudah' => $saldoSesudah,
            'arah' => $arah,
            'jenis' => $jenis,
            'sumber' => mb_substr($sumber, 0, 32),
            'referensi' => $referensi,
            'keterangan' => $keterangan,
            'dicatat_oleh' => $oleh,
            'terjadi_pada' => Carbon::now(),
        ]);
    }
}
