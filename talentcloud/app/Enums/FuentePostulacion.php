<?php

namespace App\Enums;

/**
 * De dónde vino una postulación. Las tres primeras se fijan solas (PostularCandidato); las demás las elige el equipo al
 * registrar a un candidato. Sin fuente (null) = el equipo no la indicó.
 */
enum FuentePostulacion: string
{
    case BolsaDeEmpleos = 'bolsa';
    case Invitacion = 'invitacion';
    case BaseDeCandidatos = 'base';
    case LinkedIn = 'linkedin';
    case Referido = 'referido';
    case PortalDeEmpleo = 'portal';
    case Feria = 'feria';
    case Otra = 'otra';

    public function etiqueta(): string
    {
        return match ($this) {
            self::BolsaDeEmpleos => 'Bolsa de empleos',
            self::Invitacion => 'Invitación desde TalentCloud',
            self::BaseDeCandidatos => 'Tu base de candidatos',
            self::LinkedIn => 'LinkedIn',
            self::Referido => 'Referido',
            self::PortalDeEmpleo => 'Otro portal de empleo',
            self::Feria => 'Feria o evento',
            self::Otra => 'Otra',
        };
    }

    /**
     * Las que el equipo elige al registrar a alguien (las automáticas no se eligen).
     *
     * @return array<string, string>
     */
    public static function opcionesManuales(): array
    {
        $manuales = [self::LinkedIn, self::Referido, self::PortalDeEmpleo, self::Feria, self::Otra];

        return array_combine(
            array_map(fn (self $f) => $f->value, $manuales),
            array_map(fn (self $f) => $f->etiqueta(), $manuales),
        );
    }
}
