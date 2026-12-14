<?php

namespace App\DTO;

/**
 * Datos de la ficha de candidato que el postulante edita en "Mi perfil" (null = vacío). La experiencia, la formación y
 * las competencias no están aquí a propósito: salen de su CV, que es lo que analiza el matching.
 */
final readonly class FichaDelPostulante
{
    public function __construct(
        public ?string $titular,
        public ?string $telefono,
        /** Se deja encontrar por las empresas («Buscar talento»); null = no tocar. */
        public ?bool $buscable = null,
        /** «Sobre mí»: unas líneas en sus palabras (las ven las empresas donde postula). */
        public ?string $sobreMi = null,
        public ?string $ciudad = null,
        /** LinkedIn o portafolio; solo http/https (se pinta con EnlaceExterno::seguro). */
        public ?string $enlaceProfesional = null,
    ) {}
}
