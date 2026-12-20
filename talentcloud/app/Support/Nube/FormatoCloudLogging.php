<?php

namespace App\Support\Nube;

use Monolog\Formatter\JsonFormatter;
use Monolog\LogRecord;
use Throwable;

/**
 * Registro en JSON con los campos que entiende Cloud Logging («structured logging»), una línea por entrada en la
 * salida de errores. Se activa con LOG_CHANNEL=stderr y LOG_STDERR_FORMATTER=App\Support\Nube\FormatoCloudLogging.
 *
 * - `severity`: el nivel, para filtrar y para las alertas (WARNING, ERROR…).
 * - `logging.googleapis.com/trace`: enlaza la línea con su traza en Cloud Trace (todas las líneas de una operación,
 *   también las de sus trabajos en cola, quedan juntas).
 * - `peticion_id`: el X-Request-Id que comparten la aplicación y los microservicios (también en AWS).
 * - `stack_trace` y `@type` en los errores con excepción: así Error Reporting los agrupa y avisa de los nuevos.
 *
 * El contexto se escribe tal cual lo pasa el código: por diseño, nunca lleva texto de CV ni datos de una petición.
 */
class FormatoCloudLogging extends JsonFormatter
{
    public function __construct()
    {
        parent::__construct(self::BATCH_MODE_NEWLINES, true, false, true);
    }

    public function format(LogRecord $record): string
    {
        $extra = $record->extra;
        $traza = $extra[Traza::CLAVE] ?? null;
        unset($extra[Traza::CLAVE]);

        $entrada = [
            'severity' => $record->level->getName(),
            'message' => $record->message,
            'time' => $record->datetime->format('Y-m-d\TH:i:s.uP'),
            'canal' => $record->channel,
        ];

        $proyecto = config('talentcloud.nube.proyecto');
        if (is_string($traza) && is_string($proyecto) && $proyecto !== '') {
            $entrada['logging.googleapis.com/trace'] = 'projects/'.$proyecto.'/traces/'.$traza;
        }

        $excepcion = $record->context['exception'] ?? null;
        if ($excepcion instanceof Throwable) {
            $entrada['@type'] = 'type.googleapis.com/google.devtools.clouderrorreporting.v1beta1.ReportedErrorEvent';
            // Formato de PHP que reconoce Error Reporting.
            $entrada['stack_trace'] = sprintf(
                "PHP Fatal error: %s: %s in %s:%d\nStack trace:\n%s",
                $excepcion::class, $excepcion->getMessage(), $excepcion->getFile(), $excepcion->getLine(),
                $excepcion->getTraceAsString(),
            );
        }

        if ($record->context !== []) {
            $entrada['contexto'] = $this->normalize($record->context);
        }

        foreach ($extra as $clave => $valor) {
            $entrada[(string) $clave] = $this->normalize($valor);
        }

        return $this->toJson($entrada, true)."\n";
    }
}
