<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('radio', fn (User $user): bool => $user->canPerformTask('chat_send'));

// A city's local channel is heard only by survivors standing in that city right now.
Broadcast::channel('radio.city.{cityId}', fn (User $user, int $cityId): bool => $user->canPerformTask('chat_send')
    && (int) $user->location()->value('city_id') === $cityId);
