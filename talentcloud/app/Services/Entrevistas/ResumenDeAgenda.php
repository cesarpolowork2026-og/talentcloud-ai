<?php

namespace App\Services\Entrevistas;

use App\Enums\EstadoEntrevista;
use App\Models\Entrevista;

/**
 * Cuántas entrevistas hay hoy, en los próximos días y por confirmar, con el alcance de la
 * empresa vigente. Una sola lectura: la usan la agenda y el dashboard.
 */
class ResumenDeAgenda
{
    /** Días que cuentan como «próximos». */
    public const DIAS_PROXIMOS = 7;

    /**
     * @return object{hoy: int, proximas: int, sin_confirmar: int, por_cerrar: int}
     */
    /** Con $entrevistadorId, solo las de esa persona («Solo mías» en Entrevistas). */
    public function calcular(?int $entrevistadorId = null): object
    {
        $cifras = Entrevista::query()
            ->when($entrevistadorId !== null, fn ($q) => $q->where('entrevistador_id', $entrevistadorId))
            ->toBase()
            ->selectRaw(
                'COUNT(*) FILTER (WHERE inicia_at BETWEEN ? AND ? AND estado <> ?) AS hoy,
                COUNT(*) FILTER (WHERE inicia_at >= ? AND inicia_at < ? AND estado IN (?, ?)) AS proximas,
                COUNT(*) FILTER (WHERE inicia_at >= ? AND estado = ?) AS sin_confirmar,
                COUNT(*) FILTER (WHERE estado IN (?, ?) AND '.Entrevista::SQL_TERMINA_AT.' < ?) AS por_cerrar',
                [
                    now()->startOfDay(), now()->endOfDay(), EstadoEntrevista::Cancelada->value,
                    now(), now()->addDays(self::DIAS_PROXIMOS), EstadoEntrevista::Pendiente->value, EstadoEntrevista::Confirmada->value,
                    now(), EstadoEntrevista::Pendiente->value,
                    EstadoEntrevista::Pendiente->value, EstadoEntrevista::Confirmada->value, now(),
                ],
            )
            ->first();

        return (object) [
            'hoy' => (int) ($cifras->hoy ?? 0),
            'proximas' => (int) ($cifras->proximas ?? 0),
            'sin_confirmar' => (int) ($cifras->sin_confirmar ?? 0),
            'por_cerrar' => (int) ($cifras->por_cerrar ?? 0),
        ];
    }
}
