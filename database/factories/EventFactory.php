<?php

namespace Database\Factories;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Models\Ensemble;
use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ensemble_id' => Ensemble::factory(),
            'status' => EventStatus::Confirmed,
            'type' => EventType::Rehearsal,
            'title' => fake()->randomElement(['Weekly rehearsal', 'Christmas concert', 'Committee meeting', 'End of year dinner']),
            'date' => now('Australia/Melbourne')->addDays(7)->toDateString(),
            'arrive_time' => null,
            'start_time' => '19:30',
            'finish_time' => null,
            'place' => 'Bendigo Town Hall, Hargreaves St, Bendigo VIC',
            'uniform' => null,
            'notes' => null,
        ];
    }
}
