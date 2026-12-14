<?php

namespace App\Services\Vacantes;

use App\Enums\Rol;
use App\Models\User;
use App\Models\Vacante;
use App\Notifications\AvisoGeneral;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cambia quién lleva una vacante: una persona activa del equipo de la misma empresa (cuenta de empresa o reclutador).
 * Si se la asigna otra persona, le llega un aviso en la campana.
 */
class AsignarResponsable
{
    public function ejecutar(Vacante $vacante, int $responsableId, User $actor): Vacante
    {
        $responsable = DB::transaction(function () use ($vacante, $responsableId) {
            $fila = Vacante::query()->whereKey($vacante->id)->lockForUpdate()->firstOrFail();
            $responsable = self::candidatos($fila->empresa_id)->firstWhere('id', $responsableId);

            if ($responsable === null) {
                throw new OperacionNoPermitida('Elige a una persona activa de tu equipo.', 'responsable');
            }

            if ($fila->responsable_id === $responsable->id) {
                return null;
            }

            $fila->responsable_id = $responsable->id;
            $fila->save();

            return $responsable;
        });

        if ($responsable !== null && $responsable->id !== $actor->id) {
            $responsable->notify(new AvisoGeneral(
                $actor->name.' te asignó la vacante «'.$vacante->titulo.'».'
            ));
        }

        return $vacante->refresh();
    }

    /**
     * Quienes pueden llevar una vacante de la empresa: su personal de selección activo, por nombre.
     *
     * @return Collection<int, User>
     */
    public static function candidatos(int $empresaId): Collection
    {
        return User::query()
            ->deEmpresa($empresaId)
            ->whereNull('desactivado_at')
            ->role([Rol::Empresa->value, Rol::Reclutador->value])
            ->orderBy('name')
            ->get(['id', 'name', 'empresa_id', 'desactivado_at']);
    }
}
