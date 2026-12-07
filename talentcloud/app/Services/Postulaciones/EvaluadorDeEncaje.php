<?php

namespace App\Services\Postulaciones;

use App\Matching\CumplimientoDeRequisitos;
use App\Matching\MatchingEngineInterface;
use App\Matching\MatchInput;
use App\Matching\RequisitoInput;
use App\Models\Cv;
use App\Models\Encaje;
use App\Models\Requisito;
use App\Models\Vacante;
use App\Tenancy\EmpresaScope;

/**
 * Calcula y guarda el encaje de un CV con una vacante con el mismo motor que el matching de las postulaciones
 * (servicio de IA con respaldo del análisis básico). No consume el cupo de IA de ninguna empresa.
 */
class EvaluadorDeEncaje
{
    public function __construct(private readonly MatchingEngineInterface $motor) {}

    /** @param  Vacante  $vacante  con id, título y descripción */
    public function evaluar(Cv $cv, Vacante $vacante): Encaje
    {
        // Requisito lleva el filtro de empresa y en la cola no hay contexto: se lee sin él (es una vacante pública).
        $requisitos = Requisito::withoutGlobalScope(EmpresaScope::class)
            ->where('vacante_id', $vacante->id)
            ->with('competencia:id,nombre,sinonimos')
            ->orderBy('orden')
            ->get(['id', 'vacante_id', 'competencia_id', 'tipo', 'peso', 'anios_minimos', 'descripcion', 'orden']);

        $encaje = Encaje::createOrFirst(['cv_id' => $cv->id, 'vacante_id' => $vacante->id]);

        if ($requisitos->isEmpty()) {
            $encaje->update(['puntaje' => null, 'detalle' => null, 'motor' => null, 'calculado_at' => now(), 'requisitos_total' => 0, 'requisitos_cubiertos' => 0, 'obligatorios_faltantes' => 0]);

            return $encaje;
        }

        $resultado = $this->motor->evaluar(new MatchInput(
            // El contrato pide un identificador de correlación: el del encaje (no hay postulación todavía).
            postulacionId: $encaje->id,
            vacante: $vacante->titulo,
            descripcionVacante: $vacante->descripcion,
            requisitos: $requisitos->map(fn (Requisito $r) => new RequisitoInput(
                id: $r->id,
                competencia: $r->competencia->nombre,
                sinonimos: $r->competencia->sinonimos ?? [],
                tipo: $r->tipo,
                peso: $r->peso,
                aniosMinimos: $r->anios_minimos,
                descripcion: $r->descripcion,
            ))->values()->all(),
            cvId: $cv->id,
            textoCv: (string) $cv->texto_extraido,
        ));

        $encaje->update([
            'puntaje' => $resultado->score,
            'detalle' => $resultado->aArreglo(),
            'motor' => $resultado->motor,
            'calculado_at' => now(),
            ...CumplimientoDeRequisitos::de($resultado->aArreglo(), $requisitos)->columnas(),
        ]);

        return $encaje;
    }
}
