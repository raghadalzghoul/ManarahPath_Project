<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * Safe to run many times: firstOrCreate skips users that already exist.
     */
    public function run(): void
    {
        $this->call(AdminSeeder::class);

        // Normal users used by the Postman tests (postman/ManarahPath-Admin.postman_collection.json).
        User::firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'password' => 'password', 'email_verified_at' => now()],
        );

        User::firstOrCreate(
            ['email' => 'user@test.com'],
            ['name' => 'Normal User', 'password' => 'password'],
        );
    }
}
