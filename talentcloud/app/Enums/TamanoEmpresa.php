<?php

namespace App\Enums;

/** Tamaño de la empresa por número de trabajadores (opcional): orienta a quien postula. */
enum TamanoEmpresa: string
{
    use EsEnumDeEstado;

    case Micro = 'micro';
    case Pequena = 'pequena';
    case Mediana = 'mediana';
    case Grande = 'grande';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Micro => '1 a 10 trabajadores',
            self::Pequena => '11 a 50 trabajadores',
            self::Mediana => '51 a 200 trabajadores',
            self::Grande => 'Más de 200 trabajadores',
        };
    }
}
