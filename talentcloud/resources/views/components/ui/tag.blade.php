{{-- Etiqueta (.tag). tone: accent | accent-2 (urgente) | neutral | outline | ia | exito | aviso --}}
@props(['tone' => 'neutral'])

@php
    // Nombres completos: Tailwind solo genera las clases que encuentra escritas literalmente.
    $toneClass = match ($tone) {
        'accent' => 'tag-accent',
        'accent-2' => 'tag-accent-2',
        'outline' => 'tag-outline',
        'ia' => 'tag-ia',
        'exito' => 'tag-exito',
        'aviso' => 'tag-aviso',
        default => 'tag-neutral',
    };
@endphp

<span {{ $attributes->class(['tag', $toneClass]) }}>{{ $slot }}</span>
