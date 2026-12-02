<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Timed server-wide events (radiation storms, supply drops, fish runs and raider surges), the
     * survivors who searched a supply drop, and system bulletins on channel 7 that no survivor sent.
     */
    public function up(): void
    {
        Schema::create('world_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('area_label', 120);
            $table->json('city_ids');
            $table->json('modifiers');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->index();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('world_event_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('world_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['world_event_id', 'user_id']);
        });

        Schema::table('radio_messages', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('radio_messages', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable(false)->change();
        });

        Schema::dropIfExists('world_event_claims');
        Schema::dropIfExists('world_events');
    }
};
