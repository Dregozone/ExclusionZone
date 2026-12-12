<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cross-continent crafting chains: recipes that can only be finished with materials from more than
 * one continent, so travel and trading have an economic purpose. Each chain ends in gear or supplies
 * that beat anything one region makes on its own, or in an action that cannot be done without it
 * (lamp oil opens the Pripyat catacombs). Every row is matched on its key, so running this again
 * updates in place; rolling back removes the actions but leaves the items, which survivors may
 * already carry.
 */
return new class extends Migration
{
    /**
     * The finished goods and the parts made along the way.
     *
     * @var list<array<string, mixed>>
     */
    private array $items = [
        ['key' => 'advanced_medkit', 'name' => 'Advanced Medkit', 'description' => 'Manaus herb poultices sealed in a kit with a Tokyo-built diagnostic strip. Restores far more than a field medkit.', 'rarity' => 'epic', 'base_price' => 90, 'is_medical' => true, 'health_restored' => 90],
        ['key' => 'plated_armour', 'name' => 'Plated Armour', 'description' => 'Detroit foundry steel faced with Johannesburg ore, riveted into a full cuirass. Stops what a riot vest cannot.', 'rarity' => 'epic', 'base_price' => 95, 'equip_slot' => 'body', 'defence_bonus' => 24],
        ['key' => 'lamp_oil', 'name' => 'Lamp Oil', 'description' => 'Seattle fish oil cut with Sapporo fuel. Burns clean and long in the dark under Pripyat.', 'rarity' => 'uncommon', 'base_price' => 18],
        ['key' => 'thermal_bodysuit', 'name' => 'Thermal Bodysuit', 'description' => 'Mutant hide from Kyiv lined with Sapporo bunker insulation. Keeps a survivor working through any night.', 'rarity' => 'rare', 'base_price' => 70, 'equip_slot' => 'body', 'defence_bonus' => 6, 'bonus_skill_key' => 'survival', 'work_speed_bonus_percent' => 30],
        ['key' => 'smart_rifle', 'name' => 'Smart Rifle', 'description' => 'A Detroit gang rifle rebuilt around a salvaged Tokyo drone targeting unit. It finds the shot for you.', 'rarity' => 'epic', 'base_price' => 95, 'equip_slot' => 'arm', 'attack_bonus' => 12, 'bonus_skill_key' => 'hunting', 'work_speed_bonus_percent' => 20],
        ['key' => 'gold_contact_circuit', 'name' => 'Gold-Contact Circuit', 'description' => 'A Tokyo circuit board re-etched with Johannesburg gold. Sensitive enough to read faint radiation.', 'rarity' => 'rare', 'base_price' => 55],
        ['key' => 'rad_scanner_helm', 'name' => 'Rad-Scanner Helm', 'description' => 'A sealed helm with a gold-contact sensor tuned on Pripyat samples. It warns before the dose arrives.', 'rarity' => 'epic', 'base_price' => 110, 'equip_slot' => 'head', 'radiation_protection_percent' => 70, 'bonus_skill_key' => 'scavenging', 'work_speed_bonus_percent' => 20],
        ['key' => 'surgeons_harness', 'name' => "Surgeon's Harness", 'description' => 'A jaguar-leather harness on a Detroit steel frame, stocked with Manaus antiseptic. Every wound you dress heals better.', 'rarity' => 'epic', 'base_price' => 100, 'equip_slot' => 'body', 'healing_bonus_percent' => 45, 'bonus_skill_key' => 'medicine', 'work_speed_bonus_percent' => 25],
        ['key' => 'expedition_rations', 'name' => 'Expedition Rations', 'description' => 'Cape Town grain baked hard with Kyiv cured fish. One pack carries a survivor further than any local meal.', 'rarity' => 'uncommon', 'base_price' => 20, 'hunger_restored' => 60, 'fatigue_restored' => 10, 'health_restored' => 20],
    ];

    /**
     * The recipes. Each needs at least one material that cannot be found on its own continent.
     *
     * @var list<array<string, mixed>>
     */
    private array $actions = [
        // Manaus herbs + Tokyo electronics
        ['city' => 'Manaus', 'action_key' => 'advanced_medkit_assembly', 'label' => 'Advanced medkit assembly', 'description' => 'Pack jungle herb poultices around a Tokyo diagnostic board to build a kit that reads the wound and treats it.', 'skill_key' => 'medicine', 'min_level' => 20, 'risk_level' => 'high', 'base_duration_seconds' => 40, 'required_items' => [['item_key' => 'rare_herbs', 'quantity' => 2], ['item_key' => 'circuit_boards', 'quantity' => 1]], 'reward_profile' => ['xp' => 120, 'item_key' => 'advanced_medkit', 'quantity' => 1, 'loot_tier' => 'rare']],

        // Detroit foundry steel + Johannesburg ore
        ['city' => 'Johannesburg', 'action_key' => 'plated_armour_forging', 'label' => 'Plated armour forging', 'description' => 'Face imported foundry steel with smelted ore and rivet it into a full cuirass at the shaft-head forge.', 'skill_key' => 'crafting', 'min_level' => 30, 'risk_level' => 'high', 'base_duration_seconds' => 45, 'required_gear' => ['hard_hat'], 'required_items' => [['item_key' => 'foundry_steel', 'quantity' => 2], ['item_key' => 'ore_concentrate', 'quantity' => 2]], 'reward_profile' => ['xp' => 160, 'item_key' => 'plated_armour', 'quantity' => 1, 'loot_tier' => 'rare']],

        // Seattle fish oil + Sapporo fuel -> lamp oil -> Pripyat catacombs
        ['city' => 'Sapporo', 'action_key' => 'lamp_oil_rendering', 'label' => 'Lamp oil rendering', 'description' => 'Cut barrelled fish oil with bunker fuel into a lamp oil that burns long and clean.', 'skill_key' => 'survival', 'min_level' => 8, 'risk_level' => 'medium', 'base_duration_seconds' => 20, 'required_items' => [['item_key' => 'barrel_fish_oil', 'quantity' => 1], ['item_key' => 'fuel_cells', 'quantity' => 2]], 'reward_profile' => ['xp' => 45, 'item_key' => 'lamp_oil', 'quantity' => 2, 'loot_tier' => 'medium-high']],
        ['city' => 'Pripyat', 'action_key' => 'lamplit_catacomb_search', 'label' => 'Lamplit catacomb search', 'description' => 'Light a lamp and search the service tunnels under the plant, where no torch battery lasts long enough.', 'skill_key' => 'scavenging', 'min_level' => 20, 'risk_level' => 'extreme', 'base_duration_seconds' => 45, 'hazard_chance_pct' => 20, 'hazard_damage' => 10, 'required_gear' => ['gas_mask'], 'required_items' => [['item_key' => 'lamp_oil', 'quantity' => 1]], 'reward_profile' => ['xp' => 140, 'item_key' => 'rare_components', 'quantity' => 2, 'loot_tier' => 'rare', 'rare_drop' => ['item_key' => 'graphite_core_sample', 'chance_percent' => 5]]],

        // Kyiv mutant hide + Sapporo insulation
        ['city' => 'Kyiv', 'action_key' => 'thermal_bodysuit_tailoring', 'label' => 'Thermal bodysuit tailoring', 'description' => 'Stitch mutant hide over panels of bunker insulation into a suit that holds heat through the worst nights.', 'skill_key' => 'crafting', 'min_level' => 15, 'risk_level' => 'high', 'base_duration_seconds' => 35, 'required_items' => [['item_key' => 'mutant_hide', 'quantity' => 3], ['item_key' => 'insulated_panels', 'quantity' => 2]], 'reward_profile' => ['xp' => 100, 'item_key' => 'thermal_bodysuit', 'quantity' => 1, 'loot_tier' => 'high']],

        // Detroit weapon scraps + Tokyo drone parts
        ['city' => 'Detroit', 'action_key' => 'smart_rifle_assembly', 'label' => 'Smart rifle assembly', 'description' => 'Rebuild a gang rifle around a drone targeting unit and wire the two together until they agree.', 'skill_key' => 'crafting', 'min_level' => 30, 'risk_level' => 'high', 'base_duration_seconds' => 45, 'required_gear' => ['soldering_iron'], 'required_items' => [['item_key' => 'weapon_scraps', 'quantity' => 2], ['item_key' => 'drone_parts', 'quantity' => 2]], 'reward_profile' => ['xp' => 180, 'item_key' => 'smart_rifle', 'quantity' => 1, 'loot_tier' => 'rare']],

        // Johannesburg gold + Tokyo circuits -> gold-contact circuit -> Pripyat samples
        ['city' => 'Tokyo', 'action_key' => 'gold_contact_etching', 'label' => 'Gold-contact etching', 'description' => 'Re-etch circuit boards with Johannesburg gold until they can read the faintest signal.', 'skill_key' => 'engineering', 'min_level' => 30, 'risk_level' => 'high', 'base_duration_seconds' => 45, 'required_gear' => ['soldering_iron'], 'required_items' => [['item_key' => 'gold_ore', 'quantity' => 1], ['item_key' => 'circuit_boards', 'quantity' => 2]], 'reward_profile' => ['xp' => 170, 'item_key' => 'gold_contact_circuit', 'quantity' => 1, 'loot_tier' => 'rare']],
        ['city' => 'Pripyat', 'action_key' => 'rad_scanner_calibration', 'label' => 'Rad-scanner calibration', 'description' => 'Tune a gold-contact sensor against live samples and seal it into a helm that warns before the dose arrives.', 'skill_key' => 'engineering', 'min_level' => 35, 'risk_level' => 'extreme', 'base_duration_seconds' => 50, 'hazard_chance_pct' => 20, 'hazard_damage' => 12, 'required_gear' => ['gas_mask'], 'required_items' => [['item_key' => 'gold_contact_circuit', 'quantity' => 1], ['item_key' => 'irradiated_samples', 'quantity' => 3]], 'reward_profile' => ['xp' => 210, 'item_key' => 'rad_scanner_helm', 'quantity' => 1, 'loot_tier' => 'rare']],

        // Manaus jaguar pelt and antiseptic + Detroit foundry steel
        ['city' => 'Warsaw', 'action_key' => 'surgeons_harness_stitching', 'label' => "Surgeon's harness stitching", 'description' => 'Stitch jaguar leather over a foundry-steel frame and stock it with antiseptic for the garrison surgeons.', 'skill_key' => 'medicine', 'min_level' => 30, 'risk_level' => 'high', 'base_duration_seconds' => 45, 'required_items' => [['item_key' => 'jaguar_pelt', 'quantity' => 1], ['item_key' => 'foundry_steel', 'quantity' => 1], ['item_key' => 'antiseptic', 'quantity' => 2]], 'reward_profile' => ['xp' => 180, 'item_key' => 'surgeons_harness', 'quantity' => 1, 'loot_tier' => 'rare']],

        // Cape Town grain + Kyiv cured fish
        ['city' => 'Cape Town', 'action_key' => 'expedition_ration_packing', 'label' => 'Expedition ration packing', 'description' => 'Bake coastal grain hard around cured fish into rations that last a long road.', 'skill_key' => 'cooking', 'min_level' => 10, 'risk_level' => 'medium', 'base_duration_seconds' => 25, 'required_items' => [['item_key' => 'coastal_grain', 'quantity' => 2], ['item_key' => 'vodka_fish', 'quantity' => 1]], 'reward_profile' => ['xp' => 60, 'item_key' => 'expedition_rations', 'quantity' => 3, 'loot_tier' => 'medium-high']],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach ($this->items as $item) {
                DB::table('items')->updateOrInsert(['key' => $item['key']], [...$item, 'deleted_at' => null, 'updated_at' => now(), 'created_at' => now()]);
            }

            $cityIds = DB::table('cities')->pluck('id', 'city');

            foreach ($this->actions as $action) {
                if (! isset($cityIds[$action['city']])) {
                    continue;
                }

                $isHighRisk = in_array($action['risk_level'], ['high', 'extreme'], true);

                DB::table('city_actions')->updateOrInsert(['action_key' => $action['action_key']], [
                    'city_id' => $cityIds[$action['city']],
                    'label' => $action['label'],
                    'description' => $action['description'],
                    'skill_key' => $action['skill_key'],
                    'min_level' => $action['min_level'],
                    'risk_level' => $action['risk_level'],
                    'base_duration_seconds' => $action['base_duration_seconds'],
                    'hazard_chance_pct' => $action['hazard_chance_pct'] ?? 0,
                    'hazard_damage' => $action['hazard_damage'] ?? 0,
                    'hunger_cost' => $isHighRisk ? 0.9 : 0.7,
                    'fatigue_cost' => $isHighRisk ? 1.0 : 0.7,
                    'required_gear' => isset($action['required_gear']) ? json_encode($action['required_gear']) : null,
                    'required_items' => json_encode($action['required_items']),
                    'reward_profile' => json_encode($action['reward_profile']),
                    'deleted_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::table('city_actions')->whereIn('action_key', array_column($this->actions, 'action_key'))->delete();
    }
};
