<?php

namespace App\Enums;

/**
 * Motivo (opcional) que la empresa elige al descartar y que el postulante ve como retroalimentación. Textos amables y
 * generales: nunca notas internas ni comparaciones con otras personas.
 */
enum MotivoDescarte: string
{
    case Requisitos = 'requisitos';
    case Experiencia = 'experiencia';
    case OtroPerfil = 'otro_perfil';
    case PuestoCubierto = 'puesto_cubierto';

    /** Lo que ve la empresa al elegirlo. */
    public function etiqueta(): string
    {
        return match ($this) {
            self::Requisitos => 'No cumple requisitos obligatorios',
            self::Experiencia => 'Le falta experiencia para el puesto',
            self::OtroPerfil => 'Seguimos con perfiles más cercanos',
            self::PuestoCubierto => 'El puesto ya se cubrió',
        };
    }

    /** Lo que lee el postulante. */
    public function paraElPostulante(): string
    {
        return match ($this) {
            self::Requisitos => 'La empresa buscaba algunos requisitos obligatorios que tu CV no muestra.',
            self::Experiencia => 'La empresa buscaba más experiencia para este puesto.',
            self::OtroPerfil => 'La empresa siguió con perfiles más cercanos a lo que buscaba.',
            self::PuestoCubierto => 'El puesto ya se cubrió.',
        };
    }

    /** @return array<string, string> */
    public static function opciones(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $m) => [$m->value => $m->etiqueta()])->all();
    }
}
