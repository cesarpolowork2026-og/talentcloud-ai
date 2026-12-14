<?php

namespace App\DTO;

use App\Enums\EtapaPostulacion;

/**
 * Lo que toca hacer ahora con una postulación, según reglas simples sobre su etapa, entrevistas y evaluaciones (no es IA:
 * por eso no lleva el sello violeta). Es una sugerencia con un atajo; la decisión es siempre de la persona.
 *
 * accion: 'mover' (con destino), 'programar', 'evaluar', 'cerrar_entrevista' o null (solo informa).
 */
final readonly class SiguientePaso
{
    public function __construct(
        public string $texto,
        public ?string $accion = null,
        public ?string $etiqueta = null,
        public ?EtapaPostulacion $destino = null,
    ) {}
}
