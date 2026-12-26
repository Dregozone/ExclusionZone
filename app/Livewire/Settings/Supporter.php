<?php

namespace App\Livewire\Settings;

use App\Models\PremiumCosmetic;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Laravel\Cashier\Subscription;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Supporter settings')]
class Supporter extends Component
{
    /**
     * "done" when Stripe has just sent the survivor back after paying.
     */
    #[Url]
    public string $checkout = '';

    /**
     * Paid, but Stripe's confirmation hasn't arrived yet.
     */
    #[Computed]
    public function isConfirming(): bool
    {
        return $this->checkout === 'done' && ! $this->user()->hasPremiumEntitlement();
    }

    #[Computed]
    public function subscription(): ?Subscription
    {
        return $this->user()->subscription(User::SUPPORTER_SUBSCRIPTION);
    }

    /**
     * One line on where the membership stands.
     */
    #[Computed]
    public function status(): string
    {
        $user = $this->user();
        $ends = $this->subscription?->ends_at;

        return match (true) {
            $user->lifetime_supporter_at !== null => 'Lifetime supporter since '.$user->lifetime_supporter_at->format('j F Y').'. Nothing more to pay.',
            $user->premium_until?->isFuture() && $ends !== null => 'Active until '.$ends->format('j F Y').'. It will not renew.',
            $user->premium_until?->isFuture() && $user->free_support_months > 0 && ! $user->subscribed(User::SUPPORTER_SUBSCRIPTION) => 'Free membership until '.$user->premium_until->format('j F Y').', for recruiting a supporter.',
            $user->premium_until?->isFuture() ?? false => 'Active. Renews automatically until you cancel.',
            $user->premium_active => 'Complimentary membership.',
            $user->premium_until !== null => 'Your membership ended on '.$user->premium_until->format('j F Y').'. Everything you received is still yours.',
            default => 'You are not a supporter yet.',
        };
    }

    /**
     * The next rewards on the monthly track, for a supporter still working through it.
     *
     * @return Collection<int, PremiumCosmetic>
     */
    #[Computed]
    public function nextRewards(): Collection
    {
        $user = $this->user();

        if (! $user->hasPremiumEntitlement()) {
            return collect();
        }

        $upcoming = PremiumCosmetic::query()
            ->forSupporters()
            ->where('lifetime_only', false)
            ->where('months_required', '>', $user->monthsOfSupport())
            ->orderBy('months_required')
            ->get();

        return $upcoming->where('months_required', $upcoming->first()?->months_required)->values();
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
