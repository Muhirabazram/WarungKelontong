<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Perbaikan Desember: penomoran pendek (KUL-001, OPN-001, RET-001, TRF-001). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nomor_urut', function (Blueprint $table) {
            $table->string('nama', 20)->primary();
            $table->unsignedBigInteger('nilai')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomor_urut');
    }
};
