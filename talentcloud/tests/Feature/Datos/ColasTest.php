<?php

use Symfony\Component\Finder\Finder;

/*
 * La cola de la base da un trabajo por perdido pasado `retry_after` y lo entrega otra vez. Si un trabajo puede durar
 * más (su `timeout`), se ejecutaría dos veces a la vez: avisos repetidos o el doble de llamadas a la IA.
 */

it('retry_after de la cola supera el timeout de todos los trabajos', function () {
    $retryAfter = (int) config('queue.connections.database.retry_after');
    $largos = [];

    foreach (Finder::create()->files()->in(app_path('Jobs'))->name('*.php') as $archivo) {
        $clase = 'App\\Jobs\\'.str_replace(['/', '.php'], ['\\', ''], $archivo->getRelativePathname());
        $timeout = (new ReflectionClass($clase))->getDefaultProperties()['timeout'] ?? null;

        if (is_int($timeout) && $timeout >= $retryAfter) {
            $largos[] = "{$clase} ({$timeout} s)";
        }
    }

    expect($largos)->toBe([], "retry_after es {$retryAfter} s");
});
