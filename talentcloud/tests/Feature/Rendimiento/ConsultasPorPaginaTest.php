<?php

use App\Models\User;
use App\Models\Vacante;
use App\Tenancy\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

/*
 * Presupuesto de consultas por página, con los datos de demostración. En la
 * nube cada consulta viaja por la red hasta Cloud SQL: una consulta dentro de
 * un bucle (N+1) que aquí apenas se nota allí sumaría decenas de milisegundos.
 * Si una página supera su presupuesto, revisar la carga de relaciones antes de
 * subirlo. (Las cifras no incluyen la sesión: en los tests va en memoria.)
 */

/**
 * Consultas de la petición: la segunda visita, como en uso normal (la primera
 * llena cachés, como la de roles, y su cifra dependería del orden de las páginas).
 * $preparar (sesión y usuario) queda fuera de la cuenta.
 *
 * @return array{0: int, 1: array<string, int>} consultas y las que se repiten
 */
function consultasDeLaPagina(Closure $preparar, Closure $peticion): array
{
    $preparar();
    $peticion();

    $preparar();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $peticion();
    DB::disableQueryLog();

    $consultas = array_column(DB::getQueryLog(), 'query');
    $repetidas = array_filter(array_count_values($consultas), fn (int $n) => $n > 1);

    return [count($consultas), $repetidas];
}

it('no supera el presupuesto de consultas de cada página', function () {
    $this->seed(DatabaseSeeder::class);

    $ids = app(TenantContext::class)->ejecutarGlobal(fn () => [
        'backend' => Vacante::where('titulo', 'Desarrollador Backend')->value('id'),
        'abierta' => Vacante::where('titulo', 'Desarrollador Frontend')->value('id'),
    ]);

    $presupuestos = [
        'invitado' => ['/empleos' => 5, "/empleos/{$ids['abierta']}" => 5],
        'marta@nimbus.com' => [
            // Dashboard del reclutador, «Mi día»: sus conteos, su agenda, las entrevistas por cerrar, sus evaluaciones y la
            // cola por revisar con sus relaciones, más las vacantes y la actividad (24 consultas fijas, ninguna por fila;
            // con entrevistas por cerrar suma las 3 relaciones de su lista, también fijas). Con la agenda vacía, +1: a quién
            // entrevistar (y sus 2 relaciones si hay sugerencias). +1: «Sin avances» (lista y total en una lectura, con
            // COUNT(*) OVER (); sus 2 relaciones solo si hay filas).
            '/dashboard' => 26, '/vacantes' => 7, '/candidatos' => 12,
            // Selección suma el análisis básico de las tarjetas: requisitos, sus competencias, los CV y las competencias
            // anotadas (4 consultas fijas para todo el tablero, no una por tarjeta). El ranking lee una página. +1: los
            // requisitos con su competencia para los chips de «Criterios» del recuadro de la IA (una lectura fija).
            "/seleccion/{$ids['backend']}" => 16, "/seleccion/{$ids['backend']}?vista=ranking" => 14,
            '/entrevistas' => 12, // + el resumen de la agenda (una lectura)
            '/evaluaciones' => 11,
        ],
        // Dashboard de gerencia: atención, ahorro, plan, actividad y el tiempo por etapa suman consultas fijas (ninguna por fila).
        // +1 (14-12-2026): las entrevistas del periodo (realizadas frente a programadas) y la carga por responsable,
        // una lectura agregada cada una; la del time to fill va en la misma consulta del tiempo hasta contratar.
        'admin@nimbus.com' => ['/dashboard' => 23],
        'admin@talentcloud.ai' => ['/dashboard' => 25, '/calidad-ia' => 9, '/candidatos' => 14],
        // Mis postulaciones: +2 por «Vacantes para ti» (sus encajes y las vacantes; el CV y las postulaciones van en subconsultas).
        // Detalle de una vacante: +1 por «te invitó a postular» (una lectura por id, solo si aún no postuló).
        // Mi CV (16-12-2026): competencias, encajes, vacantes abiertas y brechas; la tarjeta «Mi currículo» relee su CV (componente aparte).
        'marco@correo.com' => ['/postulante/postulaciones' => 12, "/postulante/vacantes/{$ids['abierta']}" => 12, '/postulante/mi-cv' => 10],
    ];

    $excedidas = [];
    foreach ($presupuestos as $quien => $paginas) {
        foreach ($paginas as $ruta => $maximo) {
            // Cada visita, como una petición real: sin la sesión de la anterior y con el usuario
            // recién leído (sus roles se cargan en la petición, no quedan de la visita anterior).
            $preparar = function () use ($quien) {
                $this->flushSession();
                $this->app['auth']->forgetGuards();
                if ($quien !== 'invitado') {
                    $this->actingAs(User::where('email', $quien)->firstOrFail());
                }
            };

            [$total, $repetidas] = consultasDeLaPagina($preparar, fn () => $this->get($ruta)->assertOk());

            if ($total > $maximo) {
                $excedidas[] = "{$quien} {$ruta}: {$total} consultas (máximo {$maximo}); repetidas: ".json_encode($repetidas);
            }
        }
    }

    expect($excedidas)->toBe([]);
});
