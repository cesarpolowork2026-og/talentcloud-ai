<?php

namespace App\Enums;

/** Columna del Kanban de una postulación (en orden). */
enum EtapaPostulacion: string
{
    use EsEnumDeEstado;

    case Postulado = 'postulado';
    case EnRevision = 'en_revision';
    case Entrevista = 'entrevista';
    case Oferta = 'oferta';
    case Contratado = 'contratado';
    case Descartado = 'descartado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Postulado => 'Postulado',
            self::EnRevision => 'En revisión',
            self::Entrevista => 'Entrevista',
            self::Oferta => 'Oferta',
            self::Contratado => 'Contratado',
            self::Descartado => 'Descartado',
        };
    }

    /**
     * Todavía no llegó a la entrevista: al programarle una, lo coherente es
     * moverla a "Entrevista" (lo decide el reclutador al programar).
     */
    /**
     * Días sin avances tras los que una postulación en esta etapa se considera detenida (aviso, nunca una acción
     * automática). Sin límite en Contratado y Descartado: ya terminaron. Postulado coincide con
     * DashboardService::DIAS_SIN_REVISAR.
     */
    public function diasParaDetenerse(): ?int
    {
        return match ($this) {
            self::Postulado => 3,
            self::EnRevision => 5,
            self::Entrevista => 7,
            self::Oferta => 5,
            default => null,
        };
    }

    /** Cómo se dice que una postulación lleva tiempo detenida en esta etapa («sin revisar», «en oferta sin respuesta»…). */
    public function comoDetenida(): string
    {
        return match ($this) {
            self::Postulado => 'sin revisar',
            self::EnRevision => 'en revisión sin decisión',
            self::Entrevista => 'en entrevista sin avances',
            self::Oferta => 'en oferta sin respuesta',
            default => 'sin avances',
        };
    }

    public function antesDeEntrevista(): bool
    {
        return in_array($this, [self::Postulado, self::EnRevision], true);
    }

    /** Tono de <x-ui.tag>, según tagFor() del prototipo. */
    public function tono(): string
    {
        return 'neutral';
    }
}
