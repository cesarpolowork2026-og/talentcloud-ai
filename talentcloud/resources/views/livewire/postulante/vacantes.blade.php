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
            {{-- Progreso del cálculo: cuántas vacantes ya comparó, para que se note que avanza (y no que se trabó). --}}
            @php($listos = max(0, $totalEncajes - $pendientes))
            <div class="ia-bloque mb-5 !gap-2" role="status">
                <p class="m-0 flex items-center gap-2 text-14 text-neutral-800">
                    <x-ui.icon name="sparkle" :size="18" class="shrink-0 text-ia-700" />
                    <span>La IA ya comparó tu CV con <strong class="tabular">{{ $listos }} de {{ $totalEncajes }}</strong> vacantes. Mientras tanto, cada tarjeta muestra qué requisitos menciona tu CV; la página se actualiza sola.</span>
                </p>
                <div class="barra-encaje barra-calculando" aria-hidden="true">
                    <span style="background: var(--color-ia-500); width: {{ $totalEncajes > 0 ? round($listos * 100 / $totalEncajes) : 0 }}%"></span>
                </div>
            </div>
        @endif

        @if ($recomendadas->isNotEmpty())
            <section class="mb-6" aria-labelledby="recomendadas-titulo">
                <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 id="recomendadas-titulo" class="m-0 text-18">Recomendadas para ti</h2>
                        <p class="m-0 text-13 text-neutral-700">Las vacantes donde mejor encaja tu CV y a las que aún no postulaste.</p>
                    </div>
                    {{-- «Elegidas con IA» solo cuando la IA calculó las tres; antes se eligen por lo que nombra el CV. --}}
                    @if ($recomendadas->every(fn ($v) => ($encajes[$v->id] ?? null)?->conIa()))
                        <x-ui.ia-sello>Elegidas con IA</x-ui.ia-sello>
                    @else
                        <span class="text-12 text-neutral-700">Según lo que nombra tu CV</span>
                    @endif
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
                    <span class="text-12 text-neutral-700">Según tu CV</span>
                </div>
                <p class="m-0 text-14 text-neutral-800">Estas competencias se piden en varias vacantes donde ya encajas en parte y no aparecen en tu CV:</p>
                <ul class="m-0 flex list-none flex-wrap gap-2 p-0">
                    @foreach ($brechas as $brecha)
                        <li><x-ui.tag tone="ia">{{ $brecha['competencia'] }} · {{ $brecha['vacantes'] }} vacantes</x-ui.tag></li>
                    @endforeach
                </ul>
                <p class="m-0 text-13 text-neutral-700">Si ya las tienes, menciónalas en tu CV con un ejemplo concreto; si no, son buenas candidatas para aprender. <a href="{{ route('postulante.postulaciones') }}" wire:navigate>Actualizar mi CV</a></p>
            </section>
        @endif
    @endif

    {{-- La lista completa es otra sección: título propio y una línea que la separa de las sugerencias de arriba. --}}
    <div @class(['mb-4', 'mt-8 border-t border-neutral-200 pt-6' => $conCv && ($recomendadas->isNotEmpty() || $brechas !== [])])>
        <h2 id="todas-titulo" class="m-0 text-18">Todas las vacantes</h2>
        <p class="m-0 text-13 text-neutral-700" role="status">
            {{ $filas->total() }} {{ $filas->total() === 1 ? 'vacante abierta' : 'vacantes abiertas' }}{{ $this->hayFiltros() ? ' con esos filtros' : '' }}.
            @if ($conCv)
                El encaje es una guía para elegir: nunca te impide postular y la empresa revisa cada postulación.
            @endif
        </p>
    </div>

    {{-- Filtros en un solo panel: buscar y ordenar arriba; modalidad, lugar, jornada y «cumplo lo obligatorio» abajo, cada uno con su etiqueta visible. --}}
    <section class="filtros-panel mb-5" aria-label="Buscar y filtrar vacantes">
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex min-w-[240px] flex-1 flex-col gap-1">
                <label for="vacantes-buscar" class="filtros-etiqueta">Buscar</label>
                <div class="relative">
                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-neutral-600" aria-hidden="true"><x-ui.icon name="magnifying-glass" :size="18" /></span>
                    <x-ui.input type="search" id="vacantes-buscar" class="w-full pl-10" placeholder="Puesto, empresa o ciudad…" wire:model.live.debounce.300ms="busqueda" />
                </div>
            </div>
            <div class="flex flex-col gap-1">
                <label for="vacantes-ordenar" class="filtros-etiqueta">Ordenar por</label>
                <x-ui.select wire:model.live="ordenar" id="vacantes-ordenar" class="w-auto" :options="$conCv ? $ordenes : array_diff_key($ordenes, ['compatibles' => true])" />
            </div>
        </div>

        <div class="mt-4 flex flex-wrap items-end gap-x-5 gap-y-3 border-t border-neutral-200 pt-4">
            <fieldset class="m-0 flex min-w-0 flex-col gap-1 border-0 p-0">
                <legend class="filtros-etiqueta mb-1 p-0">Modalidad</legend>
                <div class="seg">
                    @foreach (['' => 'Todas'] + $modalidades as $valor => $etiqueta)
                        <label class="seg-opt">
                            <input type="radio" name="vacantes-modalidad" value="{{ $valor }}" wire:model.live="estado">{{ $etiqueta }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="flex flex-col gap-1">
                <label for="vacantes-lugar" class="filtros-etiqueta">Lugar</label>
                <x-ui.select wire:model.live="lugar" id="vacantes-lugar" class="w-auto" :options="$lugares" placeholder="Cualquier lugar" />
            </div>
            <div class="flex flex-col gap-1">
                <label for="vacantes-jornada" class="filtros-etiqueta">Jornada</label>
                <x-ui.select wire:model.live="jornada" id="vacantes-jornada" class="w-auto" :options="$jornadas" placeholder="Cualquier jornada" />
            </div>
            @if ($conCv)
                <label class="filtro-interruptor" for="vacantes-compatibles">
                    <input type="checkbox" role="switch" id="vacantes-compatibles" wire:model.live="soloCompatibles">
                    <span class="filtro-interruptor-pista" aria-hidden="true"></span>
                    <span>Solo donde cumplo lo obligatorio</span>
                </label>
            @endif
            @if ($this->hayFiltros())
                <button type="button" wire:click="limpiarFiltros" class="ml-auto inline-flex items-center gap-1 self-center text-14 text-neutral-700 underline hover:text-accent-700">
                    <x-ui.icon name="x" :size="14" /> Quitar filtros
                </button>
            @endif
        </div>
    </section>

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
