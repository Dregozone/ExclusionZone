<?php

use App\Models\User;

test('the web app manifest is served with what browsers need to install the app', function () {
    $path = public_path('manifest.webmanifest');

    expect($path)->toBeFile();

    $manifest = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest)
        ->name->toBe('Exclusion Zone')
        ->start_url->toBe('/dashboard')
        ->display->toBe('standalone')
        ->theme_color->toBe('#0c1315');

    $iconSizes = collect($manifest['icons'])->pluck('sizes');

    expect($iconSizes)->toContain('192x192', '512x512');

    foreach ($manifest['icons'] as $icon) {
        expect(public_path(ltrim($icon['src'], '/')))->toBeFile();
    }

    expect(collect($manifest['icons'])->pluck('purpose'))->toContain('maskable');
});

test('every page links the manifest', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false);
});

test('the service worker never caches pages or game posts', function () {
    $worker = file_get_contents(public_path('sw.js'));

    expect($worker)
        ->toContain("request.method !== 'GET'")
        ->toContain('caches.match(OFFLINE_URL)')
        ->not->toContain('cache.put(request, response)');

    expect(public_path('offline.html'))->toBeFile();
    expect(file_get_contents(public_path('offline.html')))->toContain("You're offline", 'Your survivor keeps working');
});
