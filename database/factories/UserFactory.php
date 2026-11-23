<?php

namespace Database\Factories;

use App\Models\Classe;
use App\Models\Family;
use App\Models\Fonction;
use App\Models\Tribu;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nom' => fake()->lastName(),
            'prenom' => fake()->firstName(),
            'identifier' => fake()->unique()->bothify('USER###'),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    // ==================== STATES PAR RÔLE ====================

    /** Administrateur - accès total */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'admin',
            'is_family_responsible' => false,
            'is_secretariat' => false,
        ]);
    }

    /** Pasteur - mappé vers responsable_famille dans CheckRole */
    public function pasteur(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'pasteur',
            'is_family_responsible' => true,
        ]);
    }

    /** Responsable de famille */
    public function responsableFamille(): static
    {
        return $this->state(function (array $attributes) {
            $responsable = User::factory()->create(['role' => 'responsable_famille', 'is_family_responsible' => true]);
            $family = Family::factory()->create(['responsable_id' => $responsable->id]);

            return array_merge($attributes, [
                'role' => 'responsable_famille',
                'is_family_responsible' => true,
                'family_id' => $family->id,
            ]);
        });
    }

    /** Conducteur (chef de classe) */
    public function conducteur(): static
    {
        return $this->state(function (array $attributes) {
            $classe = Classe::factory()->create();

            return array_merge($attributes, [
                'role' => 'conducteur',
                'classe_id' => $classe->id,
                'is_family_responsible' => false,
            ]);
        });
    }

    /** Membre de famille */
    public function membreFamille(): static
    {
        return $this->state(function (array $attributes) {
            $responsable = User::factory()->create(['role' => 'responsable_famille', 'is_family_responsible' => true]);
            $family = Family::factory()->create(['responsable_id' => $responsable->id]);

            return array_merge($attributes, [
                'role' => 'membre_famille',
                'family_id' => $family->id,
                'is_family_responsible' => false,
            ]);
        });
    }

    /** Président des Conducteurs (conducteur + fonction) */
    public function presidentConducteurs(): static
    {
        return $this->state(function (array $attributes) {
            $classe = Classe::factory()->create();
            $fonction = Fonction::firstOrCreate(['nom' => 'Président des conducteurs']);

            return array_merge($attributes, [
                'role' => 'conducteur',
                'classe_id' => $classe->id,
                'fonction_id' => $fonction->id,
            ]);
        })->afterCreating(function (User $user) {
            $fonction = Fonction::where('nom', 'Président des conducteurs')->first();
            if ($fonction) {
                $user->fonctions()->syncWithoutDetaching([$fonction->id]);
            }
        });
    }

    /** Secrétariat (membre_famille + flag is_secretariat) */
    public function secretaire(): static
    {
        return $this->state(function (array $attributes) {
            $responsable = User::factory()->create(['role' => 'responsable_famille', 'is_family_responsible' => true]);
            $family = Family::factory()->create(['responsable_id' => $responsable->id]);

            return array_merge($attributes, [
                'role' => 'membre_famille',
                'family_id' => $family->id,
                'is_secretariat' => true,
            ]);
        });
    }

    /** Responsable FIMECO global (fonction Responsable FIMECO, pas besoin d'être admin) */
    public function fimecoResponsable(): static
    {
        return $this->state(function (array $attributes) {
            $fonction = Fonction::firstOrCreate(['nom' => 'Responsable FIMECO']);

            return array_merge($attributes, [
                'role' => 'fimeco_responsable',
                'fonction_id' => $fonction->id,
            ]);
        })->afterCreating(function (User $user) {
            $fonction = Fonction::where('nom', 'Responsable FIMECO')->first();
            if ($fonction) {
                $user->fonctions()->syncWithoutDetaching([$fonction->id]);
            }
        });
    }

    /** Point Focal FIMECO (conducteur + fonction + classe) */
    public function fimecoPointFocal(): static
    {
        return $this->state(function (array $attributes) {
            $classe = Classe::factory()->create();
            $fonction = Fonction::firstOrCreate(['nom' => 'Point Focal FIMECO']);

            return array_merge($attributes, [
                'role' => 'conducteur',
                'classe_id' => $classe->id,
                'fonction_id' => $fonction->id,
            ]);
        })->afterCreating(function (User $user) {
            $fonction = Fonction::where('nom', 'Point Focal FIMECO')->first();
            if ($fonction) {
                $user->fonctions()->syncWithoutDetaching([$fonction->id]);
            }
        });
    }

    /** Trésorier de classe (rôle tresorier mappé vers membre_famille + classe) */
    public function tresorier(): static
    {
        return $this->state(function (array $attributes) {
            $classe = Classe::factory()->create();

            return array_merge($attributes, [
                'role' => 'tresorier',
                'classe_id' => $classe->id,
                'is_family_responsible' => false,
            ]);
        });
    }
}
