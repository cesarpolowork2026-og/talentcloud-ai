{{--
    Expediente de una postulación. Izquierda: conocer a la persona (resumen del CV hecho por la IA, requisitos frente al
    CV, preguntas sugeridas y el texto del CV). Derecha: actuar (etapa, siguiente paso, acciones, entrevistas,
    evaluaciones, notas e historial). Antes era una sola columna larga con las notas al final.
--}}
<div>
    <x-ui.se-actualiza />
    @php($candidato = $postulacion->candidato)
    @php($vacante = $postulacion->vacante)
    @php($diasEnEtapa = (int) ($postulacion->etapa_cambiada_at ?? $postulacion->created_at)->diffInDays(now()))

    <x-ui.page-header :title="$candidato?->nombre ?? 'Postulación'" :subtitle="'Postulación a '.$vacante?->titulo.' · '.$vacante?->empresa?->nombre">
        <x-slot:breadcrumbs>
            <x-ui.breadcrumb :items="[
                ['label' => 'Selección', 'href' => route('seleccion.show', $postulacion->vacante_id)],
                ['label' => $vacante?->titulo, 'href' => route('seleccion.show', $postulacion->vacante_id)],
                ['label' => $candidato?->nombre],
            ]" />
        </x-slot:breadcrumbs>
        <x-slot:actions>
            @if ($candidato)
                <x-ui.button :href="route('candidatos.show', $candidato)" wire:navigate>Ficha del candidato</x-ui.button>
            @endif
            <x-ui.button :href="route('seleccion.show', $postulacion->vacante_id)" wire:navigate>Ir a la selección</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
        {{-- Conocer a la persona --}}
        <div class="grid min-w-0 gap-6">
            @if ($resumenDelCv)
                <x-ui.card class="card-ia">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="card-kicker">Resumen del CV</div>
                        <x-ui.ia-sello />
                    </div>
                    @if ($resumenDelCv->experienciaAnios !== null)
                        <p class="m-0 text-15"><strong>{{ \App\DTO\ResumenDelCv::anios($resumenDelCv->experienciaAnios) }}</strong> de experiencia laboral</p>
                    @endif
                    @if ($experiencia)
                        <x-postulaciones.experiencia-pedida :experiencia="$experiencia" />
                    @endif
                    @if ($resumenDelCv->cargos !== [])
                        <div>
                            <h2 class="m-0 mb-1 text-14 font-semibold">Últimos cargos</h2>
                            <ul class="m-0 grid list-none gap-1 p-0 text-14">
                                @foreach ($resumenDelCv->cargos as $cargo)
                                    <li>{{ $cargo['cargo'] }}@if ($cargo['organizacion']) <span class="text-neutral-700">· {{ $cargo['organizacion'] }}</span>@endif @if ($cargo['periodo'])<span class="tabular text-13 text-neutral-700">· {{ $cargo['periodo'] }}</span>@endif</li>
                                @endforeach
                            </ul>
                            @if ($resumenDelCv->totalCargos > count($resumenDelCv->cargos))
                                <p class="m-0 text-13 text-neutral-700">y {{ $resumenDelCv->totalCargos - count($resumenDelCv->cargos) }} más en el CV.</p>
                            @endif
                        </div>
                    @endif
                    @if ($resumenDelCv->competencias !== [])
                        <div>
                            <h2 class="m-0 mb-1 text-14 font-semibold">Competencias que acredita</h2>
                            <ul class="m-0 flex list-none flex-wrap gap-2 p-0">
                                @foreach ($resumenDelCv->competencias as $competencia)
                                    <li><x-ui.tag tone="neutral">{{ $competencia['nombre'] }}@if ($competencia['anios']) · {{ \App\DTO\ResumenDelCv::anios($competencia['anios']) }}@endif</x-ui.tag></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if ($resumenDelCv->certificaciones !== [])
                        <div>
                            <h2 class="m-0 mb-1 text-14 font-semibold">Certificaciones y cursos</h2>
                            <ul class="m-0 grid list-none gap-1 p-0 text-14">
                                @foreach ($resumenDelCv->certificaciones as $certificacion)
                                    <li>{{ $certificacion }}</li>
                                @endforeach
                            </ul>
                            @if ($resumenDelCv->totalCertificaciones > count($resumenDelCv->certificaciones))
                                <p class="m-0 text-13 text-neutral-700">y {{ $resumenDelCv->totalCertificaciones - count($resumenDelCv->certificaciones) }} más.</p>
                            @endif
                        </div>
                    @endif
                    @if ($resumenDelCv->faltantes !== [])
                        <div class="rounded border-l-4 border-aviso-500 bg-aviso-100 p-3 text-14">
                            <p class="m-0 font-semibold">Lo que el CV no dice</p>
                            <ul class="m-0 mt-1 grid gap-1 pl-5">
                                @foreach ($resumenDelCv->faltantes as $faltante)
                                    <li>{{ $faltante }}</li>
                                @endforeach
                            </ul>
                            <p class="m-0 mt-1 text-13 text-neutral-800">Conviene preguntarlo en la entrevista.</p>
                        </div>
                    @endif
                    <p class="m-0 break-words text-13 text-neutral-700">Lo extrajo la IA del CV «{{ $cv?->nombre_original }}». Puede equivocarse: el archivo original es el que vale.</p>
                </x-ui.card>
            @elseif ($analisisPendiente)
                <x-ui.card data-analisis-pendiente>
                    <div class="card-kicker">Resumen del CV</div>
                    <p class="m-0 text-14 text-neutral-800">La IA todavía no analiza este CV. El resumen aparecerá aquí cuando termine: se reintenta solo si el servicio no respondía.</p>
                    @if ($experiencia)
                        <x-postulaciones.experiencia-pedida :experiencia="$experiencia" />
                    @endif
                </x-ui.card>
            @elseif ($experiencia)
                {{-- Sin análisis del CV no hay cifra, pero la vacante sí pide experiencia: se dice igual. --}}
                <x-ui.card>
                    <x-postulaciones.experiencia-pedida :experiencia="$experiencia" />
                </x-ui.card>
            @endif

            @if ($porRequisito->isNotEmpty() && $vacante?->requisitos->isNotEmpty())
                @php($cumple = \App\Matching\CumplimientoDeRequisitos::de($postulacion->match_detalle, $vacante->requisitos))
                <x-ui.card @class(['card-ia' => $conIa])>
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
                <x-ui.card kicker="Requisitos de la vacante frente al CV">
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
                <x-ui.card class="card-ia" kicker="Preguntas sugeridas para la entrevista" id="preguntas">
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
                <x-ui.card kicker="Texto del CV">
                    <p class="m-0 break-words text-13 text-neutral-700">Texto extraído de «{{ $cv->nombre_original }}». Se resaltan las competencias que pide la vacante. El archivo original es el que vale: descárgalo si algo no se ve bien.</p>
                    <div class="max-h-[420px] overflow-y-auto whitespace-pre-line rounded border border-divider bg-white p-3 text-14 leading-relaxed" tabindex="0" role="region" aria-label="Texto del CV de {{ $candidato?->nombre }}">@foreach ($tramosDelCv as $tramo)@if ($tramo['marcado'])<mark class="rounded-sm bg-accent-100 px-[2px] text-ink">{{ $tramo['texto'] }}</mark>@else{{ $tramo['texto'] }}@endif@endforeach</div>
                </x-ui.card>
            @elseif ($cv)
                <x-ui.card kicker="Texto del CV">
                    <p class="m-0 text-14 text-neutral-700">No se pudo leer el texto de este CV (por ejemplo, un PDF escaneado como imagen). Descárgalo para revisarlo.</p>
                </x-ui.card>
            @endif
        </div>

        {{-- Actuar. En móvil (una columna) el panel se reparte: la etapa arriba, luego la persona y al final el resto
             (notas, historial…), para no dejar el resumen del CV debajo de todo el historial. --}}
        <aside class="contents lg:order-none lg:grid lg:min-w-0 lg:gap-6" aria-label="Proceso de selección">
            <x-ui.card kicker="Etapa" class="order-first !bg-white lg:order-none" elev="sm">
                <div class="flex flex-wrap items-center gap-2">
                    @if ($postulacion->estaRetirada())
                        <x-ui.tag tone="outline">Retirada por el candidato</x-ui.tag>
                    @else
                        <x-ui.estado :valor="$postulacion->etapa" />
                        @if ($diasSinAvances !== null)
                            <x-ui.tag tone="accent-2">Sin avances · {{ $diasSinAvances }} {{ $diasSinAvances === 1 ? 'día' : 'días' }}</x-ui.tag>
                        @else
                            <span class="text-13 text-neutral-700">{{ $diasEnEtapa === 0 ? 'desde hoy' : 'hace '.$diasEnEtapa.($diasEnEtapa === 1 ? ' día' : ' días') }}</span>
                        @endif
                    @endif
                </div>

                @if ($siguientePaso)
                    <div class="grid gap-2 rounded border border-accent-200 bg-accent-100 p-3" role="note" aria-label="Siguiente paso">
                        <p class="m-0 text-12 font-semibold uppercase tracking-[0.06em] text-accent-800">Siguiente paso</p>
                        <p class="m-0 text-14 text-neutral-900">{{ $siguientePaso->texto }}</p>
                        @if ($siguientePaso->accion === 'mover' && $siguientePaso->destino)
                            <div><x-ui.button size="sm" variant="primary" wire:click="moverAEtapa('{{ $siguientePaso->destino->value }}')" wire:loading.attr="disabled" wire:target="moverAEtapa">{{ $siguientePaso->etiqueta }}</x-ui.button></div>
                        @elseif ($siguientePaso->accion === 'programar')
                            @can('create', \App\Models\Entrevista::class)
                                <div><x-ui.button size="sm" variant="primary" :href="route('entrevistas.index', ['programar' => $postulacion->id])" wire:navigate>{{ $siguientePaso->etiqueta }}</x-ui.button></div>
                            @endcan
                        @elseif ($siguientePaso->accion === 'evaluar')
                            <div><x-ui.button size="sm" variant="primary" :href="route('evaluaciones.index', ['evaluar' => $postulacion->id])" wire:navigate>{{ $siguientePaso->etiqueta }}</x-ui.button></div>
                        @elseif ($siguientePaso->accion === 'cerrar_entrevista')
                            <div><x-ui.button size="sm" variant="primary" :href="route('entrevistas.index', ['vencidas' => 1])" wire:navigate>{{ $siguientePaso->etiqueta }}</x-ui.button></div>
                        @endif
                    </div>
                @endif

                {{-- Las mismas reglas que el tablero (Oferta y Contratado exigen una entrevista realizada). --}}
                @if ($editable)
                    <form wire:submit="moverA" class="flex flex-wrap items-end gap-2">
                        <x-ui.field label="Mover a" for="ficha-mover" error="etapaDestino" class="!mb-0 min-w-0 flex-1">
                            <x-ui.select wire:model="etapaDestino" id="ficha-mover" :options="array_diff_key($etapas, [$postulacion->etapa->value => true])" placeholder="Elige una etapa" class="w-full" />
                        </x-ui.field>
                        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="moverA">Mover</x-ui.button>
                    </form>
                    {{-- Sin repetir el atajo que ya ofrece el siguiente paso. --}}
                    @php($atajo = $siguientePaso?->accion)
                    <div class="flex flex-wrap gap-2">
                        @if ($postulacion->etapa !== \App\Enums\EtapaPostulacion::Descartado && $atajo !== 'programar')
                            @can('create', \App\Models\Entrevista::class)
                                <x-ui.button size="sm" :href="route('entrevistas.index', ['programar' => $postulacion->id])" wire:navigate>Programar entrevista</x-ui.button>
                            @endcan
                        @endif
                        @if ($puedeEvaluar && $atajo !== 'evaluar')
                            <x-ui.button size="sm" :href="route('evaluaciones.index', ['evaluar' => $postulacion->id])" wire:navigate>Evaluar</x-ui.button>
                        @endif
                        @if ($postulacion->etapa !== \App\Enums\EtapaPostulacion::Descartado)
                            <x-ui.button size="sm" variant="ghost" wire:click="confirmarDescarte">Descartar…</x-ui.button>
                        @endif
                    </div>
                    <x-postulaciones.movimiento-deshacible :movimiento="$this->movimientoDeshacible()" />
                @elseif ($postulacion->estaRetirada())
                    <p class="m-0 text-14 text-neutral-700">El candidato retiró esta postulación: ya no se puede mover.</p>
                @endif

                <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 border-t border-divider pt-3 text-14">
                    <dt class="text-neutral-700">Postuló el</dt>
                    <dd class="m-0">{{ \App\Support\Formato::fechaCorta($postulacion->created_at) }}</dd>
                    <dt class="text-neutral-700">Origen</dt>
                    <dd class="m-0">{{ $postulacion->origen->etiqueta() }}</dd>
                    <dt class="text-neutral-700">Vacante</dt>
                    <dd class="m-0"><a href="{{ route('vacantes.show', $postulacion->vacante_id) }}" wire:navigate>{{ $vacante?->titulo }}</a></dd>
                    {{-- Lo que sabe el candidato: el estado que ve y si ya se le avisó (el aviso sale con demora). --}}
                    <dt class="text-neutral-700">El candidato ve</dt>
                    <dd class="m-0" data-lo-que-ve>
                        <x-ui.estado :valor="$loQueVe->estado" class="whitespace-nowrap" />
                        <span class="text-13 text-neutral-700">{{ $loQueVe->tieneCuenta ? '' : 'Sin cuenta. ' }}{{ $loQueVe->textoDelAviso() }}</span>
                    </dd>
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

            <x-ui.card kicker="Currículum" class="order-last lg:order-none">
                @if ($cv)
                    <p class="m-0 break-words text-14"><x-ui.nombre-archivo :nombre="$cv->nombre_original" /></p>
                    <div>
                        <x-ui.button size="sm" :href="route('cvs.descargar', $cv)">Descargar CV</x-ui.button>
                    </div>
                    @if ($cvMasReciente)
                        <p class="m-0 break-words text-13 text-neutral-700">Es el CV con el que postuló. Después subió otro ({{ $cvMasReciente->nombre_original }}, {{ \App\Support\Formato::fechaCorta($cvMasReciente->created_at) }}): está en su ficha de candidato.</p>
                    @endif
                @else
                    <p class="m-0 text-14 text-neutral-700">Este candidato todavía no tiene un CV cargado.</p>
                @endif
            </x-ui.card>

            <x-ui.card kicker="Entrevistas" class="order-last lg:order-none">
                @forelse ($entrevistas as $entrevista)
                    <div class="flex flex-wrap items-baseline justify-between gap-2 text-14" wire:key="entrevista-{{ $entrevista->id }}">
                        <span>{{ \App\Support\Formato::fechaHora($entrevista->inicia_at) }} · {{ $entrevista->entrevistador?->name }}</span>
                        <x-ui.estado :valor="$entrevista->estado" />
                    </div>
                @empty
                    <p class="m-0 text-14 text-neutral-700">Aún no hay entrevistas programadas.</p>
                @endforelse
            </x-ui.card>

            <x-ui.card kicker="Evaluaciones y recomendaciones" class="order-last lg:order-none">
                @if ($evaluacionesOcultas > 0)
                    <p class="m-0 text-14 text-neutral-800">{{ $evaluacionesOcultas === 1 ? '1 persona del equipo ya la evaluó' : $evaluacionesOcultas.' personas del equipo ya la evaluaron' }}. Lo verás cuando registres tu evaluación: así tu opinión es independiente.</p>
                @endif
                @forelse ($evaluaciones as $evaluacion)
                    <div class="flex flex-wrap items-baseline justify-between gap-2 text-14" wire:key="evaluacion-{{ $evaluacion->id }}">
                        <span>{{ $evaluacion->evaluador?->name }}@if ($evaluacion->puntaje !== null) · {{ \App\Support\Formato::puntaje($evaluacion->puntaje) }} @endif</span>
                        <x-ui.estado :valor="$evaluacion->estado" />
                    </div>
                @empty
                    @if ($evaluacionesOcultas === 0)
                        <p class="m-0 text-14 text-neutral-700">Aún no hay evaluaciones registradas.</p>
                    @endif
                @endforelse
            </x-ui.card>

            @can('gestionarNotas', $postulacion)
                <section id="notas" class="order-last grid gap-2 lg:order-none" aria-labelledby="notas-titulo">
                    <div>
                        <h2 id="notas-titulo" class="m-0 text-16">Notas del equipo</h2>
                        <p class="m-0 text-13 text-neutral-700">Solo las ve tu equipo: nunca el candidato ni otras empresas.</p>
                    </div>
                    <livewire:postulaciones.notas :postulacion-id="$postulacion->id" :key="'notas-'.$postulacion->id" />
                </section>
            @endcan

            @if ($otrosProcesos->isNotEmpty())
                <x-ui.card kicker="Otros procesos de esta persona" class="order-last lg:order-none">
                    @foreach ($otrosProcesos as $otro)
                        <p class="m-0 text-14" wire:key="otro-{{ $otro->id }}">
                            <a href="{{ route('postulaciones.show', $otro) }}" wire:navigate>{{ \App\Support\Formato::vacante($otro->vacante) }}</a>
                            · {{ $otro->estaRetirada() ? 'Retirada' : $otro->etapa->etiqueta() }}
                        </p>
                    @endforeach
                </x-ui.card>
            @endif

            <x-ui.card kicker="Historial" class="order-last lg:order-none">
                @if ($historial->isEmpty())
                    <p class="m-0 text-14 text-neutral-700">Todavía no hay movimientos registrados.</p>
                @else
                    <ol class="m-0 grid list-none gap-3 p-0">
                        @foreach ($historial as $hecho)
                            <li class="flex gap-2 text-14">
                                <x-ui.icon :name="$hecho['icono']" :size="16" class="mt-[3px] shrink-0 text-neutral-600" />
                                <div class="min-w-0">
                                    <p class="m-0">{{ $hecho['texto'] }}</p>
                                    <p class="m-0 text-12 text-neutral-700">{{ \App\Support\Formato::fechaHora($hecho['fecha']) }}@if ($hecho['actor']) · {{ $hecho['actor'] }}@endif</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-ui.card>
        </aside>
    </div>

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
