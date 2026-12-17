<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * RUC de SUNAT: 11 dígitos, con un prefijo de contribuyente válido (10 persona natural; 15, 16, 17 casos especiales;
 * 20 persona jurídica) y el dígito verificador correcto (módulo 11 con los pesos 5 4 3 2 7 6 5 4 3 2).
 * No consulta a SUNAT: solo evita errores de tipeo.
 */
class RucPeruano implements ValidationRule
{
    private const PESOS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::esValido((string) $value)) {
            $fail('El RUC no es válido: revisa los 11 dígitos.');
        }
    }

    public static function esValido(string $ruc): bool
    {
        if (preg_match('/^(10|15|16|17|20)\d{9}$/', $ruc) !== 1) {
            return false;
        }

        $suma = 0;
        foreach (self::PESOS as $i => $peso) {
            $suma += (int) $ruc[$i] * $peso;
        }

        $digito = (11 - $suma % 11) % 10;

        return $digito === (int) $ruc[10];
    }
}
