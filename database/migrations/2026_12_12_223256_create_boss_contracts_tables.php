<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Combat contracts: bosses are enemies flagged as such, with a rare-drop table on top of their loot.
     * A contract puts a boss in its city for a limited time with one shared health pool that every
     * survivor fighting it wears down; each survivor's damage is kept so the spoils can be split by it.
     */
    public function up(): void
    {
        Schema::table('enemies', function (Blueprint $table) {
            $table->boolean('is_boss')->default(false)->after('xp_reward');
            $table->json('rare_loot')->nullable()->after('loot');
        });

        Schema::create('boss_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enemy_id')->constrained()->cascadeOnDelete();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('max_health');
            $table->unsignedInteger('health');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->index();
            $table->timestamp('defeated_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['city_id', 'ends_at']);
        });

        Schema::create('boss_contract_contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boss_contract_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('damage')->default(0);
            $table->unsignedInteger('rounds')->default(0);
            $table->unsignedInteger('xp_awarded')->nullable();
            $table->text('reward_summary')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();
            $table->unique(['boss_contract_id', 'user_id']);
        });

        Schema::table('user_works', function (Blueprint $table) {
            $table->foreignId('boss_contract_id')->nullable()->after('enemy_health')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_works', function (Blueprint $table) {
            $table->dropConstrainedForeignId('boss_contract_id');
        });

        Schema::dropIfExists('boss_contract_contributions');
        Schema::dropIfExists('boss_contracts');

        Schema::table('enemies', function (Blueprint $table) {
            $table->dropColumn(['is_boss', 'rare_loot']);
        });
    }
};
