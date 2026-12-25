<?php

namespace Database\Factories;

use App\DuelStatus;
use App\Models\City;
use App\Models\Duel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Duel>
 */
class DuelFactory extends Factory
{
    public function definition(): array
    {
        return [
            'challenger_id' => User::factory(),
            'opponent_id' => User::factory(),
            'city_id' => fn (): int => City::query()->where('has_trade_post', true)->value('id'),
            'status' => DuelStatus::Pending,
            'expires_at' => now()->addMinutes(5),
        ];
    }

    /**
     * A rated duel the challenger won.
     */
    public function fought(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => DuelStatus::Fought,
            'winner_id' => $attributes['challenger_id'],
            'is_rated' => true,
            'challenger_health' => 40,
            'opponent_health' => 0,
            'rounds' => [],
            'fought_at' => now(),
        ]);
    }
}
