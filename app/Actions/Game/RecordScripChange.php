<?php

namespace App\Actions\Game;

use App\Models\Item;
use App\Models\ScripTransaction;
use App\Models\User;
use App\ScripSource;
use Illuminate\Support\Facades\DB;

/**
 * The one way scrip changes hands: it adds to or takes from the survivor's scrip and writes the
 * change to the ledger in the same transaction, so the ledger always adds up to what survivors hold.
 * Callers check a survivor can afford a debit (with the row locked) before calling.
 */
class RecordScripChange
{
    public function __invoke(User $user, int $amount, ScripSource $source, ?Item $item = null, ?int $quantity = null): void
    {
        if ($amount === 0) {
            return;
        }

        DB::transaction(function () use ($user, $amount, $source, $item, $quantity): void {
            $amount > 0 ? $user->increment('scrip', $amount) : $user->decrement('scrip', -$amount);

            ScripTransaction::query()->create([
                'user_id' => $user->id,
                'amount' => $amount,
                'source' => $source,
                'item_id' => $item?->id,
                'quantity' => $quantity,
            ]);
        });
    }
}
