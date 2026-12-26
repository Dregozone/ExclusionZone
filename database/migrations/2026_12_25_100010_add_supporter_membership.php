<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supporter membership on top of any role, the cosmetics each survivor owns, and saved looks.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('premium_until')->nullable()->index();
            $table->timestamp('lifetime_supporter_at')->nullable()->index();
        });

        Schema::create('supporter_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('plan');
            // The Stripe invoice or checkout session, so a webhook sent twice only counts once.
            $table->string('stripe_reference')->unique();
            $table->string('stripe_payment_intent')->nullable()->index();
            $table->unsignedInteger('amount');
            $table->string('currency', 3);
            $table->timestamp('covers_until')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
        });

        Schema::table('premium_cosmetics', function (Blueprint $table) {
            $table->string('description')->nullable();
            $table->unsignedSmallInteger('months_required')->default(1);
            $table->boolean('lifetime_only')->default(false);
            $table->date('available_from')->nullable();
            $table->date('available_until')->nullable();
        });

        Schema::create('user_cosmetics', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('premium_cosmetic_id')->constrained()->cascadeOnDelete();
            $table->timestamp('received_at');

            $table->primary(['user_id', 'premium_cosmetic_id']);
        });

        Schema::table('user_cosmetic_loadouts', function (Blueprint $table) {
            $table->foreignId('pda_skin_id')->nullable()->constrained('premium_cosmetics')->nullOnDelete();
        });

        Schema::create('cosmetic_presets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('slot');
            $table->foreignId('outfit_skin_id')->nullable()->constrained('premium_cosmetics')->nullOnDelete();
            $table->foreignId('ui_theme_id')->nullable()->constrained('premium_cosmetics')->nullOnDelete();
            $table->foreignId('profile_flair_id')->nullable()->constrained('premium_cosmetics')->nullOnDelete();
            $table->foreignId('pda_skin_id')->nullable()->constrained('premium_cosmetics')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'slot']);
        });

        Schema::table('radio_messages', function (Blueprint $table) {
            $table->foreignId('premium_cosmetic_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('radio_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('premium_cosmetic_id');
        });

        Schema::dropIfExists('cosmetic_presets');

        Schema::table('user_cosmetic_loadouts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pda_skin_id');
        });

        Schema::dropIfExists('user_cosmetics');

        Schema::table('premium_cosmetics', function (Blueprint $table) {
            $table->dropColumn(['description', 'months_required', 'lifetime_only', 'available_from', 'available_until']);
        });

        Schema::dropIfExists('supporter_payments');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['premium_until']);
            $table->dropIndex(['lifetime_supporter_at']);
            $table->dropColumn(['premium_until', 'lifetime_supporter_at']);
        });
    }
};
