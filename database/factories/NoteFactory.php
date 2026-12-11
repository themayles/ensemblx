<?php

namespace Database\Factories;

use App\Models\Ensemble;
use App\Models\Note;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Note>
 */
class NoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ensemble_id' => Ensemble::factory(),
            'title' => fake()->randomElement(['Ideas for next season', 'Christmas concert set list', 'Things to buy']),
            'body' => fake()->paragraph(),
        ];
    }
}
