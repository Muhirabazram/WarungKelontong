<?php

/**
 * Impor data bisnis dari database SQLite lama ke MySQL 8.4 (Tahap 0 Roadmap).
 *
 * Pemakaian:
 *   php scripts/impor-sqlite-ke-mysql.php <file.sqlite> <dsn-mysql> [user] [password] [--dry-run]
 *
 * Contoh:
 *   php scripts/impor-sqlite-ke-mysql.php services/kasir-warung/database/database.sqlite \
 *       "mysql:host=127.0.0.1;port=3306;dbname=warung_kasir" sail password
 *
 * Prasyarat: migration MySQL untuk layanan tujuan sudah dijalankan (php artisan migrate).
 * Sifat: IDEMPOTEN — menjalankan ulang tidak menggandakan data (upsert berdasarkan primary key).
 * Tabel infrastruktur Laravel (migrations, cache, sessions, jobs, ...) tidak diimpor.
 */

$argv = $_SERVER['argv'];
$posisi = array_values(array_filter(array_slice($argv, 1), fn ($a) => ! str_starts_with($a, '--')));
$dryRun = in_array('--dry-run', $argv, true);

if (count($posisi) < 2) {
    fwrite(STDERR, "Pemakaian: php scripts/impor-sqlite-ke-mysql.php <file.sqlite> <dsn-mysql> [user] [password] [--dry-run]\n");
    exit(2);
}

[$fileSqlite, $dsn, $user, $password] = array_pad($posisi, 4, null);

if (! is_file($fileSqlite)) {
    fwrite(STDERR, "Berkas SQLite tidak ditemukan: {$fileSqlite}\n");
    exit(2);
}

$dilewati = ['migrations', 'sqlite_sequence', 'cache', 'cache_locks', 'sessions',
    'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];

$sqlite = new PDO('sqlite:'.$fileSqlite, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$tabel = $sqlite->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")
    ->fetchAll(PDO::FETCH_COLUMN);

if ($dryRun) {
    echo "Mode uji (tanpa MySQL). Berkas: {$fileSqlite}\n";
    foreach ($tabel as $t) {
        if (in_array($t, $dilewati, true)) {
            continue;
        }
        $jumlah = (int) $sqlite->query('SELECT COUNT(*) FROM "'.$t.'"')->fetchColumn();
        echo "  {$t}: {$jumlah} baris\n";
    }
    exit(0);
}

$mysql = new PDO($dsn, $user, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$adaMasalah = false;

foreach ($tabel as $t) {
    if (in_array($t, $dilewati, true)) {
        continue;
    }

    $target = $mysql->query('SHOW TABLES LIKE '.$mysql->quote($t))->fetchAll(PDO::FETCH_COLUMN);

    if ($target === []) {
        echo "[LEWATI] {$t}: tabel tujuan tidak ada — jalankan 'php artisan migrate' di layanan tujuan lebih dulu.\n";
        $adaMasalah = true;

        continue;
    }

    $kolomTarget = $mysql->query('SHOW COLUMNS FROM `'.$t.'`')->fetchAll(PDO::FETCH_COLUMN);
    $kolomSumber = $sqlite->query('PRAGMA table_info("'.$t.'")')->fetchAll(PDO::FETCH_COLUMN, 1);
    $kolom = array_values(array_intersect($kolomSumber, $kolomTarget));

    if ($kolom === []) {
        echo "[LEWATI] {$t}: tidak ada kolom yang sama.\n";
        $adaMasalah = true;

        continue;
    }

    $pk = $sqlite->query('PRAGMA table_info("'.$t.'")')
        ->fetchAll(PDO::FETCH_ASSOC);
    $primaryKey = array_values(array_filter($pk, fn ($k) => (int) $k['pk'] > 0));
    $primaryKey = $primaryKey === [] ? null : $primaryKey[0]['name'];

    $baris = $sqlite->query('SELECT * FROM "'.$t.'"')->fetchAll();
    $jumlahSumber = count($baris);

    if ($jumlahSumber === 0) {
        echo "[KOSONG] {$t}\n";

        continue;
    }

    $kolomSql = implode(', ', array_map(fn ($k) => "`{$k}`", $kolom));
    $placeholders = implode(', ', array_fill(0, count($kolom), '?'));

    if ($primaryKey !== null && in_array($primaryKey, $kolom, true) && count($kolom) > 1) {
        $update = implode(', ', array_map(
            fn ($k) => "`{$k}` = VALUES(`{$k}`)",
            array_values(array_filter($kolom, fn ($k) => $k !== $primaryKey))
        ));
        $sql = "INSERT INTO `{$t}` ({$kolomSql}) VALUES ({$placeholders}) ON DUPLICATE KEY UPDATE {$update}";
    } else {
        // Tanpa primary key tunggal: pakai INSERT IGNORE supaya tidak menggandakan saat diulang.
        $sql = "INSERT IGNORE INTO `{$t}` ({$kolomSql}) VALUES ({$placeholders})";
    }

    $stmt = $mysql->prepare($sql);
    $mysql->beginTransaction();

    try {
        foreach ($baris as $r) {
            $nilai = array_map(fn ($k) => $r[$k] ?? null, $kolom);
            $stmt->execute($nilai);
        }
        $mysql->commit();
    } catch (Throwable $e) {
        $mysql->rollBack();
        fwrite(STDERR, "[GAGAL] {$t}: {$e->getMessage()}\n");
        $adaMasalah = true;

        continue;
    }

    // Verifikasi: setiap baris sumber harus ada di tujuan berdasarkan primary key.
    $terverifikasi = true;
    if ($primaryKey !== null) {
        $cek = $mysql->prepare("SELECT COUNT(*) FROM `{$t}` WHERE `{$primaryKey}` = ?");
        foreach ($baris as $r) {
            $cek->execute([$r[$primaryKey]]);
            if ((int) $cek->fetchColumn() === 0) {
                $terverifikasi = false;
                break;
            }
        }
    }

    echo ($terverifikasi ? '[OK]     ' : '[PERIKSA]')." {$t}: {$jumlahSumber} baris sumber diterapkan.\n";

    if (! $terverifikasi) {
        $adaMasalah = true;
    }
}

echo $adaMasalah
    ? "\nSelesai dengan catatan. Periksa keluaran di atas.\n"
    : "\nSelesai. Semua tabel bisnis diimpor dan terverifikasi.\n";

exit($adaMasalah ? 1 : 0);
