{{--
    Experiencia mínima de la vacante frente a la del CV (App\Support\ExperienciaPedida). Solo informa: el símbolo
    acompaña al color (✓ cumple, ! no alcanza, ? sin cifra segura) y el texto dice siempre las dos cifras.
--}}
@props(['experiencia'])

@php
    /** @var \App\Support\ExperienciaPedida $experiencia */
    $simbolo = match ($experiencia->estado) {
        \App\Support\ExperienciaPedida::CUMPLE => '✓',
        \App\Support\ExperienciaPedida::POR_DEBAJO => '!',
        default => '?',
    };
    $clase = match ($experiencia->estado) {
        \App\Support\ExperienciaPedida::CUMPLE => 'bg-exito-100 text-exito-700',
        \App\Support\ExperienciaPedida::POR_DEBAJO => 'bg-aviso-100 text-aviso-800',
        default => 'bg-neutral-200 text-neutral-800',
    };
@endphp

<p {{ $attributes->class('m-0 flex items-start gap-2 text-14 text-neutral-800') }} data-experiencia="{{ $experiencia->estado }}">
    <span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-sm text-12 font-semibold {{ $clase }}" aria-hidden="true">{{ $simbolo }}</span>
    <span><span class="font-semibold">Experiencia:</span> {{ $experiencia->texto() }}</span>
</p>
