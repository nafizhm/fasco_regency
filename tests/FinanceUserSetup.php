<?php

namespace Tests;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait FinanceUserSetup
{
    protected function signInFinanceUser(int $id = 10, string $username = 'nita'): void
    {
        $user = new User;
        $user->forceFill(['id' => $id, 'username' => $username]);
        $this->actingAs($user);
        if (! Schema::hasTable('log_aktivitas_pengguna')) {
            Schema::create('log_aktivitas_pengguna', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_user');
                $table->string('user_name');
                $table->text('aktivitas');
            });
        }
    }
}
