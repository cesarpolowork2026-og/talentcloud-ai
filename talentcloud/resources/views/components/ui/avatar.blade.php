{{--
    Avatar de una persona: su foto de perfil si la tiene; si no, la inicial sobre el tono de acento. Es decorativo (el
    nombre va al lado), así que la imagen lleva alt vacío. `tam` en px; el tamaño de la inicial, con una clase text-*.
--}}
@props(['usuario' => null, 'inicial' => '?', 'tam' => 26])

@php($url = $usuario?->urlDeFoto())

@if ($url)
    <img src="{{ $url }}" alt="" width="{{ $tam }}" height="{{ $tam }}" loading="lazy" decoding="async"
        {{ $attributes->class('shrink-0 rounded-full bg-neutral-100 object-cover') }} style="width: {{ $tam }}px; height: {{ $tam }}px">
@else
    <span {{ $attributes->class('flex shrink-0 items-center justify-center rounded-full bg-accent-100 font-semibold text-accent-700') }}
        style="width: {{ $tam }}px; height: {{ $tam }}px" aria-hidden="true">{{ $inicial }}</span>
@endif
