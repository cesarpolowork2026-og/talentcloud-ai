<?php

namespace App\Services\Postulaciones;

use App\Jobs\CalcularEncajes;
use App\Models\Encaje;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Lectura del encaje del CV de un postulante con las vacantes abiertas (para él mismo, antes de postular) y el pedido
 * de cálculo de las que falten. La IA orienta: el encaje ordena y explica, nunca impide postular.
 */
class EncajesDelPostulante
{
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
     * Si faltan vacantes por comparar, programa el cálculo (como mucho una vez por minuto y CV: las pantallas se
     * vuelven a pintar solas y no deben llenar la cola).
     */
    public function pedirSiFaltan(int $cvId, int $abiertas, int $calculadas): bool
    {
        if ($calculadas >= $abiertas) {
            return false;
        }

        if (Cache::add("encajes-pedidos:{$cvId}", true, 60)) {
            CalcularEncajes::dispatch($cvId);
        }

        return true;
    }
}
