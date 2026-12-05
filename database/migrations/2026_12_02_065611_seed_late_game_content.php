<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Late-game content for veteran (25-49) and expert (50+) survivors: new goods, enemies levelled
 * 15 to 60 with combat actions that reach them, regional trouble for every continent, and veteran
 * and expert work in each city's speciality from the spec (Pripyat's reactor core, Tokyo's secure
 * sectors, Detroit's gang territory, Manaus' deep jungle and Johannesburg's deep mines). Every row
 * is matched on its key, so running this again updates in place; rolling back removes the actions,
 * enemies and trouble but leaves the items, which survivors may already carry.
 */
return new class extends Migration
{
    /**
     * New goods. Their pictures are in public/images/items under the same key.
     *
     * @var list<array{key: string, name: string, description: string, rarity: string, base_price: int}>
     */
    private array $items = [
        ['key' => 'graphite_core_sample', 'name' => 'Graphite Core Sample', 'description' => 'A blackened plug of reactor graphite, still warm. Labs will pay for it, if you can carry it out.', 'rarity' => 'epic', 'base_price' => 70],
        ['key' => 'reactor_fuel_shard', 'name' => 'Reactor Fuel Shard', 'description' => 'A sliver of melted fuel from the core itself. It hums in its lead case.', 'rarity' => 'epic', 'base_price' => 80],
        ['key' => 'encrypted_drive', 'name' => 'Encrypted Drive', 'description' => 'A corporate drive behind military-grade encryption. Someone will want what is on it.', 'rarity' => 'rare', 'base_price' => 30],
        ['key' => 'prototype_chip', 'name' => 'Prototype Chip', 'description' => 'An unreleased processor from a sealed Shinjuku lab, years ahead of anything left running.', 'rarity' => 'epic', 'base_price' => 75],
        ['key' => 'foundry_steel', 'name' => 'Foundry Steel', 'description' => 'Fresh-poured billets from a restarted Detroit furnace. Worth more than any scrap.', 'rarity' => 'rare', 'base_price' => 30],
        ['key' => 'gang_ledger', 'name' => 'Gang Ledger', 'description' => 'Debts, routes and names of a foundry gang, in a lieutenant\'s cramped hand.', 'rarity' => 'rare', 'base_price' => 28],
        ['key' => 'jaguar_pelt', 'name' => 'Jaguar Pelt', 'description' => 'The pelt of a deep-jungle jaguar, prized by river traders from Manaus to the coast.', 'rarity' => 'rare', 'base_price' => 32],
        ['key' => 'orchid_extract', 'name' => 'Orchid Extract', 'description' => 'A few drops distilled from a canopy orchid that grows nowhere else. Medics swear by it.', 'rarity' => 'epic', 'base_price' => 70],
        ['key' => 'gold_ore', 'name' => 'Gold Ore', 'description' => 'Quartz veined with gold from the deep Johannesburg shafts.', 'rarity' => 'rare', 'base_price' => 32],
        ['key' => 'uncut_diamond', 'name' => 'Uncut Diamond', 'description' => 'A rough stone from the deepest seam. The surface gangs would kill for it.', 'rarity' => 'epic', 'base_price' => 85],
    ];

    /**
     * @var list<array{city: string, key: string, name: string, description: string, skill_key: string, level: int, health: int, min_damage: int, max_damage: int, accuracy: int, defence: int, xp_reward: int, loot: list<array{item_key: string, chance_percent: int, quantity: int}>}>
     */
    private array $enemies = [
        ['city' => 'Manaus', 'key' => 'river_pirate', 'name' => 'River Pirate', 'skill_key' => 'combat_melee', 'level' => 15, 'health' => 70, 'min_damage' => 7, 'max_damage' => 12, 'accuracy' => 68, 'defence' => 18, 'xp_reward' => 50,
            'description' => 'A raider off a patched river barge, machete first and questions never.',
            'loot' => [['item_key' => 'river_goods', 'chance_percent' => 50, 'quantity' => 1], ['item_key' => 'combat_knife', 'chance_percent' => 10, 'quantity' => 1]]],
        ['city' => 'Pripyat', 'key' => 'glowing_hound', 'name' => 'Glowing Hound', 'skill_key' => 'combat_ranged', 'level' => 25, 'health' => 90, 'min_damage' => 8, 'max_damage' => 14, 'accuracy' => 72, 'defence' => 22, 'xp_reward' => 65,
            'description' => 'A pack-runner from the cooling ponds, hairless and faintly luminous. It hunts by the heat you give off.',
            'loot' => [['item_key' => 'mutant_hide', 'chance_percent' => 80, 'quantity' => 2], ['item_key' => 'irradiated_samples', 'chance_percent' => 35, 'quantity' => 1]]],
        ['city' => 'Tokyo', 'key' => 'corporate_enforcer', 'name' => 'Corporate Enforcer', 'skill_key' => 'combat_melee', 'level' => 25, 'health' => 100, 'min_damage' => 9, 'max_damage' => 16, 'accuracy' => 75, 'defence' => 25, 'xp_reward' => 80,
            'description' => 'Armoured private security still guarding a company that no longer exists.',
            'loot' => [['item_key' => 'secure_data', 'chance_percent' => 40, 'quantity' => 1], ['item_key' => 'encrypted_drive', 'chance_percent' => 12, 'quantity' => 1]]],
        ['city' => 'Detroit', 'key' => 'foundry_brute', 'name' => 'Foundry Brute', 'skill_key' => 'combat_melee', 'level' => 30, 'health' => 130, 'min_damage' => 12, 'max_damage' => 20, 'accuracy' => 72, 'defence' => 28, 'xp_reward' => 100,
            'description' => 'A gang heavy in a welder\'s apron, swinging a length of rebar like a toothpick.',
            'loot' => [['item_key' => 'foundry_steel', 'chance_percent' => 35, 'quantity' => 1], ['item_key' => 'weapon_scraps', 'chance_percent' => 40, 'quantity' => 1]]],
        ['city' => 'Manaus', 'key' => 'jaguar', 'name' => 'Jaguar', 'skill_key' => 'combat_ranged', 'level' => 35, 'health' => 140, 'min_damage' => 14, 'max_damage' => 22, 'accuracy' => 80, 'defence' => 32, 'xp_reward' => 120,
            'description' => 'The deep jungle\'s apex hunter. You will rarely see it before it moves.',
            'loot' => [['item_key' => 'jaguar_pelt', 'chance_percent' => 45, 'quantity' => 1]]],
        ['city' => 'Johannesburg', 'key' => 'warlord_guard', 'name' => 'Mine Warlord\'s Guard', 'skill_key' => 'combat_melee', 'level' => 40, 'health' => 150, 'min_damage' => 13, 'max_damage' => 22, 'accuracy' => 78, 'defence' => 30, 'xp_reward' => 135,
            'description' => 'A shaft-head sentry for the syndicate that owns the deep mines, and everyone in them.',
            'loot' => [['item_key' => 'gold_ore', 'chance_percent' => 30, 'quantity' => 1], ['item_key' => 'armor_plates', 'chance_percent' => 30, 'quantity' => 1]]],
        ['city' => 'Detroit', 'key' => 'gang_lieutenant', 'name' => 'Gang Lieutenant', 'skill_key' => 'combat_ranged', 'level' => 45, 'health' => 160, 'min_damage' => 14, 'max_damage' => 24, 'accuracy' => 82, 'defence' => 30, 'xp_reward' => 150,
            'description' => 'A foundry gang officer with a scoped rifle and a crew that does what he says.',
            'loot' => [['item_key' => 'gang_ledger', 'chance_percent' => 25, 'quantity' => 1], ['item_key' => 'ammo_crates', 'chance_percent' => 60, 'quantity' => 1], ['item_key' => 'riot_vest', 'chance_percent' => 8, 'quantity' => 1]]],
        ['city' => 'Pripyat', 'key' => 'reactor_revenant', 'name' => 'Reactor Revenant', 'skill_key' => 'combat_melee', 'level' => 50, 'health' => 200, 'min_damage' => 16, 'max_damage' => 26, 'accuracy' => 85, 'defence' => 35, 'xp_reward' => 180,
            'description' => 'Something that was once a liquidator still walks the core halls in a fused suit.',
            'loot' => [['item_key' => 'graphite_core_sample', 'chance_percent' => 25, 'quantity' => 1], ['item_key' => 'rare_components', 'chance_percent' => 40, 'quantity' => 1], ['item_key' => 'reactor_fuel_shard', 'chance_percent' => 4, 'quantity' => 1]]],
        ['city' => 'Tokyo', 'key' => 'drone_swarm', 'name' => 'Security Drone Swarm', 'skill_key' => 'combat_ranged', 'level' => 55, 'health' => 220, 'min_damage' => 15, 'max_damage' => 28, 'accuracy' => 88, 'defence' => 40, 'xp_reward' => 200,
            'description' => 'A cloud of autonomous guard drones that never got the order to stand down.',
            'loot' => [['item_key' => 'drone_parts', 'chance_percent' => 80, 'quantity' => 2], ['item_key' => 'prototype_chip', 'chance_percent' => 6, 'quantity' => 1]]],
        ['city' => 'Johannesburg', 'key' => 'shaft_abomination', 'name' => 'Deep-Shaft Abomination', 'skill_key' => 'combat_ranged', 'level' => 60, 'health' => 260, 'min_damage' => 18, 'max_damage' => 30, 'accuracy' => 88, 'defence' => 42, 'xp_reward' => 240,
            'description' => 'Miners whisper about what nests at the bottom of the flooded shafts. It is real, and it is hungry.',
            'loot' => [['item_key' => 'ore_concentrate', 'chance_percent' => 60, 'quantity' => 2], ['item_key' => 'uncut_diamond', 'chance_percent' => 5, 'quantity' => 1]]],
    ];

    /**
     * Regional trouble: each belongs to one continent and only waits at cities with at least the given trouble chance.
     *
     * @var list<array{key: string, name: string, description: string, skill_key: string, continent: string, min_trouble_chance_pct: int, fighter_level: int, damage_min: int, damage_max: int, xp_reward: int, loot_item_key: string, loot_quantity: int, demand_value: int}>
     */
    private array $troubleTypes = [
        ['key' => 'outback_raiders', 'name' => 'Outback raiders', 'description' => 'Dust-caked riders on stripped motorbikes circle the road in, wanting fuel or blood.', 'skill_key' => 'combat_ranged', 'continent' => 'Oceania', 'min_trouble_chance_pct' => 30, 'fighter_level' => 12, 'damage_min' => 10, 'damage_max' => 22, 'xp_reward' => 100, 'loot_item_key' => 'fuel_cells', 'loot_quantity' => 3, 'demand_value' => 10],
        ['key' => 'yakuza_toll', 'name' => 'Yakuza toll gate', 'description' => 'Sharp suits and sharper blades. The family takes its cut from everyone entering their ward.', 'skill_key' => 'combat_melee', 'continent' => 'Asia', 'min_trouble_chance_pct' => 25, 'fighter_level' => 15, 'damage_min' => 10, 'damage_max' => 24, 'xp_reward' => 120, 'loot_item_key' => 'encrypted_drive', 'loot_quantity' => 1, 'demand_value' => 12],
        ['key' => 'river_cartel', 'name' => 'River cartel blockade', 'description' => 'Armed boats chain the river and the roads beside it. Pay the cartel, or fight past their gunners.', 'skill_key' => 'combat_ranged', 'continent' => 'South America', 'min_trouble_chance_pct' => 50, 'fighter_level' => 20, 'damage_min' => 12, 'damage_max' => 28, 'xp_reward' => 150, 'loot_item_key' => 'jaguar_pelt', 'loot_quantity' => 1, 'demand_value' => 15],
        ['key' => 'motor_city_gang', 'name' => 'Motor city gang', 'description' => 'Armoured muscle cars block the overpass. The foundry gangs take tribute or take you.', 'skill_key' => 'combat_ranged', 'continent' => 'North America', 'min_trouble_chance_pct' => 55, 'fighter_level' => 24, 'damage_min' => 14, 'damage_max' => 30, 'xp_reward' => 180, 'loot_item_key' => 'foundry_steel', 'loot_quantity' => 2, 'demand_value' => 18],
        ['key' => 'mine_syndicate', 'name' => 'Mine syndicate patrol', 'description' => 'Syndicate guards sweep the township roads for anyone who might be carrying ore out.', 'skill_key' => 'combat_melee', 'continent' => 'Africa', 'min_trouble_chance_pct' => 55, 'fighter_level' => 26, 'damage_min' => 14, 'damage_max' => 30, 'xp_reward' => 190, 'loot_item_key' => 'gold_ore', 'loot_quantity' => 1, 'demand_value' => 20],
        ['key' => 'stalker_ambush', 'name' => 'Stalker ambush', 'description' => 'Veteran zone stalkers have staked the approach. They know every anomaly and every hiding place.', 'skill_key' => 'combat_ranged', 'continent' => 'Europe', 'min_trouble_chance_pct' => 70, 'fighter_level' => 30, 'damage_min' => 16, 'damage_max' => 34, 'xp_reward' => 220, 'loot_item_key' => 'graphite_core_sample', 'loot_quantity' => 1, 'demand_value' => 24],
    ];

    /**
     * Veteran and expert work, plus combat actions that reach the new enemies. A rare drop is rolled
     * on top of the usual reward each cycle.
     *
     * @var list<array<string, mixed>>
     */
    private array $actions = [
        // Pripyat: the reactor
        ['city' => 'Pripyat', 'action_key' => 'cooling_pond_survey', 'label' => 'Cooling pond survey', 'description' => 'Wade the cooling ponds with a dosimeter, logging hot spots and pulling contaminated samples.', 'skill_key' => 'survival', 'min_level' => 25, 'risk_level' => 'extreme', 'base_duration_seconds' => 45, 'hazard_chance_pct' => 25, 'hazard_damage' => 12, 'required_gear' => ['gas_mask'], 'reward_profile' => ['xp' => 155, 'item_key' => 'irradiated_samples', 'quantity' => 2, 'loot_tier' => 'rare', 'rare_drop' => ['item_key' => 'graphite_core_sample', 'chance_percent' => 5]]],
        ['city' => 'Pripyat', 'action_key' => 'reactor_core_descent', 'label' => 'Reactor core descent', 'description' => 'Descend into the sarcophagus itself and chip graphite from the ruined core. Few come back twice.', 'skill_key' => 'scavenging', 'min_level' => 50, 'risk_level' => 'extreme', 'base_duration_seconds' => 55, 'hazard_chance_pct' => 35, 'hazard_damage' => 18, 'required_gear' => ['gas_mask', 'hazmat_suit'], 'reward_profile' => ['xp' => 300, 'item_key' => 'graphite_core_sample', 'quantity' => 1, 'loot_tier' => 'epic', 'rare_drop' => ['item_key' => 'reactor_fuel_shard', 'chance_percent' => 4]]],
        ['city' => 'Pripyat', 'action_key' => 'hound_pack_culling', 'label' => 'Cull the hound packs', 'description' => 'Thin out the glowing hounds that run the cooling-pond embankments.', 'skill_key' => 'combat_ranged', 'min_level' => 25, 'risk_level' => 'extreme', 'base_duration_seconds' => 45, 'hazard_chance_pct' => 0, 'hazard_damage' => 0, 'reward_profile' => ['xp' => 150, 'item_key' => 'mutant_hide', 'quantity' => 1, 'loot_tier' => 'rare']],
        ['city' => 'Pripyat', 'action_key' => 'core_hall_purge', 'label' => 'Purge the core halls', 'description' => 'Hunt what still walks the reactor halls, blade to fused suit.', 'skill_key' => 'combat_melee', 'min_level' => 50, 'risk_level' => 'extreme', 'base_duration_seconds' => 55, 'hazard_chance_pct' => 0, 'hazard_damage' => 0, 'required_gear' => ['gas_mask'], 'reward_profile' => ['xp' => 290, 'item_key' => 'rare_components', 'quantity' => 1, 'loot_tier' => 'epic']],

        // Tokyo: secure sectors
        ['city' => 'Tokyo', 'action_key' => 'secure_sector_infiltration', 'label' => 'Secure sector infiltration', 'description' => 'Slip past sealed checkpoints into corporate towers and copy what the servers still hold.', 'skill_key' => 'stealth', 'min_level' => 30, 'risk_level' => 'high', 'base_duration_seconds' => 45, 'hazard_chance_pct' => 20, 'hazard_damage' => 12, 'required_gear' => ['ghillie_cloak'], 'reward_profile' => ['xp' => 180, 'item_key' => 'encrypted_drive', 'quantity' => 1, 'loot_tier' => 'rare', 'rare_drop' => ['item_key' => 'prototype_chip', 'chance_percent' => 3]]],
        ['city' => 'Tokyo', 'action_key' => 'shinjuku_black_lab', 'label' => 'Shinjuku black lab', 'description' => 'Rebuild the clean-room rigs in a sealed lab and bring a prototype line back up for one more run.', 'skill_key' => 'engineering', 'min_level' => 50, 'risk_level' => 'extreme', 'base_duration_seconds' => 55, 'hazard_chance_pct' => 25, 'hazard_damage' => 14, 'required_gear' => ['soldering_iron'], 'required_items' => [['item_key' => 'circuit_boards', 'quantity' => 2]], 'reward_profile' => ['xp' => 295, 'item_key' => 'secure_data', 'quantity' => 2, 'loot_tier' => 'epic', 'rare_drop' => ['item_key' => 'prototype_chip', 'chance_percent' => 6]]],
        ['city' => 'Tokyo', 'action_key' => 'tower_security_sweep', 'label' => 'Tower security sweep', 'description' => 'Fight floor by floor through enforcers still guarding a dead company\'s tower.', 'skill_key' => 'combat_melee', 'min_level' => 25, 'risk_level' => 'high', 'base_duration_seconds' => 45, 'hazard_chance_pct' => 0, 'hazard_damage' => 0, 'reward_profile' => ['xp' => 150, 'item_key' => 'secure_data', 'quantity' => 1, 'loot_tier' => 'rare']],
        ['city' => 'Tokyo', 'action_key' => 'drone_grid_takedown', 'label' => 'Drone grid takedown', 'description' => 'Shoot down the autonomous guard swarms over the old government quarter.', 'skill_key' => 'combat_ranged', 'min_level' => 55, 'risk_level' => 'extreme', 'base_duration_seconds' => 55, 'hazard_chance_pct' => 0, 'hazard_damage' => 0, 'reward_profile' => ['xp' => 320, 'item_key' => 'drone_parts', 'quantity' => 2, 'loot_tier' => 'epic']],

        // Detroit: gang territory
        ['city' => 'Detroit', 'action_key' => 'foundry_restart', 'label' => 'Foundry restart', 'description' => 'Fire a cold furnace back up and pour fresh steel while the gangs argue over who owns it.', 'skill_key' => 'crafting', 'min_level' => 35, 'risk_level' => 'high', 'base_duration_seconds' => 50, 'hazard_chance_pct' => 20, 'hazard_damage' => 12, 'required_gear' => ['hard_hat'], 'required_items' => [['item_key' => 'metal_parts', 'quantity' => 2]], 'reward_profile' => ['xp' => 200, 'item_key' => 'foundry_steel', 'quantity' => 1, 'loot_tier' => 'rare', 'rare_drop' => ['item_key' => 'riot_vest', 'chance_percent' => 3]]],
        ['city' => 'Detroit', 'action_key' => 'gang_territory_raids', 'label' => 'Gang territory raids', 'description' => 'Hit the foundry gangs where they sleep and take back a block at a time.', 'skill_key' => 'combat_melee', 'min_level' => 30, 'risk_level' => 'extreme', 'base_duration_seconds' => 50, 'hazard_chance_pct' => 0, 'hazard_damage' => 0, 'reward_profile' => ['xp' => 180, 'item_key' => 'weapon_scraps', 'quantity' => 1, 'loot_tier' => 'rare']],
        ['city' => 'Detroit', 'action_key' => 'armoured_rig_building', 'label' => 'Armoured rig building', 'description' => 'Plate a gang war-rig in fresh foundry steel. Whoever drives it rules the overpasses for a month.', 'skill_key' => 'crafting', 'min_level' => 50, 'risk_level' => 'extreme', 'base_duration_seconds' => 55, 'hazard_chance_pct' => 25, 'hazard_damage' => 14, 'required_gear' => ['hard_hat'], 'required_items' => [['item_key' => 'foundry_steel', 'quantity' => 2]], 'reward_profile' => ['xp' => 290, 'item_key' => 'armor_plates', 'quantity' => 2, 'loot_tier' => 'epic', 'rare_drop' => ['item_key' => 'riot_vest', 'chance_percent' => 6]]],
        ['city' => 'Detroit', 'action_key' => 'overpass_sniper_duels', 'label' => 'Overpass sniper duels', 'description' => 'Trade shots with gang lieutenants from the broken overpasses above the foundries.', 'skill_key' => 'combat_ranged', 'min_level' => 45, 'risk_level' => 'extreme', 'base_duration_seconds' => 55, 'hazard_chance_pct' => 0, 'hazard_damage' => 0, 'required_gear' => ['hunting_rifle'], 'reward_profile' => ['xp' => 265, 'item_key' => 'ammo_crates', 'quantity' => 1, 'loot_tier' => 'epic']],

        // Manaus: deep jungle
        ['city' => 'Manaus', 'action_key' => 'river_pirate_patrol', 'label' => 'River pirate patrol', 'description' => 'Ride shotgun on trade barges and board the pirate boats that come for them.', 'skill_key' => 'combat_melee', 'min_level' => 15, 'risk_level' => 'high', 'base_duration_seconds' => 40, 'hazard_chance_pct' => 0, 'hazard_damage' => 0, 'reward_profile' => ['xp' => 90, 'item_key' => 'river_goods', 'quantity' => 1, 'loot_tier' => 'medium']],
        ['city' => 'Manaus', 'action_key' => 'deep_jungle_hunting', 'label' => 'Deep-jungle hunting', 'description' => 'Track big game for days beyond the last river camp, where the canopy shuts out the sky.', 'skill_key' => 'hunting', 'min_level' => 30, 'risk_level' => 'extreme', 'base_duration_seconds' => 50, 'hazard_chance_pct' => 25, 'hazard_damage' => 14, 'required_gear' => ['ghillie_cloak', 'hunting_rifle'], 'reward_profile' => ['xp' => 180, 'item_key' => 'jaguar_pelt', 'quantity' => 1, 'loot_tier' => 'rare', 'rare_drop' => ['item_key' => 'orchid_extract', 'chance_percent' => 3]]],
        ['city' => 'Manaus', 'action_key' => 'jaguar_stalking', 'label' => 'Stalk the jaguars', 'description' => 'Turn the hunt around on the jungle\'s apex predator before it finds you first.', 'skill_key' => 'combat_ranged', 'min_level' => 35, 'risk_level' => 'extreme', 'base_duration_seconds' => 50, 'hazard_chance_pct' => 0, 'hazard_damage' => 0, 'required_gear' => ['ghillie_cloak'], 'reward_profile' => ['xp' => 200, 'item_key' => 'jaguar_pelt', 'quantity' => 1, 'loot_tier' => 'rare']],
        ['city' => 'Manaus', 'action_key' => 'lost_canopy_expedition', 'label' => 'Lost canopy expedition', 'description' => 'Climb into the high canopy for orchids that only flower above the clouds.', 'skill_key' => 'medicine', 'min_level' => 50, 'risk_level' => 'extreme', 'base_duration_seconds' => 55, 'hazard_chance_pct' => 30, 'hazard_damage' => 16, 'required_gear' => ['trail_boots'], 'reward_profile' => ['xp' => 285, 'item_key' => 'rare_herbs', 'quantity' => 2, 'loot_tier' => 'epic', 'rare_drop' => ['item_key' => 'orchid_extract', 'chance_percent' => 6]]],

        // Johannesburg: deep mines
        ['city' => 'Johannesburg', 'action_key' => 'deep_mine_shafts', 'label' => 'Deep mine shafts', 'description' => 'Ride the cage two kilometres down and work the gold reef by headlamp.', 'skill_key' => 'engineering', 'min_level' => 30, 'risk_level' => 'extreme', 'base_duration_seconds' => 50, 'hazard_chance_pct' => 30, 'hazard_damage' => 14, 'required_gear' => ['hard_hat'], 'reward_profile' => ['xp' => 185, 'item_key' => 'gold_ore', 'quantity' => 1, 'loot_tier' => 'rare', 'rare_drop' => ['item_key' => 'uncut_diamond', 'chance_percent' => 2]]],
        ['city' => 'Johannesburg', 'action_key' => 'deepest_seam', 'label' => 'The deepest seam', 'description' => 'Below the flooded levels, where the air is foul and the rock is hot, the richest seam waits.', 'skill_key' => 'scavenging', 'min_level' => 55, 'risk_level' => 'extreme', 'base_duration_seconds' => 55, 'hazard_chance_pct' => 35, 'hazard_damage' => 18, 'required_gear' => ['hard_hat', 'gas_mask'], 'reward_profile' => ['xp' => 320, 'item_key' => 'ore_concentrate', 'quantity' => 2, 'loot_tier' => 'epic', 'rare_drop' => ['item_key' => 'uncut_diamond', 'chance_percent' => 5]]],
        ['city' => 'Johannesburg', 'action_key' => 'shaft_head_assault', 'label' => 'Shaft-head assault', 'description' => 'Break the syndicate\'s grip on a mine head, one guard post at a time.', 'skill_key' => 'combat_melee', 'min_level' => 40, 'risk_level' => 'extreme', 'base_duration_seconds' => 50, 'hazard_chance_pct' => 0, 'hazard_damage' => 0, 'required_gear' => ['riot_vest'], 'reward_profile' => ['xp' => 235, 'item_key' => 'armor_plates', 'quantity' => 1, 'loot_tier' => 'rare']],
        ['city' => 'Johannesburg', 'action_key' => 'flooded_shaft_hunt', 'label' => 'Hunt the flooded shafts', 'description' => 'Go down after whatever has been taking miners in the flooded shafts, and put it down.', 'skill_key' => 'combat_ranged', 'min_level' => 60, 'risk_level' => 'extreme', 'base_duration_seconds' => 60, 'hazard_chance_pct' => 0, 'hazard_damage' => 0, 'required_gear' => ['hard_hat'], 'reward_profile' => ['xp' => 340, 'item_key' => 'ore_concentrate', 'quantity' => 2, 'loot_tier' => 'epic']],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach ($this->items as $item) {
                DB::table('items')->updateOrInsert(['key' => $item['key']], [...$item, 'updated_at' => now(), 'created_at' => now()]);
            }

            $cityIds = DB::table('cities')->pluck('id', 'city');
            $itemIds = DB::table('items')->pluck('id', 'key');

            foreach ($this->enemies as $enemy) {
                if (! isset($cityIds[$enemy['city']])) {
                    continue;
                }

                DB::table('enemies')->updateOrInsert(['key' => $enemy['key']], [
                    ...array_diff_key($enemy, ['city' => true, 'loot' => true]),
                    'city_id' => $cityIds[$enemy['city']],
                    'loot' => json_encode($enemy['loot']),
                    'deleted_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($this->troubleTypes as $troubleType) {
                DB::table('trouble_types')->updateOrInsert(['key' => $troubleType['key']], [
                    ...array_diff_key($troubleType, ['loot_item_key' => true]),
                    'loot_item_id' => $itemIds[$troubleType['loot_item_key']] ?? null,
                    'deleted_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($this->actions as $action) {
                if (! isset($cityIds[$action['city']])) {
                    continue;
                }

                $isExpert = $action['min_level'] >= 50;

                DB::table('city_actions')->updateOrInsert(['action_key' => $action['action_key']], [
                    'city_id' => $cityIds[$action['city']],
                    'label' => $action['label'],
                    'description' => $action['description'],
                    'skill_key' => $action['skill_key'],
                    'min_level' => $action['min_level'],
                    'risk_level' => $action['risk_level'],
                    'base_duration_seconds' => $action['base_duration_seconds'],
                    'hazard_chance_pct' => $action['hazard_chance_pct'],
                    'hazard_damage' => $action['hazard_damage'],
                    // The most any action costs per cycle (see HungerAndFatigueTest); late-game work sits at the cap.
                    'hunger_cost' => $isExpert ? 1.0 : 0.9,
                    'fatigue_cost' => 1.0,
                    'required_gear' => isset($action['required_gear']) ? json_encode($action['required_gear']) : null,
                    'required_items' => isset($action['required_items']) ? json_encode($action['required_items']) : null,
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
        DB::table('trouble_types')->whereIn('key', array_column($this->troubleTypes, 'key'))->delete();
        DB::table('enemies')->whereIn('key', array_column($this->enemies, 'key'))->delete();
    }
};
