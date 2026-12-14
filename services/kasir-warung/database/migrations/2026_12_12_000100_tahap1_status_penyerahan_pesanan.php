<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 1 Roadmap: pesanan dapat diserahkan atau dibatalkan,
 * sehingga status dan waktunya perlu tercatat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pesanan', function (Blueprint $table) {
            $table->timestamp('diserahkan_pada')->nullable()->after('status');
            $table->timestamp('dibatalkan_pada')->nullable()->after('diserahkan_pada');
            $table->string('alasan_batal', 255)->nullable()->after('dibatalkan_pada');
        });
    }

    public function down(): void
    {
        Schema::table('pesanan', function (Blueprint $table) {
            $table->dropColumn(['diserahkan_pada', 'dibatalkan_pada', 'alasan_batal']);
        });
    }
};
