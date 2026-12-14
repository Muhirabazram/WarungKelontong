<?php

/**
 * Cadangkan database satu layanan Warung Kelontong (Tahap 5.F Roadmap).
 *
 * Pemakaian:
 *   php scripts/cadangkan-database.php <kasir-warung|layanan-stok-gudang|layanan-pembukuan> [tujuan]
 *       [--folder=<folder layanan>]
 *
 * - SQLite: menyalin database.sqlite ke tujuan (default backup/otomatis/<layanan>-<waktu>.sqlite).
 * - MySQL : menjalankan mysqldump (butuh mysqldump di PATH atau env MYSQLDUMP_BIN).
 */

require __DIR__.'/dukungan-database.php';

[$layanan, $opsi] = uraiArgumen($argv, ['folder']);
$folder = $opsi['folder'] ?? __DIR__.'/../services/'.$layanan;

if (! is_dir($folder)) {
    fwrite(STDERR, "Folder layanan tidak ditemukan: {$folder}\n");
    exit(2);
}

$env = bacaEnv($folder.'/.env');
$koneksi = $env['DB_CONNECTION'] ?? 'sqlite';
$waktu = date('Ymd-His');
$tujuan = $opsi['_posisi'][1] ?? __DIR__.'/../backup/otomatis/'.basename($folder)."-{$waktu}.".($koneksi === 'sqlite' ? 'sqlite' : 'sql');

if (! is_dir(dirname($tujuan))) {
    mkdir(dirname($tujuan), 0777, true);
}

if ($koneksi === 'sqlite') {
    $sumber = $folder.'/database/database.sqlite';

    if (! is_file($sumber)) {
        fwrite(STDERR, "Database SQLite tidak ditemukan: {$sumber}\n");
        exit(1);
    }

    if (! copy($sumber, $tujuan)) {
        fwrite(STDERR, "Gagal menyalin ke {$tujuan}\n");
        exit(1);
    }

    // Verifikasi berkas hasil cadangan dapat dibuka.
    $p = new PDO('sqlite:'.$tujuan);
    $jumlah = count($p->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll());

    echo "OK (SQLite) {$tujuan} — {$jumlah} tabel.\n";
    exit(0);
}

if ($koneksi === 'mysql') {
    $dump = getenv('MYSQLDUMP_BIN') ?: 'mysqldump';
    $extra = tempnam(sys_get_temp_dir(), 'warung-cnf-');

    file_put_contents($extra, implode("\n", [
        '[client]',
        'user='.($env['DB_USERNAME'] ?? 'root'),
        'password='.($env['DB_PASSWORD'] ?? ''),
        'host='.($env['DB_HOST'] ?? '127.0.0.1'),
        'port='.($env['DB_PORT'] ?? '3306'),
    ])."\n");

    $db = $env['DB_DATABASE'] ?? 'laravel';
    $perintah = escapeshellarg($dump).' --defaults-extra-file='.escapeshellarg($extra)
        .' --single-transaction --routines --databases '.escapeshellarg($db)
        .' > '.escapeshellarg($tujuan).' 2>&1';

    exec($perintah, $keluaran, $kode);
    @unlink($extra);

    if ($kode !== 0) {
        fwrite(STDERR, "mysqldump gagal ({$kode}): ".implode("\n", $keluaran)."\n");
        exit(1);
    }

    echo "OK (MySQL) {$tujuan}\n";
    exit(0);
}

fwrite(STDERR, "DB_CONNECTION tidak dikenal: {$koneksi}\n");
exit(1);
