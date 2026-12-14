<?php

use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Enums\FuentePostulacion;
use App\Livewire\Candidatos\Listado;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Empresa;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Dashboard\EmbudoDeSeleccion;
use App\Services\Postulaciones\PostularmeAVacante;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->nimbus = Empresa::factory()->create();
    $this->marta = User::factory()->deEmpresa($this->nimbus)->reclutador()->create();
    $this->backend = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create(['titulo' => 'Desarrollador Backend']);
});

it('el equipo indica de dónde viene al registrar a un candidato', function () {
    actuarComo($this->marta);

    Livewire::test(Listado::class)
        ->call('abrirFormulario')
        ->assertSee('¿De dónde viene? (opcional)')
        ->set('nombre', 'Lucía Paredes')
        ->set('vacanteId', (string) $this->backend->id)
        ->set('fuente', 'referido')
        ->set('autorizado', true)
        ->call('registrar')
        ->assertHasNoErrors();

    expect(Postulacion::query()->sole()->fuente)->toBe(FuentePostulacion::Referido);
});

it('no acepta una fuente automática ni inventada en el formulario', function () {
    actuarComo($this->marta);

    Livewire::test(Listado::class)
        ->call('abrirFormulario')
        ->set('nombre', 'Lucía Paredes')
        ->set('vacanteId', (string) $this->backend->id)
        ->set('fuente', 'bolsa')
        ->set('autorizado', true)
        ->call('registrar')
        ->assertHasErrors('fuente');
});

it('quien postula por su cuenta llega de la bolsa de empleos, o de una invitación si la empresa lo invitó', function () {
    $postular = function (bool $invitado) {
        $usuario = User::factory()->postulante()->create();
        $candidato = Candidato::factory()->conCuenta($usuario)->create();
        Cv::factory()->procesado()->create(['candidato_id' => $candidato->id]);
        if ($invitado) {
            DB::table('invitaciones_a_postular')->insert(['empresa_id' => $this->nimbus->id, 'vacante_id' => $this->backend->id, 'candidato_id' => $candidato->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return app(PostularmeAVacante::class)->ejecutar($usuario, $this->backend->id);
    };

    expect($postular(false)->fuente)->toBe(FuentePostulacion::BolsaDeEmpleos)
        ->and($postular(true)->fuente)->toBe(FuentePostulacion::Invitacion);
});

it('el panel compara las fuentes por postulaciones, entrevistas y contratados', function () {
    actuarComo($this->marta);
    $linkedin = Postulacion::factory()->paraVacante($this->backend)->count(2)->create(['fuente' => FuentePostulacion::LinkedIn]);
    Postulacion::factory()->paraVacante($this->backend)->create(['fuente' => null]);
    $p = $linkedin->first();
    $p->etapa = EtapaPostulacion::Entrevista;
    $p->save();

    $fuentes = collect(app(EmbudoDeSeleccion::class)->calcular(dias: 30)->porFuente);

    expect($fuentes->first())->toBe(['fuente' => FuentePostulacion::LinkedIn, 'total' => 2, 'entrevistas' => 1, 'contratados' => 0])
        ->and($fuentes->last()['fuente'])->toBeNull();
});
