<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Outbox Publisher berjalan otomatis setiap 5 detik (jalankan: sail artisan schedule:work).
// Checkpoint 2: dipercepat dari setiap menit agar transaksi POS cepat muncul di buku transaksi.
Schedule::command('outbox:publish')
    ->everyFiveSeconds()
    ->withoutOverlapping();
