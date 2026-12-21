<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The first bosses for combat contracts, one in each city with a combat speciality. Each is fought
 * through an everyday combat action of its skill in its city, so survivors of most levels can chip
 * in. Each boss also gets an achievement for everyone who helps bring it down. Every row is
 * matched on its key, so running this again updates in place.
 */
return new class extends Migration
{
    /**
     * @var list<array<string, mixed>>
     */
    private array $bosses = [
        ['city' => 'Kyiv', 'key' => 'metro_behemoth', 'name' => 'Metro Behemoth', 'skill_key' => 'combat_melee', 'level' => 10, 'health' => 800, 'min_damage' => 5, 'max_damage' => 11, 'accuracy' => 62, 'defence' => 8, 'xp_reward' => 900,
            'description' => 'Something huge has been living off the dead in the flooded metro under Maidan. Tonight it came up the escalators.',
            'loot' => [['item_key' => 'scrap_metal', 'chance_percent' => 100, 'quantity' => 20], ['item_key' => 'mutant_hide', 'chance_percent' => 100, 'quantity' => 10], ['item_key' => 'metal_parts', 'chance_percent' => 60, 'quantity' => 6]],
            'rare_loot' => [['item_key' => 'field_medkits', 'chance_percent' => 12, 'quantity' => 1], ['item_key' => 'riot_vest', 'chance_percent' => 3, 'quantity' => 1]]],
        ['city' => 'Pripyat', 'key' => 'cooling_pond_leviathan', 'name' => 'Cooling-Pond Leviathan', 'skill_key' => 'combat_ranged', 'level' => 25, 'health' => 2000, 'min_damage' => 9, 'max_damage' => 16, 'accuracy' => 72, 'defence' => 20, 'xp_reward' => 2000,
            'description' => 'The catfish in the cooling ponds were always big. This one drags itself onto the embankment and glows.',
            'loot' => [['item_key' => 'mutant_hide', 'chance_percent' => 100, 'quantity' => 16], ['item_key' => 'irradiated_samples', 'chance_percent' => 100, 'quantity' => 12], ['item_key' => 'rare_components', 'chance_percent' => 70, 'quantity' => 4]],
            'rare_loot' => [['item_key' => 'graphite_core_sample', 'chance_percent' => 6, 'quantity' => 1], ['item_key' => 'hazmat_suit', 'chance_percent' => 4, 'quantity' => 1]]],
        ['city' => 'Detroit', 'key' => 'foundry_colossus', 'name' => 'Foundry Colossus', 'skill_key' => 'combat_ranged', 'level' => 30, 'health' => 2500, 'min_damage' => 11, 'max_damage' => 19, 'accuracy' => 75, 'defence' => 25, 'xp_reward' => 2400,
            'description' => 'A gang warlord welded into a walking furnace of scrap armour. Bullets spark off it; enough of them will not.',
            'loot' => [['item_key' => 'foundry_steel', 'chance_percent' => 100, 'quantity' => 10], ['item_key' => 'weapon_scraps', 'chance_percent' => 100, 'quantity' => 8], ['item_key' => 'ammo_crates', 'chance_percent' => 80, 'quantity' => 6]],
            'rare_loot' => [['item_key' => 'gang_ledger', 'chance_percent' => 15, 'quantity' => 1], ['item_key' => 'riot_vest', 'chance_percent' => 6, 'quantity' => 1]]],
        ['city' => 'Tokyo', 'key' => 'rogue_sentinel_mech', 'name' => 'Rogue Sentinel Mech', 'skill_key' => 'combat_melee', 'level' => 40, 'health' => 3000, 'min_damage' => 13, 'max_damage' => 22, 'accuracy' => 80, 'defence' => 30, 'xp_reward' => 3000,
            'description' => 'A corporate security mech still running its last patrol route through Shinjuku, crushing anything in the way.',
            'loot' => [['item_key' => 'drone_parts', 'chance_percent' => 100, 'quantity' => 12], ['item_key' => 'circuit_boards', 'chance_percent' => 100, 'quantity' => 8], ['item_key' => 'encrypted_drive', 'chance_percent' => 60, 'quantity' => 3]],
            'rare_loot' => [['item_key' => 'prototype_chip', 'chance_percent' => 6, 'quantity' => 1], ['item_key' => 'soldering_iron', 'chance_percent' => 10, 'quantity' => 1]]],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $cityIds = DB::table('cities')->pluck('id', 'city');

            foreach ($this->bosses as $boss) {
                if (! isset($cityIds[$boss['city']])) {
                    continue;
                }

                DB::table('enemies')->updateOrInsert(['key' => $boss['key']], [
                    ...array_diff_key($boss, ['city' => true, 'loot' => true, 'rare_loot' => true]),
                    'city_id' => $cityIds[$boss['city']],
                    'is_boss' => true,
                    'loot' => json_encode($boss['loot']),
                    'rare_loot' => json_encode($boss['rare_loot']),
                    'deleted_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('achievements')->updateOrInsert(['key' => "kill_{$boss['key']}"], [
                    'category' => 'combat',
                    'trigger' => 'enemy_killed',
                    'threshold' => null,
                    'target' => $boss['key'],
                    'title' => null,
                    'is_hidden' => false,
                    'name' => "Boss slayer: {$boss['name']}",
                    'description' => "Help bring down the {$boss['name']} on a combat contract.",
                    'sort_order' => DB::table('achievements')->where('key', "kill_{$boss['key']}")->value('sort_order') ?? ((int) DB::table('achievements')->max('sort_order') + 1),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        $keys = array_column($this->bosses, 'key');

        DB::table('achievements')->whereIn('key', array_map(fn (string $key): string => "kill_{$key}", $keys))->delete();
        DB::table('enemies')->whereIn('key', $keys)->delete();
    }
};
