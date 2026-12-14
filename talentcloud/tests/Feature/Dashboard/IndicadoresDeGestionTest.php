<?php

use App\Enums\EstadoEntrevista;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Models\Empresa;
use App\Models\Entrevista;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Dashboard\CargaPorResponsable;
use App\Services\Dashboard\EmbudoDeSeleccion;

beforeEach(function () {
    $this->nimbus = Empresa::factory()->create();
    $this->marta = User::factory()->deEmpresa($this->nimbus)->reclutador()->create(['name' => 'Marta Solís']);
    actuarComo($this->marta);
});

it('mide el tiempo para cubrir una vacante desde su publicación hasta la primera contratación', function () {
    $vacante = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create(['publicada_at' => now()->subDays(20)]);
    $p = Postulacion::factory()->paraVacante($vacante)->create(['created_at' => now()->subDays(15)]);
    $p->etapa = EtapaPostulacion::Contratado;
    $p->save();

    $embudo = app(EmbudoDeSeleccion::class)->calcular(dias: 30);

    expect($embudo->vacantesCubiertas)->toBe(1)
        ->and($embudo->diasParaCubrir)->toEqualWithDelta(20.0, 0.1)
        ->and($embudo->diasHastaContratar)->toEqualWithDelta(15.0, 0.1);
});

it('compara las entrevistas realizadas con las programadas que ya pasaron, y calcula el abandono', function () {
    $vacante = Vacante::factory()->deEmpresa($this->nimbus)->create();
    $postulaciones = Postulacion::factory()->paraVacante($vacante)->count(4)->create();
    $postulaciones->first()->forceFill(['retirada_at' => now()])->save();
    foreach ([EstadoEntrevista::Completada, EstadoEntrevista::Completada, EstadoEntrevista::Cancelada, EstadoEntrevista::Pendiente] as $i => $estado) {
        Entrevista::factory()->create(['postulacion_id' => $postulaciones[$i]->id, 'entrevistador_id' => $this->marta->id, 'inicia_at' => now()->subDays(2)->addHours($i), 'estado' => $estado]);
    }
    // Una futura no cuenta.
    Entrevista::factory()->create(['postulacion_id' => $postulaciones[3]->id, 'entrevistador_id' => $this->marta->id, 'inicia_at' => now()->addDay(), 'estado' => EstadoEntrevista::Pendiente]);

    $embudo = app(EmbudoDeSeleccion::class)->calcular(dias: 30);

    expect($embudo->entrevistas)->toBe(['programadas' => 4, 'realizadas' => 2, 'canceladas' => 1])
        ->and($embudo->tasaDeAbandono())->toBe(25);
});

it('reparte la carga por responsable con las vacantes activas y sus postulaciones en curso', function () {
    $diego = User::factory()->deEmpresa($this->nimbus)->reclutador()->create(['name' => 'Diego Ramos']);
    $deMarta = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create();
    $deMarta->forceFill(['responsable_id' => $this->marta->id])->save();
    $deDiego = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create();
    $deDiego->forceFill(['responsable_id' => $diego->id])->save();
    Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Cerrada)->create()->forceFill(['responsable_id' => $diego->id])->save();
    Postulacion::factory()->paraVacante($deMarta)->count(3)->create();
    Postulacion::factory()->paraVacante($deMarta)->enEtapa(EtapaPostulacion::Descartado)->create();

    expect(app(CargaPorResponsable::class)->calcular())->toBe([
        ['nombre' => 'Marta Solís', 'vacantes' => 1, 'en_curso' => 3],
        ['nombre' => 'Diego Ramos', 'vacantes' => 1, 'en_curso' => 0],
    ]);
});
