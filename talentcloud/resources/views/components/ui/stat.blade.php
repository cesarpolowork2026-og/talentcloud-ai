{{--
    Indicador del dashboard: etiqueta, cifra grande y, opcional, una línea de detalle.
    highlight: cifra en accent-700. tono: null | urgente | ia (fondo con significado fijo).
    Con una acción (wire:click / x-on:click) es un <button>: se abre también con el teclado (WCAG 2.1.1).
--}}
@props(['label', 'value', 'highlight' => false, 'tono' => null, 'detalle' => null])

@php($accionable = $attributes->has('wire:click') || $attributes->has('x-on:click'))

<{{ $accionable ? 'button' : 'div' }}
    @if ($accionable) type="button" @endif
    {{ $attributes->class([
        'card',
        'tarjeta-clicable text-left' => $accionable,
        match ($tono) {
            'urgente' => 'card-urgente',
            'ia' => 'card-ia',
            default => null,
        },
    ]) }}
>
    <span class="card-kicker block">{{ $label }}</span>
    <span @class([
        'mt-1 block font-heading text-32 font-bold leading-none tabular-nums',
        'text-accent-700' => $highlight && ! $tono,
        'text-accent-2-800' => $tono === 'urgente',
        'text-ia-800' => $tono === 'ia',
    ])>{{ $value }}</span>
    @if ($detalle)
        <span class="mt-1 block text-13 text-neutral-700">{{ $detalle }}</span>
    @endif
</{{ $accionable ? 'button' : 'div' }}>
