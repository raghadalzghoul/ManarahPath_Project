<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    /**
     * Creates (or updates) the first admin account.
     * Set ADMIN_EMAIL / ADMIN_PASSWORD in .env to override the defaults.
     */
    public function run(): void
    {
        $admin = User::firstOrNew(['email' => env('ADMIN_EMAIL', 'admin@manarahpath.com')]);

        $admin->name = $admin->name ?? 'ManarahPath Admin';
        if (! $admin->exists) {
            $admin->password = Hash::make(env('ADMIN_PASSWORD', 'Admin@12345'));
        }
        $admin->forceFill([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'email_verified_at' => $admin->email_verified_at ?? now(),
        ])->save();

        $this->command?->info("Admin ready: {$admin->email}");
    }
}
