<?php

namespace App\Jobs;

use App\Enums\EstadoProcesamientoCv;
use App\Matching\FakeMatchingEngine;
use App\Matching\MatchingEngineInterface;
use App\Models\Cv;
use App\Models\Encaje;
use App\Repositories\Contracts\VacanteRepository;
use App\Services\Postulaciones\EvaluadorDeEncaje;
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

    public function handle(EvaluadorDeEncaje $evaluador, VacanteRepository $vacantes, MatchingEngineInterface $motor): void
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
            // Con la IA activa, también los básicos viejos (la IA no respondía cuando se calcularon).
            ->whereNotIn('vacantes.id', Encaje::where('cv_id', $cv->id)->alDia(! $motor instanceof FakeMatchingEngine)->select('vacante_id'))
            ->orderByDesc('vacantes.publicada_at')
            ->limit(self::POR_TANDA + 1)
            ->get(['vacantes.id', 'vacantes.titulo', 'vacantes.descripcion']);

        foreach ($pendientes->take(self::POR_TANDA) as $vacante) {
            $evaluador->evaluar($cv, $vacante);
        }

        if ($pendientes->count() > self::POR_TANDA) {
            self::dispatch($cv->id);
        }
    }
}
