<?php

namespace Database\Factories;

use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{


    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $originalPrice = fake()->numberBetween(100000, 1000000);
        return [
            'title' => fake()->sentence(3),
            'description' => fake()->text(),
            'original_price' => $originalPrice,
            'agent_price' => $originalPrice * 1.15,
            'collaborator_price' => $originalPrice * 1.25,
            'stock' => fake()->numberBetween(10, 100),
        ];
    }
}
