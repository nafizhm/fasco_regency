<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('kavling_peta', 'construction_due_date')) {
            Schema::table('kavling_peta', fn (Blueprint $table) => $table->date('construction_due_date')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('kavling_peta', fn (Blueprint $table) => $table->dropColumn('construction_due_date'));
    }
};
