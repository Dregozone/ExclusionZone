<?php

namespace App\Actions\Supporter;

use App\Models\PremiumCosmetic;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class GrantSupporterCosmetics
{
    /**
     * Give a survivor with an active membership every cosmetic they have earned and don't have yet. What they
     * receive is theirs to keep; once a membership lapses they simply receive nothing new.
     */
    public function __invoke(User $user): int
    {
        if (! $user->hasPremiumEntitlement()) {
            return 0;
        }

        $earnedIds = PremiumCosmetic::query()
            ->forSupporters()
            ->inSeason()
            ->where('gameplay_bonus', 'none')
            ->where('months_required', '<=', $user->monthsOfSupport())
            ->when($user->lifetime_supporter_at === null, fn ($query) => $query->where('lifetime_only', false))
            ->pluck('id');

        return DB::table('user_cosmetics')->insertOrIgnore($earnedIds->map(fn (int $cosmeticId): array => [
            'user_id' => $user->id,
            'premium_cosmetic_id' => $cosmeticId,
            'received_at' => now(),
        ])->all());
    }
}
