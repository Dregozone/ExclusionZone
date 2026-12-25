<?php

namespace App\Actions\Game;

use App\Models\PremiumCosmetic;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class EquipPremiumCosmetic
{
    /**
     * Wear a cosmetic the survivor has received. It stays theirs after a membership ends.
     *
     * @throws AuthorizationException
     */
    public function __invoke(User $user, PremiumCosmetic $cosmetic): void
    {
        if (! $user->ownsCosmetic($cosmetic)) {
            throw new AuthorizationException('You have not unlocked that cosmetic.');
        }

        if ($cosmetic->gameplay_bonus !== 'none') {
            throw new AuthorizationException('Gameplay-affecting cosmetics are not allowed.');
        }

        $user->cosmeticLoadout()->updateOrCreate(
            ['user_id' => $user->id],
            [$this->columnFor($cosmetic->cosmetic_type) => $cosmetic->id],
        );
    }

    /**
     * Go back to the ordinary look for one type of cosmetic.
     *
     * @throws AuthorizationException
     */
    public function takeOff(User $user, string $cosmeticType): void
    {
        $user->cosmeticLoadout()->update([$this->columnFor($cosmeticType) => null]);
    }

    /**
     * @throws AuthorizationException
     */
    private function columnFor(string $cosmeticType): string
    {
        return PremiumCosmetic::LOADOUT_COLUMNS[$cosmeticType] ?? throw new AuthorizationException('That cosmetic cannot be worn.');
    }
}
