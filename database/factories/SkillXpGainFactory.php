<?php

namespace Database\Factories;

use App\Models\Skill;
use App\Models\SkillXpGain;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SkillXpGain>
 */
class SkillXpGainFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'skill_id' => fn (): int => Skill::query()->inRandomOrder()->value('id'),
            'xp' => fake()->numberBetween(5, 200),
        ];
    }
}
