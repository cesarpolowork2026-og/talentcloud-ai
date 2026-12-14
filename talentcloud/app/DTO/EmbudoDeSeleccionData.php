<?php

namespace App\DTO;

use App\Enums\EtapaPostulacion;
use App\Enums\FuentePostulacion;
use Carbon\CarbonInterface;

/**
 * Métricas del embudo de un periodo, ya acotadas al contexto de empresa
 * vigente (o a toda la plataforma para el admin SaaS).
 */
final readonly class EmbudoDeSeleccionData
{
    /**
     * @param  list<array{etapa: EtapaPostulacion, total: int, porcentaje: int, conversion: int|null}>  $etapas  Postulaciones que alcanzaron cada etapa (sin Descartado); `conversion` es el % de la etapa anterior que llegó a esta.
     * @param  list<array{fuente: FuentePostulacion|null, total: int, entrevistas: int, contratados: int}>  $porFuente  Efectividad de cada fuente (null = sin indicar), de la que más trae a la que menos.
     * @param  list<array{etapa: EtapaPostulacion, dias: float, muestras: int}>  $tiempoPorEtapa  Días medios en cada etapa ya terminada (ver EmbudoDeSeleccion::tiempoPorEtapa).
     */
    public function __construct(
        public int $dias,
        public CarbonInterface $desde,
        public CarbonInterface $hasta,
        public int $total,
        public array $etapas,
        public int $descartadas,
        public int $retiradas,
        public ?float $diasHastaContratar,
        public int $contrataciones,
        public array $porFuente,
        public array $tiempoPorEtapa = [],
        // Time to fill: vacantes con una contratación en el periodo y días medios desde su publicación hasta la primera.
        public int $vacantesCubiertas = 0,
        public ?float $diasParaCubrir = null,
        /** @var array{programadas: int, realizadas: int, canceladas: int} Entrevistas del periodo cuya hora ya pasó. */
        public array $entrevistas = ['programadas' => 0, 'realizadas' => 0, 'canceladas' => 0],
    ) {}

    /** Qué parte de las postulaciones del periodo retiró el propio candidato (tasa de abandono); null sin postulaciones. */
    public function tasaDeAbandono(): ?int
    {
        return $this->total === 0 ? null : (int) round($this->retiradas * 100 / $this->total);
    }

    /** De cada 100 postulaciones del periodo, cuántas llegaron a la última etapa del embudo (Contratado); null si no hubo ninguna. */
    public function conversionTotal(): ?int
    {
        $ultima = $this->etapas[array_key_last($this->etapas)] ?? null;

        return $this->total === 0 || $ultima === null ? null : (int) round($ultima['total'] * 100 / $this->total);
    }

    /**
     * La misma conversión para mostrarla sin engañar: con el 0,4 % de 1 664 postulaciones, «0» sería falso. «menos de 1»
     * por debajo de 1, un decimal hasta 10 y entero desde ahí.
     */
    public function conversionTotalTexto(): ?string
    {
        $ultima = $this->etapas[array_key_last($this->etapas)] ?? null;

        if ($this->total === 0 || $ultima === null) {
            return null;
        }

        $porcentaje = $ultima['total'] * 100 / $this->total;

        return match (true) {
            $ultima['total'] === 0 => '0',
            $porcentaje < 1 => 'menos de 1',
            $porcentaje < 10 => number_format($porcentaje, 1, ',', ''),
            default => (string) (int) round($porcentaje),
        };
    }

    /** ¿Alguna fuente indicada? Si todo está «sin indicar», la tabla de fuentes no dice nada útil. */
    public function hayFuentes(): bool
    {
        foreach ($this->porFuente as $fila) {
            if ($fila['fuente'] !== null) {
                return true;
            }
        }

        return false;
    }
}
