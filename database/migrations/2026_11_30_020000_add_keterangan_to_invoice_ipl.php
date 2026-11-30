<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoice_ipl', 'keterangan')) {
            Schema::table('invoice_ipl', fn (Blueprint $table) => $table->text('keterangan')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('invoice_ipl', fn (Blueprint $table) => $table->dropColumn('keterangan'));
    }
};
