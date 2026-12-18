@props([
    'user' => null,
    'fallback' => 'Unknown',
])
{{-- A survivor's name, after their crew tag when the crew was eager loaded. With premium profile flair equipped the name is wrapped in the flair's style; otherwise it's the bare name. --}}
@php($flair = $user?->equippedCosmetic('profileFlair'))
@php($name = e($user?->name ?? $fallback))
@php($crewTag = $user?->relationLoaded('crewMembership') ? $user->crewMembership?->crew?->tag : null)
{!! $crewTag ? '<span class="font-mono text-violet-300" title="'.e($user->crewMembership->crew->name).'" data-test="crew-tag">['.e($crewTag).']</span> ' : '' !!}{!! $flair ? '<span '.$attributes->class(['ez-flair', 'ez-flair-'.$flair->styleKey()])->merge(['data-flair' => $flair->styleKey(), 'title' => $flair->name]).'>'.$name.'</span>' : $name !!}