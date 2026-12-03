<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['pemasukan', 'pengeluaran'] as $table) {
            if (! Schema::hasColumn($table, 'created_by')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->unsignedBigInteger('created_by')->nullable()->index();
                });
            }
        }

        if (Schema::hasTable('log_aktivitas_pengguna')) {
            DB::table('log_aktivitas_pengguna')->orderBy('id')->chunkById(500, function ($logs) {
                foreach ($logs as $log) {
                    if ($log->id_user && preg_match('/ di menu (Pemasukan|Pengeluaran) melakukan create data dengan id ([1-9][0-9]*)$/', $log->aktivitas, $match)) {
                        DB::table(strtolower($match[1]))->where('id', $match[2])
                            ->whereNull('created_by')->update(['created_by' => $log->id_user]);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['pemasukan', 'pengeluaran'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('created_by'));
        }
    }
};
