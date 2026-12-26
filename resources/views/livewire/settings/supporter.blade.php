<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading class="sr-only">{{ __('Supporter settings') }}</flux:heading>

    <x-settings.layout :heading="__('Supporter')" :subheading="__('Your membership, payments and rewards')">
        <div class="space-y-4">
            @if ($this->isConfirming)
                <div class="ez-card p-4" role="status" wire:poll.3s data-test="supporter-confirming">
                    <p class="font-medium text-ez-ink">{{ __('Thank you! Waiting for the payment to be confirmed…') }}</p>
                    <p class="mt-1 text-sm text-ez-muted">{{ __('This usually takes a few seconds. You can leave this page; your rewards will arrive on their own.') }}</p>
                </div>
            @else
                <div class="ez-card p-4" data-test="supporter-status">
                    <p class="font-medium text-ez-ink">{{ $this->status }}</p>
                    @if ($this->nextRewards->isNotEmpty())
                        <p class="mt-1 text-sm text-ez-muted">
                            {{ __('Next reward at :months months of support:', ['months' => $this->nextRewards->first()->months_required]) }}
                            {{ $this->nextRewards->pluck('name')->join(', ', ' and ') }}.
                        </p>
                    @endif
                </div>
            @endif

            <div class="flex flex-wrap gap-3">
                @if (auth()->user()->hasStripeId())
                    <form method="POST" action="{{ route('supporter.portal') }}">
                        @csrf
                        <flux:button type="submit" variant="primary" data-test="supporter-portal">{{ __('Manage payments') }}</flux:button>
                    </form>
                @endif
                <flux:button :href="route('supporters')" wire:navigate>{{ __('See plans and rewards') }}</flux:button>
            </div>

            <p class="text-sm text-ez-muted">{{ __('Payments are handled by Stripe. We never see your card number. Change your card, download invoices or cancel under Manage payments. To move between monthly and yearly, cancel and pick the other plan when your membership ends; you can go lifetime at any time.') }}</p>
        </div>
    </x-settings.layout>
</section>
