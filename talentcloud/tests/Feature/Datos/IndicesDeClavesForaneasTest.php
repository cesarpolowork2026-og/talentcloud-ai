<?php

use Illuminate\Support\Facades\DB;

/*
 * Toda clave foránea necesita un índice que empiece por una de sus columnas: PostgreSQL no lo crea solo, y sin él
 * cada borrado del padre (ON DELETE) y cada búsqueda por esa relación recorre la tabla hija entera.
 * Para una clave compuesta (empresa_id, x) basta un índice que empiece por x: es la columna selectiva.
 */

/** Tablas de paquetes con su propio esquema (spatie): pequeñas y fuera de nuestro control. */
const TABLAS_DE_PAQUETES = ['role_has_permissions'];

it('toda clave foránea tiene un índice que empieza por una de sus columnas', function () {
    $sinIndice = collect(DB::select(<<<'SQL'
        SELECT c.conrelid::regclass::text AS tabla, c.conname AS restriccion
        FROM pg_constraint c
        JOIN pg_namespace n ON n.oid = c.connamespace AND n.nspname = 'public'
        WHERE c.contype = 'f'
          AND NOT EXISTS (
              SELECT 1 FROM pg_index i
              WHERE i.indrelid = c.conrelid AND i.indkey[0] = ANY (c.conkey)
          )
        ORDER BY 1, 2
    SQL))
        ->reject(fn ($fila) => in_array($fila->tabla, TABLAS_DE_PAQUETES, true))
        ->map(fn ($fila) => "{$fila->tabla}: {$fila->restriccion}")
        ->values()
        ->all();

    expect($sinIndice)->toBe([]);
});
