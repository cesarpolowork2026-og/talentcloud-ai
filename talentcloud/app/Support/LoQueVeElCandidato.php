<?php

namespace App\Support;

use App\Enums\EstadoDeMiPostulacion;
use App\Enums\EstadoEntrevista;
use App\Enums\OrigenPostulacion;
use App\Models\Entrevista;
use App\Models\Postulacion;
use Carbon\CarbonInterface;

/**
 * Lo que sabe el candidato de su postulación, para que el equipo no tenga que adivinarlo: el estado que ve en su
 * cuenta (EstadoDeMiPostulacion) y si ya se le avisó o el aviso aún está por salir (AvisarEstadoDePostulacion lo envía
 * con la demora de talentcloud.avisos.demora_minutos y solo si el estado cambió respecto de estado_avisado).
 */
final class LoQueVeElCandidato
{
    public const AVISADO = 'avisado';

    public const PENDIENTE = 'pendiente';

    /** No hay nada que avisar: postuló él mismo, o se retiró. */
    public const SIN_AVISO = 'sin_aviso';

    private function __construct(
        public readonly EstadoDeMiPostulacion $estado,
        public readonly bool $tieneCuenta,
        public readonly string $aviso,
        public readonly ?CarbonInterface $avisoHacia,
    ) {}

    /**
     * @param  iterable<Entrevista>  $entrevistas  las de la postulación (ya cargadas por la pantalla)
     */
    public static function de(Postulacion $postulacion, iterable $entrevistas = []): self
    {
        $estado = EstadoDeMiPostulacion::de($postulacion);
        $tieneCuenta = $postulacion->candidato?->user_id !== null;
        $aAvisar = EstadoDeMiPostulacion::aAvisar($postulacion);

        if ($aAvisar === null
            || ($aAvisar === EstadoDeMiPostulacion::Postulado && $postulacion->estado_avisado === null && $postulacion->origen === OrigenPostulacion::Postulante)) {
            return new self($estado, $tieneCuenta, self::SIN_AVISO, null);
        }

        // En Entrevista con una entrevista por realizar, el aviso de la entrevista (con su fecha) ya se lo dijo.
        $conEntrevista = $aAvisar === EstadoDeMiPostulacion::Entrevista && collect($entrevistas)
            ->contains(fn (Entrevista $e) => in_array($e->estado, [EstadoEntrevista::Pendiente, EstadoEntrevista::Confirmada], true));

        if ($aAvisar === $postulacion->estado_avisado || $conEntrevista) {
            return new self($estado, $tieneCuenta, self::AVISADO, null);
        }

        $desde = $estado === EstadoDeMiPostulacion::Cerrada
            ? ($postulacion->vacante->cerrada_at ?? now())
            : ($postulacion->etapa_cambiada_at ?? $postulacion->created_at ?? now());

        return new self($estado, $tieneCuenta, self::PENDIENTE, $desde->copy()->addMinutes(self::demora()));
    }

    /** Minutos que espera un aviso antes de salir (configurable; en producción puede ser 0). */
    public static function demora(): int
    {
        return max(0, (int) config('talentcloud.avisos.demora_minutos'));
    }

    /** «Se le avisará hacia las 13:20», o «en unos instantes» si esa hora ya pasó (lo envía la cola). */
    public function textoDelAviso(): string
    {
        return match ($this->aviso) {
            self::AVISADO => 'Ya se le avisó.',
            self::SIN_AVISO => $this->estado === EstadoDeMiPostulacion::Retirada
                ? 'Retiró su postulación: no se le envían más avisos.'
                : 'Postuló por su cuenta: no hace falta avisarle.',
            default => $this->avisoHacia !== null && $this->avisoHacia->isFuture()
                ? 'Se le avisará hacia las '.$this->avisoHacia->copy()->timezone((string) config('app.timezone'))->format('H:i').($this->tieneCuenta ? '.' : ', por correo.')
                : 'Se le avisará en unos instantes.',
        };
    }
}
