{{--
    Sello «IA»: marca lo que calcula, sugiere o resume la IA (violeta, solo para eso).
    El texto por defecto es «IA»; con slot se puede decir más («Ordenado por la IA»).
--}}
<span {{ $attributes->class(['ia-sello']) }}>
    <x-ui.icon name="sparkle" :size="14" />
    @if ($slot->isEmpty())
        IA
    @else
        {{ $slot }}
    @endif
</span>
