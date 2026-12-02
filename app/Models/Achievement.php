<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Achievement extends Model
{
    /**
     * The categories in the order the PDA lists them.
     */
    public const CATEGORIES = [
        'skills' => 'Skills',
        'travel' => 'Travel',
        'survival' => 'Survival',
        'combat' => 'Combat',
        'economy' => 'Economy',
        'quests' => 'Quests',
    ];

    protected $fillable = [
        'key',
        'name',
        'description',
        'category',
        'trigger',
        'threshold',
        'target',
        'title',
        'is_hidden',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'threshold' => 'integer',
            'is_hidden' => 'boolean',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('unlocked_at', 'notified_at');
    }
}
