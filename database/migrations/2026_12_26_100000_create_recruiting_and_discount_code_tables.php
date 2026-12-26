<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * type, name, description, what earns it (see PremiumCosmetic::recruitingLabel).
     */
    private const COSMETICS = [
        ['radio_emote', 'Fresh Boots', 'stamps the dust off a brand-new pair of boots.', 'joined'],
        ['profile_flair', 'Vouched For', 'Somebody told the checkpoint you were all right.', 'finished'],
        ['radio_emote', 'Recruiter Whistle', 'whistles twice. Somewhere out there, a recruit whistles back.', 'recruits_1'],
        ['profile_flair', 'Pathfinder', 'For those who go back to show others the way.', 'recruits_3'],
        ['pda_skin', 'Convoy PDA', 'Stencilled with a number for everyone you brought in.', 'recruits_5'],
        ['outfit_skin', 'Convoy Leader Jacket', 'Ten seats, ten survivors, one driver.', 'recruits_10'],
        ['outfit_skin', 'Quartermaster Greatcoat', 'Deep pockets, because somebody has to keep the lights on.', 'paid'],
        ['profile_flair', 'Northern Lights Nameplate', 'Your name, drifting like the sky over Pripyat.', 'retained'],
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_code', 16)->nullable()->unique();
            // Free months of membership earned by recruiting while not paying for one. They count as months of support.
            $table->unsignedSmallInteger('free_support_months')->default(0);
        });

        Schema::table('premium_cosmetics', function (Blueprint $table) {
            $table->string('recruiting_reward')->nullable()->index();
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('referral_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_id')->constrained()->cascadeOnDelete();
            $table->string('milestone');
            $table->boolean('gave_free_month')->default(false);
            $table->timestamps();

            $table->unique(['referral_id', 'milestone']);
        });

        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            // Who it's for, only shown to admins
            $table->string('note')->nullable();
            $table->decimal('percent_off', 5, 2);
            // How long the discount lasts from the first payment, null for as long as they support
            $table->unsignedSmallInteger('months')->nullable();
            // Stripe's coupon for each plan the code works on, e.g. {"monthly": "..."}
            $table->json('stripe_coupons');
            $table->unsignedInteger('max_uses')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();
        });

        Schema::create('discount_code_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discount_code_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['discount_code_id', 'user_id']);
        });

        DB::table('premium_cosmetics')->insert(array_map(fn (array $cosmetic): array => [
            'cosmetic_type' => $cosmetic[0],
            'name' => $cosmetic[1],
            'description' => $cosmetic[2],
            'gameplay_bonus' => 'none',
            'recruiting_reward' => $cosmetic[3],
            'created_at' => now(),
            'updated_at' => now(),
        ], self::COSMETICS));
    }

    public function down(): void
    {
        DB::table('premium_cosmetics')->whereNotNull('recruiting_reward')->delete();

        Schema::dropIfExists('discount_code_claims');
        Schema::dropIfExists('discount_codes');
        Schema::dropIfExists('referral_rewards');
        Schema::dropIfExists('referrals');

        Schema::table('premium_cosmetics', function (Blueprint $table) {
            $table->dropIndex(['recruiting_reward']);
            $table->dropColumn('recruiting_reward');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['referral_code']);
            $table->dropColumn(['referral_code', 'free_support_months']);
        });
    }
};
