<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RfqServiceSeeder::class);

        User::where('user_name', 'testuser')->firstOr(fn () => User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'user_name' => 'testuser',
            'role' => 'admin',
        ]));
    }
}
