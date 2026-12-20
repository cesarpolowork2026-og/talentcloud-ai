<?php

namespace App\Support\Nube;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Token de identidad de Google para llamar a un servicio de Cloud Run protegido con IAM (`roles/run.invoker`).
 *
 * Lo emite el servidor de metadatos del recurso (Cloud Run o Compute Engine) para la cuenta de servicio de la
 * aplicación: no hay archivo de clave. Dura una hora; se guarda 50 minutos por audiencia. Si no se puede obtener, la
 * llamada sale sin él y el servicio responde 401/403, que la aplicación ya trata como «servicio no disponible» (con
 * su respaldo).
 */
class TokenDeIdentidad
{
    private const METADATOS = 'http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/identity';

    private const SEGUNDOS_EN_CACHE = 3000;

    public static function para(string $audiencia): ?string
    {
        $clave = 'nube.token-identidad.'.sha1($audiencia);
        $guardado = Cache::get($clave);
        if (is_string($guardado) && $guardado !== '') {
            return $guardado;
        }

        try {
            $respuesta = Http::withHeaders(['Metadata-Flavor' => 'Google'])
                ->timeout(3)->connectTimeout(2)
                ->get(self::METADATOS, ['audience' => $audiencia, 'format' => 'full']);
        } catch (ConnectionException) {
            Log::warning('No se pudo obtener el token de identidad: servidor de metadatos inaccesible');

            return null;
        }

        $token = trim($respuesta->body());
        if (! $respuesta->successful() || $token === '') {
            Log::warning('No se pudo obtener el token de identidad', ['estado' => $respuesta->status()]);

            return null;
        }

        Cache::put($clave, $token, self::SEGUNDOS_EN_CACHE);

        return $token;
    }
}
