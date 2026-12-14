<?php

namespace App\Services\Dashboard;

use App\DTO\EmbudoDeSeleccionData;
use App\Enums\EstadoEntrevista;
use App\Enums\EtapaPostulacion;
use App\Enums\FuentePostulacion;
use App\Models\Entrevista;
use App\Models\Postulacion;
use App\Models\PostulacionEtapa;
use App\Support\CacheDeResumenes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Embudo de selección del dashboard. Una postulación "alcanzó" una etapa si
 * llegó a ella o a una posterior según su historial (postulacion_etapas); un
 * descarte no borra lo alcanzado. Las anteriores al historial solo tienen su
 * etapa actual, y las que retiró el postulante se cuentan aparte.
 */
class EmbudoDeSeleccion
{
    public const DIAS = 90;

    /**
     * @param  int  $dias  Periodo: los últimos `$dias` días completos, hoy incluido (el mismo que la evolución de postulaciones).
     */
    public function calcular(?int $vacanteId = null, int $dias = self::DIAS): EmbudoDeSeleccionData
    {
        return CacheDeResumenes::recordar("embudo-v3-{$dias}-".($vacanteId ?? 'todas'), fn () => $this->leer($vacanteId, $dias));
    }

    private function leer(?int $vacanteId, int $dias): EmbudoDeSeleccionData
    {
        $desde = Carbon::today()->subDays($dias - 1);

        $postulaciones = Postulacion::query()
            ->where('postulaciones.created_at', '>=', $desde)
            ->when($vacanteId !== null, fn (Builder $q) => $q->where('postulaciones.vacante_id', $vacanteId));

        $conteos = $this->conteos(clone $postulaciones);
        $total = $conteos['total'];
        $etapas = self::etapasDelEmbudo();
        $porFuenteYRango = $this->postulacionesPorRangoAlcanzado(clone $postulaciones);
        $porRango = $porFuenteYRango->groupBy('rango')->map(fn (Collection $filas) => (int) $filas->sum('total'));

        $filas = [];
        $anterior = null;
        foreach ($etapas as $rango => $etapa) {
            $alcanzaron = (int) $porRango->filter(fn (int $n, int $r) => $r >= $rango)->sum();
            $filas[] = [
                'etapa' => $etapa,
                'total' => $alcanzaron,
                'porcentaje' => $total > 0 ? (int) round($alcanzaron * 100 / $total) : 0,
                // Qué parte de quienes llegaron a la etapa anterior llegó a esta (null en la primera o sin base).
                'conversion' => $anterior === null || $anterior === 0 ? null : (int) round($alcanzaron * 100 / $anterior),
            ];
            $anterior = $alcanzaron;
        }

        [$contrataciones, $diasHastaContratar, $vacantesCubiertas, $diasParaCubrir] = $this->tiempoHastaContratar($desde, $vacanteId);
        $tiempoPorEtapa = $this->tiempoPorEtapa($desde, $vacanteId);

        return new EmbudoDeSeleccionData(
            dias: $dias,
            desde: $desde,
            hasta: Carbon::today(),
            total: $total,
            etapas: $filas,
            descartadas: $conteos['descartadas'],
            retiradas: $conteos['retiradas'],
            diasHastaContratar: $diasHastaContratar,
            contrataciones: $contrataciones,
            vacantesCubiertas: $vacantesCubiertas,
            diasParaCubrir: $diasParaCubrir,
            entrevistas: $this->entrevistasDelPeriodo($desde, $vacanteId),
            porFuente: self::porFuente($porFuenteYRango),
            tiempoPorEtapa: $tiempoPorEtapa,
        );
    }

    /**
     * Total, descartadas, retiradas y postulaciones por origen en una sola
     * lectura (con consultas separadas, en la vista de toda la plataforma se
     * recorrían las postulaciones del periodo cuatro veces).
     *
     * @param  Builder<Postulacion>  $postulaciones
     * @return array{total: int, descartadas: int, retiradas: int}
     */
    private function conteos(Builder $postulaciones): array
    {
        $consulta = $postulaciones->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(*) FILTER (WHERE etapa = ? AND retirada_at IS NULL) AS descartadas', [EtapaPostulacion::Descartado->value])
            ->selectRaw('COUNT(*) FILTER (WHERE retirada_at IS NOT NULL) AS retiradas');

        $fila = (array) $consulta->first();

        return [
            'total' => (int) $fila['total'],
            'descartadas' => (int) $fila['descartadas'],
            'retiradas' => (int) $fila['retiradas'],
        ];
    }

    /**
     * Etapas del embudo en orden, sin Descartado (que no es un avance).
     *
     * @return list<EtapaPostulacion>
     */
    public static function etapasDelEmbudo(): array
    {
        $etapas = [];
        foreach (EtapaPostulacion::cases() as $etapa) {
            if ($etapa !== EtapaPostulacion::Descartado) {
                $etapas[] = $etapa;
            }
        }

        return $etapas;
    }

    /**
     * Cuántas postulaciones tienen como etapa más avanzada cada rango (0 = Postulado).
     *
     * @param  Builder<Postulacion>  $postulaciones
     * @return Collection<int, array{fuente: string|null, rango: int, total: int}> Postulaciones por fuente y etapa más avanzada alcanzada (índice en etapasDelEmbudo)
     */
    private function postulacionesPorRangoAlcanzado(Builder $postulaciones): Collection
    {
        // Los valores del CASE salen del enum, no de la entrada del usuario.
        $caso = 'CASE etapa';
        foreach (self::etapasDelEmbudo() as $rango => $etapa) {
            $caso .= " WHEN '{$etapa->value}' THEN {$rango}";
        }
        $caso .= ' END';

        $alcance = PostulacionEtapa::query()
            ->select('postulacion_id')
            ->selectRaw("MAX({$caso}) AS rango")
            ->where('etapa', '!=', EtapaPostulacion::Descartado)
            ->groupBy('postulacion_id');

        return $postulaciones
            ->leftJoinSub($alcance, 'alcance', 'alcance.postulacion_id', '=', 'postulaciones.id')
            ->toBase()
            ->selectRaw('postulaciones.fuente AS fuente, COALESCE(alcance.rango, 0) AS rango, COUNT(*) AS total')
            ->groupByRaw('postulaciones.fuente, COALESCE(alcance.rango, 0)')
            ->get()
            ->map(fn ($f) => ['fuente' => $f->fuente === null ? null : (string) $f->fuente, 'rango' => (int) $f->rango, 'total' => (int) $f->total]);
    }

    /**
     * Efectividad de cada fuente: postulaciones del periodo, cuántas llegaron a entrevista y cuántas a Contratado
     * (lo alcanzado según el historial, como el embudo). De la que más trae a la que menos; «Sin indicar» al final.
     *
     * @param  Collection<int, array{fuente: string|null, rango: int, total: int}>  $filas
     * @return list<array{fuente: FuentePostulacion|null, total: int, entrevistas: int, contratados: int}>
     */
    private static function porFuente(Collection $filas): array
    {
        $etapas = self::etapasDelEmbudo();
        $entrevista = (int) array_search(EtapaPostulacion::Entrevista, $etapas, true);
        $contratado = (int) array_search(EtapaPostulacion::Contratado, $etapas, true);

        return $filas->groupBy(fn (array $f) => $f['fuente'] ?? '')
            ->map(fn (Collection $deLaFuente, string $fuente) => [
                'fuente' => FuentePostulacion::tryFrom($fuente),
                'total' => (int) $deLaFuente->sum('total'),
                'entrevistas' => (int) $deLaFuente->where('rango', '>=', $entrevista)->sum('total'),
                'contratados' => (int) $deLaFuente->where('rango', '>=', $contratado)->sum('total'),
            ])
            ->sortBy([fn (array $a) => $a['fuente'] === null ? 1 : 0, fn (array $a) => -$a['total']])
            ->values()
            ->all();
    }

    /**
     * Días medios que las postulaciones del periodo pasaron en cada etapa antes de salir de ella (avanzar, volver
     * atrás o ser descartadas). Solo cuentan las estancias ya terminadas: quien sigue en una etapa aún no tiene
     * duración. Contratado no se mide (no tiene salida). Las etapas sin ninguna estancia terminada no aparecen.
     *
     * @return list<array{etapa: EtapaPostulacion, dias: float, muestras: int}>
     */
    private function tiempoPorEtapa(Carbon $desde, ?int $vacanteId): array
    {
        $historial = PostulacionEtapa::query()
            ->join('postulaciones', 'postulaciones.id', '=', 'postulacion_etapas.postulacion_id')
            ->where('postulaciones.created_at', '>=', $desde)
            ->when($vacanteId !== null, fn (Builder $q) => $q->where('postulaciones.vacante_id', $vacanteId))
            ->toBase()
            ->selectRaw('postulacion_etapas.etapa AS etapa, postulacion_etapas.desde AS desde, LEAD(postulacion_etapas.desde) OVER (PARTITION BY postulacion_etapas.postulacion_id ORDER BY postulacion_etapas.desde, postulacion_etapas.id) AS siguiente');

        $filas = DB::query()->fromSub($historial, 'historial')
            ->whereNotNull('siguiente')
            ->selectRaw('etapa, AVG(EXTRACT(EPOCH FROM (siguiente - desde))) AS segundos, COUNT(*) AS muestras')
            ->groupBy('etapa')
            ->get()
            ->keyBy('etapa');

        $medidas = [];
        foreach (array_slice(self::etapasDelEmbudo(), 0, -1) as $etapa) {
            $fila = $filas->get($etapa->value);

            if ($fila !== null) {
                $medidas[] = ['etapa' => $etapa, 'dias' => round((float) $fila->segundos / 86400, 1), 'muestras' => (int) $fila->muestras];
            }
        }

        return $medidas;
    }

    /**
     * Contrataciones del periodo y dos tiempos medios en días: *time to hire* (de la postulación a Contratado) y
     * *time to fill* (de la publicación de la vacante a su primera contratación del periodo; solo vacantes publicadas).
     *
     * @return array{0: int, 1: float|null, 2: int, 3: float|null}
     */
    private function tiempoHastaContratar(Carbon $desde, ?int $vacanteId): array
    {
        $filas = PostulacionEtapa::query()
            ->join('postulaciones', 'postulaciones.id', '=', 'postulacion_etapas.postulacion_id')
            ->join('vacantes', 'vacantes.id', '=', 'postulaciones.vacante_id')
            ->where('postulacion_etapas.etapa', EtapaPostulacion::Contratado)
            ->where('postulacion_etapas.desde', '>=', $desde)
            ->when($vacanteId !== null, fn (Builder $q) => $q->where('postulaciones.vacante_id', $vacanteId))
            ->toBase()
            ->selectRaw('MIN(postulaciones.vacante_id) AS vacante_id')
            ->selectRaw('EXTRACT(EPOCH FROM (MIN(postulacion_etapas.desde) - MIN(postulaciones.created_at))) AS segundos')
            ->selectRaw('EXTRACT(EPOCH FROM (MIN(postulacion_etapas.desde) - MIN(vacantes.publicada_at))) AS desde_publicacion')
            ->groupBy('postulacion_etapas.postulacion_id')
            ->get();

        if ($filas->isEmpty()) {
            return [0, null, 0, null];
        }

        $segundos = $filas->map(fn ($f) => max(0.0, (float) $f->segundos));
        // Por vacante, su primera contratación del periodo.
        $paraCubrir = $filas->whereNotNull('desde_publicacion')
            ->groupBy('vacante_id')
            ->map(fn (Collection $deLaVacante) => max(0.0, (float) $deLaVacante->min('desde_publicacion')));

        return [
            $segundos->count(),
            round($segundos->avg() / 86400, 1),
            $paraCubrir->count(),
            $paraCubrir->isEmpty() ? null : round($paraCubrir->avg() / 86400, 1),
        ];
    }

    /**
     * Entrevistas del periodo cuya hora ya pasó: cuántas se programaron, cuántas se realizaron y cuántas se cancelaron.
     *
     * @return array{programadas: int, realizadas: int, canceladas: int}
     */
    private function entrevistasDelPeriodo(Carbon $desde, ?int $vacanteId): array
    {
        $fila = Entrevista::query()
            ->where('entrevistas.inicia_at', '>=', $desde)
            ->where('entrevistas.inicia_at', '<=', now())
            ->when($vacanteId !== null, fn (Builder $q) => $q->whereHas('postulacion', fn (Builder $p) => $p->where('vacante_id', $vacanteId)))
            ->toBase()
            ->selectRaw('COUNT(*) AS programadas, COUNT(*) FILTER (WHERE estado = ?) AS realizadas, COUNT(*) FILTER (WHERE estado = ?) AS canceladas', [
                EstadoEntrevista::Completada->value, EstadoEntrevista::Cancelada->value,
            ])
            ->first();

        return [
            'programadas' => (int) ($fila->programadas ?? 0),
            'realizadas' => (int) ($fila->realizadas ?? 0),
            'canceladas' => (int) ($fila->canceladas ?? 0),
        ];
    }
}
