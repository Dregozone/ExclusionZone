<?php

use App\Actions\Supporter\StartSupporterCheckout;
use App\Models\PremiumCosmetic;
use App\Models\User;
use App\SupporterPlan;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Support the Zone')] class extends Component
{
    /**
     * What supporters receive, grouped by how it is earned, in the order it is earned.
     *
     * @return Collection<string, Collection<int, PremiumCosmetic>>
     */
    #[Computed]
    public function rewards(): Collection
    {
        return PremiumCosmetic::query()
            ->inSeason()
            ->orderBy('lifetime_only')
            ->orderBy('available_until')
            ->orderBy('months_required')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (PremiumCosmetic $cosmetic): string => $cosmetic->unlockLabel());
    }

    #[Computed]
    public function isOpen(): bool
    {
        return StartSupporterCheckout::isOpen();
    }

    /**
     * Why the visitor can't pick a plan, or null when they can.
     */
    public function unavailableReason(SupporterPlan $plan): ?string
    {
        $user = auth()->user();

        return match (true) {
            ! $this->isOpen => 'Opening soon',
            $user?->lifetime_supporter_at !== null => 'You support for life',
            $plan !== SupporterPlan::Lifetime && ($user?->subscribed(User::SUPPORTER_SUBSCRIPTION) ?? false) => 'You are a member',
            default => null,
        };
    }
};
?>

<div class="mx-auto w-full max-w-6xl space-y-10">
    <div>
        <p class="ez-label !text-ez-signal">Style, not strength</p>
        <flux:heading size="xl" level="1" class="ez-display mt-2 !text-5xl !font-normal sm:!text-7xl">Support the Zone</flux:heading>
        <flux:text class="mt-3 max-w-2xl">ExclusionZone is free to play and always will be. If you enjoy it, you can help pay for the servers and get outfits, themes, flair and radio emotes in return. Nothing here makes you stronger, faster or richer in the game.</flux:text>
    </div>

    <div class="grid gap-4 md:grid-cols-3">
        @foreach (SupporterPlan::cases() as $plan)
            @php($unavailable = $this->unavailableReason($plan))
            <section wire:key="plan-{{ $plan->value }}" class="ez-panel flex flex-col p-6" data-test="plan-{{ $plan->value }}">
                <h2 class="ez-label !text-ez-signal">{{ $plan->label() }}</h2>
                <p class="mt-3"><span class="ez-numeral text-6xl text-ez-ink">{{ $plan->price() }}</span> <span class="text-sm text-ez-muted">{{ $plan->billing() }}</span></p>
                <p class="mt-4 flex-1 text-sm leading-6 text-ez-muted">{{ $plan->description() }}</p>
                @if ($unavailable)
                    <flux:button class="mt-6 w-full" disabled>{{ $unavailable }}</flux:button>
                @elseif (auth()->guest())
                    <flux:button class="mt-6 w-full" variant="primary" :href="route('login')">Log in to support</flux:button>
                @else
                    <form method="POST" action="{{ route('supporters.checkout', $plan) }}" class="mt-6">
                        @csrf
                        <flux:button type="submit" variant="primary" class="w-full">Choose {{ Str::lower($plan->label()) }}</flux:button>
                    </form>
                @endif
            </section>
        @endforeach
    </div>

    <section>
        <h2 class="ez-display text-4xl text-ez-ink">What you unlock</h2>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-ez-muted">A yearly payment counts as 12 months of support and a lifetime payment opens the whole list, so both unlock every monthly reward at once.</p>
        <div class="mt-5 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($this->rewards as $label => $cosmetics)
                <div wire:key="rewards-{{ $loop->index }}" @class(['ez-card p-5', 'lg:row-span-5' => $loop->first])>
                    <h3 class="ez-label !text-amber-300">{{ $label }}</h3>
                    <ul class="mt-3 space-y-3">
                        @foreach ($cosmetics as $cosmetic)
                            <li>
                                <p class="text-sm font-medium text-ez-ink">
                                    <span @class(["ez-flair-{$cosmetic->styleKey()}" => $cosmetic->cosmetic_type === 'profile_flair'])>{{ $cosmetic->name }}</span>
                                    <span class="ml-1 font-mono text-[10px] uppercase text-ez-muted">{{ Str::headline($cosmetic->cosmetic_type) }}</span>
                                </p>
                                <p class="text-xs leading-5 text-ez-muted">{{ $cosmetic->isEmote() ? "* Sasha {$cosmetic->description} *" : $cosmetic->description }}</p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </section>

    <section class="max-w-3xl space-y-4 text-sm leading-6 text-ez-muted">
        <h2 class="ez-display text-4xl text-ez-ink">Good to know</h2>
        <p><strong class="text-ez-ink">Cancelling.</strong> Cancel any time from your supporter settings. You stay a member until the end of what you paid for.</p>
        <p><strong class="text-ez-ink">Afterwards.</strong> Everything you received stays yours to wear. You just stop receiving anything new until you come back, and the months you already supported still count. The one exception is a refunded lifetime payment, which takes back what it unlocked.</p>
        <p><strong class="text-ez-ink">Lifetime.</strong> One payment, with every later reward included, for as long as the game runs.</p>
        <p><strong class="text-ez-ink">Payments.</strong> Stripe takes the payment. We never see your card number.</p>
    </section>
</div>
