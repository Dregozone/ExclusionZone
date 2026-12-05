<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * The achievements at launch. Travel achievements are made for every continent with cities, and a
     * first-kill achievement for every enemy, so the list matches the world when this runs. Running it
     * again updates the rows in place.
     */
    public function up(): void
    {
        $rows = [
            ['key' => 'skill_level_10', 'category' => 'skills', 'trigger' => 'skill_level', 'threshold' => 10, 'name' => 'Journeyman', 'description' => 'Reach level 10 in any skill.'],
            ['key' => 'skill_level_25', 'category' => 'skills', 'trigger' => 'skill_level', 'threshold' => 25, 'name' => 'Seasoned hand', 'description' => 'Reach level 25 in any skill.'],
            ['key' => 'skill_level_50', 'category' => 'skills', 'trigger' => 'skill_level', 'threshold' => 50, 'name' => 'Zone expert', 'description' => 'Reach level 50 in any skill.', 'title' => 'Zone Expert'],
            ['key' => 'total_level_100', 'category' => 'skills', 'trigger' => 'total_level', 'threshold' => 100, 'name' => 'Well rounded', 'description' => 'Reach a total level of 100 across every skill.'],
            ['key' => 'total_level_250', 'category' => 'skills', 'trigger' => 'total_level', 'threshold' => 250, 'name' => 'Jack of all trades', 'description' => 'Reach a total level of 250 across every skill.'],
            ['key' => 'total_level_500', 'category' => 'skills', 'trigger' => 'total_level', 'threshold' => 500, 'name' => 'Living legend', 'description' => 'Reach a total level of 500 across every skill.', 'title' => 'Living Legend'],
        ];

        $continents = DB::table('cities')
            ->join('countries', 'countries.id', '=', 'cities.country_id')
            ->whereNull('cities.deleted_at')
            ->distinct()
            ->orderBy('countries.continent')
            ->pluck('countries.continent');

        foreach ($continents as $continent) {
            $rows[] = ['key' => 'visit_continent_'.Str::slug($continent, '_'), 'category' => 'travel', 'trigger' => 'continent_visited', 'target' => $continent, 'name' => "{$continent} wanderer", 'description' => "Visit every city in {$continent}."];
        }

        $rows[] = ['key' => 'visit_every_city', 'category' => 'travel', 'trigger' => 'all_cities_visited', 'name' => 'Cartographer', 'description' => 'Visit every city left standing.', 'title' => 'Cartographer'];

        $rows[] = ['key' => 'storm_survivor', 'category' => 'survival', 'trigger' => 'storm_survived', 'name' => 'Eye of the storm', 'description' => 'Come through a storm with your health at a critical level.', 'title' => 'Stormproof', 'is_hidden' => true];
        $rows[] = ['key' => 'back_from_the_dead', 'category' => 'survival', 'trigger' => 'revived', 'name' => 'Back from the dead', 'description' => 'Collapse in the Zone and be carried back to safety.', 'title' => 'Revenant', 'is_hidden' => true];

        foreach (DB::table('enemies')->whereNull('deleted_at')->orderBy('id')->get(['key', 'name']) as $enemy) {
            $rows[] = ['key' => "kill_{$enemy->key}", 'category' => 'combat', 'trigger' => 'enemy_killed', 'target' => $enemy->key, 'name' => "First blood: {$enemy->name}", 'description' => "Bring down a {$enemy->name} for the first time."];
        }

        $rows = [
            ...$rows,
            ['key' => 'bazaar_1000', 'category' => 'economy', 'trigger' => 'bazaar_scrip', 'threshold' => 1000, 'name' => 'Market regular', 'description' => 'Earn 1,000 scrip selling at bazaars.'],
            ['key' => 'bazaar_10000', 'category' => 'economy', 'trigger' => 'bazaar_scrip', 'threshold' => 10000, 'name' => 'Bazaar baron', 'description' => 'Earn 10,000 scrip selling at bazaars.', 'title' => 'Bazaar Baron'],
            ['key' => 'trades_10', 'category' => 'economy', 'trigger' => 'trades_completed', 'threshold' => 10, 'name' => 'Handshake deal', 'description' => 'Complete 10 trades with other survivors.', 'title' => 'Trusted Trader'],
            ['key' => 'quest_first_day', 'category' => 'quests', 'trigger' => 'quest_completed', 'target' => 'First Day', 'name' => 'First day done', 'description' => 'Finish your First Day in the Zone.'],
            ['key' => 'story_into_the_zone', 'category' => 'quests', 'trigger' => 'quest_completed', 'target' => 'Into the Zone', 'name' => 'Act I: Into the Zone', 'description' => 'Finish the first act of the story.'],
            ['key' => 'story_arbiter_awake', 'category' => 'quests', 'trigger' => 'quest_completed', 'target' => 'ARBITER Awake', 'name' => 'Act II: ARBITER Awake', 'description' => 'Finish the second act of the story.'],
            ['key' => 'story_protocol_end', 'category' => 'quests', 'trigger' => 'quest_completed', 'target' => 'Protocol End', 'name' => 'Protocol End', 'description' => 'See the story through to its end.', 'title' => 'Protocol Breaker'],
        ];

        foreach ($rows as $index => $row) {
            DB::table('achievements')->updateOrInsert(['key' => $row['key']], [
                'threshold' => null,
                'target' => null,
                'title' => null,
                'is_hidden' => false,
                ...$row,
                'sort_order' => $index,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('achievements')->delete();
    }
};
