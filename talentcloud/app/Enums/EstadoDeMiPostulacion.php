<?php

namespace App\Enums;

use App\Models\Postulacion;
use Illuminate\Support\Str;

/**
 * Estado de una postulación como lo ve el postulante. Coincide siempre con lo
 * que se le avisó (aAvisar): cada etapa se le comunica, también la Oferta.
 * Si la retiró él mismo, "Retirada" manda sobre todo.
 */
enum EstadoDeMiPostulacion: string
{
    use EsEnumDeEstado;

    case Postulado = 'postulado';
    case EnRevision = 'en_revision';
    case Entrevista = 'entrevista';
    case Oferta = 'oferta';
    case Contratado = 'contratado';
    case NoSeleccionado = 'no_seleccionado';
    case Cerrada = 'cerrada';
    case Retirada = 'retirada';

    public static function de(Postulacion $postulacion): self
    {
        return match (true) {
            $postulacion->estaRetirada() => self::Retirada,
            $postulacion->etapa === EtapaPostulacion::Contratado => self::Contratado,
            $postulacion->etapa === EtapaPostulacion::Descartado => self::NoSeleccionado,
            $postulacion->vacante?->estado === EstadoVacante::Cerrada => self::Cerrada,
            default => self::from($postulacion->etapa->value),
        };
    }

    /**
     * Estado que se comunica al postulante con un aviso: todos, para que siga cada paso de su proceso. La única
     * excepción es la retirada, que hizo el propio postulante. (Quien postuló por su cuenta no recibe aviso de
     * «Postulado»: nadie recibe aviso de lo que hizo él mismo; ver EnviarAvisos.)
     */
    public static function aAvisar(Postulacion $postulacion): ?self
    {
        return $postulacion->estaRetirada() ? null : self::de($postulacion);
    }

    /** Qué significa para el postulante, en una frase (detalle de "Mis postulaciones"). */
    public function explicacion(): string
    {
        return match ($this) {
            self::Postulado => 'La empresa recibió tu postulación.',
            self::EnRevision => 'La empresa está revisando tu perfil.',
            self::Entrevista => 'Estás en la etapa de entrevistas.',
            self::Oferta => 'La empresa te hizo una oferta para este puesto y se pondrá en contacto contigo para conversar los detalles.',
            self::Contratado => '¡Felicidades! La empresa te eligió para este puesto.',
            self::NoSeleccionado => 'La empresa siguió con otros perfiles. Puedes postular a otras vacantes.',
            self::Cerrada => 'La vacante cerró y el proceso terminó.',
            self::Retirada => 'Retiraste tu postulación: ya no participas en este proceso.',
        };
    }

    /** Qué sigue, en una frase: qué esperar o qué puede hacer el postulante ahora. */
    public function siguientePaso(): string
    {
        return match ($this) {
            self::Postulado => 'Siguiente: la empresa revisa tu CV. Te avisamos de cada cambio.',
            self::EnRevision => 'Siguiente: si avanzas, te invitarán a una entrevista.',
            self::Entrevista => 'Siguiente: prepara tu entrevista; la fecha y los datos para asistir están en «Próximas entrevistas».',
            self::Oferta => 'Siguiente: la empresa te contactará para conversar la oferta.',
            self::Contratado => 'Proceso terminado: ¡éxitos en tu nuevo puesto!',
            self::NoSeleccionado, self::Cerrada => 'Sigue adelante: mira las vacantes donde mejor encaja tu CV.',
            self::Retirada => 'Ya no participas en este proceso.',
        };
    }

    /** El siguiente paso sin el rótulo «Siguiente:», para mostrarlo bajo un título propio. */
    public function siguientePasoSinRotulo(): string
    {
        return Str::ucfirst(Str::after($this->siguientePaso(), 'Siguiente: '));
    }

    /** El postulante puede retirarse mientras su proceso sigue abierto. */
    public function puedeRetirarse(): bool
    {
        return in_array($this, [self::Postulado, self::EnRevision, self::Entrevista, self::Oferta], true);
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Postulado => 'Postulado',
            self::EnRevision => 'En revisión',
            self::Entrevista => 'Entrevista',
            self::Oferta => 'Oferta',
            self::Contratado => 'Contratado',
            self::NoSeleccionado => 'No seleccionado',
            self::Cerrada => 'Cerrada',
            self::Retirada => 'Retirada',
        };
    }

    /** Tono de <x-ui.tag>, según tagFor() del prototipo. */
    public function tono(): string
    {
        return match ($this) {
            self::Contratado, self::Oferta => 'exito',
            self::EnRevision, self::Entrevista => 'accent',
            default => 'neutral',
        };
    }
}
