<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * type, name, description, months of support needed, lifetime only, first and last day of a seasonal window.
     * A radio emote's description is what the survivor is heard doing.
     */
    private const COSMETICS = [
        ['pda_skin', 'Field Olive PDA', 'Army surplus casing, painted over at least twice.', 1, false, null, null],
        ['radio_emote', 'Geiger Tap', 'taps their Geiger counter. It ticks back.', 1, false, null, null],
        ['radio_emote', 'Raise a Glass', 'raises a dented tin cup to everyone still breathing.', 1, false, null, null],
        ['profile_flair', 'Cherenkov Glow', 'A cold blue glow, like water over a live core.', 2, false, null, null],
        ['ui_theme', 'Cherenkov Blue Theme', 'Deep reactor-pool blues.', 3, false, null, null],
        ['radio_emote', 'Dead Air', 'holds the mic open. Nothing but wind and static.', 4, false, null, null],
        ['outfit_skin', 'Checkpoint Officer Coat', 'Someone else’s rank, still on the shoulders.', 5, false, null, null],
        ['pda_skin', 'Rust Belt PDA', 'Corroded, dependable, probably safe to hold.', 6, false, null, null],
        ['ui_theme', 'Red Forest Theme', 'Pine needles the colour of old brick.', 8, false, null, null],
        ['outfit_skin', 'Liquidator Lead Apron', 'Hand-cut lead, worn by those who went in first.', 10, false, null, null],
        ['profile_flair', 'Reactor Core Nameplate', 'Your name, running hot.', 12, false, null, null],
        ['pda_skin', 'Gold Dosimeter PDA', 'A year in the Zone, plated.', 12, false, null, null],

        ['profile_flair', 'Founder Seal', 'For those who keep the lights on for good.', 1, true, null, null],
        ['outfit_skin', 'Legend of the Zone Longcoat', 'The coat they tell stories about.', 1, true, null, null],

        ['outfit_skin', 'Midwinter Watch Coat', 'Lined with whatever was warm. Winter 2026.', 1, false, '2026-12-01', '2027-02-28'],
        ['outfit_skin', 'Spring Thaw Poncho', 'For when the snow lets go of things. Spring 2027.', 1, false, '2027-03-01', '2027-05-31'],
        ['outfit_skin', 'Ashfall Duster', 'Keeps the hot wind and the grit out. Summer 2027.', 1, false, '2027-06-01', '2027-08-31'],
        ['outfit_skin', 'Harvest Moon Cloak', 'Stitched from grain sacks by lamplight. Autumn 2027.', 1, false, '2027-09-01', '2027-11-30'],
    ];

    private const ORIGINAL_DESCRIPTIONS = [
        'Wasteland Ranger Set' => 'Patched canvas and a wide brim for long roads.',
        'Neon Hazmat Variant' => 'Safety yellow, turned up until it hums.',
        'Retro CRT Theme' => 'Green phosphor, as the old terminals intended.',
        'Dark Ash Theme' => 'Warm charcoal and amber lamplight.',
        'Animated Nameplate' => 'Your name, shimmering through the colours of the Zone.',
    ];

    public function up(): void
    {
        foreach (self::ORIGINAL_DESCRIPTIONS as $name => $description) {
            DB::table('premium_cosmetics')->where('name', $name)->update(['description' => $description]);
        }

        DB::table('premium_cosmetics')->insert(array_map(fn (array $cosmetic): array => [
            'cosmetic_type' => $cosmetic[0],
            'name' => $cosmetic[1],
            'description' => $cosmetic[2],
            'gameplay_bonus' => 'none',
            'months_required' => $cosmetic[3],
            'lifetime_only' => $cosmetic[4],
            'available_from' => $cosmetic[5],
            'available_until' => $cosmetic[6],
            'created_at' => now(),
            'updated_at' => now(),
        ], self::COSMETICS));

        $this->movePremiumRoleToMembership();
        $this->giveOwnershipToPremiumSurvivors();
    }

    public function down(): void
    {
        DB::table('premium_cosmetics')->whereIn('name', array_column(self::COSMETICS, 1))->delete();
    }

    /**
     * Premium is now a membership on top of a role, so premium-role survivors become ordinary users with a
     * complimentary membership. The role itself stays, because the role change audit refers to it.
     */
    private function movePremiumRoleToMembership(): void
    {
        $roleIds = DB::table('roles')->pluck('id', 'key');

        if (isset($roleIds['premium'], $roleIds['user'])) {
            DB::table('users')->where('role_id', $roleIds['premium'])->update(['premium_active' => true, 'role_id' => $roleIds['user']]);
        }
    }

    /**
     * Until now premium let a survivor equip anything; from here they need to own it. Those with premium receive
     * everything but the lifetime and out-of-season pieces, and looks saved by anyone else are cleared.
     */
    private function giveOwnershipToPremiumSurvivors(): void
    {
        $cosmeticIds = DB::table('premium_cosmetics')
            ->where('lifetime_only', false)
            ->where(fn ($query) => $query->whereNull('available_from')->orWhere('available_from', '<=', today()->toDateString()))
            ->where(fn ($query) => $query->whereNull('available_until')->orWhere('available_until', '>=', today()->toDateString()))
            ->pluck('id');

        DB::table('users')->where('premium_active', true)->orderBy('id')->pluck('id')->each(
            fn (int $userId) => DB::table('user_cosmetics')->insert($cosmeticIds->map(fn (int $cosmeticId): array => [
                'user_id' => $userId,
                'premium_cosmetic_id' => $cosmeticId,
                'received_at' => now(),
            ])->all()),
        );

        DB::table('user_cosmetic_loadouts')
            ->whereIn('user_id', DB::table('users')->where('premium_active', false)->select('id'))
            ->update(['outfit_skin_id' => null, 'ui_theme_id' => null, 'profile_flair_id' => null]);
    }
};
