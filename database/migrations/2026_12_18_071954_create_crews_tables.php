<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crews: small groups of survivors with a tag, a private radio channel and a shared stash at trade posts.
     */
    public function up(): void
    {
        Schema::create('crews', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->string('tag', 5)->unique();
            $table->foreignId('leader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('withdrawal_limit_per_day')->nullable();
            $table->timestamps();
        });

        Schema::create('crew_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crew_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('crew_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crew_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['crew_id', 'user_id']);
        });

        Schema::create('crew_stash_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crew_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(0);
            $table->timestamps();

            $table->unique(['crew_id', 'item_id']);
        });

        Schema::create('crew_stash_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crew_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->integer('quantity');
            $table->string('direction', 10);
            $table->timestamps();

            $table->index(['crew_id', 'user_id', 'direction', 'created_at']);
        });

        Schema::table('radio_messages', function (Blueprint $table) {
            $table->foreignId('crew_id')->nullable()->after('city_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('radio_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('crew_id');
        });

        Schema::dropIfExists('crew_stash_logs');
        Schema::dropIfExists('crew_stash_items');
        Schema::dropIfExists('crew_invites');
        Schema::dropIfExists('crew_members');
        Schema::dropIfExists('crews');
    }
};
