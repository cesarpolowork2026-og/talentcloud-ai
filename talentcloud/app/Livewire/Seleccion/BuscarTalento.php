<?php

namespace App\Livewire\Seleccion;

use App\Enums\EstadoVacante;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Seleccion\BuscarTalento as Servicio;
use App\Services\Vacantes\OperacionNoPermitida;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * «Talento que encaja» en Selección: perfiles anónimos de postulantes que se dejaron encontrar, con «Invitar a
 * postular». Carga diferida (no suma consultas a la página). Autoriza por su cuenta.
 */
#[Lazy]
class BuscarTalento extends Component
{
    #[Locked]
    public int $vacanteId;

    public function mount(int $vacanteId): void
    {
        $this->vacanteId = $vacanteId;
        $this->authorize('update', $this->vacante());
    }

    public function invitar(int $candidatoId, Servicio $talento): void
    {
        $vacante = $this->vacante();
        $this->authorize('update', $vacante);
        $this->resetErrorBag();

        $usuario = auth()->user();
        abort_unless($usuario instanceof User, 403);

        try {
            $talento->invitar($vacante, $candidatoId, $usuario);
        } catch (OperacionNoPermitida $e) {
            $this->addError('talento', $e->getMessage());
        }
    }

    public function placeholder(): string
    {
        return '<div></div>';
    }

    public function render(Servicio $talento): View
    {
        $vacante = $this->vacante();

        return view('livewire.seleccion.buscar-talento', [
            'perfiles' => $vacante->estado === EstadoVacante::Abierta ? $talento->perfiles($vacante) : [],
        ]);
    }

    private function vacante(): Vacante
    {
        $vacante = Vacante::find($this->vacanteId);
        abort_if($vacante === null, 404);

        return $vacante;
    }
}
