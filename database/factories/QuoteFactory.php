<?php

namespace Database\Factories;

use App\Models\Ensemble;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quote>
 */
class QuoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ensemble_id' => Ensemble::factory(),
            'body' => fake()->randomElement([
                'Is it too late to retune?',
                'I wasn\'t lost, I was exploring the bar.',
                'Forte means louder than the person next to you.',
            ]),
            'said_by_name' => fake()->name(),
        ];
    }
}
