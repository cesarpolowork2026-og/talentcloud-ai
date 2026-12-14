<?php

namespace App\Livewire\Dashboard;

use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\Evaluacion;
use App\Models\Postulacion;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * «Actividad reciente» del dashboard. Se refresca sola cada pocos segundos mientras la
 * pestaña está a la vista (sondeo, sin websockets) y por separado del resto de la página:
 * cada refresco hace una sola consulta.
 */
class ActividadReciente extends Component
{
    public const CANTIDAD = 7;

    public function render(): View
    {
        return view('livewire.dashboard.actividad-reciente', [
            // Opinión independiente: quien entrevistó y aún no evalúa no ve las recomendaciones de los demás sobre esa
            // postulación (Evaluacion::visiblesPara). Una sola consulta, con la subconsulta dentro.
            'actividades' => Actividad::query()
                ->when(auth()->user(), fn ($q, User $usuario) => $q->whereNot(fn ($q) => $q
                    ->where('tipo', TipoActividad::EvaluacionAprobada->value)
                    ->where('sujeto_type', (new Postulacion)->getMorphClass())
                    ->whereIn('sujeto_id', Evaluacion::postulacionesPorOpinarDe($usuario))))
                ->latest()
                ->limit(self::CANTIDAD)
                ->get(),
        ]);
    }
}
