<?php

namespace Database\Factories;

use App\Models\Family;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class FamilyFactory extends Factory
{
    protected $model = Family::class;

    public function definition(): array
    {
        return [
            'nom' => fake()->unique()->lastName(),
            'code_famille' => fake()->unique()->bothify('FAM-####'),
            'responsable_id' => User::factory()->responsableFamille(),
        ];
    }
}