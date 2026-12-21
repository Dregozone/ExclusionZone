<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much one survivor hurt a contract's boss, and what they were paid once it fell.
 */
class BossContractContribution extends Model
{
    protected $fillable = [
        'boss_contract_id',
        'user_id',
        'damage',
        'rounds',
        'xp_awarded',
        'reward_summary',
        'rewarded_at',
    ];

    protected function casts(): array
    {
        return [
            'damage' => 'integer',
            'rounds' => 'integer',
            'xp_awarded' => 'integer',
            'rewarded_at' => 'datetime',
        ];
    }

    public function bossContract(): BelongsTo
    {
        return $this->belongsTo(BossContract::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
