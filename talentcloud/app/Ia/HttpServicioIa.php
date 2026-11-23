<?php

namespace App\Ia;

use App\Matching\MatchInput;
use App\Matching\MatchResult;
use App\Support\IdDePeticion;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cliente HTTP de los dos microservicios de IA: el de análisis (CV y
 * embeddings) y el de matching (que a su vez llama al de análisis). Reintenta
 * los fallos transitorios (conexión y 5xx), traduce los errores a excepciones
 * del dominio y envía en cada petición el identificador de la operación
 * (X-Request-Id), para seguirla en los registros de los tres.
 */
class HttpServicioIa implements ServicioIa
{
    private const VERSION_CONTRATO = 1;

    private const ESPERA_ENTRE_REINTENTOS_MS = 500;

    public function __construct(
        private readonly bool $habilitado,
        private readonly string $url,
        private readonly ?string $apiKey,
        private readonly int $timeout,
        private readonly int $reintentos,
        private readonly string $urlMatching,
        private readonly ?string $apiKeyMatching,
    ) {}

    public function habilitado(): bool
    {
        return $this->habilitado;
    }

    /** Los dos microservicios responden: con uno caído, la IA no está completa. */
    public function disponible(): bool
    {
        return $this->responde($this->url) && $this->responde($this->urlMatching);
    }

    private function responde(string $url): bool
    {
        try {
            return Http::baseUrl($url)->acceptJson()->timeout(5)->connectTimeout(3)
                ->withHeaders([IdDePeticion::CABECERA => IdDePeticion::actual()])
                ->get('health')->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    public function analizarCv(int $cvId, string $texto, array $catalogo): AnalisisCv
    {
        return AnalisisCv::desdeRespuesta($this->post($this->url, $this->apiKey, 'cv/analizar', [
            'version' => self::VERSION_CONTRATO,
            'cv' => ['id' => $cvId, 'texto' => $texto],
            'catalogo' => $catalogo,
        ]));
    }

    public function generarEmbeddings(array $textos): EmbeddingsGenerados
    {
        return EmbeddingsGenerados::desdeRespuesta($this->post($this->url, $this->apiKey, 'requisitos/embeddings', [
            'version' => self::VERSION_CONTRATO,
            'textos' => array_map(
                fn (int $id, string $texto) => ['id' => $id, 'texto' => $texto],
                array_keys($textos),
                array_values($textos),
            ),
        ]));
    }

    public function evaluarMatching(MatchInput $entrada): MatchResult
    {
        return RespuestaDeMatching::leer(
            $this->post($this->urlMatching, $this->apiKeyMatching, 'matching/evaluar', $entrada->aArreglo()),
            $entrada,
        );
    }

    /**
     * @param  array<string, mixed>  $cuerpo
     * @return array<mixed>
     */
    private function post(string $url, ?string $apiKey, string $ruta, array $cuerpo): array
    {
        $inicio = hrtime(true);

        try {
            $respuesta = $this->cliente($url, $apiKey)->post($ruta, $cuerpo);
        } catch (ConnectionException $e) {
            throw ServicioIaNoDisponible::porConexion($e);
        }

        // Solo metadatos (el identificador de petición lo añade el Context): nunca el cuerpo, que lleva el CV.
        Log::info('Llamada a un microservicio de IA', [
            'ruta' => $ruta,
            'estado' => $respuesta->status(),
            'ms' => (int) ((hrtime(true) - $inicio) / 1_000_000),
        ]);

        if ($respuesta->serverError()) {
            throw ServicioIaNoDisponible::porEstado($respuesta->status());
        }

        if ($respuesta->failed()) {
            throw RespuestaIaNoValida::porEstado($respuesta->status());
        }

        $json = $respuesta->json();

        return is_array($json) ? $json : throw RespuestaIaNoValida::campo('cuerpo');
    }

    private function cliente(string $url, ?string $apiKey): PendingRequest
    {
        return Http::baseUrl($url)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->connectTimeout(5)
            ->withHeaders([IdDePeticion::CABECERA => IdDePeticion::actual()])
            ->when($apiKey, fn (PendingRequest $http) => $http->withHeaders(['X-Api-Key' => $apiKey]))
            // Solo los fallos transitorios; un 4xx no mejora reintentando. Sin lanzar: post() decide.
            ->retry(
                $this->reintentos + 1,
                self::ESPERA_ENTRE_REINTENTOS_MS,
                fn (Throwable $e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->serverError()),
                throw: false,
            );
    }
}
