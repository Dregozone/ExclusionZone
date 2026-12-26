<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading class="sr-only">{{ __('Recruit survivors') }}</flux:heading>

    <x-settings.layout :heading="__('Recruit survivors')" :subheading="__('Bring a friend into the Zone. You both get looks nobody can buy.')">
        <div class="space-y-6">
            <flux:input :label="__('Your link')" :value="$this->link" readonly copyable data-test="recruit-link" />

            <p class="text-sm leading-6 text-ez-muted">
                {{ __('Friends can also type your code when they sign up:') }}
                <strong class="select-all font-mono text-ez-ink">{{ auth()->user()->referral_code }}</strong>.
                {{ __('They get the Fresh Boots emote straight away, and the Vouched For flair for finishing their first day.') }}
            </p>

            <dl class="grid grid-cols-3 gap-2">
                @foreach ([__('Signed up') => $this->counts['signedUp'], __('Finished day one') => $this->counts['finished'], __('Supporters') => $this->counts['supporters']] as $label => $count)
                    <div wire:key="count-{{ $loop->index }}" class="ez-card flex flex-col justify-between p-3">
                        <dt class="text-xs text-ez-muted">{{ $label }}</dt>
                        <dd class="ez-numeral mt-1 text-3xl text-ez-ink">{{ $count }}</dd>
                    </div>
                @endforeach
            </dl>

            <div>
                <h2 class="ez-label !text-ez-signal">{{ __('What you earn') }}</h2>
                <ul class="mt-3 space-y-2">
                    @foreach ($this->rewards as $cosmetic)
                        @php($isOwned = in_array($cosmetic->id, $this->ownedIds, true))
                        <li wire:key="reward-{{ $cosmetic->id }}" class="ez-card flex items-center justify-between gap-3 p-3" data-test="recruit-reward-{{ $cosmetic->styleKey() }}">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-ez-ink">
                                    <span @class(["ez-flair-{$cosmetic->styleKey()}" => $cosmetic->cosmetic_type === 'profile_flair'])>{{ $cosmetic->name }}</span>
                                    <span class="ml-1 font-mono text-[10px] uppercase text-ez-muted">{{ Str::headline($cosmetic->cosmetic_type) }}</span>
                                </p>
                                <p class="text-xs leading-5 text-ez-muted">{{ $cosmetic->unlockLabel() }}{{ $cosmetic->recruiting_reward === 'paid' ? __(', plus a free month of membership each time') : '' }}</p>
                            </div>
                            <span @class(['shrink-0 font-mono text-[10px] uppercase', 'text-emerald-400' => $isOwned, 'text-ez-muted' => ! $isOwned])>{{ $isOwned ? __('Yours') : __('Locked') }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <p class="text-sm leading-6 text-ez-muted">
                {{ __('Rewards arrive once a day. A recruit counts once they confirm their email address and finish the first-day quests, and a payment counts after :days days. If you pay for a membership, a free month comes off your next bill. Up to :months free months a year.', ['days' => config('recruiting.refund_hold_days'), 'months' => config('recruiting.max_free_months_per_year')]) }}
            </p>
        </div>
    </x-settings.layout>
</section>
