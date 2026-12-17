<?php

namespace App\Enums;

/** Estado de una entrevista. */
enum EstadoEntrevista: string
{
    use EsEnumDeEstado;

    case Pendiente = 'pendiente';
    case Confirmada = 'confirmada';
    case Completada = 'completada';
    case Cancelada = 'cancelada';
    case NoSePresento = 'no_se_presento';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Confirmada => 'Confirmada',
            self::Completada => 'Completada',
            self::Cancelada => 'Cancelada',
            self::NoSePresento => 'No se presentó',
        };
    }

    /** Pendiente a Confirmada (solo antes de la hora: lo valida el servicio). */
    public function puedeConfirmarse(): bool
    {
        return $this === self::Pendiente;
    }

    /** Se da por hecha una entrevista pendiente o confirmada (una vez que ha empezado: lo valida el servicio). */
    public function puedeCompletarse(): bool
    {
        return in_array($this, [self::Pendiente, self::Confirmada], true);
    }

    /**
     * La persona no llegó: se registra en lugar de completarla (sin evaluación posible)
     * o de cancelarla (no se le avisa de una cancelación después de la fecha).
     * Igual que completar, solo una vez que la entrevista empezó: lo valida el servicio.
     */
    public function puedeMarcarseNoSePresento(): bool
    {
        return $this->puedeCompletarse();
    }

    /** No se celebró: ni enlace ni lugar que mostrar. */
    public function quedoSinEfecto(): bool
    {
        return in_array($this, [self::Cancelada, self::NoSePresento], true);
    }

    /** Completada, Cancelada y No se presentó son estados finales. */
    public function puedeCancelarse(): bool
    {
        return in_array($this, [self::Pendiente, self::Confirmada], true);
    }

    /** Se puede cambiar de fecha mientras no se haya celebrado ni cancelado. */
    public function puedeReprogramarse(): bool
    {
        return in_array($this, [self::Pendiente, self::Confirmada], true);
    }

    /** Ocupa la agenda del entrevistador (para detectar solapamientos). */
    public function ocupaAgenda(): bool
    {
        return ! $this->quedoSinEfecto();
    }

    /** Tono de <x-ui.tag>, según tagFor() del prototipo. */
    public function tono(): string
    {
        return match ($this) {
            self::Pendiente => 'aviso',
            self::Confirmada => 'accent',
            self::Completada => 'exito',
            self::Cancelada, self::NoSePresento => 'neutral',
        };
    }
}
