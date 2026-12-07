<?php

namespace App\Services\Vacantes;

use App\Models\Vacante;

/**
 * Preguntas de filtro de una vacante: hasta MAXIMO preguntas de sí o no, cada una con la respuesta que la empresa
 * espera. Al postular, la persona las responde; la empresa ve quién cumple. Orienta: nunca descarta sola.
 */
class PreguntasDeFiltro
{
    public const MAXIMO = 3;

    public const LARGO_MAXIMO = 160;

    /**
     * @param  array<int, array<string, mixed>>  $preguntas
     */
    public function guardar(Vacante $vacante, array $preguntas): Vacante
    {
        $limpias = array_values(array_filter(array_map(
            fn (array $p) => ['texto' => trim((string) ($p['texto'] ?? '')), 'esperada' => (bool) ($p['esperada'] ?? true)],
            $preguntas,
        ), fn (array $p) => $p['texto'] !== ''));

        if (count($limpias) > self::MAXIMO) {
            throw new OperacionNoPermitida('Puedes agregar hasta '.self::MAXIMO.' preguntas.', 'preguntas');
        }

        foreach ($limpias as $p) {
            if (mb_strlen($p['texto']) > self::LARGO_MAXIMO) {
                throw new OperacionNoPermitida('Cada pregunta puede tener hasta '.self::LARGO_MAXIMO.' caracteres.', 'preguntas');
            }
        }

        $vacante->forceFill(['preguntas_filtro' => $limpias === [] ? null : $limpias])->save();

        return $vacante;
    }

    /**
     * Valida las respuestas contra las preguntas vigentes y devuelve la copia que se guarda en la postulación.
     *
     * @param  array<int, array<string, mixed>>|null  $preguntas  (de la vacante)
     * @param  array<int, mixed>  $respuestas  índice => true/false
     * @return array{respuestas: list<array{texto: string, esperada: bool, respuesta: bool}>, cumple: bool}|null
     */
    public static function responder(?array $preguntas, array $respuestas): ?array
    {
        if ($preguntas === null || $preguntas === []) {
            return null;
        }

        $copia = [];

        foreach (array_values($preguntas) as $i => $p) {
            $valor = $respuestas[$i] ?? null;

            if (! is_bool($valor) && ! in_array($valor, ['si', 'no', '1', '0', 1, 0], true)) {
                throw new OperacionNoPermitida('Responde todas las preguntas de la vacante antes de postular.', 'respuestas');
            }

            $respuesta = in_array($valor, [true, 'si', '1', 1], true);
            $copia[] = ['texto' => (string) $p['texto'], 'esperada' => (bool) $p['esperada'], 'respuesta' => $respuesta];
        }

        return [
            'respuestas' => $copia,
            'cumple' => collect($copia)->every(fn (array $r) => $r['respuesta'] === $r['esperada']),
        ];
    }
}
