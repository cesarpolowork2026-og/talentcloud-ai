<?php

namespace App\Services\Postulaciones;

use App\Enums\EstadoProcesamientoCv;
use App\Enums\NivelCoincidencia;
use App\Jobs\CalcularEncajes;
use App\Matching\FakeMatchingEngine;
use App\Matching\MatchingEngineInterface;
use App\Models\Cv;
use App\Models\Encaje;
use App\Models\Postulacion;
use App\Models\Vacante;
use App\Repositories\Contracts\VacanteRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Lectura del encaje del CV de un postulante con las vacantes abiertas (para él mismo, antes de postular) y el pedido
 * de cálculo de las que falten. La IA orienta: el encaje ordena y explica, nunca impide postular.
 */
class EncajesDelPostulante
{
    /** Por debajo de este encaje (%) no se recomienda una vacante. */
    public const MINIMO_PARA_RECOMENDAR = 25;

    /** Desde este encaje (%) una vacante cuenta como «encaja en parte» para buscar brechas. */
    public const ENCAJE_PARCIAL = 15;

    public function __construct(
        private readonly VacanteRepository $vacantes,
        private readonly MatchingEngineInterface $motor,
    ) {}

    /** Columnas para ordenar y resumir (sin el detalle JSON, que solo se lee para las tarjetas a la vista). */
    private const LIGERAS = ['id', 'cv_id', 'vacante_id', 'puntaje', 'motor', 'requisitos_total', 'requisitos_cubiertos', 'obligatorios_faltantes', 'calculado_at'];

    /** @return Collection<int, Encaje> vacante_id => encaje calculado */
    public function resumenes(int $cvId): Collection
    {
        return Encaje::where('cv_id', $cvId)->whereNotNull('calculado_at')->get(self::LIGERAS)->keyBy('vacante_id');
    }

    /**
     * Con el detalle por requisito, solo de las vacantes indicadas.
     *
     * @param  list<int>  $vacanteIds
     * @return Collection<int, Encaje>
     */
    public function conDetalle(int $cvId, array $vacanteIds): Collection
    {
        if ($vacanteIds === []) {
            return collect();
        }

        return Encaje::where('cv_id', $cvId)->whereIn('vacante_id', $vacanteIds)->whereNotNull('calculado_at')->get()->keyBy('vacante_id');
    }

    public function de(int $cvId, int $vacanteId): ?Encaje
    {
        return $this->conDetalle($cvId, [$vacanteId])->first();
    }

    /**
     * Las vacantes abiertas de mejor encaje con el CV actual del candidato a las que aún no postuló («Vacantes para
     * ti»), con su encaje cargado. Solo las que tienen algo en común con el CV: recomendar un 0 % no ayuda.
     * Dos consultas (CV y postulaciones van como subconsultas); si aún no hay encajes, pide calcularlos.
     *
     * @return Collection<int, Vacante>
     */
    public function mejoresPara(int $candidatoId, int $limite = 3): Collection
    {
        $cvActual = Cv::where('candidato_id', $candidatoId)->latest('id')->limit(1)->select('id');

        $encajes = Encaje::whereIn('cv_id', $cvActual)
            ->whereNotNull('calculado_at')
            ->where('puntaje', '>=', self::MINIMO_PARA_RECOMENDAR)
            ->whereNotIn('vacante_id', Postulacion::sinFiltroDeEmpresa()->where('candidato_id', $candidatoId)->select('vacante_id'))
            ->whereIn('vacante_id', $this->vacantes->publicadas()->setEagerLoads([])->select('vacantes.id'))
            ->orderByDesc('puntaje')
            ->limit($limite)
            ->get()
            ->keyBy('vacante_id');

        if ($encajes->isEmpty()) {
            $cv = Cv::whereIn('id', $cvActual)->first(['id', 'estado_procesamiento']);

            if ($cv?->estado_procesamiento === EstadoProcesamientoCv::Procesado) {
                $this->pedirSiFaltan($cv->id, 1, 0);
            }

            return collect();
        }

        $this->rehacerBasicos($encajes->first()->cv_id, $encajes);

        $vacantes = $this->vacantes->publicadasParaListado()->whereIn('vacantes.id', $encajes->keys()->all())->get()->keyBy('id');

        return $encajes->map(fn (Encaje $e) => $vacantes->get($e->vacante_id)?->setRelation('encaje', $e))->filter()->values();
    }

    /**
     * Lo que más le abriría puertas: las competencias que la IA no encontró en su CV y que más se repiten entre las
     * vacantes donde ya encaja en parte (una consulta sobre el detalle guardado).
     *
     * @return list<array{competencia: string, vacantes: int}>
     */
    public function brechas(int $cvId, int $limite = 3): array
    {
        return array_map(fn ($fila) => ['competencia' => (string) $fila->competencia, 'vacantes' => (int) $fila->vacantes], DB::select(
            "SELECT r->>'competencia' AS competencia, COUNT(DISTINCT e.vacante_id) AS vacantes
               FROM encajes e
              CROSS JOIN LATERAL jsonb_array_elements(e.detalle->'requisitos') AS r
              WHERE e.cv_id = ? AND e.calculado_at IS NOT NULL AND e.puntaje >= ? AND r->>'nivel' = ?
              GROUP BY r->>'competencia'
             HAVING COUNT(DISTINCT e.vacante_id) >= 2
              ORDER BY vacantes DESC, competencia
              LIMIT ?",
            [$cvId, self::ENCAJE_PARCIAL, NivelCoincidencia::NoEncontrado->value, $limite],
        ));
    }

    /**
     * Si faltan vacantes por comparar, programa el cálculo (como mucho una vez por minuto y CV: las pantallas se
     * vuelven a pintar solas y no deben llenar la cola).
     */
    public function pedirSiFaltan(int $cvId, int $abiertas, int $calculadas): bool
    {
        if ($calculadas >= $abiertas) {
            return false;
        }

        $this->pedir($cvId);

        return true;
    }

    /**
     * Si alguno de estos encajes se hizo con el análisis básico porque la IA no respondía y ahora el motor es el
     * servicio de IA, pide rehacerlos en segundo plano (se ve el básico mientras tanto; la pantalla se pone al día sola).
     *
     * @param  iterable<Encaje>  $encajes
     */
    public function rehacerBasicos(int $cvId, iterable $encajes): void
    {
        if ($this->motor instanceof FakeMatchingEngine) {
            return;
        }

        foreach ($encajes as $encaje) {
            if ($encaje->basicoParaRehacer()) {
                $this->pedir($cvId);

                return;
            }
        }
    }

    private function pedir(int $cvId): void
    {
        if (Cache::add("encajes-pedidos:{$cvId}", true, 60)) {
            CalcularEncajes::dispatch($cvId);
        }
    }
}
