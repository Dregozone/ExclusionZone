<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                    </div>
                @endif
            </div>

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>

        <form wire:submit="updateDisplayTitle" class="my-6 w-full space-y-4" data-test="display-title-form">
            <flux:select wire:model="displayTitle" :label="__('Title')" :description="__('Shown beside your name on the radio and high scores. Earn titles by reaching Trained (10), Veteran (25) and Expert (50) in a skill, and from some achievements.')">
                <flux:select.option value="">{{ __('No title') }}</flux:select.option>
                @foreach ($this->earnedTitles as $earnedTitle)
                    <flux:select.option :value="$earnedTitle">{{ $earnedTitle }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:button type="submit">{{ __('Save title') }}</flux:button>
        </form>

        <div class="my-6 space-y-2" data-test="profile-privacy">
            <flux:checkbox wire:model.live="showCityOnProfile" :label="__('Show my current city on my survivor profile')" />
            <flux:text class="text-sm">
                {{ __('Off by default. Your profile never shows your email.') }}
                <flux:link :href="route('survivors.show', auth()->user())" wire:navigate>{{ __('View your profile') }}</flux:link>
            </flux:text>
        </div>

        <div class="my-6 space-y-2" data-test="duel-requests">
            <flux:checkbox wire:model.live="acceptsDuels" :label="__('Let other survivors challenge me to duels')" />
            <flux:text class="text-sm">{{ __('A duel only starts if you accept it. Turn this off to never receive requests.') }}</flux:text>
        </div>

        @if ($this->showDeleteUser)
            <livewire:settings.delete-user-form />
        @endif
    </x-settings.layout>
</section>
