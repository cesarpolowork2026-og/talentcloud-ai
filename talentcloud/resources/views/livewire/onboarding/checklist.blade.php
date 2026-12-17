{{-- Onboarding del prototipo (TalentCloud App.dc.html, isOnboarding). --}}
<div class="max-w-[640px]">
    <x-ui.se-actualiza />
    <h1 class="mb-1 text-30">Bienvenido a TalentCloud</h1>
    <p class="mb-3 text-15 text-neutral-700">Configuremos {{ $empresa->nombre }} en {{ count($pasos) }} pasos.</p>
    @if ($empresa->enPrueba())
        {{-- Sin esto, la empresa nueva no sabe que tiene el plan de prueba ni hasta cuándo. --}}
        <p class="mb-3 text-14 text-neutral-800" data-prueba>
            Tienes el plan <strong class="font-semibold">{{ \App\Enums\PlanEmpresa::PLAN_DE_PRUEBA->etiqueta() }}</strong> de prueba, gratis, hasta el {{ \App\Support\Formato::fechaLarga($empresa->prueba_hasta) }}. Al terminar sigues en el plan Gratis y conservas todo lo creado.
        </p>
    @endif
    <p class="mb-4 text-13 text-neutral-600">{{ $completados }} de {{ count($pasos) }} completadas</p>

    <div class="grid gap-3">
        @foreach ($pasos as $paso)
            <x-ui.card class="!flex-row flex-wrap items-center justify-between !gap-3" wire:key="paso-{{ $paso['clave'] }}">
                <div class="flex items-center gap-3">
                    <x-ui.icon name="check-circle" :size="20" @class(['text-accent' => $paso['hecho'], 'text-neutral-300' => ! $paso['hecho']]) />
                    <div>
                        <div class="text-15 font-semibold">
                            {{ $paso['titulo'] }}
                            @if ($paso['hecho'])
                                <span class="sr-only">(completado)</span>
                            @endif
                        </div>
                        <div class="text-13 text-neutral-600">{{ $paso['descripcion'] }}</div>
                    </div>
                </div>
                <x-ui.button :href="$paso['hecho'] ? $paso['urlHecho'] : $paso['url']" wire:navigate>
                    {{ $paso['hecho'] ? 'Ver' : $paso['accion'] }}
                </x-ui.button>
            </x-ui.card>
        @endforeach
    </div>

    @if ($terminado)
        {{-- Ya no hay nada que saltar: cierre y salida al trabajo diario. --}}
        <p class="mb-0 mt-4 text-15" role="status">¡Listo! {{ $empresa->nombre }} ya está configurada.</p>
        <a href="{{ route('dashboard') }}" wire:navigate class="mt-2 inline-block text-14">Ir al dashboard →</a>
    @else
        <a href="{{ route('dashboard') }}" wire:navigate class="mt-4 inline-block text-14">Saltar por ahora →</a>
    @endif
</div>
