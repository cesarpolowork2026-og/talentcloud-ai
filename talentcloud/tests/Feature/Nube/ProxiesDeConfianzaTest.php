<?php

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Route;

/*
 * Detrás del balanceador de Google y de Caddy, X-Forwarded-For llega como «lo que escribió el cliente, IP del cliente,
 * IP del balanceador, salto anterior». La IP debe ser la del cliente: los límites por IP (inicio de sesión, «olvidé mi
 * contraseña», registros) dependen de ella. Configuración de deploy/nube/app.env.example.
 */

const IP_DEL_BALANCEADOR = '34.120.5.5';

beforeEach(function () {
    Route::get('/_prueba-ip', fn () => response()->json(['ip' => request()->ip(), 'segura' => request()->isSecure()]));
});

afterEach(function () {
    TrustProxies::flushState();
});

function pedirDetrasDelBalanceador(mixed $test): array
{
    return $test->withServerVariables(['REMOTE_ADDR' => '169.254.1.1'])
        ->withHeaders([
            'X-Forwarded-For' => '1.1.1.1, 200.48.10.20, '.IP_DEL_BALANCEADOR.', 169.254.1.1',
            'X-Forwarded-Proto' => 'https',
        ])
        ->get('/_prueba-ip')
        ->json();
}

it('con el salto anterior y el balanceador de confianza, ve la IP del cliente y que es https', function () {
    TrustProxies::at(array_map('trim', explode(',', 'REMOTE_ADDR,'.IP_DEL_BALANCEADOR)));

    expect(pedirDetrasDelBalanceador($this))->toBe(['ip' => '200.48.10.20', 'segura' => true]);
});

it('con solo «*», todos tendrían la IP del balanceador (por eso no se usa en la nube)', function () {
    TrustProxies::at('*');

    expect(pedirDetrasDelBalanceador($this)['ip'])->toBe(IP_DEL_BALANCEADOR);
});
