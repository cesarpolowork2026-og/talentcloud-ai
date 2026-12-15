<?php

namespace App\Livewire\Vacantes;

use App\DTO\NuevaVacanteData;
use App\Enums\EstadoVacante;
use App\Enums\Modalidad;
use App\Enums\Rol;
use App\Exports\VacantesExport;
use App\Livewire\Concerns\SeActualizaSola;
use App\Livewire\Concerns\WithListado;
use App\Models\Competencia;
use App\Models\Empresa;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Repositories\Contracts\VacanteRepository;
use App\Services\Vacantes\CrearVacante;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Services\Vacantes\SugerenciasDeRequisitos;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Pantalla "Vacantes" (prototipo: isVacantes). */
#[Title('Vacantes')]
class Listado extends Component
{
    use SeActualizaSola;
    use WithListado {
        hayFiltros as private hayFiltrosDelListado;
    }

    /** Solo las vacantes que llevo (soy su responsable). */
    #[Url(as: 'mias', except: false)]
    public bool $soloMias = false;

    // Formulario "Nueva vacante".
    public bool $mostrarFormulario = false;

    public string $titulo = '';

    public string $empresaId = '';

    public string $ubicacion = '';

    public string $modalidad = 'remoto';

    /** @var list<string> */
    public array $competencias = [];

    // Vista previa (diálogo del prototipo al pulsar una fila).
    public bool $mostrarVistaPrevia = false;

    #[Locked]
    public ?int $vacanteSeleccionada = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Vacante::class);

        // Acceso directo desde el onboarding ("Crear vacante").
        if (request()->boolean('nueva')) {
            $this->abrirFormulario();
        }

        // «Actividad reciente» va de la más movida a la más quieta.
        if (in_array($this->orden, ['', 'actividad'], true) && $this->direccion === 'asc') {
            $this->direccion = 'desc';
        }
    }

    public function updatedOrden(): void
    {
        $this->direccion = $this->orden === 'titulo' ? 'asc' : 'desc';
        $this->resetPage();
    }

    public function hayFiltros(): bool
    {
        return $this->soloMias || $this->hayFiltrosDelListado();
    }

    public function updatedSoloMias(): void
    {
        $this->resetPage();
    }

    /**
     * La consulta del listado y de la exportación, con «Solo las mías».
     *
     * @return Builder<Vacante>
     */
    private function consulta(VacanteRepository $vacantes): Builder
    {
        return $vacantes->consultaListado()
            ->when($this->soloMias && ! $this->usuario()->tieneRol(Rol::Admin), fn (Builder $q) => $q->where('vacantes.responsable_id', $this->usuario()->id));
    }

    /** @return list<string> */
    protected function camposBusqueda(): array
    {
        // La empresa solo distingue algo en la vista global (admin SaaS); al personal, siempre es la propia.
        return app(TenantContext::class)->esGlobal() ? ['titulo', 'empresa.nombre'] : ['titulo'];
    }

    /** @return array<string, string> Orden de los chips del prototipo. */
    protected function opcionesEstado(): array
    {
        $orden = [EstadoVacante::Abierta, EstadoVacante::EnRevision, EstadoVacante::Borrador, EstadoVacante::Cerrada];

        return array_combine(
            array_map(fn (EstadoVacante $e) => $e->value, $orden),
            array_map(fn (EstadoVacante $e) => $e->etiqueta(), $orden),
        );
    }

    /** @return array<string, string> */
    protected function opcionesOrden(): array
    {
        // Lo primero: donde hubo movimiento (una postulación nueva o un cambio en la vacante).
        return [
            'actividad' => 'Actividad reciente',
            'titulo' => 'Vacante',
            'candidatos' => 'Candidatos',
            'creada' => 'Fecha de creación',
        ];
    }

    protected function columnaDeOrden(string $clave): string
    {
        return match ($clave) {
            'candidatos' => 'postulaciones_count',
            'creada' => 'vacantes.created_at',
            'titulo' => 'titulo',
            default => 'actividad_at',
        };
    }

    public function verVistaPrevia(int $id): void
    {
        $vacante = $this->vacante($id);
        $this->authorize('view', $vacante);

        $this->vacanteSeleccionada = $vacante->id;
        $this->mostrarVistaPrevia = true;
    }

    public function abrirFormulario(): void
    {
        $this->authorize('create', Vacante::class);

        $this->resetValidation();
        $this->reset('titulo', 'empresaId', 'ubicacion', 'modalidad', 'competencias');
        $this->mostrarFormulario = true;
    }

    /** Agrega una competencia sugerida por vacantes parecidas (la misma lista que edita el selector). */
    public function usarSugerencia(string $nombre): void
    {
        $nombre = trim($nombre);
        $ya = array_map(fn (string $c) => mb_strtolower($c), $this->competencias);

        if ($nombre !== '' && ! in_array(mb_strtolower($nombre), $ya, true) && count($this->competencias) < 20) {
            $this->competencias[] = $nombre;
        }
    }

    /** Al pasar a remoto el lugar deja de ser una ubicación: se limpia para no arrastrar «Lima». */
    public function updatedModalidad(string $valor): void
    {
        if (Modalidad::tryFrom($valor) === Modalidad::Remoto) {
            $this->reset('ubicacion');
        }

        $this->resetValidation('ubicacion');
    }

    public function crear(CrearVacante $crear, VacanteRepository $vacantes): void
    {
        $this->authorize('create', Vacante::class);

        $esAdmin = $this->usuario()->tieneRol(Rol::Admin);

        $datos = $this->validate([
            'titulo' => ['required', 'string', 'max:255'],
            'empresaId' => [$esAdmin ? 'required' : 'nullable', 'integer', Rule::exists('empresas', 'id')],
            'ubicacion' => ['nullable', 'string', 'max:120', Rule::requiredIf($this->modalidad !== Modalidad::Remoto->value)],
            'modalidad' => ['required', Rule::enum(Modalidad::class)],
            'competencias' => ['required', 'array', 'min:1', 'max:20'],
            'competencias.*' => ['string', 'max:80'],
        ], messages: [
            'ubicacion.required' => 'Indica dónde se trabajará: una vacante presencial o híbrida necesita ubicación.',
            'competencias.required' => 'Agrega al menos una competencia.',
            'competencias.min' => 'Agrega al menos una competencia.',
        ], attributes: [
            'titulo' => 'título del puesto',
            'empresaId' => 'empresa',
            'competencias' => 'competencias requeridas',
        ]);

        $empresa = $esAdmin
            ? $vacantes->empresasDisponibles()->firstWhere('id', (int) $datos['empresaId'])
            : $this->usuario()->empresa;

        if (! $empresa instanceof Empresa) {
            $this->addError('empresaId', 'Elige una empresa activa.');

            return;
        }

        $listaCompetencias = NuevaVacanteData::depurarCompetencias($datos['competencias']);

        if ($listaCompetencias === []) {
            $this->addError('competencias', 'Agrega al menos una competencia.');

            return;
        }

        try {
            $vacante = $crear->ejecutar($empresa, new NuevaVacanteData(
                titulo: $datos['titulo'],
                ubicacion: $datos['ubicacion'] ?: null,
                modalidad: Modalidad::from($datos['modalidad']),
                competencias: $listaCompetencias,
            ), $this->usuario());
        } catch (OperacionNoPermitida $e) {
            $this->addError($e->campo ?? 'titulo', $e->getMessage());

            return;
        }

        $this->redirectRoute('vacantes.show', $vacante, navigate: true);
    }

    /** "Exportar a Excel": lo que se ve, con la búsqueda y los filtros vigentes. */
    public function exportar(VacanteRepository $vacantes): BinaryFileResponse
    {
        $this->authorize('viewAny', Vacante::class);

        return Excel::download(new VacantesExport($this->filtrar($this->consulta($vacantes))), 'vacantes-'.now()->format('Y-m-d').'.xlsx');
    }

    /** Vacantes que otra persona crea, publica o cierra, y sus postulaciones. */
    protected function partesDeLaFirma(): array
    {
        return [$this->parteDe(Vacante::query()), $this->parteDe(Postulacion::query())];
    }

    public function render(VacanteRepository $vacantes): View
    {
        $esAdmin = $this->usuario()->tieneRol(Rol::Admin);
        $seleccionada = $this->vacanteSeleccionada ? $vacantes->buscar($this->vacanteSeleccionada) : null;

        return view('livewire.vacantes.listado', [
            'filas' => $this->listar($this->consulta($vacantes)),
            'seleccionada' => $seleccionada?->load('empresa')->loadCount('postulaciones'),
            'esAdmin' => $esAdmin,
            'subtitulo' => $esAdmin
                ? 'Todas las vacantes publicadas por las empresas de la plataforma.'
                : 'Vacantes publicadas por '.$this->usuario()->empresa?->nombre.'.',
            'empresas' => $esAdmin ? $vacantes->empresasDisponibles()->pluck('nombre', 'id')->all() : [],
            'modalidades' => Modalidad::opciones(),
            // El selector de competencias busca en el navegador: el catálogo viaja solo con el formulario abierto.
            'catalogo' => $this->mostrarFormulario
                ? Competencia::catalogoCompleto()
                : [],
            'sugeridas' => $this->sugerenciasDelFormulario($esAdmin),
        ]);
    }

    /**
     * Competencias que piden las vacantes de título parecido, mientras se escribe el título (las ya elegidas no se repiten).
     *
     * @return list<string>
     */
    private function sugerenciasDelFormulario(bool $esAdmin): array
    {
        $empresaId = $esAdmin ? (int) $this->empresaId : (int) $this->usuario()->empresa_id;

        if (! $this->mostrarFormulario || mb_strlen(trim($this->titulo)) < 3 || $empresaId === 0) {
            return [];
        }

        $ya = array_map(fn (string $c) => mb_strtolower($c), $this->competencias);

        return array_values(array_filter(
            app(SugerenciasDeRequisitos::class)->paraTitulo($this->titulo, $empresaId, limite: 8),
            fn (string $n) => ! in_array(mb_strtolower($n), $ya, true),
        ));
    }

    private function vacante(int $id): Vacante
    {
        $vacante = app(VacanteRepository::class)->buscar($id);

        abort_if($vacante === null, 404);

        return $vacante;
    }

    private function usuario(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
