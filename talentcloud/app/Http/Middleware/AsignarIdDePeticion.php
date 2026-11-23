<?php

namespace App\Http\Middleware;

use App\Support\IdDePeticion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Da a cada petición su identificador (X-Request-Id) desde el principio: así aparece en todas sus líneas del
 * registro, viaja con los trabajos que despache y llega a los microservicios. Se devuelve en la respuesta.
 *
 * No acepta el que envíe el navegador: lo decide la aplicación (un valor ajeno no debe entrar en los registros).
 */
class AsignarIdDePeticion
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = IdDePeticion::actual();

        $respuesta = $next($request);
        $respuesta->headers->set(IdDePeticion::CABECERA, $id);

        return $respuesta;
    }
}
