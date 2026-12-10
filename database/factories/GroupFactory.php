<?php

namespace Database\Factories;

use App\Models\Ensemble;
use App\Models\Group;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Group>
 */
class GroupFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ensemble_id' => Ensemble::factory(),
            'name' => fake()->unique()->randomElement(['Saxophones', 'Trumpets', 'Clarinets', 'Percussion', 'Committee', 'Low Brass', 'Flutes']),
            'description' => null,
            'is_public' => true,
            'is_all_members' => false,
        ];
    }

    public function private(): static
    {
        return $this->state(fn (array $attributes) => ['is_public' => false]);
    }
}
