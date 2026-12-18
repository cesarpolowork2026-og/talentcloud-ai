<?php

namespace App\Matching;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Decorador: evalúa con el motor principal y, si no está disponible, con el de
 * respaldo. El resultado lleva el motor que lo produjo (match_motor), así la
 * pantalla muestra "Análisis básico" y `talentcloud:recalcular-matching
 * --solo-basicos` puede rehacerlo cuando el servicio vuelva.
 *
 * Cortacircuitos: si el servicio no respondió (falla transitoria), durante `pausaTrasCaida` segundos se va directo al
 * respaldo. Sin esto, cada evaluación de una tanda (CalcularEncajes, un recálculo) esperaba de nuevo la conexión y sus
 * reintentos: con 25 encajes la tarea superaba el tiempo máximo de la cola y el worker se detenía. Una respuesta
 * inválida (clave o contrato) no abre el circuito: es un error que hay que ver, no una caída.
 */
class MotorConRespaldo implements MatchingEngineInterface
{
    public function __construct(
        private readonly MatchingEngineInterface $principal,
        private readonly MatchingEngineInterface $respaldo,
        private readonly int $pausaTrasCaida = 0,
    ) {}

    public const CLAVE_DE_CAIDA = 'matching:servicio-caido';

    public function evaluar(MatchInput $entrada): MatchResult
    {
        if ($this->pausaTrasCaida > 0 && Cache::has(self::CLAVE_DE_CAIDA)) {
            return $this->respaldo->evaluar($entrada);
        }

        try {
            return $this->principal->evaluar($entrada);
        } catch (MotorNoDisponible $e) {
            if ($e->transitorio && $this->pausaTrasCaida > 0) {
                Cache::put(self::CLAVE_DE_CAIDA, true, $this->pausaTrasCaida);
            }

            // Caído: aviso. Respuesta inválida: error (clave o contrato), hay que revisarlo.
            Log::log($e->transitorio ? 'warning' : 'error', 'Matching con el motor de respaldo', [
                'postulacion_id' => $entrada->postulacionId,
                'motivo' => $e->getMessage(),
            ]);

            return $this->respaldo->evaluar($entrada);
        }
    }
}
