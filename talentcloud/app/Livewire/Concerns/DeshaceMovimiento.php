<?php

namespace App\Livewire\Concerns;

use App\Enums\EtapaPostulacion;
use App\Models\Postulacion;
use App\Services\Postulaciones\MoverPostulacion;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Support\LoQueVeElCandidato;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;

/**
 * «Deshacer» el último cambio de etapa mientras el aviso al candidato aún no sale: AvisarEstadoDePostulacion relee la
 * postulación y no avisa si el estado volvió a ser el que ya se le comunicó, así que un arrastre equivocado deshecho a
 * tiempo no llega al candidato. Deshacer es otro movimiento con las mismas reglas (MoverPostulacion): queda en el
 * historial. Requiere PreguntaSiCancelarEntrevistas en el componente.
 */
trait DeshaceMovimiento
{
    /** @var array{postulacion: int, desde: string, hacia: string, nombre: string, hasta: string, aviso: string}|null */
    #[Locked]
    public ?array $ultimoMovimiento = null;

    /** Campo donde el componente muestra los errores de mover. */
    abstract protected function campoDeErrorDeMovimiento(): string;

    /** Anota el movimiento recién hecho (si de verdad cambió de etapa) para ofrecer «Deshacer». */
    protected function anotarMovimiento(int $postulacionId, EtapaPostulacion $desde): void
    {
        $postulacion = Postulacion::query()->with(['candidato:id,nombre,user_id', 'vacante:id,estado,cerrada_at', 'entrevistas:id,empresa_id,postulacion_id,estado'])->find($postulacionId);

        if ($postulacion === null || $postulacion->etapa === $desde) {
            $this->ultimoMovimiento = null;

            return;
        }

        $this->ultimoMovimiento = [
            'postulacion' => $postulacion->id,
            'desde' => $desde->value,
            'hacia' => $postulacion->etapa->value,
            'nombre' => (string) $postulacion->candidato?->nombre,
            // Mientras el aviso no salga, deshacer evita que llegue; con avisos inmediatos, un minuto para corregir.
            'hasta' => now()->addMinutes(max(1, LoQueVeElCandidato::demora()))->toIso8601String(),
            'aviso' => LoQueVeElCandidato::de($postulacion, $postulacion->entrevistas)->textoDelAviso(),
        ];
    }

    /**
     * El movimiento que aún se puede deshacer, o null si ya pasó su plazo.
     *
     * @return array{postulacion: int, desde: string, hacia: string, nombre: string, hasta: string, aviso: string}|null
     */
    public function movimientoDeshacible(): ?array
    {
        $m = $this->ultimoMovimiento;

        return $m !== null && now()->lessThan(Carbon::parse($m['hasta'])) ? $m : null;
    }

    public function deshacerMovimiento(MoverPostulacion $mover): void
    {
        $m = $this->movimientoDeshacible();
        $this->ultimoMovimiento = null;

        if ($m === null) {
            return;
        }

        $postulacion = Postulacion::query()->find($m['postulacion']);
        abort_if($postulacion === null, 404);
        $this->authorize('update', $postulacion);

        if ($postulacion->etapa->value !== $m['hacia']) {
            $this->addError($this->campoDeErrorDeMovimiento(), 'No se deshizo: la postulación de '.$m['nombre'].' ya cambió de etapa.');

            return;
        }

        try {
            // Arriba de su columna de antes; si al volver hay entrevistas por realizar, se pregunta como siempre.
            $this->moverOPreguntar($mover, $postulacion, EtapaPostulacion::from($m['desde']), 0, $this->usuario());
        } catch (OperacionNoPermitida $e) {
            $this->addError($this->campoDeErrorDeMovimiento(), $e->getMessage());
        }
    }

    public function cerrarAvisoDeMovimiento(): void
    {
        $this->ultimoMovimiento = null;
    }
}
