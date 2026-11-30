<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('piutang_cicilan', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_customer')->index();
            $table->date('jatuh_tempo');
            $table->unsignedBigInteger('nominal');
            $table->string('keterangan', 255)->nullable();
        });
        Schema::create('piutang_cicilan_alokasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_cicilan')->constrained('piutang_cicilan')->cascadeOnDelete();
            $table->unsignedBigInteger('id_pemasukan')->index();
            $table->unsignedBigInteger('nominal');
            $table->unique(['id_cicilan', 'id_pemasukan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('piutang_cicilan_alokasi');
        Schema::dropIfExists('piutang_cicilan');
    }
};
