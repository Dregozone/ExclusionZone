<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main id="main-content" role="main">
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
