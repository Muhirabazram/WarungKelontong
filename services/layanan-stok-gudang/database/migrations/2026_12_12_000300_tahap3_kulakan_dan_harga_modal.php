<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 3 Roadmap: penerimaan kulakan + harga modal + laporan persediaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stok', function (Blueprint $table) {
            $table->unsignedBigInteger('harga_modal')->nullable()->after('stok_minimum');
        });

        Schema::create('harga_modal_riwayat', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 16);
            $table->unsignedBigInteger('harga');
            $table->string('sumber', 64);
            $table->string('dicatat_oleh', 64)->nullable();
            $table->timestamps();

            $table->index(['sku', 'id'], 'modal_sku_index');
        });

        Schema::create('penerimaan_kulakan', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 40)->unique();
            $table->string('pemasok', 100);
            $table->date('tanggal');
            $table->string('nomor_faktur', 64)->nullable();
            $table->string('status', 16)->default('draft'); // draft | disahkan
            $table->unsignedBigInteger('total')->default(0);
            $table->string('dicatat_oleh', 64);
            $table->string('disahkan_oleh', 64)->nullable();
            $table->timestamp('disahkan_pada')->nullable();
            $table->timestamps();

            $table->index(['status', 'tanggal'], 'kulakan_status_index');
        });

        Schema::create('penerimaan_kulakan_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penerimaan_id')->constrained('penerimaan_kulakan')->cascadeOnDelete();
            $table->string('sku', 16);
            $table->unsignedInteger('jumlah_dipesan');
            $table->unsignedInteger('jumlah_diterima');
            $table->unsignedInteger('jumlah_rusak')->default(0);
            $table->unsignedBigInteger('harga_beli');
            $table->unsignedBigInteger('subtotal');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penerimaan_kulakan_item');
        Schema::dropIfExists('penerimaan_kulakan');
        Schema::dropIfExists('harga_modal_riwayat');

        Schema::table('stok', function (Blueprint $table) {
            $table->dropColumn('harga_modal');
        });
    }
};
