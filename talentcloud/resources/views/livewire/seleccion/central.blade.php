{{-- «Selección»: Kanban del prototipo (TalentCloud App.dc.html, isKanban) + ranking por coincidencia de la misma vacante. --}}
@use('App\Enums\EtapaPostulacion')
@use('App\Enums\NivelCoincidencia')
<div wire:poll.15s.visible="revisarCambios">
    @if (! $vacante)
        <x-ui.page-header title="Selección" subtitle="Seguimiento de postulaciones por vacante." />
        <x-ui.empty-state ilustracion="primera-vacante" titulo="Aún no hay nada que seleccionar" message="Cuando tengas una vacante abierta, aquí verás a sus postulantes en el tablero, de «Postulado» a «Contratado».">
            @can('create', App\Models\Vacante::class)
                <x-ui.button variant="primary" :href="route('vacantes.index', ['nueva' => 1])" wire:navigate class="mt-4">Crear una vacante</x-ui.button>
            @else
                <x-ui.button :href="route('vacantes.index')" wire:navigate class="mt-4">Ir a Vacantes</x-ui.button>
            @endcan
        </x-ui.empty-state>
    @else
        <x-ui.page-header :title="'Selección · '.$vacante->titulo" :subtitle="$vacante->empresa?->nombre.' — '.$activas.' '.($activas === 1 ? 'postulación activa' : 'postulaciones activas').'.'" compact>
            <x-slot:breadcrumbs>
                <x-ui.breadcrumb :items="[['label' => 'Vacantes', 'href' => route('vacantes.index')], ['label' => $vacante->titulo, 'href' => route('vacantes.show', $vacante)], ['label' => 'Selección']]" />
            </x-slot:breadcrumbs>
            @if ($hayOtrasVacantes)
                <x-slot:actions>
                    <label for="seleccion-vacante" class="sr-only">Cambiar de vacante</label>
                    <x-ui.buscador
                        id="seleccion-vacante"
                        metodo="buscarVacantes"
                        :etiqueta="App\Support\Formato::vacante($vacante)"
                        placeholder="Buscar otra vacante…"
                        class="w-[280px] max-w-full"
                        x-on:elegido="Livewire.navigate('{{ url('seleccion') }}/' + $event.detail.id + '?vista={{ $vista }}')"
                    />

                </x-slot:actions>
            @endif
        </x-ui.page-header>

        {{-- Buscar, vista y filtros en una sola barra: el tablero empieza antes (antes eran tres filas). --}}
        <div class="-mt-2 mb-4 flex flex-wrap items-center gap-x-6 gap-y-3">
            <label for="buscar-postulante" class="sr-only">Buscar postulante en esta vacante</label>
            <x-ui.input type="search" id="buscar-postulante" wire:model.live.debounce.300ms="buscarPostulante" placeholder="Buscar postulante por nombre o correo…" class="w-[300px] max-w-full" autocomplete="off" />
            <div class="flex items-center gap-3">
                <span id="seleccion-vista" class="text-13 text-neutral-700">Ver como</span>
                <x-ui.seg labelledby="seleccion-vista">
                    <x-ui.seg-option name="vista" value="tablero" wire:model.live="vista">Tablero</x-ui.seg-option>
                    <x-ui.seg-option name="vista" value="ranking" wire:model.live="vista">Ranking por encaje</x-ui.seg-option>
                </x-ui.seg>
            </div>
            <x-ui.checkbox wire:model.live="aCiegas" id="seleccion-ciegas" name="aCiegas">A ciegas (ocultar nombres)</x-ui.checkbox>
            @if ($vista === 'ranking')
                <x-ui.checkbox wire:model.live="verDescartados" id="seleccion-descartados" name="verDescartados">Incluir descartados</x-ui.checkbox>
            @endif
            @php
                // Lo que separa a quienes «cumplen»: lo obligatorio (siempre) o los criterios que marcó el reclutador.
                $loPedido = $criteriosPropios ? 'los criterios marcados' : 'lo obligatorio';
                $lesFalta = $criteriosPropios ? 'les falta algún criterio' : 'les falta algo obligatorio';
            @endphp
            {{-- Los filtros que ponen las cifras del recuadro de la IA, siempre a la vista y fáciles de quitar (también con una búsqueda, que oculta el recuadro). --}}
            @if ($grupo !== '')
                <button type="button" class="tag tag-outline inline-flex items-center gap-1" wire:click="alternarGrupo('{{ $grupo }}')">
                    {{ $grupo === 'cumplen' ? 'Solo quienes cumplen '.$loPedido : 'Solo a quienes '.$lesFalta }}
                    <x-ui.icon name="x" :size="12" /><span class="sr-only">(quitar este filtro)</span>
                </button>
            @endif
            @if ($vista === 'ranking' && $soloPorRevisar)
                <button type="button" class="tag tag-outline inline-flex items-center gap-1" wire:click="$set('soloPorRevisar', false)">
                    Solo Postulado y En revisión
                    <x-ui.icon name="x" :size="12" /><span class="sr-only">(quitar este filtro)</span>
                </button>
            @endif
            @if ($ocultas > 0)
                <span class="text-13 text-neutral-700" role="status">{{ $ocultas }} {{ $ocultas === 1 ? 'postulación oculta' : 'postulaciones ocultas' }} por el filtro.</span>
            @endif
        </div>

        @if (trim($buscarPostulante) !== '')
            @php
                $coinciden = $vista === 'ranking' ? $ranking->total() : collect($columnas)->sum('total');
            @endphp
            <p class="-mt-1 mb-4 flex flex-wrap items-center gap-3 text-14 text-neutral-700" role="status">
                {{ $coinciden === 0 ? 'Nadie coincide con «'.$buscarPostulante.'»' : $coinciden.' '.($coinciden === 1 ? 'postulación coincide' : 'postulaciones coinciden').' con «'.$buscarPostulante.'»' }}.
                <button type="button" wire:click="$set('buscarPostulante', '')" class="text-14 text-neutral-700 underline hover:text-accent-700">Ver todas</button>
            </p>
        @endif

        @error('tablero')
            <p class="field-error -mt-3 mb-4 text-14" role="alert">{{ $message }}</p>
        @enderror
        <x-postulaciones.movimiento-deshacible :movimiento="$this->movimientoDeshacible()" class="mb-4" />

        {{-- Cerrada = nadie la mueve; abierta pero sin edición (admin SaaS) ya lo dice el aviso de supervisión. --}}
        @if ($vacanteCerrada)
            <p class="-mt-3 mb-4 text-13 text-neutral-600">La vacante está cerrada: la selección es de solo lectura.</p>
        @elseif ($contratados > 0 && $puedeCerrar)
            <div class="card mb-4 !flex-row flex-wrap items-center justify-between gap-3 !py-3 text-14 lg:flex-nowrap" role="note">
                {{-- Ancho mínimo: en móvil el botón baja a su propia línea en vez de estrechar el texto a una columna. --}}
                <p class="m-0 flex min-w-[14rem] flex-1 items-start gap-2">
                    <x-ui.icon name="check-circle" :size="18" class="mt-0.5 shrink-0 text-accent-700" />
                    <span>
                        @if ($contratados < $puestos)
                            {{-- Faltan puestos: es un avance, no una invitación a cerrar. --}}
                            <strong>Llevas {{ $contratados }} de {{ $puestos }} puestos cubiertos.</strong>
                            Falta contratar a {{ $puestos - $contratados === 1 ? '1 persona' : ($puestos - $contratados).' personas' }}: sigue con quienes están en entrevista u oferta.
                        @else
                            <strong>{{ $puestos === 1 ? 'Ya cubriste el puesto' : 'Ya cubriste los '.$puestos.' puestos' }}{{ $contratados > $puestos ? ' (contrataste a '.$contratados.' personas)' : '' }}.</strong>
                            @if ($enCurso > 0)
                            Cierra la vacante: {{ $enCurso === 1 ? 'a la persona que sigue en el proceso se le avisará' : 'a las '.$enCurso.' personas que siguen en el proceso se les avisará' }} que terminó.
                            @if ($enOferta > 0 || $enEntrevista > 0)
                                Antes de cerrarla, {{ $enOferta > 0 ? ($enOferta === 1 ? 'registra la respuesta de la oferta abierta' : 'registra la respuesta de las '.$enOferta.' ofertas abiertas') : '' }}{{ $enOferta > 0 && $enEntrevista > 0 ? ' y ' : '' }}{{ $enEntrevista > 0 ? 'cancela las entrevistas que sigan pendientes' : '' }}.
                            @endif
                            @else
                                Cierra la vacante para que deje de recibir postulaciones.
                            @endif
                        @endif
                    </span>
                </p>
                @if ($contratados >= $puestos)
                    <x-ui.button size="sm" class="shrink-0" :href="route('vacantes.show', $vacante)" wire:navigate>Ir a cerrar la vacante</x-ui.button>
                @endif
            </div>
        @endif

        {{-- Los procesos en curso en tres grupos según el análisis (sin consultas nuevas) y por dónde empezar. Orienta; no mueve a nadie. --}}
        @if ($grupos['enCurso'] > 0 && trim($buscarPostulante) === '')
            <section class="ia-bloque mb-4 !gap-2 !py-3" aria-labelledby="grupos-titulo">
                <div class="flex flex-wrap items-center gap-x-5 gap-y-1">
                    <h2 id="grupos-titulo" class="ia-bloque-titulo m-0 text-15">{{ $grupos['enCurso'] === 1 ? '1 en curso' : $grupos['enCurso'].' en curso' }}</h2>
                    <dl class="m-0 flex flex-wrap gap-x-5 gap-y-1 text-14">
                        {{-- Cada cifra es un filtro: pulsarla muestra solo ese grupo; otra vez, a todas. --}}
                        @if ($sinCriterios)
                            {{-- Sin criterios marcados nadie queda fuera: separar en «cumplen / les falta» no diría nada. --}}
                            <div class="flex items-baseline gap-1"><dt class="order-2 text-neutral-700">con análisis</dt><dd class="tabular order-1 m-0 font-semibold text-neutral-900">{{ $grupos['cumplen'] }}</dd></div>
                        @else
                        <div class="flex items-baseline gap-1"><dt class="order-2"><button type="button" @class(['grupo-filtro', 'grupo-filtro-activo' => $grupo === 'cumplen']) aria-pressed="{{ $grupo === 'cumplen' ? 'true' : 'false' }}" @disabled($grupos['cumplen'] === 0 && $grupo !== 'cumplen') wire:click="alternarGrupo('cumplen')">cumplen {{ $loPedido }}</button></dt><dd class="tabular order-1 m-0 font-semibold text-exito-700">{{ $grupos['cumplen'] }}</dd></div>
                        <div class="flex items-baseline gap-1"><dt class="order-2"><button type="button" @class(['grupo-filtro', 'grupo-filtro-activo' => $grupo === 'faltan']) aria-pressed="{{ $grupo === 'faltan' ? 'true' : 'false' }}" @disabled($grupos['faltan'] === 0 && $grupo !== 'faltan') wire:click="alternarGrupo('faltan')">{{ $lesFalta }}</button></dt><dd class="tabular order-1 m-0 font-semibold text-neutral-900">{{ $grupos['faltan'] }}</dd></div>
                        @endif
                        <div class="flex items-baseline gap-1"><dt class="order-2 text-neutral-700">sin análisis</dt><dd class="tabular order-1 m-0 font-semibold text-neutral-900">{{ $grupos['sinAnalisis'] }}</dd></div>
                    </dl>
                    <x-ui.ia-sello class="ml-auto">Clasificadas con IA</x-ui.ia-sello>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="m-0 text-14 text-neutral-800">
                        <strong class="font-semibold">Sugerencia:</strong>
                        @if ($sinCriterios)
                            no hay ningún criterio marcado, así que nadie queda fuera. Marca uno o más requisitos para ver quiénes los cumplen.
                        @elseif ($grupos['cumplenPorRevisar'] > 0 && $grupos['cumplen'] > $grupos['cumplenPorRevisar'])
                            {{-- Con las fases a la vista: de dónde sale la cifra, sin hacer la cuenta. --}}
                            de las {{ $grupos['cumplen'] }} que cumplen {{ $loPedido }}, {{ $grupos['cumplen'] - $grupos['cumplenPorRevisar'] }} {{ $grupos['cumplen'] - $grupos['cumplenPorRevisar'] === 1 ? 'ya está' : 'ya están' }} en entrevista u oferta y {{ $grupos['cumplenPorRevisar'] }} aún no {{ $grupos['cumplenPorRevisar'] === 1 ? 'pasa' : 'pasan' }} a entrevista: empieza por {{ $grupos['cumplenPorRevisar'] === 1 ? 'esa persona' : 'esas '.$grupos['cumplenPorRevisar'] }}.
                        @elseif ($grupos['cumplenPorRevisar'] > 0)
                            empieza por {{ $grupos['cumplenPorRevisar'] === 1 ? 'la persona que cumple' : 'las '.$grupos['cumplenPorRevisar'].' personas que cumplen' }} {{ $loPedido }} y aún no {{ $grupos['cumplenPorRevisar'] === 1 ? 'pasa' : 'pasan' }} a entrevista.
                        @elseif ($grupos['cumplen'] > 0)
                            quienes cumplen {{ $loPedido }} ya están en entrevista u oferta: sigue su proceso.
                        @elseif ($grupos['faltan'] > 0)
                            nadie cumple {{ $criteriosPropios ? 'todos los criterios marcados' : 'todo lo obligatorio' }}; revisa primero a quienes tienen mayor encaje.
                        @else
                            revisa los CV: la IA aún no los analizó.
                        @endif
                        @if (! $sinCriterios && $grupos['cumplenPorRevisar'] > 0 && $grupos['porRevisarSinFiltro'] > 0)
                            {{ $grupos['porRevisarSinFiltro'] === $grupos['cumplenPorRevisar'] && $grupos['cumplenPorRevisar'] === 1 ? 'Esa persona' : ($grupos['porRevisarSinFiltro'] === 1 ? 'Una de ellas' : $grupos['porRevisarSinFiltro'].' de ellas') }} no {{ $grupos['porRevisarSinFiltro'] === 1 ? 'cumple' : 'cumplen' }} el filtro de la vacante: revisa sus respuestas antes de decidir.
                        @endif
                    </p>
                    {{-- Lleva justo a quienes nombra la sugerencia: cumplen lo obligatorio y siguen antes de la entrevista. --}}
                    @if ($sinCriterios)
                    @elseif ($grupos['cumplenPorRevisar'] > 0 && ! ($vista === 'ranking' && $grupo === 'cumplen' && $soloPorRevisar))
                        <x-ui.button size="sm" variant="ia" wire:click="verQuienesCumplen">{{ $grupos['cumplenPorRevisar'] === 1 ? 'Ver a esa persona' : 'Ver a esas '.$grupos['cumplenPorRevisar'] }}</x-ui.button>
                    @elseif ($grupos['cumplenPorRevisar'] === 0 && $grupos['cumplen'] > 0 && ! ($vista === 'ranking' && $grupo === 'cumplen'))
                        <x-ui.button size="sm" variant="ia" wire:click="verQuienesCumplen">Ver quienes cumplen</x-ui.button>
                    @endif
                </div>
                {{-- Criterios: marcar o desmarcar requisitos para ver cuántos seguirían en juego. Solo cambia esta vista: ni la
                     vacante (ni qué es obligatorio) ni la etapa de nadie. Lee el matching ya guardado: ninguna IA nueva. --}}
                @if (count($criteriosDelRecuadro) > 0)
                    <div class="flex flex-wrap items-center gap-2 border-t border-ia-200 pt-2" role="group" aria-labelledby="criterios-titulo" aria-describedby="criterios-ayuda">
                        <span id="criterios-titulo" class="text-13 font-semibold text-neutral-800">Criterios:</span>
                        @foreach ($criteriosDelRecuadro as $criterio)
                            <button type="button" wire:key="criterio-{{ $criterio['id'] }}" wire:click="alternarCriterio({{ $criterio['id'] }})" aria-pressed="{{ $criterio['activo'] ? 'true' : 'false' }}"
                                @class(['tag inline-flex items-center gap-1', 'tag-ia' => $criterio['activo'], 'tag-outline' => ! $criterio['activo']])>
                                <span aria-hidden="true">{{ $criterio['activo'] ? '✓' : '+' }}</span>{{ $criterio['competencia'] }}{{ $criterio['obligatorio'] ? '*' : '' }}<span class="sr-only">{{ $criterio['obligatorio'] ? ' (obligatorio)' : '' }}</span>
                            </button>
                        @endforeach
                        @if ($criteriosPropios)
                            <button type="button" wire:click="criteriosObligatorios" class="inline-flex min-h-6 items-center text-13 text-neutral-700 underline hover:text-ia-800">Volver a lo obligatorio</button>
                        @endif
                        {{-- El foco se queda en el chip: este aviso dice a un lector de pantalla cómo quedaron las cifras. --}}
                        <p class="sr-only" role="status">{{ $sinCriterios ? 'Ningún criterio marcado: nadie queda fuera.' : $grupos['cumplen'].' cumplen '.$loPedido.' y a '.$grupos['faltan'].' '.$lesFalta.'.' }}</p>
                    </div>
                    <p id="criterios-ayuda" class="m-0 text-12 text-neutral-700">
                        Marca o desmarca requisitos para ver cuántas personas seguirían en juego. Solo cambia esta vista: no modifica la vacante ni descarta a nadie.
                    </p>
                @endif
            </section>
        @endif

        @if ($vista === 'ranking')
            {{-- Ranking: el porcentaje ordena y explica; no mueve ni descarta a nadie. --}}
            @if ($ranking->isEmpty())
                <x-ui.empty-state icon="funnel" :message="$grupo === 'cumplen' ? ($criteriosPropios ? 'Nadie cumple todos los criterios marcados.' : 'Nadie cubre todos los requisitos obligatorios todavía.') : ($grupo === 'faltan' ? ($criteriosPropios ? 'A nadie le falta alguno de los criterios marcados.' : 'A nadie le falta un requisito obligatorio.') : (trim($buscarPostulante) !== '' ? 'Nadie coincide con esa búsqueda.' : 'Esta vacante aún no tiene postulaciones.'))" />
            @else
                <p class="mb-3 max-w-[80ch] text-13 text-neutral-700">
                    Ordenado por encaje con lo que pide la vacante. Cada competencia indica si el CV la respalda
                    (<span aria-hidden="true">✓</span><span class="sr-only">respaldada</span>), conviene revisarla (<span aria-hidden="true">?</span><span class="sr-only">por revisar</span>)
                    o no aparece (<span aria-hidden="true">✗</span><span class="sr-only">no encontrada</span>); lo obligatorio va marcado con <span aria-hidden="true">*</span><span class="sr-only">asterisco</span>.
                    Es una ayuda para decidir a quién entrevistar primero: la decisión es tuya.
                </p>
                @php
                    // Mapa de calor de los primeros de la página: usa lo que el ranking ya calculó (sin consultas nuevas).
                    $paraElMapa = collect($ranking->items())->take(10)->filter(fn ($p) => $cumplimiento[$p->id]->hayCalculo())->values();
                    $columnasDelMapa = $paraElMapa->isEmpty() ? [] : array_map(fn (array $r) => ['competencia' => $r['competencia'], 'obligatorio' => $r['obligatorio']], $cumplimiento[$paraElMapa->first()->id]->requisitos);
                @endphp
                <x-ui.actualizable target="vista,grupo,alternarGrupo,alternarCriterio,criteriosObligatorios,verQuienesCumplen,soloPorRevisar,verDescartados,buscarPostulante,gotoPage,nextPage,previousPage,setPage">
                @if ($paraElMapa->count() >= 2 && $columnasDelMapa !== [])
                    <x-ui.card class="mb-6 !bg-white">
                        <div class="card-kicker">Cobertura de requisitos</div>
                        <p class="m-0 max-w-[80ch] text-13 text-neutral-700">
                            Los {{ $paraElMapa->count() }} primeros de esta página frente a lo que pide la vacante: de un vistazo se ve qué cubre cada persona y dónde falla.
                            Lo obligatorio va marcado con <span aria-hidden="true">*</span><span class="sr-only">asterisco</span>. Ordena y explica; no descarta a nadie.
                        </p>
                        <x-grafico.mapa-de-calor
                            :columnas="$columnasDelMapa"
                            :filas="$paraElMapa->map(fn ($p) => [
                                'clave' => $p->id,
                                'titulo' => $this->nombreVisible($p),
                                'subtitulo' => $p->candidato?->titular,
                                'url' => $p->match_detalle ? route('matching.show', $p) : route('candidatos.show', $p->candidato_id),
                                'porcentaje' => $p->matchPorcentaje(),
                                'celdas' => $cumplimiento[$p->id]->requisitos,
                            ])->all()"
                        />
                    </x-ui.card>
                @endif
                <x-ui.table>
                    <x-slot:head>
                        <th>#</th><th>Candidato</th><th>Encaje</th><th>Requisitos de la vacante</th><th>Etapa</th><th><span class="sr-only">Acciones</span></th>
                    </x-slot:head>
                    @foreach ($ranking as $posicion => $postulacion)
                        @php($cumple = $cumplimiento[$postulacion->id])
                        <tr wire:key="ranking-{{ $postulacion->id }}">
                            <td class="text-neutral-700">{{ $ranking->firstItem() + $loop->index }}</td>
                            <td>
                                <a href="{{ $postulacion->match_detalle ? route('matching.show', $postulacion) : route('candidatos.show', $postulacion->candidato_id) }}" wire:navigate class="font-semibold">{{ $this->nombreVisible($postulacion) }}</a>
                                <div class="text-13 text-neutral-700">{{ $postulacion->candidato?->titular }}</div>
                                @if ($postulacion->cumple_filtro === false)
                                    <x-ui.tag tone="aviso" class="mt-1">No cumple el filtro</x-ui.tag>
                                @endif
                                @if ($experiencia = $experiencias[$postulacion->id] ?? null)
                                    <x-ui.tag :tone="$experiencia->tono()" class="mt-1" title="{{ $experiencia->texto() }}">
                                        <span aria-hidden="true">{{ match ($experiencia->estado) { \App\Support\ExperienciaPedida::CUMPLE => '✓', \App\Support\ExperienciaPedida::POR_DEBAJO => '!', default => '?' } }}</span>
                                        <span class="ml-1">{{ $experiencia->etiqueta() }}</span>
                                        <span class="sr-only">. {{ $experiencia->texto() }}</span>
                                    </x-ui.tag>
                                @endif
                            </td>
                            <td class="min-w-[130px]">
                                @if ($postulacion->matchPorcentaje() !== null)
                                    <div class="mb-1 text-14 font-semibold">{{ $postulacion->matchPorcentaje() }}%</div>
                                    <x-ui.progress :value="$postulacion->matchPorcentaje()" :label="'Coincidencia de '.$this->nombreVisible($postulacion).': '.$postulacion->matchPorcentaje().'%'" />
                                @else
                                    <span class="text-13 text-neutral-700">Sin calcular</span>
                                @endif
                            </td>
                            <td>
                                @if ($cumple->hayCalculo())
                                    <div class="mb-1 text-13 text-neutral-700">
                                        {{ $cumple->resumen() }}
                                        @if ($cumple->obligatoriosFaltantes() > 0)
                                            · <span class="font-semibold text-neutral-800">{{ $cumple->obligatoriosFaltantes() === 1 ? 'falta 1 obligatorio' : 'faltan '.$cumple->obligatoriosFaltantes().' obligatorios' }}</span>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($cumple->requisitos as $requisito)
                                            @php($nivel = $requisito['nivel'])
                                            <x-ui.tag :tone="$nivel?->tono() ?? 'outline'">
                                                <span aria-hidden="true">{{ match ($nivel) { NivelCoincidencia::Coincide => '✓', NivelCoincidencia::Revisar => '?', NivelCoincidencia::NoEncontrado => '✗', default => '·' } }}</span>
                                                <span class="ml-1">{{ $requisito['competencia'] }}{{ $requisito['obligatorio'] ? '*' : '' }}</span>
                                                <span class="sr-only">: {{ $nivel?->etiqueta() ?? 'sin calcular' }}{{ $requisito['obligatorio'] ? ', obligatorio' : '' }}</span>
                                            </x-ui.tag>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-13 text-neutral-700">Aún sin análisis del CV.</span>
                                @endif
                            </td>
                            <td>
                                @if ($postulacion->estaRetirada())
                                    <x-ui.tag tone="outline">Retirada</x-ui.tag>
                                @else
                                    <x-ui.tag tone="neutral">{{ $postulacion->etapa->etiqueta() }}</x-ui.tag>
                                @endif
                            </td>
                            <td class="text-right">
                                <x-ui.button size="sm" wire:click="abrir({{ $postulacion->id }})">Abrir</x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
                {{ $ranking->links() }}</x-ui.actualizable>
            @endif
        @else
        {{-- Solo si alguna tarjeta muestra el análisis básico («Cubre X de Y»): con el matching calculado sobra. --}}
        @if ($coberturas !== [] && collect($coberturas)->contains(fn ($c) => $c->total() > 0)
            && collect($columnas)->flatMap(fn ($c) => $c['postulaciones'])->contains(fn ($p) => $p->matchPorcentaje() === null && ! $p->estaRetirada()))
            <p class="-mt-2 mb-4 max-w-[90ch] text-13 text-neutral-700">«Cubre X de Y requisitos» compara los requisitos de la vacante con el texto del CV (búsqueda exacta de la competencia o sus sinónimos) y con las competencias que anotó tu equipo. Es una ayuda para revisar: la decisión es tuya y nunca mueve ni descarta a nadie.</p>
        @endif

        <x-ui.actualizable target="vista,grupo,alternarGrupo,alternarCriterio,criteriosObligatorios,verQuienesCumplen,verDescartados,verMas,mover,buscarPostulante">
        {{-- Con más columnas de las que caben, una segunda barra de desplazamiento arriba (sincronizada con la de abajo)
             evita bajar hasta el final del tablero para moverse de izquierda a derecha. --}}
        <div x-data="desplazamientoDoble">
        <div x-ref="arriba" x-show="desborda" x-cloak wire:ignore class="mb-2 overflow-x-auto overflow-y-hidden" aria-hidden="true" x-on:scroll="sincronizar($refs.arriba, $refs.tablero)">
            <div class="h-px" :style="{ width: ancho + 'px' }"></div>
        </div>
        <div x-ref="tablero" class="flex gap-4 overflow-x-auto pb-2" x-on:scroll="sincronizar($refs.tablero, $refs.arriba)">
            @foreach ($columnas as $columna)
                @php($etapa = $columna['etapa'])
                <section class="flex min-w-[190px] flex-1 basis-0 flex-col gap-3" aria-label="{{ $etapa->etiqueta() }}" wire:key="columna-{{ $etapa->value }}">
                    <div class="flex justify-between text-12 uppercase tracking-[0.06em] text-neutral-600">
                        <span>{{ $etapa->etiqueta() }}</span><span>{{ number_format($columna['total'], 0, ',', ' ') }}</span>
                    </div>

                    <div
                        class="flex min-h-[90px] flex-col gap-3"
                        data-etapa="{{ $etapa->value }}"
                        {{-- Si la vacante se cierra con el tablero abierto (se actualiza solo), la clave cambia y la columna se
                             crea de nuevo sin Sortable: Alpine no vuelve a leer x-data en el mismo elemento. --}}
                        wire:key="tarjetas-{{ $etapa->value }}-{{ $editable ? 'editable' : 'lectura' }}"
                        x-data="columnaKanban(@js($editable))"
                    >
                        @foreach ($columna['postulaciones'] as $postulacion)
                            @php($arrastrable = $editable && ! $postulacion->estaRetirada())
                            @php($enCurso = ! in_array($etapa, [EtapaPostulacion::Contratado, EtapaPostulacion::Descartado], true))
                            @php($dias = (int) ($postulacion->etapa_cambiada_at ?? $postulacion->created_at)->diffInDays(now()))
                            @php($proxima = $postulacion->proxima_entrevista ? \Illuminate\Support\Carbon::parse($postulacion->proxima_entrevista) : null)
                            @php($sinAvances = $postulacion->diasSinAvances($postulacion->ultima_entrevista))
                            <div
                                class="card elev-sm tarjeta-clicable relative !gap-1 !p-3 {{ $arrastrable ? 'tarjeta-arrastrable' : '' }}"
                                data-postulacion="{{ $postulacion->id }}"
                                @unless ($arrastrable) data-fija @endunless
                                wire:key="postulacion-{{ $postulacion->id }}"
                                wire:click="abrir({{ $postulacion->id }})"
                            >
                                {{-- El nombre es el botón de la tarjeta (teclado y lectores de pantalla); la tarjeta
                                     también se abre con un clic en cualquier parte. Sin botones anidados. --}}
                                <div class="flex items-center gap-2">
                                    <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-accent-100 text-12 font-semibold text-accent-800" aria-hidden="true">{{ $aCiegas ? '#' : mb_strtoupper(mb_substr((string) $postulacion->candidato?->nombre, 0, 1)) }}</span>
                                    <button
                                        type="button"
                                        wire:click.stop="abrir({{ $postulacion->id }})"
                                        aria-label="{{ $this->nombreVisible($postulacion) }}, {{ $etapa->etiqueta() }}"
                                        class="block min-w-0 text-left text-14 font-semibold leading-tight text-ink"
                                    >{{ $this->nombreVisible($postulacion) }}</button>
                                </div>
                                @if (($postulacion->esNueva() || $postulacion->cumple_filtro === false) && ! $postulacion->estaRetirada())
                                    <div class="flex flex-wrap gap-1">
                                        @if ($postulacion->esNueva())
                                            <x-ui.tag tone="accent">Nueva</x-ui.tag>
                                        @endif
                                        @if ($postulacion->cumple_filtro === false)
                                            <x-ui.tag tone="aviso">No cumple el filtro</x-ui.tag>
                                        @endif
                                    </div>
                                @endif
                                <div class="text-13 text-neutral-700">{{ $postulacion->candidato?->titular }}</div>
                                @php($terminada = in_array($etapa, [EtapaPostulacion::Contratado, EtapaPostulacion::Descartado], true))
                                @if ($postulacion->estaRetirada())
                                    <div class="mt-1"><x-ui.tag tone="outline">Retirada</x-ui.tag></div>
                                @elseif ($terminada)
                                    {{-- Proceso terminado: la coincidencia ya no ayuda a decidir; importa cuándo y por qué. --}}
                                    <div class="text-12 text-neutral-700" data-cierre>
                                        {{ $etapa === EtapaPostulacion::Contratado ? 'Contratado' : 'Descartado' }} el {{ App\Support\Formato::fechaCorta($postulacion->etapa_cambiada_at ?? $postulacion->created_at) }}@if ($etapa === EtapaPostulacion::Descartado && $postulacion->motivo_descarte) · {{ $postulacion->motivo_descarte->etiqueta() }}@endif
                                    </div>
                                @elseif ($postulacion->matchPorcentaje() !== null)
                                    <div class="mt-1 flex items-center gap-2">
                                        <x-ui.progress :value="$postulacion->matchPorcentaje()" :label="'Coincidencia: '.$postulacion->matchPorcentaje().'%'" class="flex-1" />
                                        <span class="text-13 font-semibold">{{ $postulacion->matchPorcentaje() }}%</span>
                                    </div>
                                    {{-- Bajo la barra, solo lo que pide atención: el porcentaje ya resume cuánto cubre. --}}
                                    @if ($postulacion->tieneResumenDeCumplimiento() && $postulacion->obligatorios_faltantes > 0)
                                        <div class="text-12 font-semibold text-neutral-800">Falta{{ $postulacion->obligatorios_faltantes === 1 ? '' : 'n' }} {{ $postulacion->obligatorios_faltantes }} obligatorio{{ $postulacion->obligatorios_faltantes === 1 ? '' : 's' }}</div>
                                    @endif
                                @endif
                                @php($cobertura = $coberturas[$postulacion->candidato_id] ?? null)
                                {{-- Sin matching calculado todavía, el análisis básico del CV orienta igual. --}}
                                @if ($cobertura && $cobertura->total() > 0 && $postulacion->matchPorcentaje() === null && ! $postulacion->estaRetirada() && ! $terminada)
                                    <div class="text-12 {{ $cobertura->obligatoriosFaltantes() === [] && $cobertura->conCv ? 'text-accent-800' : 'text-neutral-700' }}">
                                        @if (! $cobertura->conCv && $cobertura->cubiertos() === 0)
                                            Requisitos: sin CV con texto
                                        @else
                                            @php($faltan = count($cobertura->obligatoriosFaltantes()))
                                            Cubre {{ $cobertura->cubiertos() }} de {{ $cobertura->total() }} requisitos{{ $faltan > 0 ? ' · falta '.$faltan.($faltan === 1 ? ' obligatorio' : ' obligatorios') : '' }}
                                        @endif
                                    </div>
                                @endif
                                @if (! $postulacion->estaRetirada() && ! $terminada)
                                    @if ($proxima)
                                        <div class="text-12 text-neutral-700">Entrevista: {{ App\Support\Formato::fechaHora($proxima) }}</div>
                                    @elseif ($etapa === EtapaPostulacion::Entrevista && (int) $postulacion->entrevistas_por_realizar > 0)
                                        <div class="text-12 text-neutral-700" data-entrevista-estado>Entrevista en curso</div>
                                    @elseif ($etapa === EtapaPostulacion::Entrevista && (int) $postulacion->entrevistas_por_cerrar > 0)
                                        {{-- Pasó la hora y nadie la registró: sin eso no se puede evaluar ni pasar a Oferta. --}}
                                        <div data-entrevista-estado><x-ui.tag tone="aviso">Entrevista por cerrar</x-ui.tag></div>
                                    @elseif ($etapa === EtapaPostulacion::Entrevista && (int) $postulacion->entrevistas_realizadas > 0 && (int) $postulacion->evaluaciones_count === 0)
                                        <div data-entrevista-estado><x-ui.tag tone="aviso">Entrevista realizada · falta evaluar</x-ui.tag></div>
                                    @elseif ($etapa === EtapaPostulacion::Entrevista && (int) $postulacion->entrevistas_realizadas > 0)
                                        <div class="text-12 text-neutral-700" data-entrevista-estado>Entrevista realizada · evaluada</div>
                                    @elseif ($etapa === EtapaPostulacion::Entrevista)
                                        <div data-entrevista-estado><x-ui.tag tone="aviso">Sin entrevista programada</x-ui.tag></div>
                                    @elseif ($sinAvances !== null)
                                        {{-- El rosa es solo para esto: lleva más de lo normal en su etapa (EtapaPostulacion::diasParaDetenerse). --}}
                                        <div><x-ui.tag tone="accent-2">Sin avances · {{ $sinAvances }} {{ $sinAvances === 1 ? 'día' : 'días' }}</x-ui.tag></div>
                                    @elseif ($enCurso && $dias !== null)
                                        <div class="text-12 text-neutral-600">{{ $dias === 0 ? 'En esta etapa desde hoy' : 'En esta etapa hace '.$dias.($dias === 1 ? ' día' : ' días') }}</div>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                        @if ($columna['postulaciones']->isEmpty())
                            {{-- Se pinta solo sin tarjetas: no estorba al arrastrar (Sortable solo mueve las que llevan data-postulacion). --}}
                            <div class="columna-vacia">{{ $editable ? 'Arrastra una tarjeta aquí' : 'Sin postulaciones' }}</div>
                        @endif
                    </div>
                    @if ($columna['restantes'] > 0 && $columna['enElTope'])
                        <p class="m-0 text-13 text-neutral-700">Se muestran las primeras {{ number_format(App\Livewire\Seleccion\Central::MAXIMO_POR_COLUMNA, 0, ',', ' ') }}. Para ver el resto, usa los filtros o el ranking.</p>
                    @elseif ($columna['restantes'] > 0)
                        {{-- Una vacante masiva tiene miles por columna: se cargan de a 25. --}}
                        <x-ui.button size="sm" wire:click="verMas('{{ $etapa->value }}')" wire:loading.attr="disabled" wire:target="verMas('{{ $etapa->value }}')">
                            Ver más ({{ number_format(min($columna['restantes'], App\Livewire\Seleccion\Central::TARJETAS_POR_COLUMNA), 0, ',', ' ') }} de {{ number_format($columna['restantes'], 0, ',', ' ') }} restantes)
                        </x-ui.button>
                    @endif
                </section>
            @endforeach
        </div>
        </div>
        </x-ui.actualizable>
        @endif

        {{-- Sugerencias debajo del trabajo: se cargan después y, arriba, empujarían el tablero bajo el puntero. --}}
        @if ($editable && $vacante->estado === \App\Enums\EstadoVacante::Abierta && trim($buscarPostulante) === '')
            <div class="mt-5">
                <livewire:seleccion.redescubrir :vacante-id="$vacante->id" :key="'redescubrir-'.$vacante->id" />
                <livewire:seleccion.buscar-talento :vacante-id="$vacante->id" :key="'talento-'.$vacante->id" />
            </div>
        @endif

        {{-- Detalle de la tarjeta (prototipo: openCard) + "Mover a…" --}}
        <x-ui.dialog wire:model="mostrarDetalle" :title="$this->nombreVisible($seleccionada)" max-width="480px">
            @if ($seleccionada)
                <p class="m-0 whitespace-pre-line">{{ $seleccionada->candidato?->titular ?? 'Candidato' }}{{ $seleccionada->matchPorcentaje() !== null ? ' · '.$seleccionada->matchPorcentaje().'% de coincidencia con la vacante.' : '.' }}
Columna: {{ $seleccionada->etapa->etiqueta() }}.@if ($seleccionada->estaRetirada())

Retiró su postulación el {{ App\Support\Formato::fechaCorta($seleccionada->retirada_at) }}.@endif</p>
                @php($cumpleSeleccionada = $cumplimiento[$seleccionada->id])
                @if ($cumpleSeleccionada->hayCalculo())
                    {{-- Todos los requisitos de la vacante, no solo los primeros: lo que el CV respalda y lo que no. --}}
                    <h3 class="mb-1 mt-4 text-14">Requisitos de la vacante · {{ $cumpleSeleccionada->resumen() }}</h3>
                    <ul class="m-0 grid list-none gap-1 p-0 text-14">
                        @foreach ($cumpleSeleccionada->requisitos as $requisito)
                            <li class="flex items-center justify-between gap-2" wire:key="req-{{ $seleccionada->id }}-{{ $requisito['id'] }}">
                                <span>{{ $requisito['competencia'] }}@if ($requisito['obligatorio']) <span class="text-12 text-neutral-700">· obligatorio</span>@endif</span>
                                @if ($requisito['nivel'])
                                    <x-ui.estado :valor="$requisito['nivel']" />
                                @else
                                    <x-ui.tag tone="outline">Sin calcular</x-ui.tag>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                <p class="m-0 mt-3 text-14">
                    <a href="{{ route('postulaciones.show', $seleccionada) }}#notas" wire:navigate>Notas del equipo ({{ $seleccionada->notas_count }})</a>
                </p>

                @if ($editable && ! $seleccionada->estaRetirada())
                    <form wire:submit="moverA" id="form-mover" class="mt-4">
                        <x-ui.field label="Mover a" for="mover-etapa" error="etapaDestino">
                            <x-ui.select wire:model="etapaDestino" id="mover-etapa" :options="$etapas" class="w-full" />
                        </x-ui.field>
                    </form>
                @endif
            @endif
            <x-slot:actions>
                <x-ui.button x-on:click="open = false">Cerrar</x-ui.button>
                @if ($seleccionada)
                    @if ($editable && ! in_array($seleccionada->etapa, [EtapaPostulacion::Descartado], true) && ! $seleccionada->estaRetirada())
                        <x-ui.button variant="ghost" wire:click="confirmarDescarte({{ $seleccionada->id }})">Descartar…</x-ui.button>
                    @endif
                    <x-ui.button :href="route('postulaciones.show', $seleccionada)" wire:navigate>Abrir ficha completa</x-ui.button>
                    @if ($editable && $seleccionada->etapa !== EtapaPostulacion::Descartado)
                        @can('create', App\Models\Entrevista::class)
                            <x-ui.button :href="route('entrevistas.index', ['programar' => $seleccionada->id])" wire:navigate>Programar entrevista</x-ui.button>
                        @endcan
                    @endif
                    @if ($puedeEvaluar)
                        <x-ui.button :href="route('evaluaciones.index', ['evaluar' => $seleccionada->id])" wire:navigate>Evaluar</x-ui.button>
                    @endif
                    @if ($editable && ! $seleccionada->estaRetirada())
                        <x-ui.button type="submit" form="form-mover" variant="primary" wire:loading.attr="disabled" wire:target="moverA">Mover</x-ui.button>
                    @endif
                @endif
            </x-slot:actions>
        </x-ui.dialog>

        {{-- Descartar (textos del prototipo) --}}
        @php($aDescartar = $this->nombreVisible($seleccionada))
        <x-ui.confirm wire:model="mostrarDescarte" :title="'Descartar a '.$aDescartar" action-label="Descartar" action="descartar">
            El candidato se moverá fuera del proceso de esta vacante. Esta acción no elimina su perfil ni su CV.
            <div class="field mt-4">
                <label for="motivo-descarte">Motivo para el candidato (opcional)</label>
                <x-ui.select id="motivo-descarte" wire:model="motivoDescarte" :options="\App\Enums\MotivoDescarte::opciones()" placeholder="Sin motivo" />
                <p class="m-0 mt-1 text-13 text-neutral-700">Lo verá en «Mis postulaciones», junto con lo que su CV cumplió y qué reforzar. Nunca ve tus notas.</p>
            </div>
        </x-ui.confirm>

        <x-postulaciones.retroceso-con-entrevistas :retroceso="$retroceso" />
    @endif
</div>
