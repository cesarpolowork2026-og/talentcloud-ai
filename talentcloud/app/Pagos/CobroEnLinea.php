<?php

namespace App\Pagos;

/**
 * ¿Se cobran los planes en línea? Sin pasarela configurada (PAGOS_PASARELA),
 * la empresa solicita el plan y el admin SaaS lo aplica a mano.
 */
final class CobroEnLinea
{
    public static function habilitado(): bool
    {
        return config('talentcloud.pagos.pasarela') !== null;
    }

    /** Con claves de prueba de Stripe el pago recorre todo el flujo, pero no mueve dinero: la pantalla lo avisa. */
    public static function esDePrueba(): bool
    {
        return config('talentcloud.pagos.pasarela') === 'stripe'
            && preg_match('/^(sk|rk)_test_/', (string) config('talentcloud.pagos.stripe.clave_secreta')) === 1;
    }
}
