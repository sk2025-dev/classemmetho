<?php

namespace Database\Factories;

use App\Models\Fonction;
use Illuminate\Database\Eloquent\Factories\Factory;

class FonctionFactory extends Factory
{
    protected $model = Fonction::class;

    public function definition(): array
    {
        return [
            'nom' => fake()->unique()->jobTitle(),
            'description' => fake()->sentence(),
            'is_forbidden' => false,
        ];
    }
}