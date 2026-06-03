<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;


class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();
        $admin = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'role' => 'admin',
            'username' => 'admin',

        ]);
        $agents = User::factory(5)->create([
            'role' => 'agent',

        ]);
        $collaborators = User::factory(15)->create([
            'role' => 'collaborator',
            'referrer_id' => fn () => $agents->random()->id,
        ]);
        $f2collaborators = User::factory(15)->create([
            'role' => 'collaborator',
            'referrer_id' => fn () => $collaborators->random()->id,
        ]);
        \App\Models\Wallet::query()->update([
            'balance' => fake()->numberBetween(100000, 1000000),
        ]);
        \App\Models\Ticket::factory(20)->create();

    }
}
