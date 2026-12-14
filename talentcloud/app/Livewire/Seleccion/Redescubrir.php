<?php

namespace App\Livewire\Seleccion;

use App\Enums\EstadoVacante;
use App\Enums\FuentePostulacion;
use App\Models\Candidato;
use App\Models\Vacante;
use App\Services\Postulaciones\PostularCandidato;
use App\Services\Seleccion\Redescubrir as Servicio;
use App\Services\Vacantes\OperacionNoPermitida;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * «Personas de tu base que encajan» en Selección: se carga después de la página (lazy, no suma consultas a la
 * carga) y agrega a la vacante con un clic. Autoriza por su cuenta.
 */
#[Lazy]
class Redescubrir extends Component
{
    #[Locked]
    public int $vacanteId;

    /** Nombre de quien se acaba de agregar (mensaje de confirmación). */
    public ?string $agregado = null;

    public function mount(int $vacanteId): void
    {
        $this->vacanteId = $vacanteId;
        $this->authorize('update', $this->vacante());
    }

    public function agregar(int $candidatoId, PostularCandidato $postular): void
    {
        $vacante = $this->vacante();
        $this->authorize('update', $vacante);

        $candidato = Candidato::find($candidatoId);
        abort_if($candidato === null, 404);
        $this->authorize('update', $candidato);

        try {
            $postular->ejecutar($vacante, $candidato, fuente: FuentePostulacion::BaseDeCandidatos);
        } catch (OperacionNoPermitida $e) {
            $this->addError('redescubrir', $e->getMessage());

            return;
        }

        $this->agregado = $candidato->nombre;
        $this->dispatch('postulacion-agregada');
    }

    public function placeholder(): string
    {
        return '<div class="ia-bloque mb-5 text-14 text-neutral-700" aria-busy="true">Buscando en tu base personas que encajan con esta vacante…</div>';
    }

    public function render(Servicio $redescubrir): View
    {
        $vacante = $this->vacante();

        return view('livewire.seleccion.redescubrir', [
            'sugeridos' => $vacante->estado === EstadoVacante::Abierta ? $redescubrir->para($vacante, 3) : [],
        ]);
    }

    private function vacante(): Vacante
    {
        $vacante = Vacante::find($this->vacanteId);
        abort_if($vacante === null, 404);

        return $vacante;
    }
}
