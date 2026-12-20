<?php

namespace App\Services\Plataforma;

use App\DTO\EstadoDeServicio;
use App\Enums\MotorMatching;
use App\Models\Postulacion;
use App\Support\IdDePeticion;
use App\Support\Nube\CabecerasInternas;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Observabilidad de los tres microservicios para el admin SaaS («Calidad de la IA»): si responde cada /health,
 * con qué versión y en cuánto tiempo, y cuántas postulaciones recientes usaron el respaldo (análisis básico) porque
 * la IA no respondió. Los tres /health se consultan a la vez, con ESPERA_SEGUNDOS como máximo.
 */
class EstadoDeLosServicios
{
    public const ESPERA_SEGUNDOS = 2;

    public const DIAS_RESPALDO = 7;

    /** @return list<EstadoDeServicio> */
    public function servicios(): array
    {
        $servicios = [
            'documentos' => [
                'nombre' => 'Documentos',
                'funcion' => 'Lee el PDF o DOCX del CV.',
                'url' => (string) config('talentcloud.documentos.url'),
                'habilitado' => (bool) config('talentcloud.documentos.habilitado'),
                'respaldo' => 'Se usa el lector local, que da el mismo texto.',
            ],
            ...$this->documentosDeRespaldo(),
            'analisis' => [
                'nombre' => 'Análisis',
                'funcion' => 'Lee competencias y experiencia del CV y genera los embeddings.',
                'url' => (string) config('talentcloud.ia.url'),
                'habilitado' => (bool) config('talentcloud.ia.habilitada'),
                'respaldo' => 'El CV queda con su texto y el matching usa el análisis básico.',
            ],
            'matching' => [
                'nombre' => 'Matching',
                'funcion' => 'Califica cada requisito con evidencia y motivo.',
                'url' => (string) config('talentcloud.ia.matching_url'),
                'habilitado' => (bool) config('talentcloud.ia.habilitada') && config('talentcloud.matching.motor') === MotorMatching::Http->value,
                'respaldo' => 'Se usa el análisis básico y luego se puede rehacer con IA.',
            ],
        ];

        $id = IdDePeticion::actual();
        $respuestas = Http::pool(fn (Pool $pool) => array_map(
            fn (string $clave) => $pool->as($clave)
                ->acceptJson()
                ->timeout(self::ESPERA_SEGUNDOS)
                ->connectTimeout(self::ESPERA_SEGUNDOS)
                ->withHeaders([...CabecerasInternas::para($servicios[$clave]['url']), IdDePeticion::CABECERA => $id])
                ->get(rtrim($servicios[$clave]['url'], '/').'/health'),
            array_keys($servicios),
        ));

        $estados = [];
        foreach ($servicios as $clave => $servicio) {
            $respuesta = $respuestas[$clave] ?? null;
            // Un fallo de conexión llega como excepción dentro del arreglo, no se lanza.
            $enLinea = $respuesta instanceof Response && $respuesta->successful();
            $version = $enLinea ? $respuesta->json('version') : null;
            $segundos = $enLinea ? $respuesta->transferStats?->getTransferTime() : null;

            $estados[] = new EstadoDeServicio(
                nombre: $servicio['nombre'],
                funcion: $servicio['funcion'],
                habilitado: $servicio['habilitado'],
                enLinea: $enLinea,
                version: is_string($version) ? $version : null,
                milisegundos: $segundos === null ? null : (int) round($segundos * 1000),
                respaldo: $servicio['respaldo'],
                degradado: $enLinea && $respuesta->json('estado') === 'degradado',
            );
        }

        return $estados;
    }

    /**
     * Postulaciones de los últimos DIAS_RESPALDO días que se evaluaron con el análisis básico porque la IA no
     * respondió (no cuenta las del cupo agotado del plan, que no son una falla). Solo tiene sentido con la IA
     * encendida: apagada, todas usan el análisis básico a propósito (null).
     */
    public function postulacionesConRespaldo(): ?int
    {
        if (! config('talentcloud.ia.habilitada') || config('talentcloud.matching.motor') !== MotorMatching::Http->value) {
            return null;
        }

        return Postulacion::sinFiltroDeEmpresa()
            ->where('match_motor', MotorMatching::Fake->value)
            ->where('ia_sin_cupo', false)
            ->where('match_calculado_at', '>=', now()->subDays(self::DIAS_RESPALDO))
            ->count();
    }

    /**
     * El mismo servicio de documentos en otra plataforma (en la nube, Cloud Run detrás de AWS Lambda), si lo hay.
     *
     * @return array<string, array{nombre: string, funcion: string, url: string, habilitado: bool, respaldo: string}>
     */
    private function documentosDeRespaldo(): array
    {
        $url = config('talentcloud.documentos.url_respaldo');

        return is_string($url) && $url !== '' ? ['documentos_respaldo' => [
            'nombre' => 'Documentos (respaldo)',
            'funcion' => 'Lee el CV si el servicio principal de documentos no responde.',
            'url' => $url,
            'habilitado' => (bool) config('talentcloud.documentos.habilitado'),
            'respaldo' => 'Se usa el lector local, que da el mismo texto.',
        ]] : [];
    }
}
