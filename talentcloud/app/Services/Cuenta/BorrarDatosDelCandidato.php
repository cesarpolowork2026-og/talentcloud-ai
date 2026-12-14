<?php

namespace App\Services\Cuenta;

use App\Models\Actividad;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Postulacion;
use App\Models\User;
use App\Notifications\AvisoGeneral;
use App\Services\Entrevistas\EntrevistasPorRealizar;
use App\Support\Formato;
use Closure;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Borra a un candidato y todo lo suyo: perfil, CV (filas y archivos), postulaciones con sus entrevistas y evaluaciones
 * (en cascada), la actividad de sus postulaciones y los avisos del personal que lo nombran. Lo usan «Eliminar mi cuenta»
 * del postulante, «Eliminar sus datos» de la empresa que lo registró y la depuración por plazo de conservación.
 * Quien tenía una entrevista por realizar con él recibe un aviso, sin el nombre de la persona.
 */
class BorrarDatosDelCandidato
{
    /**
     * @param  string  $motivo  final del aviso a los entrevistadores («la persona candidata eliminó su cuenta.»)
     * @param  Closure|null  $ademas  lo que debe borrarse en la misma transacción (p. ej. la cuenta del postulante)
     */
    public function ejecutar(Candidato $candidato, string $motivo, ?Closure $ademas = null): void
    {
        $archivos = $candidato->cvs()->get(['disco', 'ruta']);
        $avisos = $this->avisosDeEntrevistasCanceladas($candidato, $motivo);

        DB::transaction(function () use ($candidato, $ademas) {
            $postulaciones = Postulacion::sinFiltroDeEmpresa()->where('candidato_id', $candidato->id)->pluck('id');

            Actividad::sinFiltroDeEmpresa()
                ->where('sujeto_type', (new Postulacion)->getMorphClass())
                ->whereIn('sujeto_id', $postulaciones)
                ->delete();

            // Avisos de la campana del personal que lo nombran (llevan candidato_id en data).
            DatabaseNotification::query()
                ->whereRaw("(data::jsonb ->> 'candidato_id') = ?", [(string) $candidato->id])
                ->delete();

            // En cascada: su CV, fragmentos, competencias y postulaciones; de estas, entrevistas y evaluaciones.
            $candidato->delete();

            if ($ademas !== null) {
                $ademas();
            }
        });

        // Los archivos y los avisos, después de confirmar: si algo falló antes, no se pierde nada.
        $archivos->each(fn (Cv $cv) => $this->borrarArchivo($cv));
        foreach ($avisos as [$entrevistador, $texto]) {
            $entrevistador->notify(new AvisoGeneral($texto));
        }
    }

    /**
     * @return list<array{0: User, 1: string}>
     */
    private function avisosDeEntrevistasCanceladas(Candidato $candidato, string $motivo): array
    {
        $entrevistas = EntrevistasPorRealizar::consulta()
            ->whereHas('postulacion', fn ($q) => $q->withoutGlobalScopes()->where('candidato_id', $candidato->id))
            ->with(['entrevistador', 'postulacion' => fn ($q) => $q->withoutGlobalScopes()->with(['vacante' => fn ($v) => $v->withoutGlobalScopes()])])
            ->get();

        $avisos = [];

        foreach ($entrevistas as $entrevista) {
            $entrevistador = $entrevista->entrevistador;

            if ($entrevistador !== null && $entrevistador->estaActivo()) {
                $avisos[] = [$entrevistador, 'Se canceló tu entrevista del '.Formato::fechaHora($entrevista->inicia_at)
                    .' para '.$entrevista->postulacion?->vacante?->titulo.': '.$motivo];
            }
        }

        return $avisos;
    }

    private function borrarArchivo(Cv $cv): void
    {
        try {
            Storage::disk($cv->disco)->delete($cv->ruta);
        } catch (Throwable $e) {
            Log::warning('No se pudo borrar el archivo de un CV eliminado', ['ruta' => $cv->ruta, 'error' => $e->getMessage()]);
        }
    }
}
