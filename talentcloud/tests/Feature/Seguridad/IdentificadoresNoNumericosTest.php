<?php

use App\Models\Empresa;
use App\Models\User;

/*
 * Una dirección con un identificador que no es número (/vacantes/crear, escrita a mano) es una página que no
 * existe: 404. Antes llegaba a PostgreSQL como id y el error de conversión respondía 500.
 */

it('responde 404 y no 500 cuando el identificador no es un número', function (string $ruta) {
    $reclutadora = User::factory()->deEmpresa(Empresa::factory()->create())->reclutador()->create();

    $this->actingAs($reclutadora)->get($ruta)->assertNotFound();
})->with([
    '/vacantes/crear',
    '/seleccion/nueva',
    '/vacantes/abc/kanban',
    '/postulaciones/xyz',
    '/matching/xyz',
    '/candidatos/nuevo',
    '/entrevistas/abc/calendario',
    '/cvs/abc/descargar',
    '/usuarios/abc/foto',
]);
