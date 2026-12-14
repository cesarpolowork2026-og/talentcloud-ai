<?php

namespace App\Console\Commands;

use App\Models\Candidato;
use App\Services\Cuenta\BorrarDatosDelCandidato;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Plazo de conservación (política de privacidad): los candidatos que una empresa registró sin cuenta se eliminan tras
 * `talentcloud.retencion.meses_sin_cuenta` meses sin actividad. Quien tiene cuenta decide él mismo (Eliminar mi cuenta).
 */
class DepurarCandidatosSinCuenta extends Command
{
    protected $signature = 'talentcloud:depurar-candidatos-sin-cuenta {--simular : Solo cuenta cuántos se eliminarían}';

    protected $description = 'Elimina los candidatos sin cuenta que superaron el plazo de conservación';

    public function handle(BorrarDatosDelCandidato $borrar): int
    {
        $meses = (int) config('talentcloud.retencion.meses_sin_cuenta');
        $consulta = Candidato::query()->sinCuentaVencidos($meses);

        if ($this->option('simular')) {
            $this->info($consulta->count().' candidatos sin cuenta superaron los '.$meses.' meses sin actividad.');

            return self::SUCCESS;
        }

        $total = 0;
        // Tarea de plataforma: sin contexto de empresa, las entrevistas y postulaciones de cualquiera.
        app(TenantContext::class)->ejecutarGlobal(fn () => $consulta->select('candidatos.*')->chunkById(100, function ($candidatos) use ($borrar, &$total) {
            foreach ($candidatos as $candidato) {
                $borrar->ejecutar($candidato, 'se eliminaron los datos de la persona candidata (plazo de conservación).');
                $total++;
            }
        }));

        $this->info("Se eliminaron {$total} candidatos sin cuenta (más de {$meses} meses sin actividad).");

        return self::SUCCESS;
    }
}
