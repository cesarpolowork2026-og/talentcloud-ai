<?php

namespace App\Services\Dashboard;

use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Models\Vacante;
use App\Support\CacheDeResumenes;

/**
 * Cuánto lleva cada persona del equipo: sus vacantes activas y las postulaciones en curso de ellas (ni contratadas,
 * ni descartadas, ni retiradas). Una sola lectura agregada; las vacantes sin responsable salen como «Sin asignar».
 */
class CargaPorResponsable
{
    /**
     * @return list<array{nombre: string|null, vacantes: int, en_curso: int}>
     */
    public function calcular(): array
    {
        return CacheDeResumenes::recordar('carga-por-responsable', fn () => $this->leer());
    }

    /**
     * @return list<array{nombre: string|null, vacantes: int, en_curso: int}>
     */
    private function leer(): array
    {
        return Vacante::query()
            ->leftJoin('users', 'users.id', '=', 'vacantes.responsable_id')
            ->whereIn('vacantes.estado', EstadoVacante::activos())
            ->toBase()
            ->selectRaw('users.name AS nombre, COUNT(*) AS vacantes')
            ->selectRaw('COALESCE(SUM((SELECT COUNT(*) FROM postulaciones p WHERE p.vacante_id = vacantes.id AND p.retirada_at IS NULL AND p.etapa NOT IN (?, ?))), 0) AS en_curso', [
                EtapaPostulacion::Contratado->value, EtapaPostulacion::Descartado->value,
            ])
            ->groupBy('vacantes.responsable_id', 'users.name')
            ->orderByRaw('users.name IS NULL, en_curso DESC')
            ->get()
            ->map(fn ($f) => ['nombre' => $f->nombre, 'vacantes' => (int) $f->vacantes, 'en_curso' => (int) $f->en_curso])
            ->values()
            ->all();
    }
}
