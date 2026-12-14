<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tahap 1: lepas reservasi WhatsApp yang kedaluwarsa setiap menit.
Schedule::command('stok:kedaluwarsakan')->everyMinute()->withoutOverlapping();

