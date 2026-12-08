<?php

namespace Database\Factories;

use App\Enums\EnsembleType;
use App\Models\Ensemble;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ensemble>
 */
class EnsembleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->city().' '.fake()->randomElement(['Concert Band', 'Big Band', 'Community Choir']),
            'type' => fake()->randomElement(EnsembleType::cases()),
            'town' => fake()->randomElement(['Ballarat', 'Bendigo', 'Geelong', 'Warrnambool', 'Shepparton']),
            'state' => 'VIC',
        ];
    }
}
