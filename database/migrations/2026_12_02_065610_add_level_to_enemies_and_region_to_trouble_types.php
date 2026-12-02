<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Enemies get a level, so a combat action only meets enemies up to its own minimum level (and not
     * far below it); late-game enemies never ambush beginners. Trouble types can belong to one continent
     * and wait only at cities dangerous enough for them.
     *
     * @var array<string, int>
     */
    private array $existingEnemyLevels = [
        'feral_dog' => 1,
        'looter' => 1,
        'harbour_smuggler' => 5,
        'armed_bandit' => 6,
        'mutated_boar' => 10,
    ];

    public function up(): void
    {
        Schema::table('enemies', function (Blueprint $table) {
            $table->unsignedTinyInteger('level')->default(1)->after('skill_key');
        });

        foreach ($this->existingEnemyLevels as $key => $level) {
            DB::table('enemies')->where('key', $key)->update(['level' => $level]);
        }

        Schema::table('trouble_types', function (Blueprint $table) {
            $table->string('continent', 60)->nullable()->after('skill_key');
            $table->unsignedTinyInteger('min_trouble_chance_pct')->default(0)->after('continent');
        });
    }

    public function down(): void
    {
        Schema::table('trouble_types', function (Blueprint $table) {
            $table->dropColumn(['continent', 'min_trouble_chance_pct']);
        });

        Schema::table('enemies', function (Blueprint $table) {
            $table->dropColumn('level');
        });
    }
};
