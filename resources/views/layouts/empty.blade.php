<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="ez-world ez-grain min-h-screen text-ez-ink antialiased">
        {{ $slot }}

        {{-- Toasts are drawn by Flux without a live region, so screen readers hear each one from here. --}}
        <div
            class="sr-only"
            role="status"
            aria-live="polite"
            aria-atomic="true"
            data-test="toast-announcer"
            x-data="{ message: '' }"
            x-on:toast-show.document="message = ''; $nextTick(() => message = [$event.detail.slots?.heading, $event.detail.slots?.text].filter(Boolean).join('. '))"
            x-text="message"
        ></div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
