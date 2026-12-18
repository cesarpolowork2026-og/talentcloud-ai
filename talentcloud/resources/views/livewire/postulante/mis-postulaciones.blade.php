{{-- "Mis postulaciones" del prototipo (TalentCloud App.dc.html, isPostulante). --}}
@use('App\Enums\EstadoDeMiPostulacion')
@use('App\Livewire\Postulante\MisPostulaciones')
@use('App\Support\Formato')
@use('App\Support\RecorridoDelPostulante')
<div wire:poll.15s.visible="revisarCambios">
    <x-ui.page-header title="Mis postulaciones" subtitle="Sigue el estado de tus procesos de selección." />
    <p class="-mt-3 mb-5 max-w-[80ch] text-13 text-neutral-700">En cada proceso, la IA solo orienta a la empresa: una persona revisa tu CV y decide. Si quieres que alguien revise un resultado o te lo explique, <a href="{{ route('privacidad') }}#derechos">escríbenos</a>.</p>

    {{-- De un vistazo: cuántos procesos siguen en marcha, qué entrevistas vienen y cuántos terminaron. --}}
    @if (! $verQuitadas && $postulaciones->isNotEmpty())
        <div class="mb-5 grid grid-cols-3 gap-3">
            <x-ui.stat label="En curso" :value="$resumen['en_curso']" />
            {{-- Una entrevista es una buena noticia, no una alarma: cifra destacada en el color de «en curso», no en el rosa de lo urgente. --}}
            <x-ui.stat label="Entrevistas próximas" :value="$resumen['entrevistas']" :highlight="$resumen['entrevistas'] > 0" />
            <x-ui.stat label="Finalizadas" :value="$resumen['finalizadas']" />
        </div>
    @endif

    {{-- Quitar de la lista (solo se oculta aquí: la empresa conserva su historial) y volver a verlas. --}}
    @if ($verQuitadas || $finalizadas > 0 || $quitadas > 0)
        <div class="-mt-3 mb-4 flex flex-wrap items-center gap-3 text-14">
            @if ($verQuitadas)
                <span class="text-neutral-700">Estas son las postulaciones que quitaste de tu lista. Puedes volver a mostrar cualquiera.</span>
                <x-ui.button size="sm" wire:click="alternarQuitadas">Volver a mis postulaciones</x-ui.button>
            @else
                @if ($finalizadas > 0)
                    <x-ui.button size="sm" wire:click="$set('mostrarQuitarFinalizadas', true)">Quitar las finalizadas ({{ $finalizadas }})</x-ui.button>
                @endif
                @if ($quitadas > 0)
                    <button type="button" wire:click="alternarQuitadas" class="text-neutral-700 underline hover:text-accent-700">Ver las que quitaste ({{ $quitadas }})</button>
                @endif
            @endif
            <x-ui.action-message on="postulaciones-quitadas">Listo: las quitamos de tu lista. Puedes volver a verlas en «Ver las que quitaste».</x-ui.action-message>
        </div>
    @endif

    <div class="grid items-start gap-6 md:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        @if ($postulaciones->isEmpty() && $verQuitadas)
            <x-ui.empty-state icon="eye" message="No quitaste ninguna postulación de tu lista." />
        @elseif ($postulaciones->isEmpty() && $quitadas > 0)
            <x-ui.empty-state icon="check-circle" message="No tienes postulaciones en tu lista: quitaste todas.">
                <x-ui.button variant="primary" class="mt-4" :href="route('postulante.vacantes')" wire:navigate>Ver vacantes abiertas</x-ui.button>
            </x-ui.empty-state>
        @elseif ($postulaciones->isEmpty())
            <x-ui.empty-state ilustracion="sin-postulaciones" titulo="Todavía no tienes postulaciones" :message="$sinCv ? 'Empieza por subir tu CV en «Mi CV»: con él verás dónde encajas y postularás en un clic.' : 'Postula en un clic a las vacantes que te interesen: tu CV ya está listo.'">
                <div class="mt-4 flex flex-wrap justify-center gap-2">
                    @if ($sinCv)
                        <x-ui.button variant="primary" :href="route('postulante.cv')" wire:navigate>Subir mi CV</x-ui.button>
                    @endif
                    <x-ui.button :variant="$sinCv ? 'secondary' : 'primary'" :href="route('postulante.vacantes')" wire:navigate>Ver vacantes abiertas</x-ui.button>
                </div>
            </x-ui.empty-state>
        @else
            {{-- Desde 768 px, la tabla; en el teléfono una tarjeta por postulación (la tabla recortaba la columna Fecha). --}}
            <ul class="m-0 grid list-none gap-3 p-0 md:hidden" aria-label="Mis postulaciones">
                @foreach ($postulaciones as $postulacion)
                    <li wire:key="mi-postulacion-tarjeta-{{ $postulacion->id }}">
                        <x-ui.card class="tarjeta-clicable" wire:click="verDetalle({{ $postulacion->id }})">
                            <div class="card-kicker">{{ $postulacion->vacante?->empresa?->nombre }}</div>
                            <div class="card-title m-0">
                                <x-ui.boton-fila wire:click.stop="verDetalle({{ $postulacion->id }})">{{ $postulacion->vacante?->titulo }}</x-ui.boton-fila>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <x-ui.estado :valor="EstadoDeMiPostulacion::de($postulacion)" class="whitespace-nowrap" />
                                <span class="text-13 text-neutral-600" data-actualizado>Actualizado {{ Formato::haceDias(EstadoDeMiPostulacion::ultimoCambio($postulacion)) }}</span>
                            </div>
                            <x-postulante.progreso :estado="EstadoDeMiPostulacion::de($postulacion)" compacto />
                            <p class="m-0 text-13 text-neutral-700">{{ EstadoDeMiPostulacion::de($postulacion)->siguientePaso($entrevistasPorPostulacion[$postulacion->id] ?? []) }}</p>
                        </x-ui.card>
                    </li>
                @endforeach
            </ul>

            <div class="hidden md:block">
            <x-ui.table>
                <x-slot:head>
                    <th>Vacante</th><th>Empresa</th><th>Estado</th><th>Fecha de postulación</th>
                </x-slot:head>
                @foreach ($postulaciones as $postulacion)
                    <tr class="tc-row" wire:key="mi-postulacion-{{ $postulacion->id }}" wire:click="verDetalle({{ $postulacion->id }})">
                        <td>
                            <x-ui.boton-fila wire:click.stop="verDetalle({{ $postulacion->id }})">{{ $postulacion->vacante?->titulo }}</x-ui.boton-fila>
                            <p class="m-0 mt-1 text-13 text-neutral-700">{{ EstadoDeMiPostulacion::de($postulacion)->siguientePaso($entrevistasPorPostulacion[$postulacion->id] ?? []) }}</p>
                        </td>
                        <td>{{ $postulacion->vacante?->empresa?->nombre }}</td>
                        <td>
                            {{-- En una línea: «No seleccionado» partido en dos se leía como dos estados. --}}
                            <x-ui.estado :valor="EstadoDeMiPostulacion::de($postulacion)" class="whitespace-nowrap" />
                            <x-postulante.progreso :estado="EstadoDeMiPostulacion::de($postulacion)" compacto class="mt-2" />
                            <p class="m-0 mt-1 whitespace-nowrap text-12 text-neutral-600" data-actualizado>Actualizado {{ Formato::haceDias(EstadoDeMiPostulacion::ultimoCambio($postulacion)) }}</p>
                        </td>
                        <td class="whitespace-nowrap text-neutral-600">{{ Formato::fechaCorta($postulacion->created_at) }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
            </div>
        @endif

        <div class="grid gap-3">
            @if ($proximas->isNotEmpty())
                <x-ui.card elev="sm" class="!bg-white">
                    <div class="card-kicker">Próximas entrevistas</div>
                    <ul class="m-0 grid list-none gap-2 p-0">
                        @foreach ($proximas as $entrevista)
                            @php($suPostulacion = $postulaciones->firstWhere('id', $entrevista->postulacion_id))
                            <x-postulante.entrevista
                                :entrevista="$entrevista"
                                :vacante="$suPostulacion?->vacante?->titulo.' · '.$suPostulacion?->vacante?->empresa?->nombre"
                                wire:key="proxima-{{ $entrevista->id }}"
                            />
                        @endforeach
                    </ul>
                </x-ui.card>
            @endif
            @if ($paraTi->isNotEmpty())
                <x-ui.card elev="sm" class="card-ia">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="card-kicker m-0 !text-ia-800">Vacantes para ti</h2>
                        @if ($paraTi->every(fn ($v) => $v->encaje->conIa()))
                            <x-ui.ia-sello />
                        @endif
                    </div>
                    <p class="m-0 text-13 text-neutral-700">Donde mejor encaja tu CV y aún no postulaste.</p>
                    <ul class="m-0 grid list-none gap-3 p-0">
                        @foreach ($paraTi as $vacante)
                            <li class="grid gap-1 border-t border-ia-200 pt-3" wire:key="para-ti-{{ $vacante->id }}">
                                <a href="{{ route('postulante.vacantes.show', $vacante->id) }}" wire:navigate class="font-semibold text-neutral-900 hover:text-accent-700">{{ $vacante->titulo }}</a>
                                <span class="text-13 text-neutral-700">{{ $vacante->empresa?->nombre }} · {{ $vacante->lugarYModalidad() }}</span>
                                <div class="flex items-center gap-2">
                                    <div class="barra-encaje flex-1" role="img" aria-label="Encaje con tu CV: {{ $vacante->encaje->porcentaje() }} %"><span style="background: {{ $vacante->encaje->conIa() ? ($vacante->encaje->nivel() === 'alto' ? 'var(--color-ia-700)' : 'var(--color-ia-500)') : 'var(--color-accent-700)' }}; width: {{ $vacante->encaje->porcentaje() }}%"></span></div>
                                    <span @class(['tabular text-13 font-semibold', 'text-ia-800' => $vacante->encaje->conIa(), 'text-neutral-900' => ! $vacante->encaje->conIa()])>{{ $vacante->encaje->porcentaje() }} %</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <x-ui.button size="sm" :href="route('postulante.vacantes').'?ordenar=compatibles'" wire:navigate>Ver todas por encaje</x-ui.button>
                </x-ui.card>
            @endif
            {{-- El CV vive en «Mi CV»; aquí, solo cuál es y el acceso. --}}
            <x-ui.card elev="sm">
                <h2 class="card-kicker m-0">Mi CV</h2>
                <p class="m-0 break-words text-14 text-neutral-900">@if ($nombreCv)<x-ui.nombre-archivo :nombre="$nombreCv" />@else Aún no subiste tu CV. @endif</p>
                <div><x-ui.button size="sm" :variant="$nombreCv ? 'secondary' : 'primary'" :href="route('postulante.cv')" wire:navigate>{{ $nombreCv ? 'Ver mi CV' : 'Subir mi CV' }}</x-ui.button></div>
            </x-ui.card>
        </div>
    </div>

    {{-- Detalle (prototipo: título = vacante) --}}
    <x-ui.dialog wire:model="mostrarDetalle" :title="$seleccionada?->vacante?->titulo" max-width="460px">
        @if ($seleccionada)
            @php($estadoSel = EstadoDeMiPostulacion::de($seleccionada))
            @php($competencias = MisPostulaciones::competenciasIdentificadas($seleccionada))
            <x-postulante.progreso :estado="$estadoSel" :enviada="$seleccionada->created_at" :desde="$seleccionada->etapa_cambiada_at" class="mb-4" />

            <div class="grid gap-1 rounded border border-accent-200 bg-accent-100 p-3" role="note" aria-label="Siguiente paso">
                <p class="m-0 text-12 font-semibold uppercase tracking-[0.06em] text-accent-800">{{ $estadoSel->puedeRetirarse() ? 'Siguiente paso' : 'Qué sigue' }}</p>
                <p class="m-0 text-14 text-neutral-900">{{ $estadoSel->siguientePasoSinRotulo($entrevistasPorPostulacion[$seleccionada->id] ?? []) }}</p>
            </div>

            <dl class="m-0 mt-4 grid grid-cols-[110px_minmax(0,1fr)] gap-x-3 gap-y-2 text-14">
                <dt class="text-neutral-700">Empresa</dt>
                <dd class="m-0 text-neutral-900">{{ $seleccionada->vacante?->empresa?->nombre }}</dd>
                <dt class="text-neutral-700">Estado</dt>
                <dd class="m-0 grid gap-1 justify-items-start">
                    <x-ui.estado :valor="$estadoSel" />
                    <span class="text-13 text-neutral-700">{{ $estadoSel->explicacion() }}</span>
                </dd>
                {{-- Cada estado que se le comunicó, con su fecha (también si no siguió adelante: es lo que pasó, no se inventa). --}}
                <dt class="text-neutral-700">Recorrido</dt>
                <dd class="m-0">
                    <ol class="m-0 grid list-none gap-1 p-0" data-recorrido>
                        @foreach (RecorridoDelPostulante::de($seleccionada, $seleccionada->etapas) as $paso)
                            <li class="flex flex-wrap items-center gap-2">
                                <span class="w-12 text-13 tabular-nums text-neutral-700">{{ Formato::fechaCorta($paso['desde']) }}</span>
                                <span class="text-neutral-900">{{ $paso['estado']->etiqueta() }}</span>
                            </li>
                        @endforeach
                    </ol>
                </dd>
                @if ($competencias)
                    <dt class="text-neutral-700">Tu CV</dt>
                    <dd class="m-0 text-neutral-900">
                        {{-- En positivo y completo: lo que cumple y lo que cumple en parte (no solo «0 de 6»). --}}
                        @if ($competencias[0] === 0 && $competencias[1] > 0)
                            Cumples en parte {{ $competencias[1] }} de {{ $competencias[2] }} {{ $competencias[2] === 1 ? 'requisito' : 'requisitos' }}
                        @else
                            Cumples {{ $competencias[0] }} de {{ $competencias[2] }} {{ $competencias[2] === 1 ? 'requisito' : 'requisitos' }}{{ $competencias[1] > 0 ? ' y '.$competencias[1].' en parte' : '' }}
                        @endif
                        <span class="text-13 text-neutral-700">· según la IA</span>
                    </dd>
                @endif
            </dl>
            @if ($seleccionada->vacante && $estadoSel->puedeRetirarse())
                <p class="m-0 mt-3 text-13"><a href="{{ route('postulante.vacantes.show', $seleccionada->vacante_id) }}" wire:navigate class="underline">Ver esta vacante</a></p>
            @endif

            {{-- No seleccionado: en lugar de un «no» sin más, el motivo (si la empresa lo dio) y qué reforzar. --}}
            @if (EstadoDeMiPostulacion::de($seleccionada) === EstadoDeMiPostulacion::NoSeleccionado)
                @php($retro = MisPostulaciones::retroalimentacion($seleccionada))
                <section class="ia-bloque mt-4" aria-labelledby="retro-titulo">
                    <h3 id="retro-titulo" class="ia-bloque-titulo m-0 text-15">Para tus próximas postulaciones</h3>
                    @if ($seleccionada->motivo_descarte)
                        <p class="m-0 text-14 text-neutral-800"><strong class="font-semibold">Motivo:</strong> {{ $seleccionada->motivo_descarte->paraElPostulante() }}</p>
                    @endif
                    @if ($retro['cumpliste'] !== [])
                        <p class="m-0 text-14 text-neutral-800"><span aria-hidden="true" class="font-semibold text-exito-700">✓</span> Tu CV mostró: {{ implode(', ', $retro['cumpliste']) }}.</p>
                    @endif
                    @if ($retro['reforzar'] !== [])
                        <p class="m-0 text-14 text-neutral-800"><span aria-hidden="true" class="font-semibold text-ia-700">→</span> Si tienes experiencia en {{ implode(', ', $retro['reforzar']) }}, destácala en tu CV: lo pedían y la IA no lo encontró claro.</p>
                    @endif
                    <div><x-ui.button size="sm" variant="ia" :href="route('postulante.vacantes').'?ordenar=compatibles'" wire:navigate>Ver vacantes donde encajo</x-ui.button></div>
                </section>
            @endif

            @php($susEntrevistas = $entrevistasPorPostulacion->get($seleccionada->id, collect()))
            @if ($susEntrevistas->isNotEmpty())
                <h3 class="mb-0 mt-4 text-15">Entrevistas</h3>
                <ul class="m-0 mt-2 grid list-none gap-2 p-0">
                    @foreach ($susEntrevistas as $entrevista)
                        <x-postulante.entrevista :entrevista="$entrevista" wire:key="entrevista-{{ $entrevista->id }}" />
                    @endforeach
                </ul>
            @endif

            @error('retiro')
                <p class="field-error m-0 mt-3" role="alert">{{ $message }}</p>
            @enderror
            <x-ui.action-message on="postulacion-retirada" class="mt-3">Retiraste tu postulación. Avisamos a la empresa.</x-ui.action-message>
        @endif
        <x-slot:actions>
            {{-- Lo irreversible a la izquierda y aparte; «Quitar de mi lista» solo cuando el proceso terminó (en curso, antes habría que retirarse). --}}
            <div class="mr-auto flex flex-wrap gap-2">
                @if ($seleccionada?->oculta_para_postulante_at)
                    <x-ui.button variant="ghost" wire:click="volverAMostrar">Volver a mostrar en mi lista</x-ui.button>
                @elseif ($seleccionada && EstadoDeMiPostulacion::de($seleccionada)->puedeRetirarse())
                    <x-ui.button variant="ghost" class="!text-accent-2-700" wire:click="confirmarRetiro">Retirar postulación</x-ui.button>
                @elseif ($seleccionada)
                    <x-ui.button variant="ghost" wire:click="confirmarQuitar">Quitar de mi lista</x-ui.button>
                @endif
            </div>
            <x-ui.button variant="primary" x-on:click="open = false">Cerrar</x-ui.button>
        </x-slot:actions>
    </x-ui.dialog>

    {{-- Retirar postulación --}}
    <x-ui.confirm
        wire:model="mostrarRetiro"
        :title="'Retirar tu postulación a '.($seleccionada?->vacante?->titulo ?? '')"
        action-label="Retirar postulación"
        action="retirar"
    >
        {{ $seleccionada?->vacante?->empresa?->nombre }} dejará de considerarte para esta vacante y se cancelarán tus entrevistas pendientes. No se puede deshacer.
    </x-ui.confirm>

    {{-- Quitar de mi lista: si sigue en curso, antes se retira. --}}
    @php($enCurso = $seleccionada && EstadoDeMiPostulacion::de($seleccionada)->puedeRetirarse())
    <x-ui.confirm
        wire:model="mostrarQuitar"
        :title="'Quitar '.($seleccionada?->vacante?->titulo ?? 'la postulación').' de tu lista'"
        :action-label="$enCurso ? 'Retirar y quitar' : 'Quitar de mi lista'"
        action="quitar"
    >
        @if ($enCurso)
            Esta postulación sigue en curso: para quitarla, primero se retira. {{ $seleccionada?->vacante?->empresa?->nombre }} dejará de considerarte y se cancelarán tus entrevistas pendientes. El retiro no se puede deshacer.
        @else
            Dejará de aparecer en «Mis postulaciones». No se borra nada: podrás volver a verla en «Ver las que quitaste».
        @endif
    </x-ui.confirm>

    <x-ui.confirm
        wire:model="mostrarQuitarFinalizadas"
        title="Quitar las postulaciones finalizadas"
        action-label="Quitar de mi lista"
        action="quitarFinalizadas"
    >
        Se quitarán de tu lista las {{ $finalizadas }} postulaciones que ya terminaron (contratado, no seleccionado, cerrada o retirada). Las que siguen en curso no cambian. No se borra nada: podrás volver a verlas en «Ver las que quitaste».
    </x-ui.confirm>
</div>
