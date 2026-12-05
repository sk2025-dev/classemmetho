<?php

namespace Database\Factories;

use App\Models\ActeLiturgique;
use App\Models\User;
use App\Models\Classe;
use Illuminate\Database\Eloquent\Factories\Factory;

class ActeLiturgiqueFactory extends Factory
{
    protected $model = ActeLiturgique::class;

    public function definition(): array
    {
        return [
            'reference' => 'ACT-' . $this->faker->unique()->bothify('###-???'),
            'type_acte' => $this->faker->randomElement(['bapteme', 'premiere_communion', 'mariage', 'naissance', 'deces']),
            'statut' => 'SOUMISE',
            'membre_id' => User::factory()->membreFamille(),
            'classe_id' => Classe::factory(),
            'created_by' => User::factory()->responsableFamille(),
            'details' => [],
        ];
    }
}