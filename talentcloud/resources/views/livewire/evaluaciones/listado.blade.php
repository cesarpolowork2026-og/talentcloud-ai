{{-- Pantalla "Evaluaciones" del prototipo (TalentCloud App.dc.html, isEvaluaciones). --}}
<div>
    <x-ui.se-actualiza />
    <x-ui.page-header title="Evaluaciones" subtitle="Resultados de las evaluaciones registradas por los reclutadores." compact>
        <x-slot:actions>
            <x-ui.button wire:click="exportar" wire:loading.attr="disabled" wire:target="exportar">Exportar a Excel</x-ui.button>
            @can('create', App\Models\Evaluacion::class)
                <x-ui.button variant="primary" wire:click="abrirFormulario">+ Nueva evaluación</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="-mt-2 mb-5 flex flex-wrap items-center gap-3">
        <span id="evaluaciones-vista" class="text-13 text-neutral-700">Ver como</span>
        <x-ui.seg labelledby="evaluaciones-vista">
            <x-ui.seg-option name="vista" value="lista" wire:model.live="vista">Lista</x-ui.seg-option>
            <x-ui.seg-option name="vista" value="comparar" wire:model.live="vista">Comparar finalistas</x-ui.seg-option>
        </x-ui.seg>
    </div>

    @if ($vista === 'comparar')
        {{-- Comparar: las postulaciones evaluadas de una vacante, lado a lado. Ordena; no decide. --}}
        @if (! $vacanteElegida)
            <x-ui.empty-state icon="clipboard-text" message="Todavía no hay evaluaciones para comparar. Cuando evalúes a quienes entrevistaste, aquí los verás lado a lado." />
        @else
            <div class="mb-4 flex flex-wrap items-end gap-3">
                <x-ui.field label="Vacante" for="comparar-vacante">
                    <x-ui.buscador id="comparar-vacante" metodo="buscarVacantesEvaluadas" modelo="vacanteComparada" :etiqueta="App\Support\Formato::vacante($vacanteElegida)" placeholder="Busca una vacante evaluada…" class="w-[320px] max-w-full" />
                </x-ui.field>
            </div>
            @php
                $mejor = collect($comparativa)->max('promedio');
                // Radar: hasta tres personas con notas en al menos tres criterios, en el orden de la tabla (por puntaje).
                $paraElRadar = collect($comparativa)
                    ->filter(fn (array $f) => collect($f['criterios'])->filter(fn ($v) => $v !== null)->count() >= 3)
                    ->take(3)->values();
            @endphp
            @if ($paraElRadar->count() >= 2)
                <x-ui.card class="mb-6 !bg-white">
                    <div class="card-kicker">Perfil por criterio</div>
                    <p class="m-0 max-w-[80ch] text-13 text-neutral-700">
                        {{ $paraElRadar->count() === count($comparativa) ? 'Las personas evaluadas' : 'Las '.$paraElRadar->count().' con mayor puntaje' }}, superpuestas sobre los mismos criterios (de 0 a 10).
                        Los números exactos están en la tabla de abajo; es un resumen visual de lo evaluado, no una recomendación.
                    </p>
                    <x-grafico.radar-comparativo
                        :ejes="collect($criterios)->map(fn ($c) => ['etiqueta' => $c->etiqueta()])->all()"
                        :series="$paraElRadar->map(fn (array $f) => [
                            'nombre' => $f['candidato'],
                            'promedio' => $f['promedio'],
                            'valores' => collect($criterios)->map(fn ($c) => $f['criterios'][$c->value])->all(),
                        ])->all()"
                    />
                </x-ui.card>
            @endif
            <x-ui.table>
                <x-slot:head>
                    <th>Candidato</th>
                    @foreach ($criterios as $criterio)
                        <th>{{ $criterio->etiqueta() }}</th>
                    @endforeach
                    <th>Puntaje</th><th>Coincidencia IA</th><th>Etapa</th>
                </x-slot:head>
                @foreach ($comparativa as $fila)
                    <tr wire:key="comparar-{{ $fila['postulacion_id'] }}">
                        <td>
                            <a href="{{ route('postulaciones.show', $fila['postulacion_id']) }}" wire:navigate class="font-semibold">{{ $fila['candidato'] }}</a>
                            <div class="text-12 text-neutral-700">{{ $fila['evaluaciones'] }} {{ $fila['evaluaciones'] === 1 ? 'evaluación' : 'evaluaciones' }}</div>
                        </td>
                        @foreach ($criterios as $criterio)
                            @php($nota = $fila['criterios'][$criterio->value])
                            <td>{{ $nota === null ? '—' : str_replace('.', ',', (string) $nota) }}</td>
                        @endforeach
                        <td class="whitespace-nowrap">
                            <span class="font-semibold">{{ $fila['promedio'] === null ? '—' : str_replace('.', ',', (string) $fila['promedio']) }}/10</span>
                            @if ($fila['promedio'] !== null && $fila['promedio'] === $mejor && count($comparativa) > 1)
                                <x-ui.tag tone="accent" class="ml-1">Mayor puntaje</x-ui.tag>
                            @endif
                        </td>
                        <td>{{ $fila['match'] === null ? '—' : $fila['match'].'%' }}</td>
                        <td><x-ui.tag tone="neutral">{{ $fila['etapa'] }}</x-ui.tag></td>
                    </tr>
                @endforeach
            </x-ui.table>
            <p class="mt-3 max-w-[80ch] text-13 text-neutral-700">
                Promedio de cada criterio entre quienes evaluaron a cada persona, ordenado por puntaje. «Mayor puntaje» resume solo las evaluaciones registradas:
                no sustituye lo que viste en la entrevista ni las notas del equipo, y la decisión es tuya.
            </p>
        @endif
    @else
    <x-ui.listado-controles placeholder="Buscar candidato o vacante…" />

    @if ($filas->isEmpty())
        @if ($this->hayFiltros())
            <x-ui.empty-state icon="clipboard-text" message="No se encontraron evaluaciones." />
        @else
            <x-ui.empty-state ilustracion="sin-evaluaciones" titulo="Aún no hay evaluaciones" message="Se registran después de una entrevista realizada: puntúas cada criterio y aquí verás los resultados de todo el equipo.">
                @can('create', App\Models\Evaluacion::class)
                    <x-ui.button variant="primary" class="mt-4" wire:click="abrirFormulario">+ Nueva evaluación</x-ui.button>
                @endcan
            </x-ui.empty-state>
        @endif
    @else
        <x-ui.actualizable><x-ui.table>
            <x-slot:head>
                <th>Candidato</th><th>Vacante</th>@if ($vistaGlobal)<th>Empresa</th>@endif<th>Evaluador</th><th>Puntaje</th><th>Estado</th>
            </x-slot:head>
            @foreach ($filas as $evaluacion)
                <tr class="tc-row" wire:key="evaluacion-{{ $evaluacion->id }}" wire:click="verDetalle({{ $evaluacion->id }})">
                    <td><x-ui.boton-fila wire:click.stop="verDetalle({{ $evaluacion->id }})">{{ $evaluacion->postulacion?->candidato?->nombre }}</x-ui.boton-fila></td>
                    <td>{{ $evaluacion->postulacion?->vacante?->titulo }}</td>
                    @if ($vistaGlobal)
                        <td>{{ $evaluacion->postulacion?->vacante?->empresa?->nombre }}</td>
                    @endif
                    <td>{{ $evaluacion->evaluador?->name }}</td>
                    <td>{{ \App\Support\Formato::puntaje($evaluacion->puntaje) }}</td>
                    <td><x-ui.estado :valor="$evaluacion->estado" /></td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $filas->links() }}</x-ui.actualizable>
    @endif
    @endif

    {{-- Detalle (prototipo: "Evaluación · {candidato}") + criterios y comentario --}}
    <x-ui.dialog wire:model="mostrarDetalle" :title="'Evaluación · '.$seleccionada?->postulacion?->candidato?->nombre" max-width="480px">
        @if ($seleccionada)
            <p class="m-0 whitespace-pre-line">Vacante: {{ App\Support\Formato::vacante($seleccionada->postulacion?->vacante) }}
Evaluador: {{ $seleccionada->evaluador?->name }}
Puntaje: {{ \App\Support\Formato::puntaje($seleccionada->puntaje) }}
Estado: {{ $seleccionada->estado->etiqueta() }}</p>
            @if ($seleccionada->criterios)
                <ul class="m-0 mt-3 grid gap-1 pl-0 text-14" aria-label="Criterios">
                    @foreach ($seleccionada->criterios as $criterio)
                        <li class="flex justify-between gap-3 border-b border-divider pb-1">
                            <span>{{ $criterio['nombre'] }}</span><span class="text-neutral-700">{{ \App\Support\Formato::puntaje($criterio['puntaje']) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($seleccionada->comentario)
                <p class="m-0 mt-3 whitespace-pre-line text-14 italic text-neutral-800">"{{ $seleccionada->comentario }}"</p>
            @endif
        @endif
        <x-slot:actions>
            <x-ui.button x-on:click="open = false">Cerrar</x-ui.button>
            @if ($seleccionada)
                <x-ui.button :href="route('candidatos.show', $seleccionada->postulacion?->candidato_id)" wire:navigate>Ver candidato</x-ui.button>
                @can('update', $seleccionada)
                    <x-ui.button variant="primary" wire:click="editar({{ $seleccionada->id }})">Editar</x-ui.button>
                @endcan
            @endif
        </x-slot:actions>
    </x-ui.dialog>

    {{-- "+ Nueva evaluación" / "Editar" --}}
    <x-ui.dialog wire:model="mostrarFormulario" :title="$editando ? 'Editar evaluación · '.$enEdicion?->postulacion?->candidato?->nombre : 'Nueva evaluación'" max-width="480px">
        <form wire:submit="guardar" id="form-evaluacion" class="grid gap-3">
            @if (! $editando)
                <x-ui.field label="Candidato y vacante" for="evaluacion-postulacion" error="postulacionId" hint="Aparecen los candidatos con una entrevista realizada que aún no evaluaste.">
                    <x-ui.buscador id="evaluacion-postulacion" metodo="buscarPostulacionesPorEvaluar" modelo="postulacionId" :etiqueta="$etiquetaDePostulacion" placeholder="Busca por candidato o vacante…" error="postulacionId" />
                </x-ui.field>
            @endif

            <fieldset class="grid gap-3 sm:grid-cols-2">
                <legend class="mb-1 text-13 text-neutral-700">Criterios (de 0 a 10)</legend>
                @foreach ($criterios as $criterio)
                    <x-ui.field :label="$criterio->etiqueta()" :for="'criterio-'.$criterio->value" :error="'puntajes.'.$criterio->value">
                        <x-ui.input
                            type="number" min="0" max="10" step="0.1" inputmode="decimal"
                            wire:model.blur="puntajes.{{ $criterio->value }}"
                            :id="'criterio-'.$criterio->value"
                            :error="'puntajes.'.$criterio->value"
                        />
                    </x-ui.field>
                @endforeach
            </fieldset>
            @error('puntajes')
                <p class="field-error -mt-2" role="alert">{{ $message }}</p>
            @enderror
            <p class="m-0 text-14" aria-live="polite">Promedio: <strong>{{ \App\Support\Formato::puntaje($this->promedio) }}</strong></p>

            <x-ui.field label="Comentario" for="evaluacion-comentario" error="comentario">
                <x-ui.textarea wire:model="comentario" id="evaluacion-comentario" rows="3" error="comentario" />
            </x-ui.field>
            <x-ui.field label="Estado" for="evaluacion-estado" error="estadoEvaluacion">
                <x-ui.select wire:model="estadoEvaluacion" id="evaluacion-estado" :options="$estados" class="w-full" />
            </x-ui.field>
        </form>
        <x-slot:actions>
            <x-ui.button x-on:click="open = false">Cancelar</x-ui.button>
            <x-ui.button type="submit" form="form-evaluacion" variant="primary" wire:loading.attr="disabled" wire:target="guardar">Guardar</x-ui.button>
        </x-slot:actions>
    </x-ui.dialog>
</div>
