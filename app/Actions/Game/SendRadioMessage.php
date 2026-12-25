<?php

namespace App\Actions\Game;

use App\Events\RadioMessageSent;
use App\Models\PremiumCosmetic;
use App\Models\RadioMessage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class SendRadioMessage
{
    /**
     * Post a message to channel 7, with $local to the city the survivor stands in, or with $crew to their
     * crew's private channel, and push it to everyone listening. A supporter's $emote replaces the message
     * with what it says they do.
     *
     * @throws AuthorizationException
     */
    public function __invoke(User $user, string $body, bool $local = false, bool $crew = false, ?PremiumCosmetic $emote = null): RadioMessage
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

        if ($emote !== null) {
            if (! $emote->isEmote() || ! $user->ownsCosmetic($emote)) {
                throw new AuthorizationException('You have not unlocked that emote.');
            }

            $body = $emote->description;
        }

        $body = trim($body);
        $this->ensureNotFlooding($user, $body);

        $radioMessage = $user->radioMessages()->create(['body' => $body, 'city_id' => $cityId, 'crew_id' => $crewId, 'premium_cosmetic_id' => $emote?->id]);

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

        $messagesPerMinute = (int) config('radio.messages_per_minute');

        if (RateLimiter::tooManyAttempts($key, $messagesPerMinute)) {
            throw $this->floodingException($key, $messagesPerMinute);
        }

        $lastMessage = $user->radioMessages()->latest('id')->first();

        if ($lastMessage !== null
            && $this->visibleText($lastMessage->body) === $this->visibleText($body)
            && $lastMessage->created_at->gt(now()->subSeconds((int) config('radio.duplicate_window_seconds')))) {
            throw new AuthorizationException('You just sent that. Say something new, or wait a minute to repeat it.');
        }

        // Counted before the message is stored, so parallel requests can't all pass the check above.
        if (RateLimiter::hit($key, 60) > $messagesPerMinute) {
            throw $this->floodingException($key, $messagesPerMinute);
        }
    }

    private function floodingException(string $key, int $messagesPerMinute): AuthorizationException
    {
        return new AuthorizationException("Easy on the mic: you can send {$messagesPerMinute} messages a minute. Try again in ".RateLimiter::availableIn($key).' seconds.');
    }

    /**
     * The message as a reader sees it, without invisible characters (zero-width spaces and the like) or
     * differences in spacing, so padding a message with them doesn't make it a new one.
     */
    private function visibleText(string $body): string
    {
        $withoutInvisibles = preg_replace(
            '/[\p{Cf}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{3164}\x{FFA0}\x{FE00}-\x{FE0F}\x{E0000}-\x{E0FFF}]+/u',
            '',
            $body,
        ) ?? $body;

        return trim(preg_replace('/[\p{Z}\p{Cc}]+/u', ' ', $withoutInvisibles) ?? $withoutInvisibles);
    }
}
