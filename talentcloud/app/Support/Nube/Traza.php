<?php

namespace App\Support\Nube;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;

/**
 * Traza distribuida (W3C Trace Context) de una operación.
 *
 * En la nube, el balanceador y Cloud Run ponen la cabecera `traceparent` (o `X-Cloud-Trace-Context`) en cada petición.
 * Se guarda su identificador en el Context de Laravel: así viaja con los trabajos en cola, cada línea del registro
 * lleva su enlace a Cloud Trace y las llamadas a los microservicios la continúan. Sin cabecera (en local) no hay traza.
 */
class Traza
{
    public const CLAVE = 'traza';

    /** Toma la traza de la petición entrante, si trae una válida. */
    public static function desdePeticion(Request $request): void
    {
        $traza = self::deTraceparent((string) $request->header('traceparent'))
            ?? self::deCloudTrace((string) $request->header('X-Cloud-Trace-Context'));

        if ($traza !== null) {
            Context::add(self::CLAVE, $traza);
        }
    }

    public static function actual(): ?string
    {
        $traza = Context::get(self::CLAVE);

        return is_string($traza) && self::esValida($traza) ? $traza : null;
    }

    /** Cabecera `traceparent` para continuar la traza en una llamada saliente (un tramo nuevo con la misma traza). */
    public static function traceparentSaliente(): ?string
    {
        $traza = self::actual();

        return $traza === null ? null : '00-'.$traza.'-'.bin2hex(random_bytes(8)).'-01';
    }

    private static function deTraceparent(string $valor): ?string
    {
        // versión-traza-tramo-opciones: 00-<32 hex>-<16 hex>-<2 hex>
        if (preg_match('/^[0-9a-f]{2}-([0-9a-f]{32})-[0-9a-f]{16}-[0-9a-f]{2}$/', trim($valor), $m) !== 1) {
            return null;
        }

        return self::esValida($m[1]) ? $m[1] : null;
    }

    private static function deCloudTrace(string $valor): ?string
    {
        // TRACE_ID/SPAN_ID;o=OPCIONES
        if (preg_match('/^([0-9a-fA-F]{32})\//', trim($valor), $m) !== 1) {
            return null;
        }

        $traza = strtolower($m[1]);

        return self::esValida($traza) ? $traza : null;
    }

    private static function esValida(string $traza): bool
    {
        return preg_match('/^[0-9a-f]{32}$/', $traza) === 1 && $traza !== str_repeat('0', 32);
    }
}
