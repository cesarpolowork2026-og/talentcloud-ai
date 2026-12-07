<?php

namespace App\Services\Entrevistas;

use App\DTO\CoberturaDeRequisitos;
use App\Enums\NivelCoincidencia;
use App\Enums\TipoRequisito;
use App\Matching\MatchResult;
use App\Matching\RequisitoMatch;
use App\Models\Postulacion;
use Illuminate\Support\Str;

/**
 * Preguntas para la entrevista a partir de lo que ya se analizó del CV frente a cada requisito (sin llamar a la IA):
 * primero lo obligatorio que el CV no muestra, luego lo dudoso y al final lo que conviene profundizar. Cada pregunta
 * dice por qué se sugiere. Son una guía: el entrevistador decide qué preguntar.
 */
class PreguntasSugeridas
{
    public const MAXIMO = 5;

    /**
     * @return list<array{competencia: string, pregunta: string, porque: string}>
     */
    public function para(Postulacion $postulacion, CoberturaDeRequisitos $cobertura): array
    {
        $resultados = [];

        if (is_array($postulacion->match_detalle)) {
            foreach (MatchResult::desdeArreglo($postulacion->match_detalle)->requisitos as $r) {
                $resultados[$r->requisitoId] = $r;
            }
        }

        $preguntas = [];

        foreach ($cobertura->items as $item) {
            $requisito = $item['requisito'];
            $competencia = (string) $requisito->competencia?->nombre;
            $obligatorio = $requisito->tipo === TipoRequisito::Obligatorio;
            $ia = $resultados[$requisito->id] ?? null;
            $nivel = $ia !== null ? $ia->nivel : ($item['cubierto'] ? NivelCoincidencia::Coincide : NivelCoincidencia::NoEncontrado);
            $evidencia = $ia instanceof RequisitoMatch ? $ia->evidencia : $item['fragmento'];

            [$prioridad, $pregunta, $porque] = match ($nivel) {
                NivelCoincidencia::NoEncontrado => [
                    $obligatorio ? 0 : 3,
                    "¿Qué experiencia tienes con {$competencia}? Cuéntanos un caso concreto.",
                    $obligatorio ? 'Es obligatorio y el CV no lo muestra.' : 'Es deseable y el CV no lo muestra.',
                ],
                NivelCoincidencia::Revisar => [
                    1,
                    $evidencia
                        ? 'En tu CV mencionas «'.rtrim(Str::limit($evidencia, 90), ' .;,:')."». ¿Qué hiciste exactamente con {$competencia} y con qué resultado?"
                        : "¿En qué proyectos has usado {$competencia} y cuál fue tu aporte?",
                    'La IA no está segura de que el CV lo cubra: confírmalo.',
                ],
                default => [
                    $obligatorio ? 2 : 4,
                    $requisito->anios_minimos
                        ? "La vacante pide {$requisito->anios_minimos} años con {$competencia}. ¿Cuánto tiempo lo has usado y en qué proyectos?"
                        : "Cuéntanos un problema difícil que resolviste con {$competencia}.",
                    'El CV lo muestra: profundiza para ver el nivel real.',
                ],
            };

            $preguntas[] = ['prioridad' => $prioridad, 'orden' => count($preguntas), 'competencia' => $competencia, 'pregunta' => $pregunta, 'porque' => $porque];
        }

        usort($preguntas, fn (array $a, array $b) => [$a['prioridad'], $a['orden']] <=> [$b['prioridad'], $b['orden']]);

        return array_map(
            fn (array $p) => ['competencia' => $p['competencia'], 'pregunta' => $p['pregunta'], 'porque' => $p['porque']],
            array_slice($preguntas, 0, self::MAXIMO),
        );
    }
}
