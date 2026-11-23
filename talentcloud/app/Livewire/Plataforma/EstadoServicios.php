<?php

namespace App\Livewire\Plataforma;

use App\Models\MatchFeedback;
use App\Services\Plataforma\EstadoDeLosServicios;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * Tarjeta «Estado de los servicios» de «Calidad de la IA» (solo admin SaaS). Va en un componente propio y diferido:
 * consulta los tres /health (hasta 2 s) solo al abrir la pantalla o con «Comprobar de nuevo», nunca en el sondeo
 * de 3 s de la pantalla.
 */
#[Lazy]
class EstadoServicios extends Component
{
    public function mount(): void
    {
        $this->authorize('viewAny', MatchFeedback::class);
    }

    public function comprobar(): void
    {
        $this->authorize('viewAny', MatchFeedback::class);
        // Volver a pintar consulta de nuevo los servicios.
    }

    public function placeholder(): string
    {
        return <<<'HTML'
            <div class="card elev-sm !bg-white">
                <div class="card-kicker">Estado de los servicios</div>
                <p class="text-13 text-neutral-700" role="status">Comprobando los microservicios…</p>
            </div>
            HTML;
    }

    public function render(EstadoDeLosServicios $estado): View
    {
        return view('livewire.plataforma.estado-servicios', [
            'servicios' => $estado->servicios(),
            'conRespaldo' => $estado->postulacionesConRespaldo(),
            'dias' => EstadoDeLosServicios::DIAS_RESPALDO,
        ]);
    }
}
