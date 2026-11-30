<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kavling_peta', function (Blueprint $table) {
            $table->unsignedTinyInteger('bulan_penjualan')->nullable();
            $table->unsignedSmallInteger('tahun_penjualan')->nullable();
            $table->index(['tahun_penjualan', 'bulan_penjualan'], 'kavling_sales_period_index');
        });
    }

    public function down(): void
    {
        Schema::table('kavling_peta', function (Blueprint $table) {
            $table->dropIndex('kavling_sales_period_index');
            $table->dropColumn(['bulan_penjualan', 'tahun_penjualan']);
        });
    }
};
