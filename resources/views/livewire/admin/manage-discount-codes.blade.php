<section class="w-full">
    <div class="mb-6">
        <p class="ez-label !text-amber-400">{{ __('Admin console') }}</p>
        <flux:heading size="xl" class="ez-display !text-4xl !font-normal sm:!text-5xl">{{ __('Discount Codes') }}</flux:heading>
        <flux:text class="mt-1">
            {{ __('For family, friends and sales. Survivors type a code when they sign up or pay, or open its link. A code can\'t be changed: stop it and make a new one.') }}
        </flux:text>
    </div>

    <form wire:submit="create" class="ez-panel mb-6 grid gap-4 p-4 sm:grid-cols-3 sm:items-start" data-test="create-discount-code">
        <flux:input wire:model="code" :label="__('Code')" placeholder="FAMILY50" class:input="uppercase" autocomplete="off" />
        <flux:input wire:model="note" :label="__('Who it\'s for (only admins see this)')" />
        <flux:input wire:model="percentOff" type="number" step="0.01" min="1" max="99" :label="__('Percent off')" />
        <flux:input wire:model="months" type="number" min="1" :label="__('Months the discount lasts')" :placeholder="__('For as long as they support')" />
        <flux:input wire:model="maxUses" type="number" min="1" :label="__('Most uses')" :placeholder="__('No limit')" />
        <flux:input wire:model="expiresOn" type="date" :label="__('Last day')" />
        <flux:checkbox.group wire:model="plans" :label="__('Discounted plans')" class="sm:col-span-2">
            @foreach (\App\SupporterPlan::cases() as $plan)
                <flux:checkbox value="{{ $plan->value }}" :label="$plan->label()" />
            @endforeach
        </flux:checkbox.group>
        <flux:button type="submit" variant="primary" class="sm:self-end">{{ __('Make code') }}</flux:button>
    </form>

    <div class="space-y-3">
        @forelse ($this->discountCodes as $discountCode)
            <div wire:key="discount-code-{{ $discountCode->id }}" class="ez-card p-4" data-test="discount-code">
                <div class="flex flex-wrap items-center gap-2">
                    <strong class="font-mono text-ez-ink">{{ $discountCode->code }}</strong>
                    <flux:badge size="sm" :color="$discountCode->isUsable() ? 'green' : 'zinc'">{{ $discountCode->isUsable() ? __('Working') : ($discountCode->stopped_at ? __('Stopped') : __('Ended')) }}</flux:badge>
                    <div class="ms-auto">
                        @if ($discountCode->stopped_at)
                            <flux:button size="sm" wire:click="restart({{ $discountCode->id }})">{{ __('Restart') }}</flux:button>
                        @else
                            <flux:button size="sm" wire:click="stop({{ $discountCode->id }})">{{ __('Stop') }}</flux:button>
                        @endif
                    </div>
                </div>
                <p class="mt-2 text-sm text-ez-ink">{{ $discountCode->offer() }}</p>
                <p class="mt-1 text-xs text-ez-muted">
                    Entered by {{ $discountCode->claims_count }}, paid by {{ $discountCode->payments_count }}@if ($discountCode->max_uses), {{ $discountCode->max_uses }} at most @endif
                    @if ($discountCode->expires_at) &middot; until {{ $discountCode->expires_at->timezone('Europe/London')->format('j M Y') }} @endif
                    @if ($discountCode->note) &middot; {{ $discountCode->note }} @endif
                </p>
                <p class="mt-1 select-all break-all text-xs text-ez-muted">{{ route('referral', ['code' => $discountCode->code]) }}</p>
            </div>
        @empty
            <flux:text>{{ __('No codes yet.') }}</flux:text>
        @endforelse
    </div>
</section>
