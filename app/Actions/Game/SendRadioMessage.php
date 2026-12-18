<?php

namespace App\Actions\Game;

use App\Events\RadioMessageSent;
use App\Models\RadioMessage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class SendRadioMessage
{
    /**
     * Post a message to channel 7, with $local to the city the survivor stands in, or with $crew to their
     * crew's private channel, and push it to everyone listening.
     *
     * @throws AuthorizationException
     */
    public function __invoke(User $user, string $body, bool $local = false, bool $crew = false): RadioMessage
    {
        $denialReason = $user->denialReasonForTask('chat_send');

        if ($denialReason !== null) {
            throw new AuthorizationException($denialReason);
        }

        $mute = $user->activeMutes()->latest('ends_at')->first();

        if ($mute !== null) {
            throw new AuthorizationException('You are muted on the radio until '.$mute->endsAtLabel().($mute->reason ? ": {$mute->reason}" : '.'));
        }

        $cityId = null;
        $crewId = null;

        if ($crew) {
            $crewId = $user->crewMembership()->value('crew_id');
            $crewId = $crewId === null ? null : (int) $crewId;

            if ($crewId === null) {
                throw new AuthorizationException('You are not in a crew, so there is no crew channel to transmit on.');
            }
        } elseif ($local) {
            $cityId = $user->location()->value('city_id');
            $cityId = $cityId === null ? null : (int) $cityId;

            if ($cityId === null) {
                throw new AuthorizationException('You are not in a city, so there is no local channel to transmit on.');
            }
        }

        $body = trim($body);
        $this->ensureNotFlooding($user, $body);

        $radioMessage = $user->radioMessages()->create(['body' => $body, 'city_id' => $cityId, 'crew_id' => $crewId]);

        RateLimiter::hit(self::rateLimitKey($user), 60);

        try {
            broadcast(new RadioMessageSent($radioMessage))->toOthers();
        } catch (Throwable $exception) {
            report($exception);
        }

        return $radioMessage;
    }

    public static function rateLimitKey(User $user): string
    {
        return "radio-messages:{$user->id}";
    }

    /**
     * At most a few messages a minute, and never the same message twice in a row within the duplicate window.
     *
     * @throws AuthorizationException
     */
    private function ensureNotFlooding(User $user, string $body): void
    {
        $key = self::rateLimitKey($user);

        if (RateLimiter::tooManyAttempts($key, (int) config('radio.messages_per_minute'))) {
            throw new AuthorizationException('Easy on the mic: you can send '.config('radio.messages_per_minute').' messages a minute. Try again in '.RateLimiter::availableIn($key).' seconds.');
        }

        $lastMessage = $user->radioMessages()->latest('id')->first();

        if ($lastMessage !== null
            && $lastMessage->body === $body
            && $lastMessage->created_at->gt(now()->subSeconds((int) config('radio.duplicate_window_seconds')))) {
            throw new AuthorizationException('You just sent that. Say something new, or wait a minute to repeat it.');
        }
    }
}
