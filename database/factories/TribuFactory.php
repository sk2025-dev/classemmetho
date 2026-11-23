<?php

namespace Database\Factories;

use App\Models\Tribu;
use App\Models\Classe;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class TribuFactory extends Factory
{
    protected $model = Tribu::class;

    public function definition(): array
    {
        return [
            'nom' => 'Tribu ' . fake()->unique()->numberBetween(1, 100),
            'classe_id' => Classe::factory(),
            'chef_id' => null,
        ];
    }
}