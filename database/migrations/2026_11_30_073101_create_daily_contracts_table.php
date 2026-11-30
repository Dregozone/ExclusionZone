<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Three contracts per survivor per day, and the streak of days they finished all three.
     */
    public function up(): void
    {
        Schema::create('daily_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('contract_date');
            $table->string('difficulty', 16);
            $table->string('kind', 32);
            $table->foreignId('city_action_id')->nullable()->constrained()->nullOnDelete();
            $table->string('skill_key')->nullable();
            $table->unsignedInteger('target');
            $table->unsignedInteger('progress')->default(0);
            $table->unsignedInteger('reward_scrip');
            $table->unsignedInteger('reward_xp');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'contract_date', 'difficulty']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('contract_streak')->default(0);
            $table->date('contract_streak_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['contract_streak', 'contract_streak_date']);
        });

        Schema::dropIfExists('daily_contracts');
    }
};
