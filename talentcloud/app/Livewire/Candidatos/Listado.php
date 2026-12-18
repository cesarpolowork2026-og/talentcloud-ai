<?php

namespace App\Livewire\Candidatos;

use App\DTO\NuevoCandidatoData;
use App\Enums\EstadoVacante;
use App\Enums\FuentePostulacion;
use App\Exports\CandidatosExport;
use App\Livewire\Concerns\SeActualizaSola;
use App\Livewire\Concerns\WithListado;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Repositories\Contracts\CandidatoRepository;
use App\Rules\ArchivoDeCv;
use App\Services\Candidatos\RegistrarCandidato;
use App\Services\Cvs\SubirCv;
use App\Services\Postulaciones\PostularCandidato;
use App\Services\Vacantes\BuscadorDeVacantes;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Support\OpcionesPorEmpresa;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Pantalla "Candidatos" (prototipo: isCandidatos). */
#[Title('Candidatos')]
class Listado extends Component
{
    use SeActualizaSola;
    use WithFileUploads, WithListado;

    // Diálogo del CV (prototipo: openCv).
    public bool $mostrarDetalle = false;

    #[Locked]
    public ?int $candidatoSeleccionado = null;

    // "+ Nuevo candidato".
    public bool $mostrarFormulario = false;

    public string $nombre = '';

    public string $email = '';

    public string $telefono = '';

    public string $titular = '';

    public string $vacanteId = '';

    /** De dónde viene (FuentePostulacion manual), si se postula a una vacante. */
    public string $fuente = '';

    /** @var TemporaryUploadedFile|null */
    public $archivoCv = null;

    public bool $autorizado = false;

    /** Solo los candidatos con una postulación a esta vacante. */
    #[Url(as: 'vacante', except: '')]
    public string $filtroVacante = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Candidato::class);

        // «Postulación más reciente» va de la más nueva a la más antigua (el nombre, de la A a la Z).
        if (in_array($this->orden, ['', 'reciente'], true) && $this->direccion === 'asc') {
            $this->direccion = 'desc';
        }
    }

    public function updatedOrden(): void
    {
        $this->direccion = $this->orden === 'nombre' ? 'asc' : 'desc';
        $this->resetPage();
    }

    public function updatedFiltroVacante(): void
    {
        $this->resetPage();
    }

    public function hayFiltros(): bool
    {
        return trim($this->busqueda) !== '' || $this->estado !== '' || $this->filtroVacante !== '';
    }

    /**
     * También por competencia: las extraídas por la IA y las manuales de la
     * empresa en curso (la relación ya oculta las anotadas por otras empresas).
     *
     * @return list<string>
     */
    protected function camposBusqueda(): array
    {
        return ['nombre', 'email', 'titular', 'competencias.nombre'];
    }

    /** @return array<string, string> */
    protected function opcionesOrden(): array
    {
        // Lo primero: quien postuló más recientemente (para no buscarlo al final de la lista). En la vista global
        // (admin SaaS) un candidato puede tener varios procesos: el match se ordena por el mejor.
        return [
            'reciente' => 'Postulación más reciente',
            'nombre' => 'Nombre',
            'match' => app(TenantContext::class)->esGlobal() ? 'Mejor encaje %' : 'Encaje %',
        ];
    }

    protected function columnaDeOrden(string $clave): string
    {
        return match ($clave) {
            'reciente' => 'ultima_postulacion_at',
            'match' => 'match_de_orden',
            default => 'candidatos.nombre',
        };
    }

    protected function porPagina(): int
    {
        return 12;
    }

    public function verDetalle(int $id): void
    {
        $candidato = $this->candidato($id);
        $this->authorize('view', $candidato);

        $this->candidatoSeleccionado = $candidato->id;
        $this->mostrarDetalle = true;
    }

    public function reintentar(int $cvId, SubirCv $cvs): void
    {
        $cv = Cv::with('candidato')->find($cvId);
        abort_if($cv === null, 404);
        $this->authorize('reintentar', $cv);

        try {
            $cvs->reintentar($cv);
        } catch (OperacionNoPermitida $e) {
            $this->addError('reintento.'.$cvId, $e->getMessage());
        }
    }

    public function abrirFormulario(): void
    {
        $this->authorize('create', Candidato::class);

        $this->resetValidation();
        $this->reset('nombre', 'email', 'telefono', 'titular', 'vacanteId', 'fuente', 'archivoCv', 'autorizado');
        $this->mostrarFormulario = true;
    }

    public function registrar(RegistrarCandidato $registrar, SubirCv $cvs, PostularCandidato $postular): void
    {
        $this->authorize('create', Candidato::class);

        $datos = $this->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:40'],
            'titular' => ['nullable', 'string', 'max:120'],
            'vacanteId' => ['nullable', 'integer'],
            'fuente' => ['nullable', Rule::in(array_keys(FuentePostulacion::opcionesManuales()))],
            'archivoCv' => ['nullable', 'file', new ArchivoDeCv, 'max:'.config('talentcloud.cvs.max_kb')],
            'autorizado' => ['accepted'],
        ], [
            'autorizado.accepted' => 'Confirma que el candidato autorizó el tratamiento de sus datos.',
        ], [
            'archivoCv' => 'CV',
            'vacanteId' => 'vacante',
        ]);

        /** @var User $user */
        $user = auth()->user();

        $vacante = $datos['vacanteId'] ? Vacante::find((int) $datos['vacanteId']) : null;

        if ($datos['vacanteId'] && $vacante === null) {
            $this->addError('vacanteId', 'Elige una vacante abierta de tu empresa.');

            return;
        }

        try {
            DB::transaction(function () use ($registrar, $cvs, $postular, $datos, $user, $vacante): void {
                $candidato = $registrar->ejecutar($user->empresa, new NuevoCandidatoData(
                    nombre: $datos['nombre'],
                    email: $datos['email'] ?: null,
                    telefono: $datos['telefono'] ?: null,
                    titular: $datos['titular'] ?: null,
                    autorizoTratamientoDeDatos: true,
                ));

                if ($this->archivoCv instanceof TemporaryUploadedFile) {
                    $cvs->ejecutar($candidato, $this->archivoCv, $user);
                }

                if ($vacante !== null) {
                    $postular->ejecutar($vacante, $candidato, fuente: FuentePostulacion::tryFrom($datos['fuente'] ?? ''));
                }
            });
        } catch (OperacionNoPermitida $e) {
            $this->addError($e->campo ?? 'vacanteId', $e->getMessage());

            return;
        }

        $this->mostrarFormulario = false;
        $this->reset('nombre', 'email', 'telefono', 'titular', 'vacanteId', 'fuente', 'archivoCv', 'autorizado');
    }

    /** "Exportar a Excel": lo que se ve, con la búsqueda y los filtros vigentes. */
    public function exportar(CandidatoRepository $candidatos): BinaryFileResponse
    {
        $this->authorize('viewAny', Candidato::class);

        return Excel::download(new CandidatosExport($this->filtrar($candidatos->consultaListado())), 'candidatos-'.now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Buscador de «Postular a»: hasta 20 vacantes abiertas, no todas las de la empresa..
     *
     * @return list<array{id: int, etiqueta: string, detalle: string|null}>
     */
    #[Renderless]
    public function buscarVacantesAbiertas(string $texto, BuscadorDeVacantes $buscador): array
    {
        $this->authorize('create', Candidato::class);

        return $buscador->buscar($texto, base: Vacante::query()->where('estado', EstadoVacante::Abierta));
    }

    /** Postulaciones nuevas o movidas, candidatos registrados y CV subidos por otras personas. */
    protected function partesDeLaFirma(): array
    {
        return [$this->parteDe(Postulacion::query()), $this->parteDe(Candidato::query()), $this->parteDe(Cv::query())];
    }

    public function render(CandidatoRepository $candidatos): View
    {
        // La ficha se lee solo con el diálogo abierto y sin las subconsultas de orden.
        $seleccionado = $this->candidatoSeleccionado && $this->mostrarDetalle
            ? $candidatos->consultaListado(conOrden: false)->whereKey($this->candidatoSeleccionado)->first()
            : null;

        return view('livewire.candidatos.listado', [
            'filas' => $this->listar($candidatos->consultaListado()->when(
                ctype_digit($this->filtroVacante),
                fn ($q) => $q->whereHas('postulaciones', fn ($p) => $p->where('vacante_id', (int) $this->filtroVacante)),
            )),
            // Filtro por vacante: las de la empresa (en la vista global, agrupadas por empresa), de la más reciente.
            'opcionesVacante' => OpcionesPorEmpresa::de(
                Vacante::query()->with('empresa:id,nombre')->orderByDesc('publicada_at')->orderByDesc('id')->get(['id', 'titulo', 'empresa_id', 'publicada_at']),
                fn (Vacante $v) => $v,
                fn (Vacante $v) => $v->titulo,
            ),
            'seleccionado' => $seleccionado,
            // Admin SaaS: cada candidato con sus procesos agrupados por empresa.
            'vistaGlobal' => app(TenantContext::class)->esGlobal(),
            'puedeRegistrar' => auth()->user()?->can('create', Candidato::class) ?? false,
        ]);
    }

    private function candidato(int $id): Candidato
    {
        $candidato = app(CandidatoRepository::class)->buscarVisible($id);

        abort_if($candidato === null, 404);

        return $candidato;
    }
}
