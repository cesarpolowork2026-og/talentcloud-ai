<?php

namespace App\Jobs;

use App\Enums\EstadoProcesamientoCv;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Encaje;
use App\Models\Postulacion;
use App\Notifications\AvisoVacanteParaTi;
use App\Repositories\Contracts\VacanteRepository;
use App\Services\Postulaciones\EvaluadorDeEncaje;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Una vacante recién publicada se compara con el CV de los postulantes con cuenta (los más activos primero, hasta
 * MAXIMO) y se avisa una sola vez a quienes encajan alto. Un postulante no recibe más de MAXIMO_AVISOS_POR_DIA avisos
 * de este tipo al día.
 */
class AvisarVacanteParaTi implements ShouldQueue
{
    use Queueable;

    /** Postulantes comparados por vacante (cada uno es una llamada al motor). */
    public const MAXIMO = 300;

    /** Encaje mínimo (%) para avisar. */
    public const ENCAJE_PARA_AVISAR = 70;

    public const MAXIMO_AVISOS_POR_DIA = 3;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public int $vacanteId)
    {
        $this->onQueue('ia');
    }

    public function handle(EvaluadorDeEncaje $evaluador, VacanteRepository $vacantes): void
    {
        $vacante = $vacantes->publicadas()->setEagerLoads([])->with('empresa:id,nombre')
            ->find($this->vacanteId, ['vacantes.id', 'vacantes.empresa_id', 'vacantes.titulo', 'vacantes.descripcion']);

        if ($vacante === null) {
            return;
        }

        // El CV actual (el más reciente, ya procesado) de cada postulante con cuenta que aún no postuló a esta vacante.
        $cvs = Cv::query()
            ->whereIn('cvs.id', Cv::query()->selectRaw('MAX(cvs.id)')->groupBy('cvs.candidato_id'))
            ->where('estado_procesamiento', EstadoProcesamientoCv::Procesado)
            ->whereNotNull('texto_extraido')
            ->whereIn('candidato_id', Candidato::query()->whereNotNull('user_id')->select('id'))
            ->whereNotIn('candidato_id', Postulacion::sinFiltroDeEmpresa()->where('vacante_id', $vacante->id)->select('candidato_id'))
            ->latest('cvs.id')
            ->limit(self::MAXIMO)
            ->get(['cvs.id', 'cvs.candidato_id', 'cvs.texto_extraido']);

        foreach ($cvs as $cv) {
            $encaje = Encaje::where('cv_id', $cv->id)->where('vacante_id', $vacante->id)->whereNotNull('calculado_at')->first()
                ?? $evaluador->evaluar($cv, $vacante);

            if ($encaje->avisado_at !== null || ($encaje->porcentaje() ?? 0) < self::ENCAJE_PARA_AVISAR) {
                continue;
            }

            $usuario = Candidato::find($cv->candidato_id)?->user;

            if ($usuario === null || $this->avisosDeHoy($cv->candidato_id) >= self::MAXIMO_AVISOS_POR_DIA) {
                continue;
            }

            $encaje->forceFill(['avisado_at' => now()])->save();
            $usuario->notify(new AvisoVacanteParaTi(
                vacante: $vacante->titulo,
                empresa: (string) $vacante->empresa?->nombre,
                porcentaje: (int) $encaje->porcentaje(),
                url: route('postulante.vacantes.show', $vacante->id),
            ));
        }
    }

    private function avisosDeHoy(int $candidatoId): int
    {
        return Encaje::whereIn('cv_id', Cv::where('candidato_id', $candidatoId)->select('id'))
            ->where('avisado_at', '>=', now()->startOfDay())
            ->count();
    }
}
