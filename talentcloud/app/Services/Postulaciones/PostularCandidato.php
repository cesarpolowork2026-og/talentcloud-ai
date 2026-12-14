<?php

namespace App\Services\Postulaciones;

use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Enums\FuentePostulacion;
use App\Enums\OrigenPostulacion;
use App\Events\PostulacionCreada;
use App\Models\Candidato;
use App\Models\Postulacion;
use App\Models\Vacante;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Services\Vacantes\PreguntasDeFiltro;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Crea la postulación de un candidato a una vacante abierta: entra en la
 * columna "Postulado" del Kanban, al final, con su CV más reciente. El
 * origen distingue lo que registró el equipo de lo que postuló el candidato.
 */
class PostularCandidato
{
    /**
     * @param  array<int, mixed>|null  $respuestas  Respuestas a las preguntas de filtro (solo cuando postula la persona).
     */
    public function ejecutar(Vacante $vacante, Candidato $candidato, OrigenPostulacion $origen = OrigenPostulacion::Equipo, ?array $respuestas = null, ?FuentePostulacion $fuente = null): Postulacion
    {
        if ($vacante->estado !== EstadoVacante::Abierta) {
            throw new OperacionNoPermitida('Solo se puede postular a vacantes abiertas.');
        }

        try {
            $postulacion = DB::transaction(fn (): Postulacion => $this->crear($vacante, $candidato, $origen, $respuestas, $fuente));
        } catch (UniqueConstraintViolationException) {
            // Dos envíos simultáneos: el índice único (vacante_id, candidato_id) frenó al segundo.
            throw new OperacionNoPermitida($candidato->nombre.' ya postuló a '.$vacante->titulo.'.');
        }

        PostulacionCreada::dispatch($postulacion);

        return $postulacion;
    }

    /** @param  array<int, mixed>|null  $respuestas */
    private function crear(Vacante $vacante, Candidato $candidato, OrigenPostulacion $origen, ?array $respuestas, ?FuentePostulacion $fuente): Postulacion
    {
        // Se bloquea la fila de la vacante (como al mover una tarjeta): las postulaciones de una vacante se crean
        // de una en una, así no se repite el orden ni se postula a una vacante que se cerró un instante antes.
        $bloqueada = Vacante::sinFiltroDeEmpresa()->whereKey($vacante->id)->lockForUpdate()->first();

        if ($bloqueada === null || $bloqueada->estado !== EstadoVacante::Abierta) {
            throw new OperacionNoPermitida('Solo se puede postular a vacantes abiertas.');
        }

        $existe = Postulacion::sinFiltroDeEmpresa()
            ->where('vacante_id', $vacante->id)
            ->where('candidato_id', $candidato->id)
            ->exists();

        if ($existe) {
            throw new OperacionNoPermitida($candidato->nombre.' ya postuló a '.$vacante->titulo.'.');
        }

        // La nueva entra arriba de «Postulado» (orden 0): quien acaba de postular se ve primero en el tablero, aunque
        // la columna tenga cientos. Las demás bajan un lugar, en SQL y sin tocar su updated_at (como MoverPostulacion).
        DB::update(
            'UPDATE postulaciones SET orden = orden + 1 WHERE empresa_id = ? AND vacante_id = ? AND etapa = ?',
            [$vacante->empresa_id, $vacante->id, EtapaPostulacion::Postulado->value],
        );
        $orden = 0;

        $postulacion = new Postulacion([
            'vacante_id' => $vacante->id,
            'candidato_id' => $candidato->id,
            'cv_id' => $candidato->cvs()->orderByDesc('id')->value('id'),
            'etapa' => EtapaPostulacion::Postulado,
            'orden' => $orden,
            'etapa_cambiada_at' => now(),
            'origen' => $origen,
        ]);
        $postulacion->empresa_id = $vacante->empresa_id;
        $postulacion->fuente = $origen === OrigenPostulacion::Postulante ? $this->fuentePropia($vacante, $candidato) : $fuente;

        // Quien postula por su cuenta responde las preguntas vigentes (leídas de la fila bloqueada); el equipo, no.
        if ($origen === OrigenPostulacion::Postulante && ($filtro = PreguntasDeFiltro::responder($bloqueada->preguntas_filtro, $respuestas ?? [])) !== null) {
            $postulacion->respuestas_filtro = $filtro['respuestas'];
            $postulacion->cumple_filtro = $filtro['cumple'];
        }

        $postulacion->save();

        return $postulacion;
    }

    /** Quien postula por su cuenta llegó por una invitación de la empresa a esa vacante o por la bolsa de empleos. */
    private function fuentePropia(Vacante $vacante, Candidato $candidato): FuentePostulacion
    {
        $invitado = DB::table('invitaciones_a_postular')
            ->where('vacante_id', $vacante->id)
            ->where('candidato_id', $candidato->id)
            ->exists();

        return $invitado ? FuentePostulacion::Invitacion : FuentePostulacion::BolsaDeEmpleos;
    }
}
