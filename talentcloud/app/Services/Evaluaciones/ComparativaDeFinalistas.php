<?php

namespace App\Services\Evaluaciones;

use App\Enums\CriterioEvaluacion;
use App\Enums\EstadoEvaluacion;
use App\Models\Evaluacion;
use App\Models\User;
use App\Models\Vacante;
use Illuminate\Support\Collection;

/**
 * Las postulaciones evaluadas de una vacante, lado a lado: el promedio de cada criterio entre
 * quienes evaluaron, el puntaje general y la coincidencia que calculó la IA. Se ordena por
 * puntaje para empezar la conversación; no decide: quien contrata es la persona.
 */
class ComparativaDeFinalistas
{
    /**
     * Con $para, una postulación que esa persona entrevistó y aún no evaluó sale sin cifras ni recomendaciones
     * (`oculta`): primero su propia opinión (Evaluacion::visiblesPara).
     *
     * @return list<array{postulacion_id: int, candidato: string, etapa: string, match: int|null, evaluaciones: int, criterios: array<string, float|null>, promedio: float|null, recomendaciones: array<string, int>, oculta: bool}>
     */
    public function para(Vacante $vacante, ?User $para = null): array
    {
        $porOpinar = $para === null ? [] : array_flip(Evaluacion::postulacionesPorOpinarDe($para)->pluck('postulacion_id')->map(fn ($id) => (int) $id)->all());

        return Evaluacion::query()
            // Solo lo que la fila usa: sin el análisis de matching (match_detalle) de cada postulación.
            ->with([
                'postulacion' => fn ($q) => $q->select(['id', 'candidato_id', 'vacante_id', 'etapa', 'retirada_at', 'match_score']),
                'postulacion.candidato:id,nombre',
            ])
            ->whereHas('postulacion', fn ($q) => $q->where('vacante_id', $vacante->id))
            ->get()
            ->groupBy('postulacion_id')
            ->map(fn (Collection $grupo, $postulacionId) => $this->fila($grupo, isset($porOpinar[(int) $postulacionId])))
            ->sortByDesc(fn (array $fila) => $fila['oculta'] ? -2 : ($fila['promedio'] ?? -1))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Evaluacion>  $evaluaciones  Las de una misma postulación.
     * @return array{postulacion_id: int, candidato: string, etapa: string, match: int|null, evaluaciones: int, criterios: array<string, float|null>, promedio: float|null, recomendaciones: array<string, int>, oculta: bool}
     */
    private function fila(Collection $evaluaciones, bool $oculta = false): array
    {
        $postulacion = $evaluaciones->first()->postulacion;
        $notas = $evaluaciones->flatMap(fn (Evaluacion $e) => $e->criterios ?? []);
        $puntajes = $evaluaciones->pluck('puntaje')->filter(fn ($p) => $p !== null);

        $criterios = [];
        foreach (CriterioEvaluacion::cases() as $criterio) {
            $valores = $notas->where('nombre', $criterio->etiqueta())->pluck('puntaje');
            $criterios[$criterio->value] = $valores->isEmpty() || $oculta ? null : round((float) $valores->avg(), 1);
        }

        // Cuántas personas recomiendan cada opción, en el orden del formulario y solo las que tienen alguna.
        $recomendaciones = [];
        foreach (EstadoEvaluacion::enOrdenDeRecomendacion() as $opcion) {
            $n = $evaluaciones->filter(fn (Evaluacion $e) => $e->estado === $opcion)->count();
            if ($n > 0 && ! $oculta) {
                $recomendaciones[$opcion->value] = $n;
            }
        }

        return [
            'postulacion_id' => (int) $postulacion?->id,
            'candidato' => (string) $postulacion?->candidato?->nombre,
            'etapa' => $postulacion?->estaRetirada() ? 'Retirada' : (string) $postulacion?->etapa->etiqueta(),
            'match' => $postulacion?->matchPorcentaje(),
            'evaluaciones' => $evaluaciones->count(),
            'criterios' => $criterios,
            'promedio' => $puntajes->isEmpty() || $oculta ? null : round((float) $puntajes->avg(), 1),
            'recomendaciones' => $recomendaciones,
            'oculta' => $oculta,
        ];
    }
}
