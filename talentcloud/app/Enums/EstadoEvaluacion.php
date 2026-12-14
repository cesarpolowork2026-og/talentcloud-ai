<?php

namespace App\Enums;

/**
 * La recomendación de quien evalúa (columna `estado`; los valores guardados no cambian). Antes se llamaba «Estado» y no
 * se entendía si era del proceso o de la persona: ahora dice qué recomienda quien entrevistó.
 */
enum EstadoEvaluacion: string
{
    use EsEnumDeEstado;

    case Pendiente = 'pendiente';
    case EnRevision = 'en_revision';
    case Aprobado = 'aprobado';
    case Rechazado = 'rechazado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Aprobado => 'Recomiendo avanzar',
            self::EnRevision => 'Con dudas',
            self::Rechazado => 'No recomiendo',
            self::Pendiente => 'Sin decidir',
        };
    }

    /** Qué significa cada opción en el formulario. */
    public function descripcion(): string
    {
        return match ($this) {
            self::Aprobado => 'Cumple lo que buscamos: que siga en el proceso.',
            self::EnRevision => 'Hay puntos por aclarar antes de decidir.',
            self::Rechazado => 'No encaja con lo que buscamos.',
            self::Pendiente => 'Aún no tengo una opinión formada.',
        };
    }

    /** @return list<self> En el orden en que se eligen (de la más clara a la más abierta). */
    public static function enOrdenDeRecomendacion(): array
    {
        return [self::Aprobado, self::EnRevision, self::Rechazado, self::Pendiente];
    }

    /** Tono de <x-ui.tag>, según tagFor() del prototipo. */
    public function tono(): string
    {
        return match ($this) {
            self::Pendiente => 'neutral',
            self::EnRevision => 'aviso',
            self::Aprobado => 'exito',
            self::Rechazado => 'neutral',
        };
    }
}
