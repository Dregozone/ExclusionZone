<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Opt-in duels between two survivors at a trade post, and each survivor's place on the duel ladder.
     */
    public function up(): void
    {
        Schema::create('duels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenger_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('opponent_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('pending');
            $table->foreignId('winner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_rated')->default(false);
            $table->unsignedInteger('challenger_health')->nullable();
            $table->unsignedInteger('opponent_health')->nullable();
            $table->integer('challenger_rating_change')->default(0);
            $table->integer('opponent_rating_change')->default(0);
            $table->json('rounds')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('fought_at')->nullable();
            $table->timestamps();

            $table->index(['challenger_id', 'status']);
            $table->index(['opponent_id', 'status']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('accepts_duels')->default(true);
            $table->unsignedInteger('duel_rating')->default(1000)->index();
            $table->unsignedInteger('duels_won')->default(0);
            $table->unsignedInteger('duels_lost')->default(0);
            $table->unsignedInteger('duels_drawn')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['duel_rating']);
            $table->dropColumn(['accepts_duels', 'duel_rating', 'duels_won', 'duels_lost', 'duels_drawn']);
        });

        Schema::dropIfExists('duels');
    }
};
