{{-- Personas que la empresa ya conoce y que encajan con esta vacante aunque no postularon a ella. --}}
<div>
    @if ($sugeridos !== [] || $agregado)
        <section class="card card-ia mb-5 !gap-3" aria-labelledby="redescubrir-titulo">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="redescubrir-titulo" class="m-0 text-15">Redescubrir: personas de tu base que encajan</h2>
                <x-ui.ia-sello>Según su CV</x-ui.ia-sello>
            </div>
            <p class="m-0 text-13 text-neutral-700">Postularon antes a otras de tus vacantes (o tu equipo las registró) y su CV cubre lo que pide esta. Si las agregas, entran en «Postulado» y se les avisa.</p>

            @if ($agregado)
                <p class="m-0 text-14 text-exito-700" role="status">Agregaste a {{ $agregado }} a la vacante.</p>
            @endif
            @error('redescubrir')
                <p class="field-error m-0" role="alert">{{ $message }}</p>
            @enderror

            <ul class="m-0 grid list-none gap-2 p-0">
                @foreach ($sugeridos as $s)
                    <li class="flex flex-wrap items-center justify-between gap-3 border-t border-divider pt-2" wire:key="redescubrir-{{ $s['candidato']->id }}">
                        <div class="min-w-0">
                            <a href="{{ route('candidatos.show', $s['candidato']->id) }}" wire:navigate class="font-semibold">{{ $s['candidato']->nombre }}</a>
                            <span class="block text-13 text-neutral-700">
                                Cubre {{ $s['cobertura']->cubiertos() }} de {{ $s['cobertura']->total() }} requisitos{{ $s['cobertura']->obligatoriosFaltantes() === [] ? ', todo lo obligatorio' : '' }}
                                @if ($s['ultimo'])
                                    · antes: {{ $s['ultimo']->vacante?->titulo }} ({{ $s['ultimo']->estaRetirada() ? 'retirada' : mb_strtolower($s['ultimo']->etapa->etiqueta()) }})
                                @endif
                            </span>
                        </div>
                        <x-ui.button size="sm" variant="secondary" wire:click="agregar({{ $s['candidato']->id }})" wire:loading.attr="disabled">Agregar<span class="sr-only"> a {{ $s['candidato']->nombre }}</span></x-ui.button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
