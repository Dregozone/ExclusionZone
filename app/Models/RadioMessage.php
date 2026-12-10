<?php

namespace App\Models;

use Database\Factories\RadioMessageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RadioMessage extends Model
{
    /** @use HasFactory<RadioMessageFactory> */
    use HasFactory;

    public const MAX_LENGTH = 500;

    protected $fillable = [
        'user_id',
        'city_id',
        'body',
        'is_announcement',
    ];

    protected function casts(): array
    {
        return [
            'is_announcement' => 'boolean',
            'hidden_at' => 'datetime',
        ];
    }

    /**
     * Messages a moderator hasn't hidden.
     *
     * @param  Builder<RadioMessage>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /**
     * Messages on one channel: channel 7 when no city is given, otherwise that city's local channel.
     *
     * @param  Builder<RadioMessage>  $query
     */
    public function scopeOnChannel(Builder $query, ?int $cityId): void
    {
        $query->when(
            $cityId === null,
            fn (Builder $query) => $query->whereNull('city_id'),
            fn (Builder $query) => $query->where('city_id', $cityId),
        );
    }

    /**
     * Messages a survivor standing in this city can hear: channel 7 and the city's local channel.
     *
     * @param  Builder<RadioMessage>  $query
     */
    public function scopeAudibleIn(Builder $query, ?int $cityId): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereNull('city_id')
            ->when($cityId !== null, fn (Builder $query) => $query->orWhere('city_id', $cityId)));
    }

    public function isLocal(): bool
    {
        return $this->city_id !== null;
    }

    /**
     * The broadcast channel the message goes out on: channel 7, or the city's local channel.
     */
    public function broadcastChannelName(): string
    {
        return self::channelNameFor($this->city_id);
    }

    public static function channelNameFor(?int $cityId): string
    {
        return $cityId === null ? 'radio' : "radio.city.{$cityId}";
    }

    /**
     * The city whose local channel carried this message, if any.
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * The moderator who hid this message.
     */
    public function hiddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
