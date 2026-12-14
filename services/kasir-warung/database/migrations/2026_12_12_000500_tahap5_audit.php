<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tahap 5 Roadmap: audit aktivitas di layanan kasir. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->string('pengguna', 64)->nullable();
            $table->string('peran', 64)->nullable();
            $table->string('aktivitas', 120);
            $table->string('referensi', 120)->nullable();
            $table->json('data_sebelum')->nullable();
            $table->json('data_sesudah')->nullable();
            $table->string('alasan', 255)->nullable();
            $table->string('hasil', 16)->default('berhasil');
            $table->unsignedSmallInteger('status_http')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('terjadi_pada');
            $table->timestamps();

            $table->index(['terjadi_pada'], 'audit_waktu_index');
            $table->index(['aktivitas'], 'audit_aktivitas_index');
            $table->index(['pengguna'], 'audit_pengguna_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
    }
};
