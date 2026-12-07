<?php

namespace App\Listeners;

use App\Events\CvProcesado;
use App\Events\RequisitosActualizados;
use App\Events\VacantePublicada;
use App\Jobs\AvisarVacanteParaTi;
use App\Jobs\CalcularEncajes;
use App\Models\Encaje;

/**
 * Mantiene al día el encaje de los postulantes con las vacantes abiertas: un CV nuevo de alguien con cuenta se compara
 * enseguida (llega a «Vacantes» con su encaje listo) y, si cambian los requisitos de una vacante, sus encajes se olvidan
 * y se vuelven a calcular cuando el postulante la mire. Una vacante recién publicada avisa a quienes encajan alto.
 */
class ActualizarEncajes
{
    public function handleCv(CvProcesado $evento): void
    {
        if ($evento->cv->candidato()->whereNotNull('user_id')->exists()) {
            CalcularEncajes::dispatch($evento->cv->id);
        }
    }

    public function handleVacante(VacantePublicada $evento): void
    {
        AvisarVacanteParaTi::dispatch($evento->vacante->id);
    }

    public function handleRequisitos(RequisitosActualizados $evento): void
    {
        Encaje::where('vacante_id', $evento->vacante->id)->delete();
    }
}
