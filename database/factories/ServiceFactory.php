<?php

namespace Database\Factories;

use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Service>
 */
class ServiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => fake()->randomElement(['Corte simples', 'Barba', 'Corte + Barba', 'Tranças', 'Manicure']),
            'duration_minutes' => fake()->randomElement([20, 30, 45, 60]),
            'price' => fake()->randomElement([1500, 3000, 4500, 10000]),
            'is_active' => true,
        ];
    }
}
