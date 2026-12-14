<?php

namespace App\Services\Postulaciones;

use App\DTO\SiguientePaso;
use App\Enums\EstadoEntrevista;
use App\Enums\EtapaPostulacion;
use App\Models\Entrevista;
use App\Models\Postulacion;
use App\Support\Formato;
use Illuminate\Support\Collection;

/**
 * El siguiente paso de una postulación en curso: el que destraba el proceso. Reglas fijas y explicables (no IA), en el
 * mismo orden en que un equipo de selección revisaría el caso. Lee las entrevistas y evaluaciones ya cargadas: no hace
 * consultas. Sin paso (contratada, descartada o retirada) devuelve null.
 */
class SiguientePasoDeLaPostulacion
{
    /**
     * @param  Collection<int, Entrevista>  $entrevistas
     * @param  bool  $puedeEvaluar  si quien mira puede registrar su evaluación ahora (GuardarEvaluacion::verificarEvaluable)
     */
    public function para(Postulacion $postulacion, Collection $entrevistas, int $evaluaciones, bool $puedeEvaluar): ?SiguientePaso
    {
        if ($postulacion->estaRetirada() || in_array($postulacion->etapa, [EtapaPostulacion::Contratado, EtapaPostulacion::Descartado], true)) {
            return null;
        }

        $activas = $entrevistas->filter(fn (Entrevista $e) => in_array($e->estado, [EstadoEntrevista::Pendiente, EstadoEntrevista::Confirmada], true));

        // Una entrevista que ya terminó y sigue abierta bloquea evaluar y avanzar: es lo primero.
        $porCerrar = $activas->first(fn (Entrevista $e) => $e->inicia_at->copy()->addMinutes((int) $e->duracion_min)->isPast());
        if ($porCerrar !== null) {
            return new SiguientePaso(
                'La entrevista del '.Formato::fechaHora($porCerrar->inicia_at).' ya pasó: márcala como realizada (o cancélala) para poder evaluar.',
                'cerrar_entrevista',
                'Cerrar la entrevista',
            );
        }

        $proxima = $activas->sortBy('inicia_at')->first();
        if ($proxima !== null) {
            return new SiguientePaso('Entrevista el '.Formato::fechaHora($proxima->inicia_at).'. Prepárala con las preguntas sugeridas.');
        }

        $realizadas = $entrevistas->where('estado', EstadoEntrevista::Completada)->count();

        if ($puedeEvaluar) {
            return new SiguientePaso('La entrevista ya se realizó: registra tu evaluación.', 'evaluar', 'Evaluar');
        }

        return match ($postulacion->etapa) {
            EtapaPostulacion::Postulado => new SiguientePaso(
                'Revisa su CV y los requisitos. Si te interesa, pásala a «En revisión».',
                'mover', 'Pasar a En revisión', EtapaPostulacion::EnRevision,
            ),
            EtapaPostulacion::EnRevision => new SiguientePaso('Si quieres conocerla, programa una entrevista.', 'programar', 'Programar entrevista'),
            EtapaPostulacion::Entrevista => $realizadas === 0
                ? new SiguientePaso('Está en «Entrevista» pero no tiene una programada.', 'programar', 'Programar entrevista')
                : new SiguientePaso(
                    $evaluaciones > 0 ? 'Ya tiene entrevista y evaluación: decide si le haces una oferta.' : 'Ya tiene entrevista: decide si le haces una oferta.',
                    'mover', 'Pasar a Oferta', EtapaPostulacion::Oferta,
                ),
            EtapaPostulacion::Oferta => new SiguientePaso('Tiene una oferta: cuando responda, regístralo.', 'mover', 'Registrar la contratación', EtapaPostulacion::Contratado),
        };
    }
}
