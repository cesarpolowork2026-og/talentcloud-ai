{{-- Una postulación: etapa, CV, requisitos de la vacante, entrevistas, evaluaciones y notas internas del equipo. --}}
<div>
    <x-ui.se-actualiza />
    @php($candidato = $postulacion->candidato)
    @php($vacante = $postulacion->vacante)

    <x-ui.page-header title="Postulación" :subtitle="$candidato?->nombre.' — '.$vacante?->titulo.' · '.$vacante?->empresa?->nombre">
        <x-slot:breadcrumbs>
            <x-ui.breadcrumb :items="[
                ['label' => 'Candidatos', 'href' => route('candidatos.index')],
                ['label' => $candidato?->nombre, 'href' => $candidato ? route('candidatos.show', $candidato) : null],
                ['label' => 'Postulación'],
            ]" />
        </x-slot:breadcrumbs>
        <x-slot:actions>
            {{-- El matching explicable: cada requisito con el fragmento del CV que lo respalda. --}}
            @if ($postulacion->matchPorcentaje() !== null)
                <x-ui.button :href="route('matching.show', $postulacion)" wire:navigate>Ver el encaje · {{ $postulacion->matchPorcentaje() }} %</x-ui.button>
            @endif
            <x-ui.button :href="route('seleccion.show', $postulacion->vacante_id)" wire:navigate>Ir a la selección</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    {{-- Acciones sobre la postulación, con las mismas reglas que el tablero (Oferta y Contratado exigen una entrevista realizada). --}}
    @if ($editable)
        <x-ui.card kicker="Acciones" class="mb-6 max-w-[980px] !bg-white" elev="sm">
            <div class="flex flex-wrap items-end gap-3">
                <form wire:submit="moverA" class="flex flex-wrap items-end gap-3">
                    <x-ui.field label="Mover a" for="ficha-mover" error="etapaDestino" class="!mb-0">
                        <x-ui.select wire:model="etapaDestino" id="ficha-mover" :options="array_diff_key($etapas, [$postulacion->etapa->value => true])" placeholder="Elige una etapa" class="w-[220px] max-w-full" />
                    </x-ui.field>
                    <x-ui.button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="moverA">Mover</x-ui.button>
                </form>
                @if ($postulacion->etapa !== \App\Enums\EtapaPostulacion::Descartado)
                    @can('create', \App\Models\Entrevista::class)
                        <x-ui.button :href="route('entrevistas.index', ['programar' => $postulacion->id])" wire:navigate>Programar entrevista</x-ui.button>
                    @endcan
                @endif
                @if ($puedeEvaluar)
                    <x-ui.button :href="route('evaluaciones.index', ['evaluar' => $postulacion->id])" wire:navigate>Evaluar</x-ui.button>
                @endif
                @if ($postulacion->etapa !== \App\Enums\EtapaPostulacion::Descartado)
                    <x-ui.button variant="ghost" wire:click="confirmarDescarte">Descartar</x-ui.button>
                @endif
            </div>
            <x-ui.action-message on="postulacion-movida" class="text-14">Listo: la postulación cambió de etapa.</x-ui.action-message>
        </x-ui.card>
    @elseif ($postulacion->estaRetirada())
        <p class="mb-6 max-w-[980px] text-14 text-neutral-700">El candidato retiró esta postulación: ya no se puede mover.</p>
    @endif

    <div class="mb-6 grid max-w-[980px] gap-4 md:grid-cols-2">
        <x-ui.card kicker="Estado de la postulación">
            <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-14">
                <dt class="text-neutral-700">Etapa</dt>
                <dd class="m-0">
                    @if ($postulacion->estaRetirada())
                        <x-ui.tag tone="outline">Retirada por el candidato</x-ui.tag>
                    @else
                        <x-ui.estado :valor="$postulacion->etapa" />
                    @endif
                </dd>
                <dt class="text-neutral-700">Postuló el</dt>
                <dd class="m-0">{{ \App\Support\Formato::fechaCorta($postulacion->created_at) }}</dd>
                <dt class="text-neutral-700">Origen</dt>
                <dd class="m-0">{{ $postulacion->origen->etiqueta() }}</dd>
                <dt class="text-neutral-700">Vacante</dt>
                <dd class="m-0"><a href="{{ route('vacantes.show', $postulacion->vacante_id) }}" wire:navigate>{{ $vacante?->titulo }}</a></dd>
            </dl>
            @if (! empty($postulacion->respuestas_filtro))
                <div class="grid gap-2 border-t border-divider pt-3">
                    <h2 class="m-0 text-14 font-semibold">Preguntas de filtro</h2>
                    <ul class="m-0 grid list-none gap-1 p-0 text-14">
                        @foreach ($postulacion->respuestas_filtro as $r)
                            @php($ok = $r['respuesta'] === $r['esperada'])
                            <li>
                                <span aria-hidden="true" class="{{ $ok ? 'text-exito-700' : 'text-accent-2-700' }}">{{ $ok ? '✓' : '✗' }}</span>
                                {{ $r['texto'] }} <strong>{{ $r['respuesta'] ? 'Sí' : 'No' }}</strong>
                                <span class="{{ $ok ? 'sr-only' : 'text-13 text-neutral-700' }}">{{ $ok ? '(lo esperado)' : '(se esperaba «'.($r['esperada'] ? 'Sí' : 'No').'»)' }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="m-0 text-13 text-neutral-700">Orienta: la decisión sigue siendo tuya.</p>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card kicker="Currículum">
            @if ($cv)
                <p class="m-0 text-14">{{ $cv->nombre_original }}</p>
                <div>
                    <x-ui.button size="sm" :href="route('cvs.descargar', $cv)">Descargar CV</x-ui.button>
                </div>
                @if ($cvMasReciente)
                    <p class="m-0 text-13 text-neutral-700">Es el CV con el que postuló. Después subió otro ({{ $cvMasReciente->nombre_original }}, {{ \App\Support\Formato::fechaCorta($cvMasReciente->created_at) }}): está en su ficha de candidato.</p>
                @endif
            @else
                <p class="m-0 text-14 text-neutral-700">Este candidato todavía no tiene un CV cargado.</p>
            @endif
        </x-ui.card>
    </div>

    @if ($porRequisito->isNotEmpty() && $vacante?->requisitos->isNotEmpty())
        @php($cumple = \App\Matching\CumplimientoDeRequisitos::de($postulacion->match_detalle, $vacante->requisitos))
        <x-ui.card @class(['mb-6 max-w-[980px]', 'card-ia' => $conIa])>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="card-kicker">Requisitos de la vacante frente al CV</div>
                @if ($conIa)
                    <x-ui.ia-sello />
                @else
                    <span class="text-12 text-neutral-700">Análisis básico</span>
                @endif
            </div>
            <p class="m-0 text-14"><strong>{{ $cumple->resumen() }}</strong> · {{ $postulacion->matchPorcentaje() }}% de coincidencia</p>
            <ul class="m-0 grid list-none gap-3 p-0">
                @foreach ($vacante->requisitos as $requisito)
                    @php($r = $porRequisito->get($requisito->id))
                    <li class="grid gap-1" wire:key="requisito-{{ $requisito->id }}">
                        <div class="flex flex-wrap items-center gap-2 text-14">
                            <span class="font-semibold">{{ $requisito->competencia?->nombre }}</span>
                            <x-ui.tag :tone="$requisito->tipo->tono()">{{ $requisito->tipo->etiqueta() }}</x-ui.tag>
                            @if ($r)
                                <x-ui.estado :valor="$r->nivel" />
                            @else
                                <x-ui.tag tone="outline">Sin calcular</x-ui.tag>
                            @endif
                        </div>
                        @if ($r?->evidencia)
                            <blockquote class="m-0 border-l-2 border-divider pl-3 text-13 text-neutral-800">{{ $r->evidencia }}</blockquote>
                        @elseif ($r && $r->motivo !== '')
                            <p class="m-0 text-13 text-neutral-700">{{ $r->motivo }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="m-0 text-13 text-neutral-700">Orienta y explica: no mueve ni descarta a nadie. <a href="{{ route('matching.show', $postulacion) }}" wire:navigate>Ver cómo se calculó</a></p>
        </x-ui.card>
    @elseif ($cobertura->total() > 0)
        <x-ui.card class="mb-6 max-w-[980px]" kicker="Requisitos de la vacante frente al CV">
            <p class="m-0 text-14">
                <strong>Cubre {{ $cobertura->cubiertos() }} de {{ $cobertura->total() }} requisitos</strong>
                @if ($cobertura->obligatoriosFaltantes() !== [])
                    · falta{{ count($cobertura->obligatoriosFaltantes()) === 1 ? '' : 'n' }} {{ implode(', ', $cobertura->obligatoriosFaltantes()) }} (obligatorio{{ count($cobertura->obligatoriosFaltantes()) === 1 ? '' : 's' }})
                @endif
            </p>
            @unless ($cobertura->conCv)
                <p class="m-0 text-13 text-neutral-700">Este candidato no tiene un CV con texto que revisar: solo cuentan las competencias que anotó tu equipo.</p>
            @endunless
            <ul class="m-0 grid list-none gap-3 p-0">
                @foreach ($cobertura->items as $item)
                    <li class="grid gap-1" wire:key="requisito-{{ $item['requisito']->id }}">
                        <div class="flex flex-wrap items-center gap-2 text-14">
                            <span aria-hidden="true" class="{{ $item['cubierto'] ? 'text-accent-700' : 'text-accent-2-700' }}">{{ $item['cubierto'] ? '✓' : '✗' }}</span>
                            <span class="font-semibold">{{ $item['requisito']->competencia?->nombre }}</span>
                            <x-ui.tag :tone="$item['requisito']->tipo->tono()">{{ $item['requisito']->tipo->etiqueta() }}</x-ui.tag>
                            <span class="text-13 text-neutral-700">
                                @if ($item['via'] === 'cv') Aparece en el CV
                                @elseif ($item['via'] === 'anotada') Anotada por tu equipo
                                @else <span class="sr-only">Resultado: </span>No se encontró @endif
                            </span>
                        </div>
                        @if ($item['fragmento'])
                            <blockquote class="m-0 border-l-2 border-divider pl-3 text-13 text-neutral-800">{{ $item['fragmento'] }}</blockquote>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="m-0 text-13 text-neutral-700">Análisis básico: busca el nombre de la competencia (o sus sinónimos del catálogo) como palabra completa en el CV. Que no aparezca no significa que la persona no la tenga: revisa el CV y decide tú.</p>
        </x-ui.card>
    @endif

    @if ($preguntasSugeridas !== [])
        <x-ui.card class="card-ia mb-6 max-w-[980px]" kicker="Preguntas sugeridas para la entrevista">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="m-0 text-14 text-neutral-800">Salen del análisis de su CV frente a cada requisito: primero lo que falta confirmar.</p>
                <x-ui.ia-sello>Sugerido</x-ui.ia-sello>
            </div>
            <ol class="m-0 grid gap-3 pl-5">
                @foreach ($preguntasSugeridas as $sugerida)
                    <li class="text-14">
                        <span class="font-semibold">{{ $sugerida['pregunta'] }}</span>
                        <span class="block text-13 text-neutral-700">{{ $sugerida['competencia'] }} · {{ $sugerida['porque'] }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="m-0 text-13 text-neutral-700">Es una guía: tú decides qué preguntar.</p>
        </x-ui.card>
    @endif

    @if ($cv && $textoDelCv !== '')
        <x-ui.card class="mb-6 max-w-[980px]" kicker="Texto del CV">
            <p class="m-0 text-13 text-neutral-700">Texto extraído de «{{ $cv->nombre_original }}». Se resaltan las competencias que pide la vacante. El archivo original es el que vale: descárgalo si algo no se ve bien.</p>
            <div class="max-h-[420px] overflow-y-auto whitespace-pre-line rounded border border-divider bg-white p-3 text-14 leading-relaxed" tabindex="0" role="region" aria-label="Texto del CV de {{ $candidato?->nombre }}">@foreach ($tramosDelCv as $tramo)@if ($tramo['marcado'])<mark class="rounded-sm bg-accent-100 px-[2px] text-ink">{{ $tramo['texto'] }}</mark>@else{{ $tramo['texto'] }}@endif@endforeach</div>
        </x-ui.card>
    @elseif ($cv)
        <x-ui.card class="mb-6 max-w-[980px]" kicker="Texto del CV">
            <p class="m-0 text-14 text-neutral-700">No se pudo leer el texto de este CV (por ejemplo, un PDF escaneado como imagen). Descárgalo para revisarlo.</p>
        </x-ui.card>
    @endif

    <div class="mb-6 grid max-w-[980px] gap-4 md:grid-cols-2">
        <x-ui.card kicker="Entrevistas">
            @forelse ($entrevistas as $entrevista)
                <div class="flex flex-wrap items-baseline justify-between gap-2 text-14" wire:key="entrevista-{{ $entrevista->id }}">
                    <span>{{ \App\Support\Formato::fechaHora($entrevista->inicia_at) }} · {{ $entrevista->entrevistador?->name }}</span>
                    <x-ui.estado :valor="$entrevista->estado" />
                </div>
            @empty
                <p class="m-0 text-14 text-neutral-700">Aún no hay entrevistas programadas.</p>
            @endforelse
        </x-ui.card>

        <x-ui.card kicker="Evaluaciones">
            @forelse ($evaluaciones as $evaluacion)
                <div class="flex flex-wrap items-baseline justify-between gap-2 text-14" wire:key="evaluacion-{{ $evaluacion->id }}">
                    <span>{{ $evaluacion->evaluador?->name }}@if ($evaluacion->puntaje !== null) · {{ \App\Support\Formato::puntaje($evaluacion->puntaje) }} @endif</span>
                    <x-ui.estado :valor="$evaluacion->estado" />
                </div>
            @empty
                <p class="m-0 text-14 text-neutral-700">Aún no hay evaluaciones registradas.</p>
            @endforelse
        </x-ui.card>
    </div>

    @if ($otrosProcesos->isNotEmpty())
        <x-ui.card class="mb-6 max-w-[980px]" kicker="Otros procesos de este candidato">
            @foreach ($otrosProcesos as $otro)
                <p class="m-0 text-14" wire:key="otro-{{ $otro->id }}">
                    <a href="{{ route('postulaciones.show', $otro) }}" wire:navigate>{{ \App\Support\Formato::vacante($otro->vacante) }}</a>
                    · {{ $otro->estaRetirada() ? 'Retirada' : $otro->etapa->etiqueta() }}
                </p>
            @endforeach
        </x-ui.card>
    @endif

    @can('gestionarNotas', $postulacion)
        <section id="notas" class="mt-8 max-w-[640px]">
            <h2 class="mb-1 text-16">Notas del equipo</h2>
            <p class="mb-3 text-13 text-neutral-700">Solo las ve tu equipo: nunca el candidato ni otras empresas.</p>
            <livewire:postulaciones.notas :postulacion-id="$postulacion->id" :key="'notas-'.$postulacion->id" />
        </section>
    @endcan

    @if ($editable)
        <x-ui.confirm wire:model="mostrarDescarte" :title="'Descartar a '.($candidato?->nombre ?? 'el candidato')" action-label="Descartar" action="descartar">
            El candidato saldrá del proceso de esta vacante (pasa a «Descartado»). No se elimina su perfil ni su CV. Si tiene entrevistas pendientes, primero hay que cancelarlas.
        
            <div class="field mt-4">
                <label for="motivo-descarte">Motivo para el candidato (opcional)</label>
                <x-ui.select id="motivo-descarte" wire:model="motivoDescarte" :options="\App\Enums\MotivoDescarte::opciones()" placeholder="Sin motivo" />
                <p class="m-0 mt-1 text-13 text-neutral-700">Lo verá en «Mis postulaciones», junto con lo que su CV cumplió y qué reforzar. Nunca ve tus notas.</p>
            </div>
        </x-ui.confirm>

        <x-postulaciones.retroceso-con-entrevistas :retroceso="$retroceso" />
    @endif
</div>
