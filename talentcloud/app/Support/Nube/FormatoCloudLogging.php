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
    /** PHP-FPM acepta líneas de hasta 64 KB (docker/prod/php-fpm.conf): la traza se recorta para no pasar de ahí. */
    public const MAXIMO_TRAZA = 24_000;

    public const MAXIMO_LINEA = 60_000;

    private const MAXIMO_MENSAJE = 2_000;

    public function __construct()
    {
        // Sin la traza como arreglo en el contexto: va una sola vez, como texto, en `stack_trace`.
        parent::__construct(self::BATCH_MODE_NEWLINES, true, false, false);
    }

    public function format(LogRecord $record): string
    {
        $extra = $record->extra;
        $traza = $extra[Traza::CLAVE] ?? null;
        unset($extra[Traza::CLAVE]);

        $entrada = [
            'severity' => $record->level->getName(),
            'message' => mb_strcut($record->message, 0, self::MAXIMO_MENSAJE),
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
            $entrada['stack_trace'] = mb_strcut(sprintf(
                "PHP Fatal error: %s: %s in %s:%d\nStack trace:\n%s",
                $excepcion::class, mb_strcut($excepcion->getMessage(), 0, self::MAXIMO_MENSAJE), $excepcion->getFile(),
                $excepcion->getLine(), $excepcion->getTraceAsString(),
            ), 0, self::MAXIMO_TRAZA);
        }

        $contexto = $record->context;
        if ($excepcion instanceof Throwable) {
            // Resumida: la traza ya va en `stack_trace`.
            $contexto['exception'] = self::resumen($excepcion);
        }
        if ($contexto !== []) {
            $entrada['contexto'] = $this->normalize($contexto);
        }

        foreach ($extra as $clave => $valor) {
            $entrada[(string) $clave] = $this->normalize($valor);
        }

        $linea = $this->toJson($entrada, true);

        // Último tope: una línea más larga llegaría partida (y no sería JSON). Se pierde el contexto, no la entrada.
        if (strlen($linea) > self::MAXIMO_LINEA) {
            $entrada['contexto'] = ['recortado' => true];
            $linea = $this->toJson($entrada, true);
        }

        return $linea."\n";
    }

    /** @return array<string, mixed> */
    private static function resumen(Throwable $excepcion): array
    {
        $previa = $excepcion->getPrevious();

        return array_filter([
            'class' => $excepcion::class,
            'message' => mb_strcut($excepcion->getMessage(), 0, self::MAXIMO_MENSAJE),
            'code' => $excepcion->getCode(),
            'file' => $excepcion->getFile().':'.$excepcion->getLine(),
            'previa' => $previa === null ? null : $previa::class.': '.mb_strcut($previa->getMessage(), 0, self::MAXIMO_MENSAJE),
        ], fn ($valor) => $valor !== null);
    }
}
