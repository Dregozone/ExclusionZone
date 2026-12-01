<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The "First day" chain for newly registered survivors: quest steps that complete from real actions
     * anywhere (an objective, no city), plus the flags for a fast first win.
     */
    public function up(): void
    {
        Schema::table('quest_steps', function (Blueprint $table) {
            $table->foreignId('city_id')->nullable()->change();
            $table->string('objective_key', 32)->nullable()->after('step_order');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('first_cycle_boost_pending')->default(false);
            $table->boolean('first_win_pending')->default(false);
            $table->string('first_win_report', 500)->nullable();
        });

        $questId = DB::table('quests')->insertGetId([
            'name' => 'First Day',
            'description' => 'A crackling field radio talks you through your first day in the Zone: put in some work, eat, gear up, take the road and trade.',
            'reward_item_quantity' => 1,
            'is_active' => true,
            'quest_type' => 'tutorial',
            'is_repeatable' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $steps = [
            ['start_loop', 'Start a work loop', 'Pick any action under City actions and press Begin work. It keeps paying out while you are away.'],
            ['finish_cycle', 'Collect a finished cycle', 'Wait for the timer on your active work to run out. Your first one is quick.'],
            ['eat', 'Eat something', 'Open Pack on your PDA and eat some food. Hunger slows every timer.'],
            ['equip', 'Equip an item', 'Open Gear on your PDA and put something on. Gear speeds up work and keeps you safe.'],
            ['travel', 'Travel to a neighbouring city', 'Pick a neighbouring city under Travel on the city menu, or on the World Map. Warsaw, next to Kyiv, has a bazaar.'],
            ['bazaar_sell', 'Sell something at a bazaar', 'At a trade post, open Bazaar on your PDA and sell some loot for scrip.'],
        ];

        foreach ($steps as $index => [$objective, $label, $hint]) {
            DB::table('quest_steps')->insert([
                'quest_id' => $questId,
                'step_order' => $index + 1,
                'objective_key' => $objective,
                'city_id' => null,
                'person_of_interest' => 'Field radio',
                'action_label' => $label,
                'interaction_text' => $hint,
                'required_item_quantity' => 1,
                'consumes_item' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $questId = DB::table('quests')->where('quest_type', 'tutorial')->where('name', 'First Day')->value('id');

        if ($questId !== null) {
            DB::table('quests')->where('id', $questId)->delete();
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['first_cycle_boost_pending', 'first_win_pending', 'first_win_report']);
        });

        Schema::table('quest_steps', function (Blueprint $table) {
            $table->dropColumn('objective_key');
        });
    }
};
