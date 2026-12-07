{{-- "Vacantes" del postulante: ofertas abiertas de todas las empresas, con filtros y compatibilidad con su CV (ampliación sobre el prototipo). --}}
@use('App\Enums\EstadoProcesamientoCv')
<div>
    <x-ui.se-actualiza />
    <x-ui.page-header title="Vacantes" subtitle="Ofertas abiertas de las empresas en TalentCloud. Postula con tu CV en un clic." compact />

    {{-- Sin CV listo no hay encaje que mostrar: se explica qué hará la IA con él y dónde subirlo. --}}
    @if (! $conCv)
        <div class="ia-bloque mb-6" role="note">
            <p class="ia-bloque-titulo m-0"><x-ui.icon name="sparkle" :size="18" /> Descubre dónde encajas</p>
            @if ($cv?->estado_procesamiento === EstadoProcesamientoCv::Pendiente || $cv?->estado_procesamiento === EstadoProcesamientoCv::Procesando)
                <p class="m-0 text-14 text-neutral-800">Tu CV se está procesando. En unos segundos la IA lo comparará con cada vacante y te dirá en cuáles encajas mejor.</p>
            @else
                <p class="m-0 text-14 text-neutral-800">Sube tu CV y la IA lo comparará con cada vacante: verás tu encaje, qué requisitos cumples (con la frase de tu CV que lo respalda) y qué te falta. Tú decides a cuáles postular.</p>
                <div><x-ui.button variant="primary" :href="route('postulante.postulaciones')" wire:navigate>Subir mi CV</x-ui.button></div>
            @endif
        </div>
    @else
        @if ($calculando)
            <p class="ia-bloque mb-5 !flex-row items-center !gap-2 text-14 text-neutral-800" role="status">
                <x-ui.icon name="sparkle" :size="18" class="text-ia-700" />
                <span>La IA está comparando tu CV con {{ $pendientes === 1 ? '1 vacante' : $pendientes.' vacantes' }}. Mientras tanto ves lo que tu CV nombra; la página se actualiza sola.</span>
            </p>
        @endif

        @if ($recomendadas->isNotEmpty())
            <section class="mb-6" aria-labelledby="recomendadas-titulo">
                <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 id="recomendadas-titulo" class="m-0 text-18">Recomendadas para ti</h2>
                        <p class="m-0 text-13 text-neutral-700">Las vacantes donde mejor encaja tu CV y a las que aún no postulaste.</p>
                    </div>
                    <x-ui.ia-sello>Elegidas con IA</x-ui.ia-sello>
                </div>
                <div class="grid gap-4" style="grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));">
                    @foreach ($recomendadas as $vacante)
                        <x-vacantes.tarjeta-publica titulo="h3" :vacante="$vacante" :href="route('postulante.vacantes.show', $vacante->id)" :cobertura="$coberturas[$vacante->id] ?? null" :encaje="$encajes[$vacante->id] ?? null" class="card-ia" wire:key="recomendada-{{ $vacante->id }}">
                            <x-ui.button variant="primary" size="sm" :href="route('postulante.vacantes.show', $vacante->id)" wire:navigate aria-label="Ver y postular a {{ $vacante->titulo }}">Ver y postular</x-ui.button>
                        </x-vacantes.tarjeta-publica>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Qué le abriría más puertas: lo que más se repite entre lo que le falta en las vacantes donde ya encaja en parte. --}}
        @if ($brechas !== [])
            <section class="card mb-6 !bg-white" aria-labelledby="brechas-titulo">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="brechas-titulo" class="m-0 text-16">Para abrir más puertas</h2>
                    <x-ui.ia-sello>Según tu CV</x-ui.ia-sello>
                </div>
                <p class="m-0 text-14 text-neutral-800">Estas competencias se piden en varias vacantes donde ya encajas en parte y la IA no las encontró en tu CV:</p>
                <ul class="m-0 flex list-none flex-wrap gap-2 p-0">
                    @foreach ($brechas as $brecha)
                        <li><x-ui.tag tone="ia">{{ $brecha['competencia'] }} · {{ $brecha['vacantes'] }} vacantes</x-ui.tag></li>
                    @endforeach
                </ul>
                <p class="m-0 text-13 text-neutral-700">Si ya las tienes, menciónalas en tu CV con un ejemplo concreto; si no, son buenas candidatas para aprender. <a href="{{ route('postulante.postulaciones') }}" wire:navigate>Actualizar mi CV</a></p>
            </section>
        @endif
    @endif

    <x-ui.listado-controles
        placeholder="Puesto, empresa o ciudad…"
        :estados="$modalidades"
        :estado-actual="$estado"
        etiqueta-estados="Filtrar por modalidad"
    />

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <label class="sr-only" for="vacantes-ordenar">Ordenar por</label>
        <x-ui.select wire:model.live="ordenar" id="vacantes-ordenar" class="w-auto" :options="$conCv ? $ordenes : array_diff_key($ordenes, ['compatibles' => true])" />
        <label class="sr-only" for="vacantes-lugar">Lugar</label>
        <x-ui.select wire:model.live="lugar" id="vacantes-lugar" class="w-auto" :options="$lugares" placeholder="Cualquier lugar" />
        <label class="sr-only" for="vacantes-jornada">Jornada</label>
        <x-ui.select wire:model.live="jornada" id="vacantes-jornada" class="w-auto" :options="$jornadas" placeholder="Cualquier jornada" />
        @if ($conCv)
            <x-ui.checkbox wire:model.live="soloCompatibles" id="vacantes-compatibles">Solo donde cumplo lo obligatorio</x-ui.checkbox>
        @endif
        @if ($this->hayFiltros())
            <button type="button" wire:click="limpiarFiltros" class="text-14 text-neutral-700 underline hover:text-accent-700">Quitar filtros</button>
        @endif
    </div>

    <p class="-mt-1 mb-4 text-13 text-neutral-700" role="status">
        {{ $filas->total() }} {{ $filas->total() === 1 ? 'vacante abierta' : 'vacantes abiertas' }}{{ $this->hayFiltros() ? ' con esos filtros' : '' }}.
        @if ($conCv)
            La IA compara cada requisito con lo que dice tu CV y te muestra la evidencia: es una guía para elegir, nunca te impide postular; la empresa revisa cada postulación y decide.
        @endif
    </p>

    <x-ui.actualizable target="busqueda,filtrarEstado,ordenar,lugar,jornada,soloCompatibles,limpiarFiltros,gotoPage,nextPage,previousPage">
        @if ($filas->isEmpty())
            <x-ui.empty-state icon="briefcase" :message="$this->hayFiltros() ? 'No hay vacantes abiertas con esos filtros.' : 'Todavía no hay vacantes abiertas. Vuelve pronto.'" />
        @else
            <div class="grid gap-4" style="grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));">
                @foreach ($filas as $vacante)
                    <x-vacantes.tarjeta-publica :vacante="$vacante" :href="route('postulante.vacantes.show', $vacante->id)" :cobertura="$coberturas[$vacante->id] ?? null" :encaje="$encajes[$vacante->id] ?? null" wire:key="vacante-{{ $vacante->id }}">
                        @if (($postuladas[$vacante->id] ?? null) === true)
                            <x-ui.tag tone="outline">Retiraste tu postulación</x-ui.tag>
                        @elseif (array_key_exists($vacante->id, $postuladas))
                            <x-ui.tag tone="accent">Ya postulaste</x-ui.tag>
                        @else
                            <x-ui.button size="sm" :href="route('postulante.vacantes.show', $vacante->id)" wire:navigate aria-label="Ver y postular a {{ $vacante->titulo }}">Ver y postular</x-ui.button>
                        @endif
                    </x-vacantes.tarjeta-publica>
                @endforeach
            </div>

            {{ $filas->links() }}
        @endif
    </x-ui.actualizable>
</div>
