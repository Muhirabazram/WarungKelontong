<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tahap 4 Roadmap: pesan WhatsApp (deduplikasi) dan keadaan percakapan bot. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_pesan', function (Blueprint $table) {
            $table->id();
            $table->string('provider_message_id', 128)->unique();
            $table->string('nomor', 32);
            $table->text('teks')->nullable();
            $table->text('balasan')->nullable();
            $table->string('status', 16)->default('diterima'); // diterima | dibalas | gagal
            $table->timestamps();

            $table->index(['nomor', 'id'], 'wa_nomor_index');
        });

        Schema::create('whatsapp_percakapan', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 32)->unique();
            $table->string('status', 20)->default('idle'); // idle | menunggu_konfirmasi
            $table->json('draft')->nullable();
            $table->timestamp('kedaluwarsa_pada')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_percakapan');
        Schema::dropIfExists('whatsapp_pesan');
    }
};
