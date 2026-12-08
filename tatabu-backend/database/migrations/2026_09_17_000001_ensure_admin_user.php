<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@tatabu.io'],
            [
                'name' => 'مدير تتبع',
                'password' => 'password',
                'must_set_password' => false,
            ]
        );
    }

    public function down(): void
    {
        User::query()->where('email', 'admin@tatabu.io')->delete();
    }
};
