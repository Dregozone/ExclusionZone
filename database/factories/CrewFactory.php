<?php

namespace Database\Factories;

use App\Models\Crew;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Crew>
 */
class CrewFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ucwords($this->faker->unique()->words(2, true)),
            'tag' => strtoupper($this->faker->unique()->lexify('???')),
            'leader_id' => User::factory(),
            'withdrawal_limit_per_day' => null,
        ];
    }

    /**
     * The leader is also a member, as with a crew founded in the game.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Crew $crew): void {
            if ($crew->leader_id !== null) {
                $crew->memberships()->firstOrCreate(['user_id' => $crew->leader_id]);
            }
        });
    }
}
