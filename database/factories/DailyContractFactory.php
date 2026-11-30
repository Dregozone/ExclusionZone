<?php

namespace Database\Factories;

use App\Models\DailyContract;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyContract>
 */
class DailyContractFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'contract_date' => now(config('contracts.timezone'))->toDateString(),
            'difficulty' => 'travel',
            'kind' => DailyContract::KIND_TRAVEL_LEGS,
            'skill_key' => 'survival',
            'target' => 3,
            'progress' => 0,
            'reward_scrip' => 80,
            'reward_xp' => 120,
        ];
    }
}
