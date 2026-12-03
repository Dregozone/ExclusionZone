<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PremiumCosmetic extends Model
{
    protected $fillable = [
        'cosmetic_type',
        'name',
        'gameplay_bonus',
    ];

    /**
     * The key the look is styled by: `ez-theme-{key}` for UI themes, `ez-flair-{key}` for flair, `ez-outfit-{key}` for outfits.
     */
    public function styleKey(): string
    {
        return Str::slug($this->name);
    }
}
