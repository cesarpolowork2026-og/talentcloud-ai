<?php

use App\Enums\EstadoEntrevista;
use App\Enums\EstadoEvaluacion;
use App\Enums\EtapaPostulacion;
use App\Enums\TipoActividad;
use App\Enums\TipoRequisito;
use App\Livewire\Dashboard\ActividadReciente;
use App\Livewire\Evaluaciones\Listado;
use App\Livewire\Postulaciones\Detalle;
use App\Models\Candidato;
use App\Models\Competencia;
use App\Models\Empresa;
use App\Models\Entrevista;
use App\Models\Evaluacion;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Actividad\RegistroDeActividad;
use Livewire\Livewire;

beforeEach(function () {
    $this->empresa = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
    $this->marta = User::factory()->deEmpresa($this->empresa)->reclutador()->create(['name' => 'Marta Solís']);
    $this->diego = User::factory()->deEmpresa($this->empresa)->reclutador()->create(['name' => 'Diego Ferro']);
    $this->cuenta = User::factory()->deEmpresa($this->empresa)->empresa()->create(['name' => 'Nora Gerente']);
    $this->vacante = Vacante::factory()->deEmpresa($this->empresa)->create(['titulo' => 'Desarrollador Backend']);
    $this->elena = Postulacion::factory()->paraVacante($this->vacante)->create([
        'candidato_id' => Candidato::factory()->create(['nombre' => 'Elena Ruiz'])->id,
        'etapa' => EtapaPostulacion::Entrevista,
    ]);

    // Marta entrevistó a Elena y aún no la evalúa; Diego ya la evaluó.
    Entrevista::factory()->create([
        'postulacion_id' => $this->elena->id, 'entrevistador_id' => $this->marta->id,
        'inicia_at' => now()->subDay(), 'estado' => EstadoEntrevista::Completada,
    ]);
    $this->deDiego = Evaluacion::factory()->create([
        'postulacion_id' => $this->elena->id, 'evaluador_id' => $this->diego->id,
        'estado' => EstadoEvaluacion::Rechazado, 'comentario' => 'No me convenció.',
    ]);
});

it('quien entrevistó no ve las evaluaciones ajenas hasta registrar la suya', function () {
    actuarComo($this->marta);

    $listado = Livewire::test(Listado::class)->assertSee('Hay 1 evaluación de tu equipo sobre personas que entrevistaste');
    expect($listado->viewData('filas')->pluck('id')->all())->toBe([]);
    Livewire::test(Listado::class)->call('verDetalle', $this->deDiego->id)->assertForbidden();
    Livewire::test(Detalle::class, ['postulacion' => $this->elena])
        ->assertSee('1 persona del equipo ya la evaluó')
        ->assertDontSee('No me convenció.');
    Livewire::test(Listado::class, ['vista' => 'comparar'])->set('vista', 'comparar')
        ->assertSee('Registra tu evaluación para ver la del equipo.');

    // Registra la suya y ya ve la de Diego.
    Livewire::test(Listado::class)->call('abrirFormulario', $this->elena->id)
        ->set('puntajes', ['conocimiento_tecnico' => '8', 'comunicacion' => '8', 'resolucion_de_problemas' => '8', 'ajuste_cultural' => '8'])
        ->set('estadoEvaluacion', 'aprobado')
        ->call('guardar')
        ->assertHasNoErrors();

    $listado = Livewire::test(Listado::class)->assertDontSee('sobre personas que entrevistaste');
    expect($listado->viewData('filas'))->toHaveCount(2);
    Livewire::test(Listado::class)->call('verDetalle', $this->deDiego->id)->assertSee('No me convenció.');
});

it('quien no entrevistó (la gerencia) ve todas las recomendaciones', function () {
    actuarComo($this->cuenta);

    $listado = Livewire::test(Listado::class)->assertDontSee('sobre personas que entrevistaste');
    expect($listado->viewData('filas')->pluck('id')->all())->toBe([$this->deDiego->id]);
    Livewire::test(Listado::class)->set('vista', 'comparar')->assertSee('No recomiendo')->assertSee('× 1', false);
});

it('la actividad reciente no adelanta la recomendación a quien aún debe opinar', function () {
    $diego = $this->diego;
    app(RegistroDeActividad::class)->registrar($this->empresa->id, TipoActividad::EvaluacionAprobada, 'Diego Ferro recomendó avanzar con Elena Ruiz.', $this->elena, $diego);

    actuarComo($this->marta);
    Livewire::test(ActividadReciente::class)->assertDontSee('recomendó avanzar con Elena Ruiz');

    actuarComo($this->cuenta);
    Livewire::test(ActividadReciente::class)->assertSee('recomendó avanzar con Elena Ruiz');
});

it('la recomendación se elige explícitamente, con opciones que se entienden', function () {
    actuarComo($this->marta);

    Livewire::test(Listado::class)->call('abrirFormulario', $this->elena->id)
        ->assertSee('Tu recomendación')
        ->assertSeeInOrder(['Recomiendo avanzar', 'Con dudas', 'No recomiendo', 'Sin decidir'])
        ->set('puntajes', ['conocimiento_tecnico' => '8', 'comunicacion' => '8', 'resolucion_de_problemas' => '8', 'ajuste_cultural' => '8'])
        ->call('guardar')
        ->assertHasErrors(['estadoEvaluacion'])
        ->assertSee('Elige tu recomendación.');
});

it('al evaluar recuerda los requisitos que la entrevista debía confirmar', function () {
    $docker = Competencia::factory()->create(['nombre' => 'Docker']);
    $laravel = Competencia::factory()->create(['nombre' => 'Laravel']);
    $rDocker = Requisito::factory()->create(['vacante_id' => $this->vacante->id, 'competencia_id' => $docker->id, 'tipo' => TipoRequisito::Obligatorio, 'orden' => 0]);
    $rLaravel = Requisito::factory()->create(['vacante_id' => $this->vacante->id, 'competencia_id' => $laravel->id, 'tipo' => TipoRequisito::Obligatorio, 'orden' => 1]);
    $detalle = ['version' => 1, 'score' => 50, 'motor' => 'http', 'resumen' => null, 'requisitos' => [
        ['requisito_id' => $rDocker->id, 'competencia' => 'Docker', 'porcentaje' => 0, 'nivel' => 'no_encontrado', 'evidencia' => null, 'motivo' => 'No aparece.'],
        ['requisito_id' => $rLaravel->id, 'competencia' => 'Laravel', 'porcentaje' => 100, 'nivel' => 'coincide', 'evidencia' => 'Laravel', 'motivo' => ''],
    ]];
    $this->elena->forceFill(['match_detalle' => $detalle])->saveQuietly();

    actuarComo($this->marta);

    Livewire::test(Listado::class)->call('abrirFormulario', $this->elena->id)
        ->assertSee('Requisitos que la entrevista debía confirmar')
        ->assertSee('Docker')
        ->assertDontSeeHtml('<li>Laravel');
});
