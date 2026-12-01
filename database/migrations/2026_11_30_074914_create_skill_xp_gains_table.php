<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A light log of XP gained, for the weekly high scores, and whether a survivor shows their city on their profile.
     */
    public function up(): void
    {
        Schema::create('skill_xp_gains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('xp');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['created_at', 'skill_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('show_city_on_profile')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('show_city_on_profile');
        });

        Schema::dropIfExists('skill_xp_gains');
    }
};
