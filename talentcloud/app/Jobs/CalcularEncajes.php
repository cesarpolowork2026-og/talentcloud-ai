<?php

namespace App\Jobs;

use App\Enums\EstadoProcesamientoCv;
use App\Matching\CumplimientoDeRequisitos;
use App\Matching\MatchingEngineInterface;
use App\Matching\MatchInput;
use App\Matching\RequisitoInput;
use App\Models\Cv;
use App\Models\Encaje;
use App\Models\Requisito;
use App\Models\Vacante;
use App\Repositories\Contracts\VacanteRepository;
use App\Tenancy\EmpresaScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Calcula el encaje del CV de un postulante con las vacantes abiertas que aún no lo tienen («Tu CV frente a esta
 * vacante», «Vacantes para ti»). Usa el mismo motor que el matching de las postulaciones (servicio de IA con respaldo
 * del análisis básico), así el postulante ve lo mismo que verá la empresa si postula.
 *
 * No consume el cupo de IA de ninguna empresa: es un servicio para el postulante. Trabaja por tandas: si quedan
 * vacantes, se vuelve a programar. Es idempotente (salta lo ya calculado): dos trabajos del mismo CV no duplican nada, y
 * EncajesDelPostulante evita pedirlo más de una vez por minuto.
 */
class CalcularEncajes implements ShouldQueue
{
    use Queueable;

    /** Vacantes por tanda: cada una es una llamada al motor. */
    public const POR_TANDA = 25;

    public int $tries = 2;

    public int $timeout = 150;

    public function __construct(public int $cvId)
    {
        $this->onQueue('ia');
    }

    public function handle(MatchingEngineInterface $motor, VacanteRepository $vacantes): void
    {
        $cv = Cv::query()
            ->whereKey($this->cvId)
            ->where('estado_procesamiento', EstadoProcesamientoCv::Procesado)
            ->whereNotNull('texto_extraido')
            ->first();

        // Solo el CV actual del candidato: los anteriores ya no representan a la persona.
        if ($cv === null || Cv::where('candidato_id', $cv->candidato_id)->latest('id')->value('id') !== $cv->id) {
            return;
        }

        Encaje::whereIn('cv_id', Cv::where('candidato_id', $cv->candidato_id)->whereKeyNot($cv->id)->select('id'))->delete();

        $pendientes = $vacantes->publicadas()
            ->setEagerLoads([])
            ->whereNotIn('vacantes.id', Encaje::where('cv_id', $cv->id)->whereNotNull('calculado_at')->select('vacante_id'))
            ->orderByDesc('vacantes.publicada_at')
            ->limit(self::POR_TANDA + 1)
            ->get(['vacantes.id', 'vacantes.titulo', 'vacantes.descripcion']);

        foreach ($pendientes->take(self::POR_TANDA) as $vacante) {
            $this->calcular($motor, $cv, $vacante);
        }

        if ($pendientes->count() > self::POR_TANDA) {
            self::dispatch($cv->id);
        }
    }

    private function calcular(MatchingEngineInterface $motor, Cv $cv, Vacante $vacante): void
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

            return;
        }

        $resultado = $motor->evaluar(new MatchInput(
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
    }
}
