<?php

namespace App\Actions\Recruiting;

use App\Actions\Supporter\GrantSupporterCosmetics;
use App\Models\PremiumCosmetic;
use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\User;
use App\ReferralMilestone;
use App\SupporterPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Stripe\Charge;
use Throwable;

/**
 * Hands out what recruits have earned. `referrals:reward` runs this daily: it looks at every recruit with a milestone
 * left and rewards those now reached. Nothing is remembered in between, so a failure is simply tried again the next day.
 */
class GiveRecruitingRewards
{
    public function __construct(private GrantSupporterCosmetics $grantSupporterCosmetics) {}

    /**
     * Returns how many milestones were rewarded.
     */
    public function __invoke(): int
    {
        $given = 0;

        Referral::query()
            ->with(['referrer', 'referredUser', 'rewards'])
            ->has('rewards', '<', count(ReferralMilestone::cases()))
            ->lazyById()
            ->each(function (Referral $referral) use (&$given): void {
                foreach (ReferralMilestone::cases() as $milestone) {
                    try {
                        $given += $this->giveIfEarned($referral, $milestone) ? 1 : 0;
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
            });

        return $given;
    }

    /**
     * Give a survivor the cosmetics these milestones earn, if they don't have them yet.
     *
     * @param  list<string>  $rewards  premium_cosmetics.recruiting_reward values
     */
    public function giveCosmetics(User $user, array $rewards): void
    {
        $cosmeticIds = PremiumCosmetic::query()->whereIn('recruiting_reward', $rewards)->pluck('id');

        DB::table('user_cosmetics')->insertOrIgnore($cosmeticIds->map(fn (int $cosmeticId): array => [
            'user_id' => $user->id,
            'premium_cosmetic_id' => $cosmeticId,
            'received_at' => now(),
        ])->all());
    }

    private function giveIfEarned(Referral $referral, ReferralMilestone $milestone): bool
    {
        if ($referral->rewards->contains('milestone', $milestone) || ! $this->isReached($referral, $milestone)) {
            return false;
        }

        $recruiter = $referral->referrer->refresh();
        $givesFreeMonth = $milestone === ReferralMilestone::Paid && $this->canUseFreeMonth($recruiter);

        if ($givesFreeMonth && $recruiter->subscription(User::SUPPORTER_SUBSCRIPTION)?->onGracePeriod()) {
            // A cancelled membership runs out first, so the free month waits and starts after it
            return false;
        }

        // The row is written first and undone if anything fails, so nobody is rewarded twice
        DB::transaction(function () use ($referral, $milestone, $recruiter, $givesFreeMonth): void {
            $referral->rewards()->create(['milestone' => $milestone, 'gave_free_month' => $givesFreeMonth]);

            match ($milestone) {
                ReferralMilestone::Finished => $this->rewardFinishedRecruit($recruiter, $referral->referredUser),
                default => $this->giveCosmetics($recruiter, [$milestone->value]),
            };

            if ($givesFreeMonth) {
                $this->giveFreeMonth($recruiter);
            }
        });

        return true;
    }

    private function isReached(Referral $referral, ReferralMilestone $milestone): bool
    {
        $recruit = $referral->referredUser;

        return match ($milestone) {
            ReferralMilestone::Finished => $recruit->hasVerifiedEmail() && $this->hasFinishedFirstDay($recruit),
            ReferralMilestone::Paid => $this->hasPaidBefore($recruit, (int) config('recruiting.refund_hold_days')) && $this->hasKeptCharge($recruit),
            ReferralMilestone::Retained => $referral->rewards()->where('milestone', ReferralMilestone::Paid)->exists()
                && $this->hasPaidBefore($recruit, (int) config('recruiting.retained_after_days'))
                && ($recruit->lifetime_supporter_at !== null || $recruit->subscribed(User::SUPPORTER_SUBSCRIPTION)),
        };
    }

    private function hasFinishedFirstDay(User $recruit): bool
    {
        return $recruit->userQuests()
            ->where('status', 'completed')
            ->whereHas('quest', fn (Builder $query) => $query->where('quest_type', 'tutorial')->where('name', config('onboarding.quest_name')))
            ->exists();
    }

    private function hasPaidBefore(User $recruit, int $days): bool
    {
        return $recruit->supporterPayments()->kept()->where('amount', '>', 0)->where('created_at', '<=', now()->subDays($days))->exists();
    }

    /**
     * Whether a payment has stood long enough without being refunded. Only Stripe knows about refunded memberships.
     */
    private function hasKeptCharge(User $recruit): bool
    {
        $heldSince = now()->subDays((int) config('recruiting.refund_hold_days'))->getTimestamp();

        return collect($recruit->stripe()->charges->all(['customer' => $recruit->stripe_id, 'limit' => 100])->data)
            ->contains(fn (Charge $charge): bool => $charge->paid
                && $charge->amount > 0
                && $charge->amount_refunded === 0
                && ! $charge->disputed
                && $charge->created <= $heldSince);
    }

    private function rewardFinishedRecruit(User $recruiter, User $recruit): void
    {
        $this->giveCosmetics($recruit, ['finished']);

        $finished = ReferralReward::query()
            ->where('milestone', ReferralMilestone::Finished)
            ->whereRelation('referral', 'referrer_id', $recruiter->id)
            ->count();

        $this->giveCosmetics($recruiter, array_map(fn (int $recruits): string => "recruits_{$recruits}", range(1, $finished)));
    }

    /**
     * A lifetime supporter has nothing left to pay, and everyone has a limit a year.
     */
    private function canUseFreeMonth(User $recruiter): bool
    {
        $thisYear = ReferralReward::query()
            ->where('gave_free_month', true)
            ->where('created_at', '>', now()->subYear())
            ->whereRelation('referral', 'referrer_id', $recruiter->id)
            ->count();

        return $recruiter->lifetime_supporter_at === null && $thisYear < (int) config('recruiting.max_free_months_per_year');
    }

    /**
     * A paying supporter gets a month's price off their next bill. Anyone else gets a month of membership.
     */
    private function giveFreeMonth(User $recruiter): void
    {
        if ($recruiter->subscribed(User::SUPPORTER_SUBSCRIPTION)) {
            $recruiter->creditBalance(SupporterPlan::Monthly->amount(), 'A free month for recruiting a supporter');

            return;
        }

        $startsAt = $recruiter->premium_until?->isFuture() ? $recruiter->premium_until : now();

        $recruiter->forceFill([
            'premium_until' => $startsAt->copy()->addMonthNoOverflow(),
            'free_support_months' => $recruiter->free_support_months + 1,
        ])->save();

        ($this->grantSupporterCosmetics)($recruiter);
    }
}
