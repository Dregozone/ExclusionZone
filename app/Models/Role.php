<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    protected $fillable = [
        'key',
        'name',
    ];

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Roles an admin can give. Premium used to be a role; it is now a membership on top of one.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAssignable(Builder $query): void
    {
        $query->where('key', '!=', 'premium');
    }
}
