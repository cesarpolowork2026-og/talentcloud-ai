<?php

namespace App\Livewire\Postulante;

use App\DTO\CoberturaDeRequisitos;
use App\Enums\EstadoProcesamientoCv;
use App\Enums\Jornada;
use App\Enums\Modalidad;
use App\Livewire\Concerns\SeActualizaSola;
use App\Livewire\Concerns\WithListado;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Empresa;
use App\Models\Encaje;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Repositories\Contracts\VacanteRepository;
use App\Services\Postulaciones\AnalisisBasicoDeRequisitos;
use App\Services\Postulaciones\EncajesDelPostulante;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * "Vacantes" del postulante (ampliación sobre el prototipo): las vacantes abiertas de todas las empresas activas, con
 * búsqueda, modalidad, lugar y jornada, y su compatibilidad con el CV según el análisis básico (los requisitos que el
 * CV nombra, con sus sinónimos) mientras la IA calcula el encaje (EncajesDelPostulante). El encaje ordena y orienta;
 * nunca impide postular: decide la empresa.
 */
#[Title('Vacantes')]
class Vacantes extends Component
{
    use SeActualizaSola;
    use WithListado;

    /** Tope de vacantes que se analizan contra el CV en cada pintado (todas las abiertas, en la práctica). */
    public const MAXIMO_ANALIZADAS = 500;

    public const ORDENES = ['recientes' => 'Más recientes', 'compatibles' => 'Mejor encaje con mi CV', 'sueldo' => 'Mayor sueldo'];

    #[Url(as: 'ordenar', except: 'recientes')]
    public string $ordenar = 'recientes';

    #[Url(as: 'lugar', except: '')]
    public string $lugar = '';

    #[Url(as: 'jornada', except: '')]
    public string $jornada = '';

    /** Solo las vacantes cuyos requisitos obligatorios nombra el CV. */
    #[Url(as: 'compatibles', except: false)]
    public bool $soloCompatibles = false;

    public function mount(): void
    {
        $this->authorize('verPublicadas', Vacante::class);
    }

    /** @return list<string> */
    protected function camposBusqueda(): array
    {
        return ['titulo', 'ubicacion', 'empresa.nombre'];
    }

    /**
     * Los chips de filtro son las modalidades.
     *
     * @return array<string, string>
     */
    protected function opcionesEstado(): array
    {
        return Modalidad::opciones();
    }

    protected function columnaEstado(): string
    {
        return 'modalidad';
    }

    protected function porPagina(): int
    {
        return 12;
    }

    public function hayFiltros(): bool
    {
        return trim($this->busqueda) !== '' || $this->estado !== '' || $this->lugar !== '' || $this->jornada !== '' || $this->soloCompatibles;
    }

    public function updatedOrdenar(): void
    {
        $this->resetPage();
    }

    public function updatedEstado(): void
    {
        $this->resetPage();
    }

    public function updatedLugar(): void
    {
        $this->resetPage();
    }

    public function updatedJornada(): void
    {
        $this->resetPage();
    }

    public function updatedSoloCompatibles(): void
    {
        $this->resetPage();
    }

    public function limpiarFiltros(): void
    {
        $this->reset('busqueda', 'estado', 'lugar', 'jornada', 'soloCompatibles');
        $this->resetPage();
    }

    /** Vacantes que se publican o cierran, las postulaciones propias (la marca «Ya postulaste») y su encaje con IA. */
    protected function partesDeLaFirma(): array
    {
        $candidatoId = Candidato::where('user_id', auth()->id())->value('id') ?? 0;

        return [
            $this->parteDe(Vacante::sinFiltroDeEmpresa()),
            $this->parteDe(Empresa::query()),
            $this->parteDe(Postulacion::sinFiltroDeEmpresa()->where('candidato_id', $candidatoId)),
            $this->parteDe(Cv::query()->where('candidato_id', $candidatoId)),
            $this->parteDe(Encaje::query()->whereIn('cv_id', Cv::where('candidato_id', $candidatoId)->select('id'))),
        ];
    }

    public function render(VacanteRepository $vacantes, AnalisisBasicoDeRequisitos $analisis, EncajesDelPostulante $encajes): View
    {
        /** @var User $user */
        $user = auth()->user();
        $cv = $user->candidato?->load(['cvActual' => Cv::ligero()])->cvActual;
        $texto = $cv?->estado_procesamiento === EstadoProcesamientoCv::Procesado
            ? Cv::query()->whereKey($cv->id)->value('texto_extraido')
            : null;

        // vacante_id => retirada (bool): "Ya postulaste" o "Retirada".
        $postuladas = $user->candidato?->postulacionesEnTodasLasEmpresas()->get(['vacante_id', 'retirada_at'])
            ->mapWithKeys(fn (Postulacion $p) => [$p->vacante_id => $p->estaRetirada()])->all() ?? [];

        // Compatibilidad de todas las abiertas (son pocas: decenas): el encaje con IA cuando ya está calculado y, mientras
        // tanto, el análisis básico (el CV nombra la competencia o un sinónimo). Ordena, filtra y elige las recomendadas.
        $coberturas = $texto === null ? collect() : $this->coberturas($vacantes, $analisis, $texto);
        $resumenes = $texto === null ? collect() : $encajes->resumenes($cv->id);
        $calculando = $texto !== null && $encajes->pedirSiFaltan($cv->id, $coberturas->count(), $resumenes->intersectByKeys($coberturas)->count());
        if ($texto !== null && ! $calculando) {
            $encajes->rehacerBasicos($cv->id, $resumenes);
        }
        $puntajes = $coberturas->map(fn (CoberturaDeRequisitos $c, int $id) => $this->puntaje($c, $resumenes->get($id)));

        $consulta = $vacantes->publicadasParaListado()
            ->when($this->lugar !== '', fn (Builder $q) => $q->where('vacantes.ubicacion', $this->lugar))
            ->when(Jornada::tryFrom($this->jornada) !== null, fn (Builder $q) => $q->where('vacantes.jornada', $this->jornada))
            ->when($this->soloCompatibles && $texto !== null, fn (Builder $q) => $q->whereIn('vacantes.id', $coberturas
                ->filter(fn (CoberturaDeRequisitos $c, int $id) => $this->cumpleObligatorios($c, $resumenes->get($id)))->keys()->all() ?: [0]));

        $ordenCompatible = $puntajes->sortDesc()->keys();

        match (true) {
            $this->ordenar === 'compatibles' && $ordenCompatible->isNotEmpty() => $consulta->orderByRaw(
                'array_position(ARRAY['.$ordenCompatible->map(fn ($id) => (int) $id)->implode(',').']::bigint[], vacantes.id)'
            ),
            $this->ordenar === 'sueldo' => $consulta->orderByRaw('vacantes.sueldo_maximo DESC NULLS LAST')->orderByDesc('vacantes.publicada_at'),
            default => $consulta->latest('publicada_at'),
        };

        $filas = $this->listar($consulta);

        // Hasta tres recomendaciones (solo sin filtros, en la primera página): las de mejor encaje a las que aún no postuló.
        // Ordenada por encaje, la lista ya empieza por ellas: repetirlas arriba sería duplicar las mismas tarjetas.
        $recomendadas = $texto === null || $this->hayFiltros() || $filas->currentPage() > 1 || $this->ordenar === 'compatibles'
            ? collect()
            : $this->recomendadas($vacantes, $puntajes, $coberturas, $resumenes, $postuladas);

        $aLaVista = array_values(array_unique([...collect($filas->items())->pluck('id')->all(), ...$recomendadas->pluck('id')->all()]));

        return view('livewire.postulante.vacantes', [
            'filas' => $filas,
            'modalidades' => Modalidad::opciones(),
            'lugares' => $vacantes->publicadas()->setEagerLoads([])->whereNotNull('vacantes.ubicacion')
                ->distinct()->orderBy('vacantes.ubicacion')->pluck('vacantes.ubicacion')
                ->mapWithKeys(fn (string $lugar) => [$lugar => $lugar])->all(),
            'jornadas' => Jornada::opciones(),
            'ordenes' => self::ORDENES,
            'postuladas' => $postuladas,
            'cv' => $cv,
            'conCv' => $texto !== null,
            'coberturas' => $coberturas,
            'encajes' => $texto === null ? collect() : $encajes->conDetalle($cv->id, $aLaVista),
            'calculando' => $calculando,
            'totalEncajes' => $coberturas->count(),
            'pendientes' => max(0, $coberturas->count() - $resumenes->intersectByKeys($coberturas)->count()),
            'recomendadas' => $recomendadas,
            // Solo en la primera página sin filtros, como las recomendadas.
            'brechas' => $texto === null || $this->hayFiltros() || $filas->currentPage() > 1 ? [] : $encajes->brechas($cv->id),
        ]);
    }

    /**
     * Cobertura del CV en cada vacante abierta (análisis básico).
     *
     * @return Collection<int, CoberturaDeRequisitos> vacante_id => cobertura
     */
    private function coberturas(VacanteRepository $vacantes, AnalisisBasicoDeRequisitos $analisis, string $texto): Collection
    {
        return $vacantes->publicadas()
            ->setEagerLoads([])
            ->with(['requisitos' => fn ($q) => $q->withoutGlobalScopes()
                ->select(['id', 'vacante_id', 'competencia_id', 'tipo', 'anios_minimos', 'orden'])
                ->with('competencia:id,nombre,sinonimos')
                ->orderBy('orden')])
            ->orderByDesc('vacantes.publicada_at')
            ->limit(self::MAXIMO_ANALIZADAS)
            ->get(['vacantes.id', 'vacantes.publicada_at'])
            ->mapWithKeys(fn (Vacante $v) => [$v->id => $analisis->paraRequisitos($v->requisitos, $texto)]);
    }

    /**
     * Las tres de mejor encaje a las que aún no postuló (con algo en común con su CV).
     *
     * @param  Collection<int, float>  $puntajes
     * @param  Collection<int, CoberturaDeRequisitos>  $coberturas
     * @param  Collection<int, Encaje>  $resumenes
     * @param  array<int, bool>  $postuladas
     * @return Collection<int, Vacante>
     */
    private function recomendadas(VacanteRepository $vacantes, Collection $puntajes, Collection $coberturas, Collection $resumenes, array $postuladas): Collection
    {
        $ids = $puntajes
            ->reject(fn (float $p, int $id) => array_key_exists($id, $postuladas)
                || ($resumenes->get($id)?->porcentaje() ?? $coberturas[$id]->porcentaje() ?? 0) < EncajesDelPostulante::MINIMO_PARA_RECOMENDAR)
            ->sortDesc()
            ->keys()
            ->take(3)
            ->all();

        if ($ids === []) {
            return collect();
        }

        $porId = $vacantes->publicadasParaListado()->whereIn('vacantes.id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $porId->get($id))->filter()->values();
    }

    private function cumpleObligatorios(CoberturaDeRequisitos $cobertura, ?Encaje $encaje): bool
    {
        if ($encaje?->tienePuntaje()) {
            return (int) $encaje->requisitos_total > 0 && $encaje->cumpleObligatorios();
        }

        return $cobertura->total() > 0 && $cobertura->obligatoriosFaltantes() === [];
    }

    /** Primero las que cumplen lo obligatorio; luego el encaje con IA (o, sin él, el porcentaje del análisis básico). */
    private function puntaje(CoberturaDeRequisitos $cobertura, ?Encaje $encaje): float
    {
        if ($cobertura->total() === 0) {
            return 0;
        }

        $porcentaje = $encaje?->tienePuntaje() ? (float) $encaje->puntaje : (float) ($cobertura->porcentaje() ?? 0);

        return ($this->cumpleObligatorios($cobertura, $encaje) ? 1000 : 0) + $porcentaje + $cobertura->cubiertos() / 100;
    }
}
