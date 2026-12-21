<?php

namespace Database\Factories;

use App\Models\BossContract;
use App\Models\Enemy;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BossContract>
 */
class BossContractFactory extends Factory
{
    public function definition(): array
    {
        return [
            'enemy_id' => Enemy::factory()->boss(),
            'city_id' => fn (array $attributes): int => Enemy::query()->whereKey($attributes['enemy_id'])->value('city_id'),
            'max_health' => fn (array $attributes): int => Enemy::query()->whereKey($attributes['enemy_id'])->value('health'),
            'health' => fn (array $attributes): int => $attributes['max_health'],
            'starts_at' => now()->subMinutes(5),
            'ends_at' => now()->addDay(),
        ];
    }

    /**
     * A contract whose time ran out with the boss still standing.
     */
    public function expired(): static
    {
        return $this->state([
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subMinute(),
        ]);
    }
}
