<?php

namespace App\Console\Commands;

use App\Services\Plataforma\RecuperacionDeLaIa;
use Illuminate\Console\Command;

/**
 * Encola una tanda de lo que quedó sin IA (CV sin analizar y postulaciones con el análisis básico). Está programado
 * cada 10 minutos; a mano sirve para completar una base sembrada sin IA (repetirlo hasta que no quede nada).
 */
class RecuperarIa extends Command
{
    protected $signature = 'talentcloud:recuperar-ia
        {--limite=50 : Cuántos CV y cuántas postulaciones encolar como mucho en esta vuelta}';

    protected $description = 'Rehace con IA lo que quedó con el análisis básico mientras el servicio no respondía';

    public function handle(RecuperacionDeLaIa $recuperacion): int
    {
        $resultado = $recuperacion->ejecutar(max(1, (int) $this->option('limite')));

        if ($resultado['motivo'] !== null) {
            $this->info('Sin cambios: '.$resultado['motivo']);

            return self::SUCCESS;
        }

        $pendientes = $recuperacion->pendientes();
        $this->info("Encolados: {$resultado['cvs']} CV y {$resultado['postulaciones']} postulaciones. "
            ."Quedan sin IA: {$pendientes['cvs']} CV y {$pendientes['postulaciones']} postulaciones.");

        return self::SUCCESS;
    }
}
