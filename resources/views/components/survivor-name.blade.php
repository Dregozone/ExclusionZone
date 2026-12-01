@props([
    'user' => null,
    'fallback' => 'Unknown',
])
{{-- A survivor's name. With premium profile flair equipped it's wrapped in the flair's style; otherwise it's the bare name. --}}
@php($flair = $user?->equippedCosmetic('profileFlair'))
@php($name = e($user?->name ?? $fallback))
{!! $flair ? '<span '.$attributes->class(['ez-flair', 'ez-flair-'.$flair->styleKey()])->merge(['data-flair' => $flair->styleKey(), 'title' => $flair->name]).'>'.$name.'</span>' : $name !!}