<?php

namespace App\Support;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Identificador de una operación (cabecera X-Request-Id) para seguirla entre la aplicación y los microservicios.
 *
 * Se guarda en el Context de Laravel: aparece en cada línea de `storage/logs/laravel.log` y viaja con los trabajos
 * en cola. Así, subir un CV, leerlo, analizarlo y calcular el matching comparten un mismo identificador, que los
 * microservicios escriben también en sus registros (`[peticion=…]`).
 */
class IdDePeticion
{
    public const CABECERA = 'X-Request-Id';

    public const CLAVE = 'peticion_id';

    public static function actual(): string
    {
        $actual = Context::get(self::CLAVE);

        if (is_string($actual) && $actual !== '') {
            return $actual;
        }

        $nuevo = (string) Str::uuid();
        Context::add(self::CLAVE, $nuevo);

        return $nuevo;
    }
}
