<?php

namespace App\Console\Commands;

use App\Models\Produk;
use App\Services\InventoryClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * Menyelaraskan proyeksi stok rak di kasir (produk.stok) dengan sumber
 * kebenaran di layanan inventori. Jalankan bila tampilan diduga melenceng.
 */
class SelarasStokProduk extends Command
{
    protected $signature = 'produk:selaras-stok {--kering : Tampilkan saja tanpa menyimpan}';

    protected $description = 'Menyelaraskan produk.stok (proyeksi rak) dengan layanan inventori';

    public function handle(InventoryClient $inventory): int
    {
        try {
            $daftar = $inventory->stokSemua();
        } catch (Throwable $e) {
            $this->error('Gagal membaca stok inventori: '.$e->getMessage());

            return self::FAILURE;
        }

        $rak = [];

        foreach ($daftar as $baris) {
            if (($baris['lokasi'] ?? null) === 'rak') {
                $rak[$baris['sku']] = (int) $baris['jumlah'];
            }
        }

        $diubah = 0;

        foreach (Produk::orderBy('sku')->get() as $produk) {
            $target = $rak[$produk->sku] ?? 0;

            if ($produk->stok === $target) {
                continue;
            }

            $this->line("{$produk->sku}: {$produk->stok} -> {$target}");
            $diubah++;

            if (! $this->option('kering')) {
                $produk->forceFill(['stok' => $target])->save();
            }
        }

        $this->info($diubah === 0 ? 'Semua stok sudah selaras.' : "{$diubah} baris ".($this->option('kering') ? 'akan diubah.' : 'diselaraskan.'));

        return self::SUCCESS;
    }
}
