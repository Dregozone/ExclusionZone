<?php

namespace App\Actions\Game;

use App\Models\PremiumCosmetic;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class ManageCosmeticPresets
{
    /**
     * Save everything the survivor wears now as one of their looks.
     *
     * @throws AuthorizationException
     */
    public function save(User $user, int $slot): void
    {
        if (! $user->hasPremiumEntitlement()) {
            throw new AuthorizationException('Saving looks needs an active supporter membership.');
        }

        $user->cosmeticPresets()->updateOrCreate(
            ['slot' => $slot],
            $user->cosmeticLoadout()->firstOrCreate()->only(PremiumCosmetic::LOADOUT_COLUMNS),
        );
    }

    /**
     * Put a saved look on. Looks saved while a supporter keep working after the membership ends.
     *
     * @throws AuthorizationException
     */
    public function wear(User $user, int $slot): void
    {
        $preset = $user->cosmeticPresets()->where('slot', $slot)->first()
            ?? throw new AuthorizationException('You have not saved a look there yet.');

        $user->cosmeticLoadout()->updateOrCreate([], $preset->only(PremiumCosmetic::LOADOUT_COLUMNS));
    }
}
