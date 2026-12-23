{{-- Detalle de vacante: datos, requisitos y ciclo de vida, con los componentes del prototipo. --}}
@use('App\Enums\EstadoVacante')
<div>
    <x-ui.se-actualiza />
    <x-ui.page-header :title="$vacante->titulo" compact>
        <x-slot:breadcrumbs>
            <x-ui.breadcrumb :items="[['label' => 'Vacantes', 'href' => route('vacantes.index')], ['label' => $vacante->titulo]]" />
        </x-slot:breadcrumbs>
        <x-slot:actions>
            @if (Route::has('seleccion.show'))
                <x-ui.button :href="route('seleccion.show', $vacante)" wire:navigate>Ver selección</x-ui.button>
            @endif
            @can('cambiarEstado', $vacante)
                @foreach ($transiciones as $destino)
                    @if ($destino === EstadoVacante::Cerrada)
                        {{-- Secundario: cerrar es el último paso, no la acción principal de la página (pide confirmación; Selección sugiere cerrarla con los puestos cubiertos). --}}
                        <x-ui.button variant="secondary" wire:click="$set('mostrarCierre', true)">{{ $destino->accionDesde($vacante->estado) }}</x-ui.button>
                    @else
                        <x-ui.button :variant="$destino === EstadoVacante::Abierta ? 'primary' : 'secondary'" wire:click="cambiarEstado('{{ $destino->value }}')">
                            {{ $destino->accionDesde($vacante->estado) }}
                        </x-ui.button>
                    @endif
                @endforeach
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-6 flex flex-wrap items-center gap-2 text-15 text-neutral-700">
        <x-ui.estado :valor="$vacante->estado" />
        <span>{{ $vacante->empresa?->nombre }} · {{ $vacante->lugarYModalidad() }} · {{ $vacante->postulaciones_count }} {{ $vacante->postulaciones_count === 1 ? 'candidato' : 'candidatos' }}{{ $vacante->puestos > 1 ? ' · '.$vacante->puestos.' puestos' : '' }}</span>
        {{-- Responsable: quien la lleva; recibe los avisos de nuevas postulaciones y la ve primero en «Mi día». --}}
        @if ($puedeAsignar && $equipo !== [])
            <label class="flex items-center gap-2 text-14">
                <span class="text-neutral-700">Responsable</span>
                <select wire:model.live="responsableId" class="input !h-8 !w-auto !py-0 text-14">
                    @if ($vacante->responsable_id === null)
                        <option value="">Sin asignar</option>
                    @endif
                    @if ($vacante->responsable && ! $vacante->responsable->estaActivo())
                        <option value="{{ $vacante->responsable_id }}">{{ $vacante->responsable->name }} (inactivo)</option>
                    @endif
                    @foreach ($equipo as $id => $nombre)
                        <option value="{{ $id }}">{{ $nombre }}</option>
                    @endforeach
                </select>
            </label>
        @else
            <span>· Responsable: {{ $vacante->responsable?->name ?? 'sin asignar' }}</span>
        @endif
        @error('responsable')
            <span class="field-error w-full text-14" role="alert">{{ $message }}</span>
        @enderror
        @if ($vacante->estado === EstadoVacante::EnRevision)
            <span class="w-full text-14">No se publica ni recibe postulaciones nuevas; el proceso con quienes ya postularon sigue igual.</span>
        @endif
        @if ($vacante->estado === EstadoVacante::Abierta)
            {{-- Publicada: tiene página en la bolsa pública de empleos y se puede difundir. --}}
            <x-vacantes.compartir :vacante="$vacante" class="sm:ml-auto" />
        @endif
    </div>

    @error('estado')
        <p class="field-error -mt-3 mb-4 text-14" role="alert">{{ $message }}</p>
    @enderror

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        {{-- Requisitos --}}
        <section>
            <h2 class="mb-1 text-16">Requisitos</h2>
            <p class="mb-3 text-13 text-neutral-600">Lo que pide la vacante. La IA compara cada requisito con los CV y explica la evidencia; la importancia (de 1 a 5) define cuánto cuenta en la coincidencia global.</p>

            @if ($vacante->requisitos->isEmpty())
                <x-ui.empty-state icon="list-checks" message="Todavía no hay requisitos. Agrega al menos uno para publicar la vacante." class="!py-6" />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <th>Competencia</th><th>Tipo</th><th>Importancia</th><th>Años mín.</th>
                        @if ($editable)
                            <th><span class="sr-only">Acciones</span></th>
                        @endif
                    </x-slot:head>
                    @foreach ($vacante->requisitos as $requisito)
                        <tr wire:key="requisito-{{ $requisito->id }}">
                            <td>
                                {{ $requisito->competencia->nombre }}
                                @if ($requisito->descripcion)
                                    <span class="block text-13 text-neutral-600">{{ $requisito->descripcion }}</span>
                                @endif
                            </td>
                            <td><x-ui.estado :valor="$requisito->tipo" /></td>
                            <td>{{ $requisito->peso }}/5</td>
                            <td>{{ $requisito->anios_minimos ?? '—' }}</td>
                            @if ($editable)
                                <td class="whitespace-nowrap text-right">
                                    <x-ui.button variant="ghost" size="sm" wire:click="editarRequisito({{ $requisito->id }})">Editar</x-ui.button>
                                    <x-ui.button variant="ghost" size="sm" wire:click="confirmarQuitarRequisito({{ $requisito->id }})">Quitar</x-ui.button>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif

            @if ($editable && ! $mostrarEdicionRequisito && $sugeridas !== [])
                <div class="ia-bloque mt-4 grid gap-2">
                    <p class="m-0 text-13 text-neutral-800"><span class="font-semibold">Se piden en vacantes parecidas:</span> elige una para agregarla abajo.</p>
                    <ul class="m-0 flex list-none flex-wrap gap-2 p-0">
                        @foreach ($sugeridas as $sugerida)
                            <li><button type="button" class="tag tag-outline" wire:click="usarSugerencia(@js($sugerida))">+ {{ $sugerida }}</button></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($editable && ! $mostrarEdicionRequisito)
                <form wire:submit="agregarRequisito" class="mt-4 grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_auto_auto_90px_auto]">
                    <x-ui.field label="Competencia" for="req-competencia" error="competencia">
                        <x-ui.input wire:model="competencia" id="req-competencia" list="catalogo-competencias" placeholder="Java" error="competencia" autocomplete="off" />
                    </x-ui.field>
                    <x-ui.field label="Tipo" for="req-tipo">
                        <x-ui.select wire:model="tipo" id="req-tipo" :options="$tipos" />
                    </x-ui.field>
                    <x-ui.field label="Importancia" for="req-peso">
                        <x-ui.select wire:model="peso" id="req-peso" :options="$pesos" />
                    </x-ui.field>
                    <x-ui.field label="Años mín." for="req-anios" error="aniosMinimos">
                        <x-ui.input wire:model="aniosMinimos" id="req-anios" type="number" min="0" max="40" error="aniosMinimos" />
                    </x-ui.field>
                    <x-ui.button type="submit" variant="secondary" wire:loading.attr="disabled">Agregar</x-ui.button>
                </form>
                @if ($avisoRequisito)
                    <p class="m-0 mt-2 flex items-start gap-2 text-14 text-neutral-800" role="status" data-aviso-requisito>
                        <x-ui.icon name="info" :size="16" class="mt-0.5 text-accent-700" />
                        <span>{{ $avisoRequisito }}</span>
                    </p>
                @endif
                <datalist id="catalogo-competencias">
                    @foreach ($catalogo as $nombre)
                        <option value="{{ $nombre }}"></option>
                    @endforeach
                </datalist>
            @endif

            <div class="mt-8">
                <livewire:vacantes.preguntas-filtro :vacante-id="$vacante->id" :key="'preguntas-'.$vacante->id" />
            </div>
        </section>

        {{-- Datos de la vacante --}}
        <x-ui.card kicker="Datos de la vacante" class="!p-6">
            <form wire:submit="guardarDatos" class="contents" x-data="cambiosSinGuardar('vacante-guardada')" x-on:input="marcar()" x-on:change="marcar()">
                <x-ui.field label="Título del puesto" for="vacante-titulo" error="titulo">
                    <x-ui.input wire:model="titulo" id="vacante-titulo" error="titulo" :disabled="! $editable" />
                </x-ui.field>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.field label="Modalidad" for="vacante-modalidad">
                        <x-ui.select wire:model.live="modalidad" id="vacante-modalidad" :options="$modalidades" class="w-full" :disabled="! $editable" />
                    </x-ui.field>
                    @if ($modalidad === 'remoto')
                        <x-ui.field label="Cobertura (opcional)" for="vacante-ubicacion" error="ubicacion" hint="Dónde puede vivir quien postule. Vacío = desde cualquier lugar.">
                            <x-ui.input wire:model="ubicacion" id="vacante-ubicacion" placeholder="Perú, LATAM…" error="ubicacion" :disabled="! $editable" />
                        </x-ui.field>
                    @else
                        <x-ui.field label="Ubicación" for="vacante-ubicacion" error="ubicacion">
                            <x-ui.input wire:model="ubicacion" id="vacante-ubicacion" placeholder="Lima" error="ubicacion" :disabled="! $editable" />
                        </x-ui.field>
                    @endif
                </div>
                {{-- La jornada en su propia fila: en la columna lateral, tres campos juntos cortaban «Tiempo completo». --}}
                <x-ui.field label="Jornada (opcional)" for="vacante-jornada" error="jornada">
                    <x-ui.select wire:model="jornada" id="vacante-jornada" :options="$jornadas" placeholder="Sin indicar" class="w-full" error="jornada" :disabled="! $editable" />
                </x-ui.field>
                <x-ui.field label="Puestos a cubrir" for="vacante-puestos" error="puestos" hint="Cuántas personas vas a contratar con esta vacante. Con todos cubiertos, Selección te sugiere cerrarla.">
                    <x-ui.input type="number" wire:model="puestos" id="vacante-puestos" min="1" max="{{ \App\Models\Vacante::MAXIMO_DE_PUESTOS }}" inputmode="numeric" class="!w-28" error="puestos" :disabled="! $editable" />
                </x-ui.field>
                <x-ui.field label="Experiencia mínima (años, opcional)" for="vacante-experiencia" error="experienciaMinima" hint="Experiencia laboral total que pides. Se compara con la que calcula el análisis del CV: informa, no cambia la coincidencia ni descarta a nadie. Para años en una competencia concreta, usa «Años mín.» del requisito.">
                    <x-ui.input type="number" wire:model="experienciaMinima" id="vacante-experiencia" min="1" max="{{ \App\Models\Vacante::MAXIMO_DE_EXPERIENCIA }}" inputmode="numeric" placeholder="Sin indicar" class="!w-36" error="experienciaMinima" :disabled="! $editable" />
                </x-ui.field>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.field label="Sueldo mínimo (S/ al mes)" for="vacante-sueldo-minimo" error="sueldoMinimo" hint="Opcional. Quien postula lo ve en la bolsa de empleos.">
                        <x-ui.input wire:model="sueldoMinimo" id="vacante-sueldo-minimo" inputmode="numeric" placeholder="Ej.: 1500" error="sueldoMinimo" :disabled="! $editable" />
                    </x-ui.field>
                    <x-ui.field label="Sueldo máximo (S/ al mes)" for="vacante-sueldo-maximo" error="sueldoMaximo">
                        <x-ui.input wire:model="sueldoMaximo" id="vacante-sueldo-maximo" inputmode="numeric" placeholder="Ej.: 2200" error="sueldoMaximo" :disabled="! $editable" />
                    </x-ui.field>
                </div>
                <x-ui.field label="Descripción" for="vacante-descripcion" error="descripcion">
                    <x-ui.textarea wire:model="descripcion" id="vacante-descripcion" rows="6" placeholder="Responsabilidades, contexto del equipo, condiciones…" error="descripcion" :disabled="! $editable" />
                    @if ($editable)
                        <button type="button" class="mt-1 text-13 text-accent-700 underline" x-show="! $wire.descripcion.trim()" x-on:click="$wire.descripcion = @js($estructuraSugerida); $nextTick(() => document.getElementById('vacante-descripcion').focus())">Usar una estructura sugerida</button>
                    @endif
                </x-ui.field>
                @if ($editable)
                    <x-ui.button type="submit" variant="primary" wire:loading.attr="disabled">Guardar cambios</x-ui.button>
                    <p x-show="sinGuardar" x-cloak class="m-0 text-13 text-aviso-800" role="status" data-sin-guardar>Tienes cambios sin guardar.</p>
                    <x-ui.action-message on="vacante-guardada" />
                @else
                    <p class="card-body">{{ $vacante->estado->esEditable() ? 'Solo la empresa puede modificar esta vacante: tú la estás supervisando.' : 'Una vacante cerrada no se puede modificar.' }}</p>
                @endif
            </form>
        </x-ui.card>
    </div>

    {{-- Editar requisito --}}
    <x-ui.dialog wire:model="mostrarEdicionRequisito" title="Editar requisito" max-width="460px">
        <form wire:submit="guardarRequisito" id="form-requisito" class="grid gap-3">
            <x-ui.field label="Competencia" for="edit-competencia" error="competencia">
                <x-ui.input wire:model="competencia" id="edit-competencia" list="catalogo-competencias" error="competencia" autocomplete="off" />
            </x-ui.field>
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field label="Tipo" for="edit-tipo">
                    <x-ui.select wire:model="tipo" id="edit-tipo" :options="$tipos" class="w-full" />
                </x-ui.field>
                <x-ui.field label="Importancia" for="edit-peso">
                    <x-ui.select wire:model="peso" id="edit-peso" :options="$pesos" class="w-full" />
                </x-ui.field>
                <x-ui.field label="Años mín." for="edit-anios" error="aniosMinimos">
                    <x-ui.input wire:model="aniosMinimos" id="edit-anios" type="number" min="0" max="40" error="aniosMinimos" />
                </x-ui.field>
            </div>
            <x-ui.field label="Detalle (opcional)" for="edit-detalle" error="detalleRequisito">
                <x-ui.input wire:model="detalleRequisito" id="edit-detalle" placeholder="APIs REST en producción" error="detalleRequisito" />
            </x-ui.field>
        </form>
        <x-slot:actions>
            <x-ui.button wire:click="cancelarEdicion">Cancelar</x-ui.button>
            <x-ui.button type="submit" form="form-requisito" variant="primary" wire:loading.attr="disabled">Guardar</x-ui.button>
        </x-slot:actions>
    </x-ui.dialog>

    {{-- Quitar requisito --}}
    <x-ui.confirm wire:model="mostrarQuitarRequisito" title="Quitar requisito" action-label="Quitar" action="quitarRequisito">
        Se quitará {{ $requisitoSeleccionado?->competencia?->nombre ?? 'el requisito' }} de la vacante. El matching de las postulaciones se recalculará sin él.
    </x-ui.confirm>

    {{-- Cerrar vacante --}}
    <x-ui.confirm wire:model="mostrarCierre" :title="'Cerrar '.$vacante->titulo" action-label="Cerrar vacante" action="cambiarEstado('cerrada')">
        La vacante dejará de recibir postulaciones. A quienes sigan en el proceso se les avisará que terminó y, si hay alguien así, ya no se podrá reabrir. Las postulaciones y evaluaciones se conservan.
    </x-ui.confirm>
</div>
