<?php

use App\DTO\NuevaVacanteData;
use App\Enums\EtapaPostulacion;
use App\Enums\Modalidad;
use App\Livewire\Vacantes\Detalle;
use App\Livewire\Vacantes\Listado;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Empresa;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Notifications\AvisoGeneral;
use App\Notifications\AvisoNuevaPostulacion;
use App\Services\Dashboard\MiDiaDelReclutadorService;
use App\Services\Postulaciones\PostularmeAVacante;
use App\Services\Vacantes\CrearVacante;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->nimbus = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
    $this->marta = User::factory()->deEmpresa($this->nimbus)->reclutador()->create(['name' => 'Marta Solís']);
    $this->diego = User::factory()->deEmpresa($this->nimbus)->reclutador()->create(['name' => 'Diego Ramos']);
    $this->backend = Vacante::factory()->deEmpresa($this->nimbus)->create(['titulo' => 'Desarrollador Backend']);
    $this->data = Vacante::factory()->deEmpresa($this->nimbus)->create(['titulo' => 'Data Analyst']);
});

it('quien crea la vacante queda como su responsable', function () {
    actuarComo($this->marta);

    $vacante = app(CrearVacante::class)->ejecutar($this->nimbus, new NuevaVacanteData(
        titulo: 'QA', ubicacion: null, modalidad: Modalidad::Remoto, competencias: ['Selenium'],
    ), $this->marta);

    expect($vacante->fresh()->responsable_id)->toBe($this->marta->id);
});

it('se cambia el responsable desde la vacante y se avisa a quien la recibe', function () {
    Notification::fake();
    actuarComo($this->marta);

    Livewire::test(Detalle::class, ['vacante' => $this->backend])
        ->assertSee('Responsable')
        ->set('responsableId', (string) $this->diego->id)
        ->assertHasNoErrors();

    expect($this->backend->fresh()->responsable_id)->toBe($this->diego->id);
    Notification::assertSentTo($this->diego, AvisoGeneral::class, fn (AvisoGeneral $a) => $a->texto === 'Marta Solís te asignó la vacante «Desarrollador Backend».');
});

it('no deja asignar a alguien de otra empresa ni a alguien desactivado', function () {
    $ajeno = User::factory()->deEmpresa(Empresa::factory()->create())->reclutador()->create();
    $inactivo = User::factory()->deEmpresa($this->nimbus)->reclutador()->create(['desactivado_at' => now()]);
    actuarComo($this->marta);

    foreach ([$ajeno, $inactivo] as $usuario) {
        Livewire::test(Detalle::class, ['vacante' => $this->backend])
            ->set('responsableId', (string) $usuario->id)
            ->assertHasErrors('responsable');
    }

    expect($this->backend->fresh()->responsable_id)->toBeNull();
});

it('la postulación nueva se avisa al responsable en lugar de a quien la creó', function () {
    Notification::fake();
    $this->backend->forceFill(['creada_por' => $this->marta->id, 'responsable_id' => $this->diego->id, 'estado' => 'abierta'])->save();
    $marco = User::factory()->postulante()->create(['name' => 'Marco Díaz']);
    $candidato = Candidato::factory()->conCuenta($marco)->create(['nombre' => 'Marco Díaz']);
    Cv::factory()->procesado()->create(['candidato_id' => $candidato->id]);

    app(PostularmeAVacante::class)->ejecutar($marco, $this->backend->id);

    Notification::assertSentTo($this->diego, AvisoNuevaPostulacion::class);
    Notification::assertNotSentTo($this->marta, AvisoNuevaPostulacion::class);
});

it('el listado muestra el responsable, cuántas hay por revisar y filtra «Solo las mías»', function () {
    $this->backend->forceFill(['responsable_id' => $this->marta->id])->save();
    $this->data->forceFill(['responsable_id' => $this->diego->id])->save();
    Postulacion::factory()->paraVacante($this->backend)->count(2)->create();
    actuarComo($this->marta);

    $listado = Livewire::test(Listado::class)
        ->assertSeeHtml('>Desarrollador Backend</button>')
        ->assertSee('Diego Ramos');

    expect($listado->viewData('filas')->firstWhere('id', $this->backend->id)->por_revisar_count)->toBe(2);

    $listado->set('soloMias', true)
        ->assertSeeHtml('>Desarrollador Backend</button>')
        ->assertDontSeeHtml('>Data Analyst</button>');
});

it('«Mi día» muestra la cola de las vacantes que lleva; sin vacantes, la de la empresa', function () {
    $this->backend->forceFill(['responsable_id' => $this->marta->id])->save();
    $this->data->forceFill(['responsable_id' => $this->diego->id])->save();
    Postulacion::factory()->paraVacante($this->backend)->create();
    Postulacion::factory()->paraVacante($this->data)->count(2)->create();
    $sinVacantes = User::factory()->deEmpresa($this->nimbus)->reclutador()->create();
    actuarComo($this->marta);

    $deMarta = app(MiDiaDelReclutadorService::class)->calcular($this->marta);
    $deOtro = app(MiDiaDelReclutadorService::class)->calcular($sinVacantes);

    expect($deMarta->soloMisVacantes)->toBeTrue()
        ->and($deMarta->totalPorRevisar)->toBe(1)
        ->and($deOtro->soloMisVacantes)->toBeFalse()
        ->and($deOtro->totalPorRevisar)->toBe(3);
});

it('«Por revisar» destaca solo si alguna espera más de 3 días', function () {
    $this->backend->forceFill(['responsable_id' => $this->marta->id])->save();
    $p = Postulacion::factory()->paraVacante($this->backend)->create();
    actuarComo($this->marta);

    expect(app(MiDiaDelReclutadorService::class)->calcular($this->marta)->porRevisarAtrasadas)->toBe(0);

    Postulacion::query()->whereKey($p->id)->update(['created_at' => now()->subDays(4)]);

    expect(app(MiDiaDelReclutadorService::class)->calcular($this->marta)->porRevisarAtrasadas)->toBe(1)
        ->and($p->fresh()->etapa)->toBe(EtapaPostulacion::Postulado);
});
