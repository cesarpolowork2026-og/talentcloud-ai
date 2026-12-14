<?php

namespace App\Services\Cuenta;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Eliminar mi cuenta y mis datos": la cuenta, sus notificaciones y todo su perfil de candidato
 * (BorrarDatosDelCandidato: CV con sus archivos, postulaciones, entrevistas, evaluaciones, actividad y avisos que lo nombran).
 */
class EliminarCuentaDePostulante
{
    public function __construct(private readonly BorrarDatosDelCandidato $borrar) {}

    public function ejecutar(User $usuario): void
    {
        $borrarCuenta = function () use ($usuario) {
            $usuario->notifications()->delete();
            $usuario->delete();
        };

        $candidato = $usuario->candidato;

        if ($candidato === null) {
            DB::transaction($borrarCuenta);

            return;
        }

        $this->borrar->ejecutar($candidato, 'la persona candidata eliminó su cuenta.', $borrarCuenta);
    }
}
