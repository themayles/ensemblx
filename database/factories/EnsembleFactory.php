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
            // Other needs its own text, so tests that want it ask for it.
            'type' => fake()->randomElement(array_filter(EnsembleType::cases(), fn (EnsembleType $type) => $type !== EnsembleType::Other)),
            'town' => fake()->randomElement(['Ballarat', 'Bendigo', 'Geelong', 'Warrnambool', 'Shepparton']),
            'state' => 'VIC',
        ];
    }
}
