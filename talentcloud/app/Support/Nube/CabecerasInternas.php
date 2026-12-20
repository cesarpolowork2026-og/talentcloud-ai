<?php

namespace App\Support\Nube;

use App\Support\IdDePeticion;

/**
 * Cabeceras de toda llamada de la aplicación a sus microservicios: el identificador de la operación (X-Request-Id),
 * la traza distribuida (`traceparent`, si la hay) y, para servicios de Cloud Run con IAM, el token de identidad.
 *
 * El token solo va a hosts `*.run.app` (y solo con `talentcloud.nube.autenticacion_iam`): una credencial de Google
 * nunca se envía a otro proveedor, como la función de AWS Lambda del servicio de documentos.
 */
class CabecerasInternas
{
    /**
     * @return array<string, string>
     */
    public static function para(string $url): array
    {
        $cabeceras = [IdDePeticion::CABECERA => IdDePeticion::actual()];

        $traceparent = Traza::traceparentSaliente();
        if ($traceparent !== null) {
            $cabeceras['traceparent'] = $traceparent;
        }

        $audiencia = self::audienciaIam($url);
        if ($audiencia !== null) {
            $token = TokenDeIdentidad::para($audiencia);
            if ($token !== null) {
                $cabeceras['Authorization'] = 'Bearer '.$token;
            }
        }

        return $cabeceras;
    }

    /** La audiencia del token es el origen del servicio (https://nombre-xxxx.run.app). */
    public static function audienciaIam(string $url): ?string
    {
        if (! config('talentcloud.nube.autenticacion_iam')) {
            return null;
        }

        $partes = parse_url($url);
        $host = strtolower((string) ($partes['host'] ?? ''));

        if (($partes['scheme'] ?? '') !== 'https' || ! str_ends_with($host, '.run.app')) {
            return null;
        }

        return 'https://'.$host;
    }
}
