<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Perbaikan Desember (D2): bukti nota/foto pada penerimaan kulakan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penerimaan_kulakan', function (Blueprint $table) {
            $table->string('bukti_nota', 255)->nullable()->after('nomor_faktur');
        });
    }

    public function down(): void
    {
        Schema::table('penerimaan_kulakan', function (Blueprint $table) {
            $table->dropColumn('bukti_nota');
        });
    }
};
