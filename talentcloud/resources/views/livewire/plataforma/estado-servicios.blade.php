{{-- «Estado de los servicios»: los tres microservicios de la Unidad II (solo admin SaaS). --}}
<x-ui.card elev="sm" class="!bg-white" kicker="Estado de los servicios">
    <ul class="m-0 grid list-none gap-3 p-0">
        @foreach ($servicios as $servicio)
            <li class="grid gap-1 border-b border-divider pb-3" wire:key="servicio-{{ $loop->index }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="flex items-center gap-2 text-14 font-semibold text-ink">
                        <x-ui.icon :name="$servicio->enLinea && ! $servicio->degradado ? 'check-circle' : 'warning-circle'" class="shrink-0 {{ $servicio->enLinea && ! $servicio->degradado ? 'text-accent-700' : 'text-neutral-700' }}" />
                        {{ $servicio->nombre }}
                    </span>
                    @if (! $servicio->enLinea)
                        <x-ui.tag tone="outline">Sin respuesta</x-ui.tag>
                    @elseif ($servicio->degradado)
                        <x-ui.tag tone="accent-2">Degradado</x-ui.tag>
                    @else
                        <x-ui.tag tone="accent">En línea</x-ui.tag>
                    @endif
                </div>
                <p class="m-0 text-13 text-neutral-700">{{ $servicio->funcion }}</p>
                <p class="m-0 text-12 tabular-nums text-neutral-700">
                    @if ($servicio->enLinea)
                        Versión {{ $servicio->version ?? '—' }}@if ($servicio->milisegundos !== null) · {{ $servicio->milisegundos }} ms @endif
                    @else
                        No respondió en 2 s. {{ $servicio->respaldo }}
                    @endif
                    @if ($servicio->degradado)
                        Responde, pero no llega al servicio de análisis.
                    @endif
                    @unless ($servicio->habilitado)
                        <span class="block">La aplicación no lo usa (desactivado en la configuración).</span>
                    @endunless
                </p>
            </li>
        @endforeach
    </ul>
    <p class="m-0 text-13 text-neutral-800">
        @if ($conRespaldo === null)
            La IA está apagada: el matching usa el análisis básico a propósito.
        @elseif ($conRespaldo === 0)
            Ninguna postulación de los últimos {{ $dias }} días necesitó el análisis básico.
        @else
            {{ number_format($conRespaldo, 0, ',', ' ') }} {{ $conRespaldo === 1 ? 'postulación' : 'postulaciones' }} de los últimos {{ $dias }} días {{ $conRespaldo === 1 ? 'usó' : 'usaron' }} el análisis básico porque la IA no respondió.
        @endif
    </p>
    <x-ui.button size="sm" wire:click="comprobar">Comprobar de nuevo</x-ui.button>
</x-ui.card>
