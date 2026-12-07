<?php

namespace App\Livewire\Vacantes;

use App\Models\Vacante;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Services\Vacantes\PreguntasDeFiltro;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * «Preguntas de filtro» del detalle de una vacante: hasta 3 preguntas de sí o no con la respuesta esperada. Embebido
 * en Vacantes\Detalle; autoriza por su cuenta.
 */
class PreguntasFiltro extends Component
{
    #[Locked]
    public int $vacanteId;

    /** @var array<int, array<string, mixed>> Lo controla el cliente: se limpia al guardar. */
    public array $preguntas = [];

    public function mount(int $vacanteId): void
    {
        $vacante = $this->vacante();
        $this->authorize('view', $vacante);

        $this->preguntas = array_map(
            fn (array $p) => ['texto' => (string) $p['texto'], 'esperada' => $p['esperada'] ? 'si' : 'no'],
            $vacante->preguntas_filtro ?? [],
        );
    }

    public function agregar(): void
    {
        $this->authorize('update', $this->vacante());

        if (count($this->preguntas) < PreguntasDeFiltro::MAXIMO) {
            $this->preguntas[] = ['texto' => '', 'esperada' => 'si'];
        }
    }

    public function quitar(int $indice): void
    {
        $this->authorize('update', $this->vacante());

        unset($this->preguntas[$indice]);
        $this->preguntas = array_values($this->preguntas);
    }

    public function guardar(PreguntasDeFiltro $servicio): void
    {
        $vacante = $this->vacante();
        $this->authorize('update', $vacante);
        $this->resetErrorBag();

        try {
            $servicio->guardar($vacante, array_map(
                fn ($p) => ['texto' => (string) ($p['texto'] ?? ''), 'esperada' => ($p['esperada'] ?? 'si') === 'si'],
                array_values(array_filter($this->preguntas, 'is_array')),
            ));
        } catch (OperacionNoPermitida $e) {
            $this->addError($e->campo ?? 'preguntas', $e->getMessage());

            return;
        }

        $this->mount($this->vacanteId);
        $this->dispatch('preguntas-guardadas');
    }

    public function render(): View
    {
        return view('livewire.vacantes.preguntas-filtro', [
            'editable' => auth()->user()?->can('update', $this->vacante()) ?? false,
            'maximo' => PreguntasDeFiltro::MAXIMO,
        ]);
    }

    private function vacante(): Vacante
    {
        $vacante = Vacante::find($this->vacanteId);
        abort_if($vacante === null, 404);

        return $vacante;
    }
}
