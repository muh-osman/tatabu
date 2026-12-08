<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Models\User;
use Illuminate\Console\Command;

class CreateDashboardUser extends Command
{
    protected $signature = 'tatabu:create-user {email} {password} {--store=}';

    protected $description = 'Create a dashboard user and optionally link to a store';

    public function handle(): int
    {
        $user = User::query()->updateOrCreate(
            ['email' => $this->argument('email')],
            [
                'name' => 'مدير تتبع',
                'password' => $this->argument('password'),
                'must_set_password' => false,
            ]
        );

        if ($storeId = $this->option('store')) {
            $store = Store::query()->findOrFail($storeId);
            $store->users()->syncWithoutDetaching([$user->id]);
            $this->info("User linked to store: {$store->name}");
        }

        $this->info("User created: {$user->email}");

        if ($user->isAdmin()) {
            $this->info('Admin access enabled: can view all store data.');
        }

        return self::SUCCESS;
    }
}
