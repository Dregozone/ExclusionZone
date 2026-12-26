<?php

namespace App\Actions\Recruiting;

use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Who recruited whom. GiveRecruitingRewards hands out what it earns.
 */
class ManageRecruits
{
    public function __construct(private GiveRecruitingRewards $giveRecruitingRewards) {}

    /**
     * The survivor's own recruiting link, making their code the first time.
     */
    public function linkFor(User $user): string
    {
        if ($user->referral_code === null) {
            do {
                $code = Str::lower(Str::random(10));
            } while (User::query()->where('referral_code', $code)->exists());

            $user->forceFill(['referral_code' => $code])->save();
        }

        return route('referral', ['code' => $user->referral_code]);
    }

    public function recruiterFor(?string $code): ?User
    {
        return blank($code) ? null : User::query()->where('referral_code', Str::lower(trim($code)))->first();
    }

    /**
     * Record who sent a new survivor, welcome them with their first cosmetic, and ask them to confirm their email
     * address, which their recruiter's rewards wait for.
     */
    public function record(User $recruit, ?User $recruiter): void
    {
        if ($recruiter === null || $recruiter->is($recruit)) {
            return;
        }

        Referral::query()->create(['referrer_id' => $recruiter->id, 'referred_user_id' => $recruit->id]);
        $this->giveRecruitingRewards->giveCosmetics($recruit, ['joined']);

        if (! $recruit->hasVerifiedEmail()) {
            rescue(fn () => $recruit->sendEmailVerificationNotification());
        }
    }

    /**
     * Record a code entered after signing up, by a recent survivor who has no recruiter and never paid. The recruiter
     * must have joined first, so two friends can't recruit each other.
     */
    public function recordLate(User $recruit, string $code): bool
    {
        $recruiter = $this->recruiterFor($code);

        if ($recruiter === null
            || $recruiter->id >= $recruit->id
            || $recruit->created_at->isBefore(now()->subDays((int) config('recruiting.late_code_days')))
            || $recruit->supporterPayments()->exists()
            || Referral::query()->where('referred_user_id', $recruit->id)->exists()) {
            return false;
        }

        $this->record($recruit, $recruiter);

        return true;
    }
}
