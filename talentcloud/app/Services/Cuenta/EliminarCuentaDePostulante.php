<?php

namespace App\Services\Cuenta;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Eliminar mi cuenta y mis datos": la cuenta, su foto de perfil, sus notificaciones y todo su perfil de candidato
 * (BorrarDatosDelCandidato: CV con sus archivos, postulaciones, entrevistas, evaluaciones, actividad y avisos que lo nombran).
 */
class EliminarCuentaDePostulante
{
    public function __construct(private readonly BorrarDatosDelCandidato $borrar) {}

    public function ejecutar(User $usuario): void
    {
        $foto = $usuario->foto_path;
        $borrarCuenta = function () use ($usuario) {
            $usuario->notifications()->delete();
            $usuario->delete();
        };

        $candidato = $usuario->candidato;

        if ($candidato === null) {
            DB::transaction($borrarCuenta);
        } else {
            $this->borrar->ejecutar($candidato, 'la persona candidata eliminó su cuenta.', $borrarCuenta);
        }

        // El archivo, después de borrar la fila (si la transacción fallara, la foto seguiría en uso).
        FotoDePerfil::borrarArchivo($foto);
    }
}
