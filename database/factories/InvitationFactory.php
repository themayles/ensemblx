<?php

namespace Database\Factories;

use App\Enums\Role;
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
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ensemble_id' => Ensemble::factory(),
            'invited_by' => null,
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'role' => Role::Member,
            'token' => Invitation::hashToken(Str::random(40)),
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ];
    }

    /**
     * Use a known plain token, so a test can open the link.
     */
    public function withToken(string $token): static
    {
        return $this->state(fn (array $attributes) => ['token' => Invitation::hashToken($token)]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => ['expires_at' => now()->subMinute()]);
    }
}
