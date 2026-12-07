<?php

namespace Database\Factories;

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\Invitation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ensemble_id' => Ensemble::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'seclevel' => SecLevel::Member,
            'token' => Invitation::hashToken(Str::random(40)),
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ];
    }

    /**
     * Use the given plain token, so a test can build the link.
     */
    public function withToken(string $token): static
    {
        return $this->state(fn () => ['token' => Invitation::hashToken($token)]);
    }

    /**
     * An invitation whose link has expired.
     */
    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }
}
