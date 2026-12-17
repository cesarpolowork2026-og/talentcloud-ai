{{-- Pantalla "Vacantes" del prototipo (TalentCloud App.dc.html, isVacantes). --}}
@use('App\Support\Formato')
<div>
    <x-ui.se-actualiza />
    <x-ui.page-header title="Vacantes" :subtitle="$subtitulo" compact>
        <x-slot:actions>
            <x-ui.button wire:click="exportar" wire:loading.attr="disabled" wire:target="exportar">Exportar a Excel</x-ui.button>
            @can('create', App\Models\Vacante::class)
                <x-ui.button variant="primary" wire:click="abrirFormulario">+ Nueva vacante</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.listado-controles
        :placeholder="$esAdmin ? 'Buscar vacante o empresa…' : 'Buscar vacante…'"
        :estados="$this->opcionesEstado()"
        :estado-actual="$estado"
        :ordenes="$this->opcionesOrden()"
        :direccion="$direccion"
    />

    @unless ($esAdmin)
        <div class="-mt-2 mb-4">
            <x-ui.checkbox wire:model.live="soloMias" id="vacantes-mias" name="soloMias">Solo las mías (soy responsable)</x-ui.checkbox>
        </div>
    @endunless

    @if ($filas->isEmpty())
        @if ($this->hayFiltros())
            <x-ui.empty-state icon="stack" :message="$soloMias && trim($busqueda) === '' && $estado === '' ? 'No eres responsable de ninguna vacante. Puedes asignártela desde la vacante.' : 'No se encontraron vacantes con estos filtros.'" />
        @else
            <x-ui.empty-state ilustracion="primera-vacante" titulo="Publica tu primera vacante" message="Define sus requisitos y empieza a recibir candidatos: la IA te dirá quién encaja y por qué.">
                @can('create', App\Models\Vacante::class)
                    <x-ui.button variant="primary" class="mt-4" wire:click="abrirFormulario">+ Nueva vacante</x-ui.button>
                @endcan
            </x-ui.empty-state>
        @endif
    @else
        <x-ui.actualizable><x-ui.table>
            <x-slot:head>
                <th>Vacante</th>
                @if ($esAdmin)
                    <th>Empresa</th>
                @endif
                <th>Responsable</th><th>Candidatos</th><th>Por revisar</th><th>Estado</th><th>Última actividad</th>
            </x-slot:head>
            @foreach ($filas as $vacante)
                <tr class="tc-row" wire:key="vacante-{{ $vacante->id }}" wire:click="verVistaPrevia({{ $vacante->id }})">
                    <td>
                        <x-ui.boton-fila wire:click.stop="verVistaPrevia({{ $vacante->id }})">{{ $vacante->titulo }}</x-ui.boton-fila>
                        <span class="block text-13 text-neutral-700">{{ $vacante->lugarYModalidad() }}</span>
                    </td>
                    @if ($esAdmin)
                        <td>{{ $vacante->empresa?->nombre }}</td>
                    @endif
                    <td>{{ $vacante->responsable?->name ?? 'Sin asignar' }}</td>
                    <td class="tabular">{{ $vacante->postulaciones_count }}</td>
                    <td class="tabular">
                        @if ($vacante->por_revisar_count > 0)
                            <strong>{{ $vacante->por_revisar_count }}</strong>
                        @else
                            <span class="text-neutral-700">0</span>
                        @endif
                    </td>
                    <td><x-ui.estado :valor="$vacante->estado" /></td>
                    <td class="text-neutral-700">{{ Formato::fechaCorta(\Illuminate\Support\Carbon::parse($vacante->actividad_at ?? $vacante->updated_at)) }}</td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $filas->links() }}</x-ui.actualizable>
    @endif

    {{-- Vista previa (diálogo del prototipo) --}}
    <x-vacantes.vista-previa wire:model="mostrarVistaPrevia" :vacante="$seleccionada" />

    {{-- "Nueva vacante" (campos del prototipo + ubicación y modalidad) --}}
    <x-ui.dialog wire:model="mostrarFormulario" title="Nueva vacante" max-width="520px">
        <form wire:submit="crear" id="form-nueva-vacante" class="grid gap-3">
            <x-ui.field label="Título del puesto" for="vacante-titulo" error="titulo">
                <x-ui.input wire:model.live.debounce.600ms="titulo" id="vacante-titulo" placeholder="Desarrollador Backend" error="titulo" />
            </x-ui.field>
            @if ($esAdmin)
                <x-ui.field label="Empresa" for="vacante-empresa" error="empresaId">
                    <x-ui.select wire:model="empresaId" id="vacante-empresa" :options="$empresas" placeholder="Elige una empresa" class="w-full" error="empresaId" />
                </x-ui.field>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.field label="Modalidad" for="vacante-modalidad" error="modalidad">
                    <x-ui.select wire:model.live="modalidad" id="vacante-modalidad" :options="$modalidades" class="w-full" />
                </x-ui.field>
                @if ($modalidad === 'remoto')
                    <x-ui.field label="Cobertura (opcional)" for="vacante-ubicacion" error="ubicacion" hint="Dónde puede vivir quien postule. Vacío = desde cualquier lugar.">
                        <x-ui.input wire:model="ubicacion" id="vacante-ubicacion" placeholder="Perú, LATAM…" error="ubicacion" />
                    </x-ui.field>
                @else
                    <x-ui.field label="Ubicación" for="vacante-ubicacion" error="ubicacion">
                        <x-ui.input wire:model="ubicacion" id="vacante-ubicacion" placeholder="Lima" error="ubicacion" />
                    </x-ui.field>
                @endif
            </div>
            <x-ui.field label="Competencias requeridas" for="vacante-competencias" error="competencias">
                {{-- La clave cambia al abrir el formulario: así Alpine arranca de nuevo con el catálogo (cerrado viaja vacío
                     y Alpine no relee x-data; sin esto, todo lo que se escribía parecía una competencia nueva). --}}
                <div class="contents" wire:key="selector-competencias-{{ $catalogo === [] ? 'sin-catalogo' : 'con-catalogo' }}">
                    <x-vacantes.selector-competencias modelo="competencias" :catalogo="$catalogo" error="competencias" />
                </div>
            </x-ui.field>
            @if ($sugeridas !== [])
                <div class="ia-bloque -mt-1 grid gap-2">
                    <p class="m-0 text-13 text-neutral-800"><span class="font-semibold">Se piden en vacantes parecidas:</span> elige las que quieras agregar.</p>
                    <ul class="m-0 flex list-none flex-wrap gap-2 p-0">
                        @foreach ($sugeridas as $sugerida)
                            <li wire:key="sugerida-{{ $loop->index }}-{{ $sugerida }}" x-data x-show="! ($wire.competencias ?? []).some((c) => c.toLowerCase() === @js(mb_strtolower($sugerida)))"><button type="button" class="tag tag-outline" wire:click="usarSugerencia(@js($sugerida))">+ {{ $sugerida }}</button></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </form>
        <x-slot:actions>
            <x-ui.button x-on:click="open = false">Cancelar</x-ui.button>
            <x-ui.button type="submit" form="form-nueva-vacante" variant="primary" wire:loading.attr="disabled">Guardar</x-ui.button>
        </x-slot:actions>
    </x-ui.dialog>
</div>
