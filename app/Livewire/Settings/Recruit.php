<?php

namespace App\Livewire\Settings;

use App\Actions\Recruiting\ManageRecruits;
use App\Models\PremiumCosmetic;
use App\Models\Referral;
use App\Models\User;
use App\ReferralMilestone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Recruit survivors')]
class Recruit extends Component
{
    #[Computed]
    public function link(): string
    {
        return app(ManageRecruits::class)->linkFor($this->user());
    }

    /**
     * How many recruits signed up, finished their first day and became supporters.
     *
     * @return array{signedUp: int, finished: int, supporters: int}
     */
    #[Computed]
    public function counts(): array
    {
        $recruits = Referral::query()->where('referrer_id', $this->user()->id);

        return [
            'signedUp' => $recruits->clone()->count(),
            'finished' => $recruits->clone()->whereRelation('rewards', 'milestone', ReferralMilestone::Finished)->count(),
            'supporters' => $recruits->clone()->whereRelation('rewards', 'milestone', ReferralMilestone::Paid)->count(),
        ];
    }

    /**
     * What recruiting earns the recruiter.
     *
     * @return Collection<int, PremiumCosmetic>
     */
    #[Computed]
    public function rewards(): Collection
    {
        return PremiumCosmetic::query()
            ->whereNotNull('recruiting_reward')
            ->whereNotIn('recruiting_reward', ['joined', 'finished'])
            ->orderBy('id')
            ->get();
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function ownedIds(): array
    {
        return $this->user()->cosmetics()->pluck('premium_cosmetics.id')->all();
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
