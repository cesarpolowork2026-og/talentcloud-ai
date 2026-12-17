<?php

namespace App\Services\Vacantes;

use App\DTO\RequisitoData;
use App\Events\RequisitosActualizados;
use App\Models\Competencia;
use App\Models\Requisito;
use App\Models\Vacante;
use App\Repositories\Contracts\VacanteRepository;

/**
 * Editor de requisitos: la competencia se elige del catálogo o se da de alta
 * al vuelo ("alta rápida"); una competencia no se repite en la misma vacante.
 */
class GestionarRequisitos
{
    public function __construct(private readonly VacanteRepository $vacantes) {}

    public function agregar(Vacante $vacante, RequisitoData $datos): Requisito
    {
        $this->asegurarEditable($vacante);

        $competencia = Competencia::obtenerOCrear($datos->competencia);

        if ($this->vacantes->tieneCompetencia($vacante, $competencia->id)) {
            throw new OperacionNoPermitida($this->yaLaPide($competencia, $datos->competencia));
        }

        $requisito = $this->vacantes->agregarRequisito($vacante, [
            'competencia_id' => $competencia->id,
            ...$this->atributos($datos),
        ]);

        RequisitosActualizados::dispatch($vacante);

        return $requisito;
    }

    /** «Excel avanzado» es «Excel» en el catálogo: si ya se pide, se explica por qué no se agrega otra vez. */
    private function yaLaPide(Competencia $competencia, string $escrito): string
    {
        if (! $competencia->seEscribioDistinto($escrito)) {
            return 'La vacante ya tiene un requisito de '.$competencia->nombre.'.';
        }

        return '«'.trim($escrito).'» es «'.$competencia->nombre.'» en el catálogo, y la vacante ya la pide.'
            .(Competencia::mencionaNivel($escrito) ? ' Para pedir un nivel, edita ese requisito y escríbelo en su detalle.' : '');
    }

    public function actualizar(Vacante $vacante, Requisito $requisito, RequisitoData $datos): Requisito
    {
        $this->asegurarEditable($vacante);

        $competencia = Competencia::obtenerOCrear($datos->competencia);

        if ($this->vacantes->tieneCompetencia($vacante, $competencia->id, $requisito->id)) {
            throw new OperacionNoPermitida($this->yaLaPide($competencia, $datos->competencia));
        }

        $requisito->update([
            'competencia_id' => $competencia->id,
            ...$this->atributos($datos),
        ]);

        RequisitosActualizados::dispatch($vacante);

        return $requisito;
    }

    public function quitar(Vacante $vacante, Requisito $requisito): void
    {
        $this->asegurarEditable($vacante);

        $requisito->delete();

        RequisitosActualizados::dispatch($vacante);
    }

    /**
     * @return array<string, mixed>
     */
    private function atributos(RequisitoData $datos): array
    {
        return [
            'tipo' => $datos->tipo,
            'peso' => max(1, min(5, $datos->peso)),
            'anios_minimos' => $datos->aniosMinimos,
            'descripcion' => $datos->descripcion,
        ];
    }

    private function asegurarEditable(Vacante $vacante): void
    {
        if (! $vacante->estado->esEditable()) {
            throw new OperacionNoPermitida('Una vacante cerrada no se puede modificar.');
        }
    }
}
