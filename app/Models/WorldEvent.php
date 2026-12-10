<?php

namespace App\Models;

use App\WorldEventType;
use Carbon\CarbonInterface;
use Database\Factories\WorldEventFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class WorldEvent extends Model
{
    /** @use HasFactory<WorldEventFactory> */
    use HasFactory;

    protected $fillable = [
        'type',
        'area_label',
        'city_ids',
        'modifiers',
        'starts_at',
        'ends_at',
        'started_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => WorldEventType::class,
            'city_ids' => 'array',
            'modifiers' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * Events running at the given moment, now by default.
     *
     * @param  Builder<WorldEvent>  $query
     */
    public function scopeActiveAt(Builder $query, ?CarbonInterface $moment = null): void
    {
        $moment ??= now();

        $query->where('starts_at', '<=', $moment)->where('ends_at', '>', $moment);
    }

    /**
     * Events of one type covering a city at a moment, now by default.
     *
     * @return Collection<int, WorldEvent>
     */
    public static function affecting(?int $cityId, ?WorldEventType $type = null, ?CarbonInterface $moment = null): Collection
    {
        if ($cityId === null) {
            return collect();
        }

        return self::query()
            ->activeAt($moment)
            ->when($type !== null, fn (Builder $query) => $query->where('type', $type))
            ->get()
            ->filter(fn (WorldEvent $event): bool => $event->covers($cityId))
            ->values();
    }

    /**
     * Add up one numeric modifier across the events of a type covering a city.
     */
    public static function modifierTotal(?int $cityId, WorldEventType $type, string $modifier, ?CarbonInterface $moment = null): int
    {
        return (int) self::affecting($cityId, $type, $moment)->sum(fn (WorldEvent $event): int => (int) data_get($event->modifiers, $modifier, 0));
    }

    public function covers(int $cityId): bool
    {
        return in_array($cityId, array_map('intval', $this->city_ids ?? []), true);
    }

    public function isActive(): bool
    {
        return $this->starts_at->lte(now()) && $this->ends_at->gt(now());
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(WorldEventClaim::class);
    }
}
