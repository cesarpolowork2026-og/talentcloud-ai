<?php

namespace App\Livewire\Seleccion;

use App\Enums\EstadoEntrevista;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Enums\MotivoDescarte;
use App\Enums\TipoRequisito;
use App\Livewire\Concerns\DeshaceMovimiento;
use App\Livewire\Concerns\PreguntaSiCancelarEntrevistas;
use App\Livewire\Concerns\SeActualizaSola;
use App\Matching\CumplimientoDeRequisitos;
use App\Models\Candidato;
use App\Models\Entrevista;
use App\Models\Evaluacion;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Evaluaciones\GuardarEvaluacion;
use App\Services\Postulaciones\AnalisisBasicoDeRequisitos;
use App\Services\Postulaciones\MoverPostulacion;
use App\Services\Vacantes\BuscadorDeVacantes;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Support\ExperienciaPedida;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * «Selección»: el trabajo del reclutador sobre las postulaciones de una vacante,
 * en dos vistas de los mismos datos: el tablero (seis columnas, arrastrar y
 * soltar, «Mover a...» por teclado y «Descartar» con confirmación) y el ranking
 * por coincidencia. El porcentaje ordena y explica, nunca mueve ni descarta.
 */
class Central extends Component
{
    use DeshaceMovimiento, PreguntaSiCancelarEntrevistas, SeActualizaSola, WithPagination;

    public const VISTAS = ['tablero', 'ranking'];

    /** Tarjetas que muestra cada columna al abrir, y las que suma cada «Ver más». Una vacante masiva tiene miles. */
    public const TARJETAS_POR_COLUMNA = 25;

    /** Filas por página del ranking. */
    public const FILAS_DEL_RANKING = 25;

    /**
     * Tope de tarjetas por columna. `$mostrando` es una propiedad pública: un cliente podría enviar un valor
     * enorme para que el servidor cargue y pinte miles de tarjetas. Pasado el tope, se filtra o se usa el ranking.
     */
    public const MAXIMO_POR_COLUMNA = 500;

    /**
     * Columnas del tablero que se desplegaron: etapa => cuántas tarjetas se muestran.
     *
     * @var array<string, int>
     */
    public array $mostrando = [];

    #[Locked]
    public ?int $vacanteId = null;

    /** Busca postulantes de la vacante por nombre o correo (sin distinguir tildes): filtra todas las columnas. */
    #[Url(as: 'buscar', except: '')]
    public string $buscarPostulante = '';

    /** «tablero» (columnas por etapa) o «ranking» (lista ordenada por coincidencia). */
    #[Url(as: 'vista', except: 'tablero')]
    public string $vista = 'tablero';

    /**
     * Filtro por grupo del análisis, desde las cifras del recuadro de la IA: «cumplen» (ningún obligatorio sin cubrir),
     * «faltan» (les falta alguno) o '' (todas).
     */
    #[Url(as: 'grupo', except: '')]
    public string $grupo = '';

    private const GRUPOS = ['', 'cumplen', 'faltan'];

    /**
     * Criterios con los que el recuadro de la IA separa a quienes «cumplen» de quienes «les falta alguno»: '' = los
     * obligatorios de la vacante (lo de siempre); si no, ids de requisitos separados por comas, o '-' si no se marcó
     * ninguno. Es una forma de explorar: no cambia la vacante (ni qué es obligatorio), no mueve ni descarta a nadie.
     */
    #[Url(as: 'criterios', except: '')]
    public string $criterios = '';

    private const SIN_CRITERIOS = '-';

    /**
     * Ranking: solo quienes siguen antes de la entrevista (Postulado y En revisión). Lo activa la sugerencia «Ver a
     * esas N» junto con el grupo «cumplen»; se quita con su etiqueta, al cambiar de grupo o al ir al tablero.
     */
    #[Url(as: 'por-revisar', except: false)]
    public bool $soloPorRevisar = false;

    /**
     * Revisión a ciegas: en esta pantalla cada persona se ve como «Candidato #N» (el número de su postulación), para
     * revisar por lo que cumple y no por su nombre. Solo cambia lo que se muestra.
     */
    #[Url(as: 'ciegas', except: false)]
    public bool $aCiegas = false;

    public function nombreVisible(?Postulacion $postulacion): string
    {
        if ($postulacion === null) {
            return '';
        }

        return $this->aCiegas ? 'Candidato #'.$postulacion->id : (string) $postulacion->candidato?->nombre;
    }

    /** Ranking: incluir a quienes ya están descartados. */
    #[Url(as: 'descartados', except: false)]
    public bool $verDescartados = false;

    public bool $mostrarDetalle = false;

    public bool $mostrarDescarte = false;

    /** Motivo opcional del descarte (valor de MotivoDescarte o vacío): el postulante lo verá. */
    public string $motivoDescarte = '';

    #[Locked]
    public ?int $postulacionSeleccionada = null;

    public string $etapaDestino = '';

    public function mount(?Vacante $vacante = null): void
    {
        $this->authorize('viewAny', Vacante::class);

        // /seleccion sin vacante: la activa con más postulaciones en curso (donde hay algo que revisar) y, a igualdad, la de
        // movimiento más reciente. Solo por «modificada más recientemente» abría una vacante recién creada y vacía.
        $vacante ??= Vacante::query()
            ->whereIn('estado', [EstadoVacante::Abierta, EstadoVacante::EnRevision])
            ->orderByDesc(
                Postulacion::query()
                    ->selectRaw('count(*)')
                    ->whereColumn('postulaciones.vacante_id', 'vacantes.id')
                    ->whereNotIn('etapa', [EtapaPostulacion::Contratado->value, EtapaPostulacion::Descartado->value])
            )
            ->orderByDesc('updated_at')
            ->first();

        if ($vacante !== null) {
            $this->authorize('view', $vacante);
            $this->vacanteId = $vacante->id;
            $this->normalizarCriteriosDeLaDireccion();
        }
    }

    /**
     * Los criterios llegan de la dirección (un enlace compartido o escrito a mano): se quedan solo los requisitos de
     * esta vacante, en forma canónica. Si ninguno lo es (enlace de otra vacante, texto suelto), vuelve a lo obligatorio.
     */
    private function normalizarCriteriosDeLaDireccion(): void
    {
        if ($this->criterios === '' || $this->criterios === self::SIN_CRITERIOS) {
            return;
        }

        $requisitos = $this->requisitosDeLaVacante();
        $activos = $this->criteriosActivos($requisitos);
        $this->criterios = $activos === [] ? '' : $this->codificarCriterios($activos, $requisitos);
    }

    /** «Ver más» de una columna: suma otro bloque de tarjetas (el servidor decide el tope: lo que existe). */
    public function verMas(string $etapa): void
    {
        $destino = EtapaPostulacion::tryFrom($etapa);
        abort_if($destino === null, 404);

        $this->mostrando[$destino->value] = min(self::MAXIMO_POR_COLUMNA, $this->tarjetasMostradas($destino) + self::TARJETAS_POR_COLUMNA);
    }

    /** Cuántas tarjetas de la columna se pintan: lo pedido por la persona, entre un bloque y el tope. */
    private function tarjetasMostradas(EtapaPostulacion $etapa): int
    {
        $pedidas = (int) ($this->mostrando[$etapa->value] ?? self::TARJETAS_POR_COLUMNA);

        return max(self::TARJETAS_POR_COLUMNA, min(self::MAXIMO_POR_COLUMNA, $pedidas));
    }

    /** Pulsar una cifra del recuadro de la IA la aplica como filtro; pulsarla otra vez lo quita. */
    public function alternarGrupo(string $grupo): void
    {
        $this->grupo = $this->grupo === $grupo ? '' : $grupo;
        $this->updatedGrupo();
    }

    public function updatedGrupo(): void
    {
        if (! in_array($this->grupo, self::GRUPOS, true)) {
            $this->grupo = '';
        }
        // «Antes de la entrevista» solo acompaña a quienes cumplen (lo puso la sugerencia).
        if ($this->grupo !== 'cumplen') {
            $this->soloPorRevisar = false;
        }
        $this->resetPage();
    }

    /** Un chip de «Criterios»: lo agrega o lo quita de los que separan a quienes cumplen (solo en esta pantalla). */
    public function alternarCriterio(int $requisitoId): void
    {
        $requisitos = $this->requisitosDeLaVacante();
        abort_unless($requisitos->has($requisitoId), 404);

        $activos = $this->criteriosActivos($requisitos);
        $activos = in_array($requisitoId, $activos, true)
            ? array_values(array_diff($activos, [$requisitoId]))
            : [...$activos, $requisitoId];

        $this->criterios = $this->codificarCriterios($activos, $requisitos);
        if ($activos === []) {
            // Sin criterios nadie queda fuera: un filtro «cumplen / les falta» ya no separaría a nadie.
            $this->grupo = '';
            $this->soloPorRevisar = false;
        }
        $this->resetPage();
    }

    /** «Volver a lo obligatorio»: los criterios de siempre. */
    public function criteriosObligatorios(): void
    {
        $this->criterios = '';
        $this->resetPage();
    }

    public function updatedCriterios(): void
    {
        // Viene de la URL (o de un cliente): se normaliza a requisitos que existen en esta vacante.
        $this->normalizarCriteriosDeLaDireccion();
        $this->resetPage();
    }

    /**
     * Requisitos leídos en esta petición (una consulta, aunque los pidan los chips, los totales y la sugerencia).
     *
     * @var Collection<int, array{obligatorio: bool, competencia: string}>|null
     */
    private ?Collection $requisitosLeidos = null;

    /**
     * Requisitos de la vacante en el orden en que se crearon: id => {obligatorio, competencia}.
     *
     * @return Collection<int, array{obligatorio: bool, competencia: string}>
     */
    private function requisitosDeLaVacante(): Collection
    {
        if ($this->vacanteId === null) {
            return collect();
        }

        return $this->requisitosLeidos ??= Requisito::query()
            ->leftJoin('competencias', 'competencias.id', '=', 'requisitos.competencia_id')
            ->where('requisitos.vacante_id', $this->vacanteId)
            ->orderBy('requisitos.id')
            ->get(['requisitos.id', 'requisitos.tipo', 'competencias.nombre as competencia'])
            ->mapWithKeys(fn (Requisito $r) => [$r->id => [
                'obligatorio' => $r->tipo === TipoRequisito::Obligatorio,
                'competencia' => (string) $r->getAttribute('competencia'),
            ]]);
    }

    /**
     * Ids de los requisitos que hoy separan a quienes cumplen: los elegidos (solo los de la vacante) o, sin elección,
     * los obligatorios.
     *
     * @param  Collection<int, array{obligatorio: bool, competencia: string}>  $requisitos
     * @return list<int>
     */
    private function criteriosActivos(Collection $requisitos): array
    {
        if ($this->criterios === '') {
            return $requisitos->filter(fn (array $r) => $r['obligatorio'])->keys()->map(fn ($id) => (int) $id)->values()->all();
        }

        $elegidos = array_map('intval', explode(',', $this->criterios));

        return array_values(array_filter($requisitos->keys()->map(fn ($id) => (int) $id)->all(), fn (int $id) => in_array($id, $elegidos, true)));
    }

    /**
     * @param  list<int>  $activos
     * @param  Collection<int, array{obligatorio: bool, competencia: string}>  $requisitos
     */
    private function codificarCriterios(array $activos, Collection $requisitos): string
    {
        $obligatorios = $requisitos->filter(fn (array $r) => $r['obligatorio'])->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();
        $ordenados = $activos;
        sort($ordenados);

        return match (true) {
            $ordenados === $obligatorios => '',
            $ordenados === [] => self::SIN_CRITERIOS,
            default => implode(',', $ordenados),
        };
    }

    /**
     * Condición SQL «le falta alguno de los criterios» sobre una fila de postulaciones con matching calculado. Con los
     * criterios de siempre usa el resumen guardado (indexado); con otros, lee el nivel de cada requisito en el
     * matching guardado (match_detalle): «no encontrado» = falta, como en CumplimientoDeRequisitos. Ninguna IA nueva.
     *
     * @return array{0: string, 1: list<int>}
     */
    private function sqlLeFaltaAlgunCriterio(): array
    {
        if ($this->criterios === '') {
            return ['obligatorios_faltantes > 0', []];
        }

        $ids = $this->criteriosActivos($this->requisitosDeLaVacante());
        if ($ids === []) {
            return ['false', []];
        }

        $marcas = implode(', ', array_fill(0, count($ids), '?'));

        return ["EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(match_detalle -> 'requisitos', '[]'::jsonb)) AS criterio WHERE (criterio ->> 'requisito_id')::bigint IN ({$marcas}) AND criterio ->> 'nivel' = 'no_encontrado')", $ids];
    }

    public function updatedSoloPorRevisar(): void
    {
        $this->resetPage();
    }

    public function updatedVerDescartados(): void
    {
        $this->resetPage();
    }

    /**
     * Buscador de vacantes (cambiar de vacante): hasta 20 coincidencias, no todas las de la empresa..
     *
     * @return list<array{id: int, etiqueta: string, detalle: string|null}>
     */
    #[Renderless]
    public function buscarVacantes(string $texto): array
    {
        $this->authorize('viewAny', Vacante::class);

        return app(BuscadorDeVacantes::class)->buscar($texto, soloActivas: true);
    }

    public function updatedVista(string $valor): void
    {
        if (! in_array($valor, self::VISTAS, true)) {
            $this->vista = 'tablero';
        }
        // El filtro por etapa es del ranking: en el tablero las columnas ya separan las etapas.
        $this->soloPorRevisar = false;
    }

    public function mover(int $postulacionId, string $etapa, int $posicion, MoverPostulacion $mover): void
    {
        $postulacion = $this->postulacion($postulacionId);
        $this->authorize('update', $postulacion);

        $destino = EtapaPostulacion::tryFrom($etapa);
        abort_if($destino === null, 404);

        // Un rechazo anterior no debe quedar a la vista tras un movimiento que sí se guarda.
        $this->resetErrorBag('tablero');

        $desde = $postulacion->etapa;

        try {
            if ($this->moverOPreguntar($mover, $postulacion, $destino, $posicion, $this->usuario())) {
                $this->anotarMovimiento($postulacion->id, $desde);
            }
        } catch (OperacionNoPermitida $e) {
            $this->addError('tablero', $e->getMessage());
        }
    }

    /** Respuesta a «¿Cancelar la entrevista?» al devolver a alguien antes de «Entrevista». */
    public function confirmarRetroceso(bool $cancelar, MoverPostulacion $mover): void
    {
        $pendiente = $this->tomarRetroceso();

        if ($pendiente === null) {
            return;
        }

        $postulacion = $this->postulacion($pendiente['postulacion']);
        $this->authorize('update', $postulacion);
        $this->resetErrorBag('tablero');
        $desde = $postulacion->etapa;

        try {
            $mover->ejecutar($postulacion, $pendiente['destino'], $pendiente['posicion'], $this->usuario(), $cancelar);
            $this->anotarMovimiento($postulacion->id, $desde);
        } catch (OperacionNoPermitida $e) {
            $this->addError('tablero', $e->getMessage());
        }
    }

    public function abrir(int $postulacionId): void
    {
        $postulacion = $this->postulacion($postulacionId);
        $this->authorize('view', $postulacion);

        $this->resetErrorBag();
        $this->postulacionSeleccionada = $postulacion->id;
        $this->etapaDestino = $postulacion->etapa->value;
        $this->mostrarDetalle = true;
    }

    /** "Mover a…" del diálogo: la alternativa accesible al arrastre. */
    public function moverA(MoverPostulacion $mover): void
    {
        $postulacion = $this->postulacion((int) $this->postulacionSeleccionada);
        $this->authorize('update', $postulacion);

        $this->validate(['etapaDestino' => ['required', Rule::enum(EtapaPostulacion::class)]], attributes: ['etapaDestino' => 'columna']);

        $destino = EtapaPostulacion::from($this->etapaDestino);

        if ($destino !== $postulacion->etapa) {
            try {
                // Arriba de la columna destino: lo último que se movió es lo primero que se ve. Si hay que preguntar
                // por sus entrevistas, la pregunta reemplaza a este diálogo.
                $desde = $postulacion->etapa;
                if ($this->moverOPreguntar($mover, $postulacion, $destino, 0, $this->usuario())) {
                    $this->anotarMovimiento($postulacion->id, $desde);
                }
            } catch (OperacionNoPermitida $e) {
                $this->addError('etapaDestino', $e->getMessage());

                return;
            }
        }

        $this->mostrarDetalle = false;
    }

    public function confirmarDescarte(int $postulacionId): void
    {
        $postulacion = $this->postulacion($postulacionId);
        $this->authorize('update', $postulacion);

        $this->postulacionSeleccionada = $postulacion->id;
        $this->motivoDescarte = '';
        $this->mostrarDetalle = false;
        $this->mostrarDescarte = true;
    }

    public function descartar(MoverPostulacion $mover): void
    {
        $postulacion = $this->postulacion((int) $this->postulacionSeleccionada);
        $this->authorize('update', $postulacion);
        $this->resetErrorBag('tablero');

        $desde = $postulacion->etapa;

        try {
            $mover->descartar($postulacion, $this->usuario(), MotivoDescarte::tryFrom($this->motivoDescarte));
            $this->anotarMovimiento($postulacion->id, $desde);
        } catch (OperacionNoPermitida $e) {
            $this->addError('tablero', $e->getMessage());
        }

        $this->mostrarDescarte = false;
    }

    /**
     * Lo que otra persona del equipo (o el postulante, al retirarse) cambia en la vacante: postulaciones nuevas,
     * etapas y orden, entrevistas y el estado de la vacante.
     */
    protected function partesDeLaFirma(): array
    {
        if ($this->vacanteId === null) {
            return [];
        }

        // Mover (también dentro de la misma columna) guarda la postulación movida: cambia su updated_at.
        $postulaciones = Postulacion::query()->where('vacante_id', $this->vacanteId)->toBase()
            ->selectRaw('COUNT(*) AS n, MAX(updated_at) AS u')->first();
        $entrevistas = Entrevista::query()
            ->whereIn('postulacion_id', Postulacion::query()->select('id')->where('vacante_id', $this->vacanteId))
            ->toBase()->selectRaw('COUNT(*) AS n, MAX(updated_at) AS u')->first();

        return [
            [$postulaciones->n ?? 0, $postulaciones->u ?? null],
            [$entrevistas->n ?? 0, $entrevistas->u ?? null],
            [0, Vacante::query()->whereKey($this->vacanteId)->value('updated_at')?->format('Y-m-d H:i:s')],
        ];
    }

    public function render(): View
    {
        // La vista también llega por la URL (?vista=): updatedVista solo corre cuando cambia desde la pantalla.
        if (! in_array($this->vista, self::VISTAS, true)) {
            $this->vista = 'tablero';
        }

        $vacante = $this->vacanteId ? Vacante::with('empresa')->find($this->vacanteId) : null;

        if ($vacante === null) {
            return view('livewire.seleccion.central', ['vacante' => null])->title('Selección');
        }

        // Cada consulta pide solo lo que se ve: el tablero, las primeras tarjetas de cada columna; el
        // ranking, una página. Con miles de postulaciones nada recorre ni hidrata la vacante entera.
        // «Les falta alguno» según los criterios activos (por defecto, los obligatorios: el resumen indexado de siempre).
        [$falta, $idsCriterio] = $this->sqlLeFaltaAlgunCriterio();
        $filtrar = fn (Builder $q) => $this->conBusqueda(match ($this->grupo) {
            'cumplen' => $q->whereNotNull('match_calculado_at')->whereRaw("NOT ({$falta})", $idsCriterio),
            'faltan' => $q->whereNotNull('match_calculado_at')->whereRaw($falta, $idsCriterio),
            default => $q,
        });

        $totales = $this->conBusqueda(Postulacion::query()->where('vacante_id', $vacante->id))
            ->toBase()
            ->selectRaw("etapa, COUNT(*) AS total, COUNT(*) FILTER (WHERE match_calculado_at IS NOT NULL AND NOT ({$falta})) AS cubren, COUNT(*) FILTER (WHERE match_calculado_at IS NOT NULL AND ({$falta})) AS faltan, COUNT(*) FILTER (WHERE match_calculado_at IS NOT NULL AND NOT ({$falta}) AND cumple_filtro IS FALSE) AS cubren_sin_filtro", [...$idsCriterio, ...$idsCriterio, ...$idsCriterio])
            ->groupBy('etapa')
            ->get()
            ->keyBy('etapa');

        $enEtapa = fn (EtapaPostulacion $e): int => (int) match ($this->grupo) {
            'cumplen' => $totales[$e->value]->cubren ?? 0,
            'faltan' => $totales[$e->value]->faltan ?? 0,
            default => $totales[$e->value]->total ?? 0,
        };
        $todas = (int) $totales->sum('total');
        $visibles = array_sum(array_map($enEtapa, EtapaPostulacion::cases()));

        // Las tarjetas de todas las columnas en dos consultas: los ids de las primeras N de cada etapa (una
        // función de ventana) y esas postulaciones con sus relaciones.
        $porEtapa = $this->vista === 'tablero' ? $this->tarjetasPorEtapa($vacante->id, $filtrar) : [];

        $columnas = [];
        foreach (EtapaPostulacion::cases() as $etapa) {
            $mostradas = $this->tarjetasMostradas($etapa);
            $total = $enEtapa($etapa);

            $columnas[] = [
                'etapa' => $etapa,
                'total' => $total,
                'restantes' => max(0, $total - $mostradas),
                'enElTope' => $mostradas >= self::MAXIMO_POR_COLUMNA,
                'postulaciones' => collect($porEtapa[$etapa->value] ?? []),
            ];
        }

        // Análisis básico de las tarjetas que se ven (menos las descartadas): dos consultas para todas. Solo en el
        // tablero: el ranking no pinta tarjetas.
        $coberturas = $this->vista === 'tablero'
            ? app(AnalisisBasicoDeRequisitos::class)->paraCandidatos($vacante, collect($columnas)
                ->reject(fn (array $c) => $c['etapa'] === EtapaPostulacion::Descartado)
                ->flatMap(fn (array $c) => $c['postulaciones']->pluck('candidato_id'))
                ->all())
            : [];

        // Ranking: de mayor a menor coincidencia (sin cálculo, al final), una página a la vez.
        $ranking = null;
        $cumplimiento = collect();
        $experiencias = collect();
        $requisitos = null;
        if ($this->vista === 'ranking') {
            $ranking = $filtrar($this->tarjetas($vacante->id, conDetalle: true))
                ->when($this->soloPorRevisar, fn (Builder $q) => $q->whereIn('etapa', [EtapaPostulacion::Postulado, EtapaPostulacion::EnRevision]))
                ->when(! $this->verDescartados, fn (Builder $q) => $q->where('etapa', '!=', EtapaPostulacion::Descartado))
                ->orderByRaw('match_score DESC NULLS LAST')
                ->orderBy('id')
                ->paginate(self::FILAS_DEL_RANKING);

            $requisitos = $vacante->requisitos()->with('competencia')->get();
            foreach ($ranking->items() as $fila) {
                $cumplimiento->put($fila->id, CumplimientoDeRequisitos::de($fila->match_detalle, $requisitos));
            }

            // La experiencia mínima de la vacante frente a la del CV, solo de la página (y solo si la vacante la pide).
            if ($vacante->experiencia_minima !== null) {
                $datos = ExperienciaPedida::datosPorPostulacion(array_map(fn (Postulacion $p) => $p->id, $ranking->items()));
                foreach ($ranking->items() as $fila) {
                    $experiencias->put($fila->id, ExperienciaPedida::de($vacante->experiencia_minima, $datos[$fila->id] ?? null));
                }
            }
        }

        // La postulación abierta se lee completa (con su matching) solo cuando hay una abierta.
        $seleccionada = $this->postulacionSeleccionada
            ? Postulacion::with('candidato')->withCount('notas')->where('vacante_id', $vacante->id)->find($this->postulacionSeleccionada)
            : null;
        if ($seleccionada !== null) {
            $requisitos ??= $vacante->requisitos()->with('competencia')->get();
            $cumplimiento = $cumplimiento->put($seleccionada->id, CumplimientoDeRequisitos::de($seleccionada->match_detalle, $requisitos));
        }

        return view('livewire.seleccion.central', [
            'vacante' => $vacante,
            'grupos' => $this->grupos($totales),
            'criteriosDelRecuadro' => $this->chipsDeCriterios(),
            'criteriosPropios' => $this->criterios !== '',
            'sinCriterios' => $this->requisitosDeLaVacante()->isNotEmpty() && $this->criteriosActivos($this->requisitosDeLaVacante()) === [],
            'columnas' => $columnas,
            'coberturas' => $coberturas,
            'ranking' => $ranking,
            'cumplimiento' => $cumplimiento,
            'experiencias' => $experiencias,
            'ocultas' => $todas - $visibles,
            'activas' => $todas - (int) ($totales[EtapaPostulacion::Descartado->value]->total ?? 0),
            // Mismo criterio que PostulacionPolicy@update: personal de la empresa de la vacante.
            'editable' => $vacante->estado !== EstadoVacante::Cerrada && $this->usuario()->can('update', $vacante),
            'vacanteCerrada' => $vacante->estado === EstadoVacante::Cerrada,
            // Con alguien contratado, cerrar la vacante avisa a quienes siguen esperando (nada lo hace solo).
            'contratados' => $enEtapa(EtapaPostulacion::Contratado),
            'puestos' => $vacante->puestos,
            // Lo que impide cerrarla (CambiarEstadoVacante): ofertas sin responder y entrevistas por realizar.
            'enOferta' => $enEtapa(EtapaPostulacion::Oferta),
            'enEntrevista' => $enEtapa(EtapaPostulacion::Entrevista),
            'enCurso' => $enEtapa(EtapaPostulacion::Postulado) + $enEtapa(EtapaPostulacion::EnRevision)
                + $enEtapa(EtapaPostulacion::Entrevista) + $enEtapa(EtapaPostulacion::Oferta),
            'puedeCerrar' => $vacante->estado !== EstadoVacante::Cerrada && $this->usuario()->can('cambiarEstado', $vacante),
            'seleccionada' => $seleccionada,
            // "Evaluar" solo cuando se puede (entrevista realizada, no retirada, aún sin evaluar por mí).
            'puedeEvaluar' => $seleccionada !== null && $this->puedeEvaluar($seleccionada),
            'etapas' => EtapaPostulacion::opciones(),
            // El buscador de vacantes solo aparece si hay a qué otra vacante cambiar.
            'hayOtrasVacantes' => Vacante::query()->whereIn('estado', EstadoVacante::activos())->whereKeyNot($vacante->id)->exists(),
        ])->title('Selección · '.$vacante->titulo);
    }

    /**
     * Las postulaciones en curso en tres grupos según el análisis guardado (lo obligatorio pesa más) y por dónde
     * empezar. Sale de los totales por etapa que ya se leyeron: ninguna consulta más. Orienta; no mueve a nadie.
     *
     * @param  Collection<int|string, \stdClass>  $totales  etapa => {total, cubren, faltan, cubren_sin_filtro}
     * @return array{cumplen: int, faltan: int, sinAnalisis: int, cumplenPorRevisar: int, porRevisarSinFiltro: int, enCurso: int}
     */
    private function grupos(Collection $totales): array
    {
        $suma = fn (string $campo, array $etapas) => array_sum(array_map(fn (EtapaPostulacion $e) => (int) ($totales[$e->value]->{$campo} ?? 0), $etapas));
        $enCurso = [EtapaPostulacion::Postulado, EtapaPostulacion::EnRevision, EtapaPostulacion::Entrevista, EtapaPostulacion::Oferta];
        $total = $suma('total', $enCurso);
        $cumplen = $suma('cubren', $enCurso);
        $faltan = $suma('faltan', $enCurso);

        return [
            'cumplen' => $cumplen,
            'faltan' => $faltan,
            'sinAnalisis' => max(0, $total - $cumplen - $faltan),
            'cumplenPorRevisar' => $suma('cubren', [EtapaPostulacion::Postulado, EtapaPostulacion::EnRevision]),
            // De esas, cuántas respondieron distinto a lo esperado en las preguntas de filtro (se dice; no se descuentan).
            'porRevisarSinFiltro' => $suma('cubren_sin_filtro', [EtapaPostulacion::Postulado, EtapaPostulacion::EnRevision]),
            'enCurso' => $total,
        ];
    }

    /**
     * Los chips de «Criterios»: cada requisito de la vacante, si es obligatorio y si hoy separa a quienes cumplen.
     *
     * @return list<array{id: int, competencia: string, obligatorio: bool, activo: bool}>
     */
    private function chipsDeCriterios(): array
    {
        $requisitos = $this->requisitosDeLaVacante();
        $activos = $this->criteriosActivos($requisitos);

        return $requisitos->map(fn (array $r, int $id) => [
            'id' => $id,
            'competencia' => $r['competencia'],
            'obligatorio' => $r['obligatorio'],
            'activo' => in_array($id, $activos, true),
        ])->values()->all();
    }

    /** «Redescubrir» agregó a alguien: se vuelve a pintar el tablero con su tarjeta. */
    #[On('postulacion-agregada')]
    public function postulacionAgregada(): void {}

    /**
     * El botón de la sugerencia: el ranking de quienes cumplen lo obligatorio y, si alguna sigue antes de la entrevista,
     * solo esas (las que nombra la sugerencia).
     */
    public function verQuienesCumplen(): void
    {
        $this->vista = 'ranking';
        $this->grupo = 'cumplen';
        $this->soloPorRevisar = $this->hayCumplenPorRevisar();
        $this->resetPage();
    }

    private function hayCumplenPorRevisar(): bool
    {
        [$falta, $ids] = $this->sqlLeFaltaAlgunCriterio();

        return $this->vacanteId !== null && $this->conBusqueda(Postulacion::query()->where('vacante_id', $this->vacanteId))
            ->whereIn('etapa', [EtapaPostulacion::Postulado, EtapaPostulacion::EnRevision])
            ->whereNotNull('match_calculado_at')->whereRaw('NOT ('.$falta.')', $ids)
            ->exists();
    }

    /**
     * Las primeras tarjetas de cada columna (`$mostrando`), agrupadas por etapa.
     *
     * @param  Closure(Builder<Postulacion>): Builder<Postulacion>  $filtrar
     * @return array<string, list<Postulacion>>
     */
    private function tarjetasPorEtapa(int $vacanteId, Closure $filtrar): array
    {
        $limites = [];
        foreach (EtapaPostulacion::cases() as $etapa) {
            $limites[$etapa->value] = $this->tarjetasMostradas($etapa);
        }

        $numeradas = $filtrar(Postulacion::query()->where('vacante_id', $vacanteId))
            ->toBase()
            ->selectRaw('id, etapa, ROW_NUMBER() OVER (PARTITION BY etapa ORDER BY orden, id) AS fila');

        $casos = implode(' ', array_fill(0, count($limites), 'WHEN ? THEN ?'));
        $ids = DB::query()
            ->fromSub($numeradas, 'numeradas')
            ->whereRaw("fila <= CASE etapa {$casos} ELSE 0 END", collect($limites)->flatMap(fn (int $n, string $e) => [$e, $n])->all())
            ->pluck('id');

        if ($ids->isEmpty()) {
            return [];
        }

        return $this->tarjetas($vacanteId)
            ->whereIn('id', $ids)
            ->orderBy('orden')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Postulacion $p) => $p->etapa->value)
            ->map(fn ($grupo) => $grupo->values()->all())
            ->all();
    }

    public function updatedBuscarPostulante(): void
    {
        $this->buscarPostulante = mb_substr($this->buscarPostulante, 0, 80);
        $this->mostrando = [];
        $this->resetPage();
    }

    /**
     * Postulaciones cuyo candidato coincide con la búsqueda (nombre o correo, sin tildes). Sin búsqueda, todas.
     *
     * @param  Builder<Postulacion>  $consulta
     * @return Builder<Postulacion>
     */
    private function conBusqueda(Builder $consulta): Builder
    {
        $texto = trim($this->buscarPostulante);

        if ($texto === '') {
            return $consulta;
        }

        $patron = '%'.addcslashes($texto, '%_'.chr(92)).'%';

        return $consulta->whereIn('candidato_id', Candidato::query()->select('id')
            ->where(fn ($q) => $q->whereRaw('unaccent(nombre) ilike unaccent(?)', [$patron])
                ->orWhereRaw('unaccent(email) ilike unaccent(?)', [$patron])));
    }

    /**
     * Las postulaciones de la vacante sin el JSON del matching (pesa kilobytes por fila): para el tablero
     * basta el resumen indexado. El ranking sí lo pide, pero solo de su página.
     *
     * @return Builder<Postulacion>
     */
    private function tarjetas(int $vacanteId, bool $conDetalle = false): Builder
    {
        return Postulacion::query()
            ->select(['id', 'empresa_id', 'vacante_id', 'candidato_id', 'etapa', 'orden', 'etapa_cambiada_at', 'match_score', 'match_motor', 'match_calculado_at', 'created_at', 'retirada_at', 'requisitos_total', 'requisitos_cubiertos', 'obligatorios_faltantes', 'cumple_filtro', 'motivo_descarte'])
            ->when($conDetalle, fn (Builder $q) => $q->addSelect('match_detalle'))
            ->with('candidato:id,nombre,titular')
            ->withCount('notas')
            ->withMin(['entrevistas as proxima_entrevista' => fn ($q) => $q
                ->whereIn('estado', [EstadoEntrevista::Pendiente, EstadoEntrevista::Confirmada])
                ->where('inicia_at', '>=', now())], 'inicia_at')
            // La última entrevista no cancelada (pasada o futura): cuenta como avance para «Sin avances».
            ->withMax(['entrevistas as ultima_entrevista' => fn ($q) => $q
                ->where('estado', '!=', EstadoEntrevista::Cancelada)], 'inicia_at')
            // En qué va la entrevista (tarjeta de la columna Entrevista): realizada, pasada sin registrar y evaluada.
            ->withCount([
                'entrevistas as entrevistas_realizadas' => fn ($q) => $q->where('estado', EstadoEntrevista::Completada),
                'entrevistas as entrevistas_por_realizar' => fn ($q) => $q
                    ->whereIn('estado', [EstadoEntrevista::Pendiente, EstadoEntrevista::Confirmada])
                    ->whereRaw(Entrevista::SQL_TERMINA_AT.' >= ?', [now()]),
                'entrevistas as entrevistas_por_cerrar' => fn ($q) => $q
                    ->whereIn('estado', [EstadoEntrevista::Pendiente, EstadoEntrevista::Confirmada])
                    ->whereRaw(Entrevista::SQL_TERMINA_AT.' < ?', [now()]),
                'evaluaciones',
            ])
            ->where('vacante_id', $vacanteId);
    }

    /** Solo postulaciones de la vacante del tablero (y, por el filtro, de la propia empresa). */
    private function postulacion(int $id): Postulacion
    {
        $postulacion = Postulacion::with(['candidato', 'vacante'])
            ->where('vacante_id', $this->vacanteId)
            ->find($id);

        abort_if($postulacion === null, 404);

        return $postulacion;
    }

    private function usuario(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    private function puedeEvaluar(Postulacion $postulacion): bool
    {
        if (! $this->usuario()->can('create', Evaluacion::class)) {
            return false;
        }

        try {
            app(GuardarEvaluacion::class)->verificarEvaluable($postulacion, $this->usuario());

            return true;
        } catch (OperacionNoPermitida) {
            return false;
        }
    }

    protected function campoDeErrorDeMovimiento(): string
    {
        return 'tablero';
    }
}
