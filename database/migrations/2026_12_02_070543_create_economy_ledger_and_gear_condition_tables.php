<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A ledger of every scrip change, richer activity events for the admin balance dashboard (cycle
     * XP, value and length, death causes and travel routes), and the wear on each survivor's gear.
     */
    public function up(): void
    {
        Schema::create('scrip_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->integer('amount');
            $table->string('source', 32);
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['source', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        // Start the ledger from what survivors hold today, so it always adds up to their scrip.
        DB::table('users')->where('scrip', '>', 0)->orderBy('id')->each(function (object $user): void {
            DB::table('scrip_transactions')->insert([
                'user_id' => $user->id,
                'amount' => $user->scrip,
                'source' => 'opening_balance',
                'created_at' => now(),
            ]);
        });

        Schema::table('activity_events', function (Blueprint $table) {
            $table->string('detail', 32)->nullable();
            $table->foreignId('origin_city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->foreignId('destination_city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->unsignedInteger('xp')->nullable();
            $table->unsignedInteger('scrip_value')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
        });

        Schema::create('gear_conditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('durability')->default(100);
            $table->timestamps();
            $table->unique(['user_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gear_conditions');

        Schema::table('activity_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('origin_city_id');
            $table->dropConstrainedForeignId('destination_city_id');
            $table->dropColumn(['detail', 'xp', 'scrip_value', 'duration_seconds']);
        });

        Schema::dropIfExists('scrip_transactions');
    }
};
