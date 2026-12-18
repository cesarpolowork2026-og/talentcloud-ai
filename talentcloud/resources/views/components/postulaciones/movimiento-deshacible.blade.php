{{--
    El último cambio de etapa, con «Deshacer» mientras el aviso al candidato no sale (DeshaceMovimiento).
    Dice qué se movió y qué sabrá el candidato; desaparece solo al vencer el plazo.
--}}
@props(['movimiento'])

@if ($movimiento)
    @php($hasta = \Illuminate\Support\Carbon::parse($movimiento['hasta']))
    <div
        {{ $attributes->class('card !flex-row flex-wrap items-center justify-between !gap-3 !p-3') }}
        role="status"
        data-movimiento
        wire:key="movimiento-{{ $movimiento['postulacion'] }}-{{ $movimiento['hacia'] }}"
        x-data
        x-init="setTimeout(() => $el.remove(), {{ max(0, (int) now()->diffInMilliseconds($hasta, false)) }})"
    >
        <p class="m-0 text-14 text-neutral-800">
            <strong class="font-semibold">{{ $movimiento['nombre'] }}</strong> pasó a «{{ \App\Enums\EtapaPostulacion::from($movimiento['hacia'])->etiqueta() }}».
            <span class="text-neutral-700">{{ $movimiento['aviso'] }}</span>
        </p>
        <div class="flex items-center gap-2">
            <x-ui.button size="sm" wire:click="deshacerMovimiento">Deshacer</x-ui.button>
            <x-ui.button size="sm" variant="ghost" wire:click="cerrarAvisoDeMovimiento" aria-label="Cerrar este aviso">✕</x-ui.button>
        </div>
    </div>
@endif
