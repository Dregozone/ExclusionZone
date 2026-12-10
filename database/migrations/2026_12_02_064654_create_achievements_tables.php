<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Achievements survivors unlock from what they do (skills, travel, survival, combat, trading and
     * quests), some of which grant a title to display. The PDA remembers when the list was last opened,
     * and bazaar earnings are tallied for the economy achievements.
     */
    public function up(): void
    {
        Schema::create('achievements', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name', 80);
            $table->string('description');
            $table->string('category', 20);
            $table->string('trigger', 40)->index();
            $table->unsignedInteger('threshold')->nullable();
            $table->string('target')->nullable();
            $table->string('title', 80)->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('achievement_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('achievement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('unlocked_at');
            $table->timestamp('notified_at')->nullable();
            $table->unique(['user_id', 'achievement_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('achievements_seen_at')->nullable();
            $table->unsignedInteger('bazaar_scrip_earned')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['achievements_seen_at', 'bazaar_scrip_earned']);
        });

        Schema::dropIfExists('achievement_user');
        Schema::dropIfExists('achievements');
    }
};
