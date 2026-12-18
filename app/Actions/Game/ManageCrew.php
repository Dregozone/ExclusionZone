<?php

namespace App\Actions\Game;

use App\Models\Crew;
use App\Models\CrewInvite;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Founding a crew and everything about who is in it: invites, joining, leaving, kicking, handing over
 * the lead and the leader's withdrawal limit. Every change to membership locks the crew row first, so two
 * survivors accepting at once can never push a crew past its limit.
 */
class ManageCrew
{
    /**
     * Found a crew with the survivor as its leader and only member.
     *
     * @throws AuthorizationException
     */
    public function create(User $founder, string $name, string $tag): Crew
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        $tag = strtoupper(trim($tag));
        $maximumNameLength = (int) config('crews.name_max_length');

        if (mb_strlen($name) < 3 || mb_strlen($name) > $maximumNameLength) {
            throw new AuthorizationException("A crew name needs 3 to {$maximumNameLength} characters.");
        }

        if (preg_match(Crew::TAG_PATTERN, $tag) !== 1) {
            throw new AuthorizationException('A crew tag is 2 to 5 letters or digits.');
        }

        return DB::transaction(function () use ($founder, $name, $tag): Crew {
            $this->ensureNotInACrew($founder, 'You are already in a crew. Leave it before founding another.');

            if (Crew::query()->where('name', $name)->exists()) {
                throw new AuthorizationException("There is already a crew called {$name}.");
            }

            if (Crew::query()->where('tag', $tag)->exists()) {
                throw new AuthorizationException("Another crew already flies the tag [{$tag}].");
            }

            $crew = Crew::query()->create(['name' => $name, 'tag' => $tag, 'leader_id' => $founder->id]);
            $crew->memberships()->create(['user_id' => $founder->id]);
            $founder->crewInvites()->delete();
            $founder->unsetRelation('crewMembership');

            return $crew;
        });
    }

    /**
     * Invite a survivor by name. Only the leader can invite, and only while there is room.
     *
     * @throws AuthorizationException
     */
    public function invite(User $leader, string $survivorName): CrewInvite
    {
        $crew = $this->crewLedBy($leader);
        $invitee = User::query()->where('name', trim($survivorName))->first();

        if ($invitee === null) {
            throw new AuthorizationException('No survivor answers to that name.');
        }

        if ($invitee->is($leader)) {
            throw new AuthorizationException('You are already in your own crew.');
        }

        if ($invitee->crewMembership()->exists()) {
            throw new AuthorizationException("{$invitee->name} is already in a crew.");
        }

        if ($crew->isFull()) {
            throw new AuthorizationException('Your crew is full.');
        }

        return $crew->invites()->firstOrCreate(['user_id' => $invitee->id], ['invited_by' => $leader->id]);
    }

    /**
     * Join the crew that sent the invite, if there is still room.
     *
     * @throws AuthorizationException
     */
    public function accept(User $user, CrewInvite $invite): Crew
    {
        $this->ensureInviteIsFor($user, $invite);

        return DB::transaction(function () use ($user, $invite): Crew {
            $crew = Crew::query()->whereKey($invite->crew_id)->lockForUpdate()->first();

            if ($crew === null) {
                $invite->delete();

                throw new AuthorizationException('That crew has disbanded.');
            }

            $this->ensureNotInACrew($user, 'You are already in a crew. Leave it before joining another.');

            if ($crew->isFull()) {
                throw new AuthorizationException("{$crew->name} is full.");
            }

            $crew->memberships()->create(['user_id' => $user->id]);
            $user->crewInvites()->delete();
            $user->unsetRelation('crewMembership');

            return $crew;
        });
    }

    /**
     * @throws AuthorizationException
     */
    public function decline(User $user, CrewInvite $invite): void
    {
        $this->ensureInviteIsFor($user, $invite);

        $invite->delete();
    }

    /**
     * Take back an invite that hasn't been answered yet.
     *
     * @throws AuthorizationException
     */
    public function withdrawInvite(User $leader, CrewInvite $invite): void
    {
        $crew = $this->crewLedBy($leader);

        if ((int) $invite->crew_id !== $crew->id) {
            throw new AuthorizationException('That invite is not from your crew.');
        }

        $invite->delete();
    }

    /**
     * Remove a member. The stash stays with the crew.
     *
     * @throws AuthorizationException
     */
    public function kick(User $leader, User $member): void
    {
        DB::transaction(function () use ($leader, $member): void {
            $crew = $this->lockCrewLedBy($leader);

            if ($member->is($leader)) {
                throw new AuthorizationException('Hand the lead to someone else, then leave.');
            }

            if ($crew->memberships()->where('user_id', $member->id)->delete() === 0) {
                throw new AuthorizationException("{$member->name} is not in your crew.");
            }
        });
    }

    /**
     * Make another member the leader.
     *
     * @throws AuthorizationException
     */
    public function handOver(User $leader, User $member): void
    {
        DB::transaction(function () use ($leader, $member): void {
            $crew = $this->lockCrewLedBy($leader);

            if ($member->is($leader)) {
                throw new AuthorizationException('You already lead this crew.');
            }

            if (! $crew->hasMember($member)) {
                throw new AuthorizationException("{$member->name} is not in your crew.");
            }

            $crew->update(['leader_id' => $member->id]);
        });
    }

    /**
     * Leave the crew. A leader with others aboard must hand over first; the last member out disbands the
     * crew, which they can only do once the stash is empty, so nothing deposited is ever lost.
     *
     * @throws AuthorizationException
     */
    public function leave(User $member): void
    {
        DB::transaction(function () use ($member): void {
            $crewId = $member->crewMembership()->value('crew_id');
            $crew = $crewId === null ? null : Crew::query()->whereKey($crewId)->lockForUpdate()->first();

            if ($crew === null) {
                throw new AuthorizationException('You are not in a crew.');
            }

            $memberCount = $crew->memberships()->count();

            if ($crew->isLedBy($member) && $memberCount > 1) {
                throw new AuthorizationException('Hand the lead to another member before you leave.');
            }

            if ($memberCount <= 1) {
                if ($crew->stashItems()->where('quantity', '>', 0)->exists()) {
                    throw new AuthorizationException('You are the last one aboard. Empty the crew stash before you disband the crew.');
                }

                $crew->delete();
            } else {
                $crew->memberships()->where('user_id', $member->id)->delete();
            }

            $member->unsetRelation('crewMembership');
        });
    }

    /**
     * The leader's cap on how many items each other member may take from the stash a day; null for no cap.
     *
     * @throws AuthorizationException
     */
    public function setWithdrawalLimit(User $leader, ?int $itemsPerDay): void
    {
        if ($itemsPerDay !== null && ($itemsPerDay < 0 || $itemsPerDay > 100000)) {
            throw new AuthorizationException('Choose a limit between 0 and 100000 items a day, or none.');
        }

        $this->crewLedBy($leader)->update(['withdrawal_limit_per_day' => $itemsPerDay]);
    }

    /**
     * A deleted account leaves its crew: the longest-serving member takes the lead, and a crew left empty disbands.
     */
    public function departOnAccountDeletion(User $user): void
    {
        $membership = $user->crewMembership()->first();

        if ($membership === null) {
            return;
        }

        DB::transaction(function () use ($user, $membership): void {
            $crew = Crew::query()->whereKey($membership->crew_id)->lockForUpdate()->first();

            if ($crew === null) {
                return;
            }

            $membership->delete();
            $successor = $crew->memberships()->oldest('id')->value('user_id');

            if ($successor === null) {
                $crew->delete();
            } elseif ($crew->isLedBy($user)) {
                $crew->update(['leader_id' => $successor]);
            }
        });
    }

    /**
     * @throws AuthorizationException
     */
    private function crewLedBy(User $leader): Crew
    {
        $crew = $leader->crewMembership()->first()?->crew;

        if ($crew === null || ! $crew->isLedBy($leader)) {
            throw new AuthorizationException('Only the crew leader can do that.');
        }

        return $crew;
    }

    /**
     * @throws AuthorizationException
     */
    private function lockCrewLedBy(User $leader): Crew
    {
        $crew = Crew::query()->whereKey($this->crewLedBy($leader)->id)->lockForUpdate()->first();

        if ($crew === null || ! $crew->isLedBy($leader)) {
            throw new AuthorizationException('Only the crew leader can do that.');
        }

        return $crew;
    }

    /**
     * @throws AuthorizationException
     */
    private function ensureNotInACrew(User $user, string $message): void
    {
        if ($user->crewMembership()->exists()) {
            throw new AuthorizationException($message);
        }
    }

    /**
     * @throws AuthorizationException
     */
    private function ensureInviteIsFor(User $user, CrewInvite $invite): void
    {
        if ((int) $invite->user_id !== $user->id) {
            throw new AuthorizationException('That invite is not for you.');
        }
    }
}
