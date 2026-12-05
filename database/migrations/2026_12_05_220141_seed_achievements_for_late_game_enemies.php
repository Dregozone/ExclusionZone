<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Give every enemy without one a first-kill achievement, such as those the late-game content pass
     * added after the launch achievements were seeded. Running it again changes nothing.
     */
    public function up(): void
    {
        $sortOrder = (int) DB::table('achievements')->max('sort_order');

        $enemiesWithoutAchievement = DB::table('enemies')
            ->whereNull('deleted_at')
            ->whereNotIn('key', DB::table('achievements')->where('trigger', 'enemy_killed')->whereNotNull('target')->select('target'))
            ->orderBy('id')
            ->get(['key', 'name']);

        foreach ($enemiesWithoutAchievement as $enemy) {
            DB::table('achievements')->insert([
                'key' => "kill_{$enemy->key}",
                'category' => 'combat',
                'trigger' => 'enemy_killed',
                'threshold' => null,
                'target' => $enemy->key,
                'title' => null,
                'is_hidden' => false,
                'name' => "First blood: {$enemy->name}",
                'description' => "Bring down a {$enemy->name} for the first time.",
                'sort_order' => ++$sortOrder,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Remove the achievements this added: they come after the last of the launch achievements.
     */
    public function down(): void
    {
        $lastLaunchSortOrder = DB::table('achievements')->where('key', 'story_protocol_end')->value('sort_order');

        if ($lastLaunchSortOrder === null) {
            return;
        }

        DB::table('achievements')
            ->where('trigger', 'enemy_killed')
            ->where('sort_order', '>', $lastLaunchSortOrder)
            ->delete();
    }
};
