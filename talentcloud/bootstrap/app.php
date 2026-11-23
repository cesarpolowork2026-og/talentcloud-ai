<?php

use App\Http\Middleware\AsignarIdDePeticion;
use App\Http\Middleware\CabecerasDeSeguridad;
use App\Support\Navegacion;
use App\Tenancy\EstablecerContextoTenant;
use App\Tenancy\VerificarAcceso;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Cabeceras de seguridad en todas las respuestas, también las de error.
        $middleware->append(CabecerasDeSeguridad::class);
        // Identificador de la operación (X-Request-Id) para seguirla en los registros de los microservicios.
        $middleware->prepend(AsignarIdDePeticion::class);

        // En el grupo web (tras la sesión), así también cubren las peticiones de Livewire:
        // primero se expulsa a los usuarios de empresas suspendidas, luego se fija el tenant.
        $middleware->web(append: [
            VerificarAcceso::class,
            EstablecerContextoTenant::class,
        ]);

        // El contexto debe fijarse antes del route model binding; si no, los
        // modelos de la URL se resolverían sin empresa y darían 404.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: VerificarAcceso::class,
        );
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EstablecerContextoTenant::class,
        );
        // Y el rol también: un rol sin acceso recibe 403 aunque el modelo no sea de su empresa.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: RoleMiddleware::class,
        );

        // Los proxies de confianza (TRUSTED_PROXIES) se configuran en AppServiceProvider, desde config.

        // Cambiar o recuperar la contraseña cierra las demás sesiones abiertas de la cuenta (la actual se
        // conserva): quien la tuviera robada pierde el acceso.
        $middleware->authenticateSessions();

        // Con sesión iniciada, /, /login y el registro llevan a la pantalla de inicio del rol
        // (el postulante no tiene dashboard: por defecto recibiría un 403).
        $middleware->redirectUsersTo(fn (Request $request) => Navegacion::rutaInicio($request->user()));

        $middleware->alias([
            'rol' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // /api/* siempre responde JSON, también en los errores (404, 429, 500), nunca una página HTML.
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson());
    })->create();
