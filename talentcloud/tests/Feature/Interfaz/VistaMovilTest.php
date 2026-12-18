<?php

use App\Enums\EstadoVacante;
use App\Livewire\Postulaciones\Detalle;
use App\Models\Empresa;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

/*
 * Revisión en 375 px del 18-12-2026: lo que en una sola columna quedaba lejos o se partía mal. El orden visual lo da
 * el CSS (order, display: contents), así que se fija aquí el marcado que lo produce.
 */

it('en la ficha de la postulación, la etapa va primero y las notas y el historial después de la persona', function () {
    $empresa = Empresa::factory()->create();
    $reclutador = User::factory()->deEmpresa($empresa)->reclutador()->create();
    $postulacion = Postulacion::factory()->paraVacante(Vacante::factory()->deEmpresa($empresa)->create())->create();
    actuarComo($reclutador);

    $html = Livewire::test(Detalle::class, ['postulacion' => $postulacion])->html();

    // El panel deja de ser un bloque en móvil para que sus tarjetas se repartan alrededor de la columna principal.
    expect($html)->toContain('<aside class="contents lg:order-none lg:grid')
        ->and(preg_match('/class="[^"]*order-first[^"]*"[^>]*>(?:\s*<!--.*?-->)*\s*<div class="card-kicker">Etapa/', $html))->toBe(1);

    foreach (['Currículum', 'Entrevistas', 'Historial'] as $tarjeta) {
        expect(preg_match('/class="[^"]*order-last lg:order-none[^"]*"[^>]*>(?:\s*<!--.*?-->)*\s*<div class="card-kicker">'.$tarjeta.'/', $html))
            ->toBe(1, "«{$tarjeta}» debe ir después de la persona en móvil");
    }
});

it('la ficha pública de una vacante lleva un atajo a «Postular» arriba (solo en una columna)', function () {
    $vacante = Vacante::factory()->deEmpresa(Empresa::factory()->create())->create(['estado' => EstadoVacante::Abierta]);

    $this->get(route('empleos.show', $vacante->id))
        ->assertOk()
        ->assertSeeHtml('href="#postular"')
        ->assertSeeHtml('id="postular"');
});

it('un nombre de archivo largo se corta tras «_» o antes de la extensión, no a mitad de palabra', function () {
    expect(Blade::render('<x-ui.nombre-archivo nombre="CV_Marco_Diaz.docx" />'))->toBe('CV_<wbr>Marco_<wbr>Diaz<wbr>.docx<wbr>')
        ->and(Blade::render('<x-ui.nombre-archivo nombre="<b>x</b>.pdf" />'))->toContain('&lt;b&gt;');
});
