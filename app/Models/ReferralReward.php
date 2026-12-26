<?php

namespace App\Models;

use App\ReferralMilestone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A milestone a recruit reached and their recruiter has been rewarded for.
 */
class ReferralReward extends Model
{
    protected $fillable = [
        'referral_id',
        'milestone',
        'gave_free_month',
    ];

    protected function casts(): array
    {
        return [
            'milestone' => ReferralMilestone::class,
            'gave_free_month' => 'boolean',
        ];
    }

    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }
}
