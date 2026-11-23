<?php

namespace App\Services\Cvs\Extraccion;

use App\Support\IdDePeticion;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente HTTP del microservicio de documentos. Sin reintentos: si falla, el respaldo (lector local) es inmediato.
 *
 * Los rechazos del servicio (413, 415, 422) se traducen a los mensajes que ya muestra la aplicación, nunca al texto
 * que llegue por la red. Una petición que el servicio no entiende (clave, campo) es un error de configuración, no del
 * archivo: se registra y el CV se lee con el lector local.
 */
class HttpServicioDeDocumentos implements ServicioDeDocumentos
{
    public function __construct(
        private readonly bool $habilitado,
        private readonly string $url,
        private readonly ?string $apiKey,
        private readonly int $timeout,
    ) {}

    public function habilitado(): bool
    {
        return $this->habilitado;
    }

    public function extraer(string $contenido, string $nombre): string
    {
        $inicio = hrtime(true);

        try {
            $respuesta = Http::baseUrl($this->url)
                ->acceptJson()
                ->timeout($this->timeout)
                ->connectTimeout(5)
                ->withHeaders([IdDePeticion::CABECERA => IdDePeticion::actual()])
                ->when($this->apiKey, fn ($http) => $http->withHeaders(['X-Api-Key' => $this->apiKey]))
                ->attach('archivo', $contenido, $nombre)
                ->post('documentos/extraer');
        } catch (ConnectionException $e) {
            throw ServicioDeDocumentosNoDisponible::porConexion($e);
        }

        // Solo metadatos: ni el nombre real del archivo ni su texto.
        Log::info('Llamada al microservicio de documentos', [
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
            $respuesta->status() === 413 => new ArchivoIlegible('El archivo supera el tamaño permitido.'),
            $respuesta->status() === 415 => new ArchivoIlegible(LectorDeCv::MENSAJE_FORMATO_NO_ADMITIDO),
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
