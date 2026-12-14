<?php

/**
 * Pemulihan database satu layanan Warung Kelontong (Tahap 5.F Roadmap).
 *
 * Pemakaian:
 *   php scripts/pulihkan-database.php <layanan> <berkas-cadangan> [--folder=<folder layanan>]
 *
 * - SQLite: memeriksa berkas cadangan valid, menyimpan salinan database saat ini
 *   (<database>.sebelum-pulih-<waktu>), lalu menimpanya.
 * - MySQL : menjalankan `mysql < berkas` (butuh klien mysql di PATH atau MYSQL_BIN).
 */

require __DIR__.'/dukungan-database.php';

[$layanan, $opsi] = uraiArgumen($argv, ['folder']);
$folder = $opsi['folder'] ?? __DIR__.'/../services/'.$layanan;
$berkas = $opsi['_posisi'][1] ?? null;

if (! is_dir($folder) || $berkas === null || ! is_file($berkas)) {
    fwrite(STDERR, "Pemakaian: php scripts/pulihkan-database.php <layanan> <berkas-cadangan> [--folder=...]\n");
    exit(2);
}

$env = bacaEnv($folder.'/.env');
$koneksi = $env['DB_CONNECTION'] ?? 'sqlite';

if ($koneksi === 'sqlite') {
    // Validasi isi cadangan sebelum menyentuh database yang ada.
    $uji = new PDO('sqlite:'.$berkas);
    $tabel = $uji->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll();

    if ($tabel === []) {
        fwrite(STDERR, "Berkas cadangan tidak berisi tabel SQLite.\n");
        exit(1);
    }

    $target = $folder.'/database/database.sqlite';
    $simpan = $target.'.sebelum-pulih-'.date('Ymd-His');

    if (is_file($target) && ! copy($target, $simpan)) {
        fwrite(STDERR, "Gagal menyimpan salinan database saat ini.\n");
        exit(1);
    }

    if (! copy($berkas, $target)) {
        fwrite(STDERR, "Gagal memulihkan database.\n");
        exit(1);
    }

    echo 'OK (SQLite) dipulihkan dari '.$berkas.' (salinan sebelumnya: '.$simpan.")\n";
    exit(0);
}

if ($koneksi === 'mysql') {
    $klien = getenv('MYSQL_BIN') ?: 'mysql';
    $extra = tempnam(sys_get_temp_dir(), 'warung-cnf-');

    file_put_contents($extra, implode("\n", [
        '[client]',
        'user='.($env['DB_USERNAME'] ?? 'root'),
        'password='.($env['DB_PASSWORD'] ?? ''),
        'host='.($env['DB_HOST'] ?? '127.0.0.1'),
        'port='.($env['DB_PORT'] ?? '3306'),
    ])."\n");

    $perintah = escapeshellarg($klien).' --defaults-extra-file='.escapeshellarg($extra)
        .' < '.escapeshellarg($berkas).' 2>&1';

    exec($perintah, $keluaran, $kode);
    @unlink($extra);

    if ($kode !== 0) {
        fwrite(STDERR, "Pemulihan MySQL gagal ({$kode}): ".implode("\n", $keluaran)."\n");
        exit(1);
    }

    echo "OK (MySQL) dipulihkan dari {$berkas}\n";
    exit(0);
}

fwrite(STDERR, "DB_CONNECTION tidak dikenal: {$koneksi}\n");
exit(1);
