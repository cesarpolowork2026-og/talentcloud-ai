{{-- Puesta en marcha de la cuenta de empresa: se ve en el dashboard hasta completar los tres pasos (se marcan solos). --}}
@props(['pasos'])

@php
    $hechos = count(array_filter(array_column($pasos, 'hecho')));
    $siguiente = collect($pasos)->firstWhere('hecho', false);
@endphp

<section class="card mb-6 !gap-4" aria-labelledby="primeros-pasos-titulo">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 id="primeros-pasos-titulo" class="m-0 text-16">Pon en marcha tu cuenta</h2>
            <p class="m-0 mt-1 text-14 text-neutral-700">{{ $hechos }} de {{ count($pasos) }} pasos listos. Cada uno se marca solo cuando lo haces.</p>
        </div>
        <div class="barra-encaje w-[180px] max-w-full" role="progressbar" aria-label="Avance de la puesta en marcha" aria-valuemin="0" aria-valuemax="{{ count($pasos) }}" aria-valuenow="{{ $hechos }}">
            <span style="width: {{ round($hechos / max(count($pasos), 1) * 100) }}%"></span>
        </div>
    </div>

    <ol class="m-0 grid list-none gap-3 p-0 md:grid-cols-3">
        @foreach ($pasos as $paso)
            <li @class(['flex items-start gap-3 rounded-sm border p-3', 'border-divider bg-neutral-100' => $paso['hecho'], 'border-accent-700' => ! $paso['hecho'] && $paso === $siguiente, 'border-divider' => ! $paso['hecho'] && $paso !== $siguiente]) wire:key="primer-paso-{{ $paso['clave'] }}">
                <x-ui.icon :name="$paso['hecho'] ? 'check-circle' : 'circle'" :size="20" @class(['mt-0.5 shrink-0', 'text-exito-700' => $paso['hecho'], 'text-neutral-500' => ! $paso['hecho']]) />
                <div class="grid gap-1">
                    <span @class(['text-14 font-semibold', 'text-neutral-700 line-through' => $paso['hecho']])>
                        {{ $loop->iteration }}. {{ $paso['titulo'] }}
                        @if ($paso['hecho'])
                            <span class="sr-only">(listo)</span>
                        @endif
                    </span>
                    <span class="text-13 text-neutral-700">{{ $paso['descripcion'] }}</span>
                    @unless ($paso['hecho'])
                        <x-ui.button :variant="$paso === $siguiente ? 'primary' : 'secondary'" size="sm" :href="$paso['url']" wire:navigate class="mt-1 justify-self-start">{{ $paso['accion'] }}</x-ui.button>
                    @endunless
                </div>
            </li>
        @endforeach
    </ol>
</section>
