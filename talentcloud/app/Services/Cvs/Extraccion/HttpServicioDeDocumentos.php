<?php

namespace App\Services\Cvs\Extraccion;

use App\Support\Nube\CabecerasInternas;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente HTTP del microservicio de documentos. Sin reintentos: si falla, el respaldo es inmediato.
 *
 * Admite el mismo servicio en dos plataformas (en la nube: principal en AWS Lambda, respaldo en Cloud Run). Se prueba
 * en orden; si ninguno responde, `LectorDeCv` usa el lector local. Un archivo ilegible no se reintenta en el otro:
 * es un problema del archivo, no del servicio. Cada llamada registra en qué plataforma se leyó el CV.
 *
 * Los rechazos del servicio (413, 415, 422) se traducen a los mensajes que ya muestra la aplicación, nunca al texto
 * que llegue por la red. Una petición que el servicio no entiende (clave, campo) es un error de configuración, no del
 * archivo: se registra y se pasa al siguiente destino.
 */
class HttpServicioDeDocumentos implements ServicioDeDocumentos
{
    /** @var list<array{url: string, apiKey: ?string}> */
    private readonly array $destinos;

    public function __construct(
        private readonly bool $habilitado,
        string $url,
        ?string $apiKey,
        private readonly int $timeout,
        ?string $urlRespaldo = null,
        ?string $apiKeyRespaldo = null,
    ) {
        $destinos = [['url' => $url, 'apiKey' => $apiKey]];
        if ($urlRespaldo !== null && $urlRespaldo !== '') {
            $destinos[] = ['url' => $urlRespaldo, 'apiKey' => $apiKeyRespaldo];
        }
        $this->destinos = $destinos;
    }

    public function habilitado(): bool
    {
        return $this->habilitado;
    }

    public function extraer(string $contenido, string $nombre): string
    {
        $ultimo = count($this->destinos) - 1;

        foreach ($this->destinos as $indice => $destino) {
            try {
                return $this->extraerEn($destino['url'], $destino['apiKey'], $contenido, $nombre);
            } catch (ServicioDeDocumentosNoDisponible $fallo) {
                // El último fallo sube a LectorDeCv, que lee el CV con el lector local.
                if ($indice === $ultimo) {
                    throw $fallo;
                }

                Log::warning('Servicio de documentos no disponible; se prueba el respaldo', [
                    'plataforma' => self::plataforma($destino['url']),
                    'motivo' => $fallo->getMessage(),
                ]);
            }
        }

        throw ServicioDeDocumentosNoDisponible::fueraDeContrato();
    }

    /** «aws», «gcp» u «otro», según el host: es lo que muestra el registro (y la prueba de aceptación del multicloud). */
    public static function plataforma(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return match (true) {
            str_ends_with($host, '.amazonaws.com') || str_ends_with($host, '.on.aws') => 'aws',
            str_ends_with($host, '.run.app') => 'gcp',
            default => 'otro',
        };
    }

    private function extraerEn(string $url, ?string $apiKey, string $contenido, string $nombre): string
    {
        $inicio = hrtime(true);

        try {
            $respuesta = Http::baseUrl($url)
                ->acceptJson()
                ->timeout($this->timeout)
                ->connectTimeout(5)
                ->withHeaders(CabecerasInternas::para($url))
                ->when($apiKey, fn ($http) => $http->withHeaders(['X-Api-Key' => $apiKey]))
                ->attach('archivo', $contenido, $nombre)
                ->post('documentos/extraer');
        } catch (ConnectionException $e) {
            throw ServicioDeDocumentosNoDisponible::porConexion($e);
        }

        // Solo metadatos: ni el nombre real del archivo ni su texto.
        Log::info('Llamada al microservicio de documentos', [
            'plataforma' => self::plataforma($url),
            'estado' => $respuesta->status(),
            'bytes' => strlen($contenido),
            'ms' => (int) ((hrtime(true) - $inicio) / 1_000_000),
        ]);

        if ($respuesta->successful()) {
            $texto = $respuesta->json('texto');

            return is_string($texto) ? $texto : throw ServicioDeDocumentosNoDisponible::fueraDeContrato();
        }

        throw $this->rechazo($respuesta, $nombre);
    }

    private function rechazo(Response $respuesta, string $nombre): ArchivoIlegible|ServicioDeDocumentosNoDisponible
    {
        $esWord = str_ends_with(strtolower($nombre), '.docx');
        $codigo = $respuesta->json('codigo');

        return match (true) {
            // Solo si lo dice el servicio con su código: un 413 sin él viene de la plataforma (Lambda admite ~6 MB
            // por petición y el archivo viaja en base64), y entonces se prueba el respaldo.
            $respuesta->status() === 413 && $codigo === 'demasiado_grande' => new ArchivoIlegible('El archivo supera el tamaño permitido.'),
            $respuesta->status() === 415 && $codigo === 'formato_no_admitido' => new ArchivoIlegible(LectorDeCv::MENSAJE_FORMATO_NO_ADMITIDO),
            $respuesta->status() === 422 && $codigo === 'ilegible' => new ArchivoIlegible(
                $esWord ? ExtractorDocx::MENSAJE_ILEGIBLE : ExtractorPdf::MENSAJE_ILEGIBLE,
            ),
            $respuesta->status() === 422 && $codigo === 'comprimido_sospechoso' => new ArchivoIlegible(
                $respuesta->json('detail') === ExtractorDocx::MENSAJE_DEMASIADO_COMPLEJO
                    ? ExtractorDocx::MENSAJE_DEMASIADO_COMPLEJO
                    : ExtractorDocx::MENSAJE_DEMASIADO_GRANDE,
            ),
            // 401, un 422 por la forma de la petición, 5xx…: no es culpa del archivo.
            default => ServicioDeDocumentosNoDisponible::porEstado($respuesta->status()),
        };
    }
}
