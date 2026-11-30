<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoice_ipl_pembayaran', 'bukti_bayar')) {
            Schema::table('invoice_ipl_pembayaran', fn (Blueprint $table) => $table->string('bukti_bayar')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('invoice_ipl_pembayaran', fn (Blueprint $table) => $table->dropColumn('bukti_bayar'));
    }
};
