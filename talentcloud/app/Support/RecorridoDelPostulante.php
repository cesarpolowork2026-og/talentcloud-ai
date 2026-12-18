<?php

namespace App\Support;

use App\Enums\EstadoDeMiPostulacion;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Models\Postulacion;
use App\Models\PostulacionEtapa;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * El recorrido de una postulación como lo vivió el postulante: cada estado que se le comunicó y desde cuándo.
 *
 * Sale del historial de etapas, con dos ajustes para que coincida con lo avisado:
 *  - una etapa que duró menos que la demora de los avisos no se le contó (un movimiento deshecho a tiempo, ver
 *    DeshaceMovimiento), así que tampoco aparece aquí;
 *  - la retirada y el cierre de la vacante son estados suyos, aunque no sean etapas: la retirada reemplaza al
 *    Descartado que la acompaña, y el cierre se añade al final si el proceso seguía abierto.
 */
final class RecorridoDelPostulante
{
    /**
     * @param  iterable<PostulacionEtapa>  $historial  Del más antiguo al más reciente (Postulacion::etapas()).
     * @return list<array{estado: EstadoDeMiPostulacion, desde: CarbonInterface}>
     */
    public static function de(Postulacion $postulacion, iterable $historial): array
    {
        $entradas = collect($historial)->values();
        $demora = LoQueVeElCandidato::demora();

        $pasos = $entradas
            ->filter(function (PostulacionEtapa $entrada, int $i) use ($entradas, $demora) {
                $siguiente = $entradas->get($i + 1);

                // El inicio (el día en que postuló o lo registraron) y la actual siempre cuentan; una intermedia, solo
                // si duró lo bastante para que saliera su aviso.
                return $i === 0 || $siguiente === null || $entrada->desde->diffInMinutes($siguiente->desde) >= $demora;
            })
            ->map(fn (PostulacionEtapa $entrada): array => self::paso(self::estadoDeLaEtapa($postulacion, $entrada->etapa), $entrada->desde));

        return self::sinRepetidos(self::conElCierre($postulacion, $pasos))->all();
    }

    /** @return array{estado: EstadoDeMiPostulacion, desde: CarbonInterface} */
    private static function paso(EstadoDeMiPostulacion $estado, CarbonInterface $desde): array
    {
        return ['estado' => $estado, 'desde' => $desde];
    }

    private static function estadoDeLaEtapa(Postulacion $postulacion, EtapaPostulacion $etapa): EstadoDeMiPostulacion
    {
        return match ($etapa) {
            EtapaPostulacion::Descartado => $postulacion->estaRetirada() ? EstadoDeMiPostulacion::Retirada : EstadoDeMiPostulacion::NoSeleccionado,
            default => EstadoDeMiPostulacion::from($etapa->value),
        };
    }

    /**
     * @param  Collection<int, array{estado: EstadoDeMiPostulacion, desde: CarbonInterface}>  $pasos
     * @return Collection<int, array{estado: EstadoDeMiPostulacion, desde: CarbonInterface}>
     */
    private static function conElCierre(Postulacion $postulacion, Collection $pasos): Collection
    {
        if (EstadoDeMiPostulacion::de($postulacion) !== EstadoDeMiPostulacion::Cerrada) {
            return $pasos;
        }

        $cerrada = $postulacion->vacante?->estado === EstadoVacante::Cerrada ? $postulacion->vacante->cerrada_at : null;

        return $pasos->push(self::paso(EstadoDeMiPostulacion::Cerrada, $cerrada ?? $pasos->last()['desde'] ?? $postulacion->created_at));
    }

    /**
     * Dos pasos seguidos con el mismo estado (volvió a una etapa tras un movimiento que no se le avisó) son uno solo:
     * el primero.
     *
     * @param  Collection<int, array{estado: EstadoDeMiPostulacion, desde: CarbonInterface}>  $pasos
     * @return Collection<int, array{estado: EstadoDeMiPostulacion, desde: CarbonInterface}>
     */
    private static function sinRepetidos(Collection $pasos): Collection
    {
        return $pasos->values()
            ->reject(fn (array $paso, int $i) => $i > 0 && $pasos->values()->get($i - 1)['estado'] === $paso['estado'])
            ->values();
    }
}
