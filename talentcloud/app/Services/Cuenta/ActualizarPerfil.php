<?php

namespace App\Services\Cuenta;

use App\DTO\FichaDelPostulante;
use App\Enums\Rol;
use App\Events\CorreoCambiado;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Mi perfil": nombre, correo, preferencia de avisos y, para el personal y el admin, su cargo. Si la cuenta es de un
 * postulante, su ficha de candidato (la que ven las empresas) se actualiza con el mismo nombre y correo y, si se envía,
 * con su titular, teléfono, «Sobre mí», ciudad y enlace profesional.
 * Un correo nuevo debe verificarse otra vez y se avisa al anterior (CorreoCambiado). Que quien lo cambia conozca la
 * contraseña actual lo pide el formulario, no este servicio.
 */
class ActualizarPerfil
{
    public function ejecutar(User $user, string $nombre, string $email, bool $notificacionesEmail, ?FichaDelPostulante $ficha = null, ?string $cargo = null): User
    {
        $correoAnterior = $user->email;

        $user = DB::transaction(function () use ($user, $nombre, $email, $notificacionesEmail, $ficha, $cargo): User {
            $user->fill(['name' => $nombre, 'email' => $email, 'notificaciones_email' => $notificacionesEmail]);

            // El cargo es del personal y del admin; el postulante se presenta con el titular de su ficha.
            if (! $user->tieneRol(Rol::Postulante)) {
                $user->cargo = $cargo;
            }

            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }

            $user->save();

            $datosDeLaFicha = ['nombre' => $user->name, 'email' => $user->email];

            if ($ficha !== null) {
                $datosDeLaFicha['titular'] = $ficha->titular;
                $datosDeLaFicha['telefono'] = $ficha->telefono;
                $datosDeLaFicha['sobre_mi'] = $ficha->sobreMi;
                $datosDeLaFicha['ciudad'] = $ficha->ciudad;
                $datosDeLaFicha['enlace_profesional'] = $ficha->enlaceProfesional;

                // Se conserva la fecha en que aceptó: solo cambia al activarlo o desactivarlo.
                if ($ficha->buscable !== null && $ficha->buscable !== ($user->candidato?->buscable_desde !== null)) {
                    $datosDeLaFicha['buscable_desde'] = $ficha->buscable ? now() : null;
                }
            }

            $user->candidato?->update($datosDeLaFicha);

            return $user;
        });

        if ($user->email !== $correoAnterior) {
            CorreoCambiado::dispatch($user, $correoAnterior);
        }

        return $user;
    }
}
