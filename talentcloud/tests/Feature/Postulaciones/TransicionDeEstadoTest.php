<?php

use App\DTO\ReprogramacionData;
use App\Enums\EstadoDeMiPostulacion;
use App\Enums\EstadoEntrevista;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Enums\ModalidadEntrevista;
use App\Enums\MotivoDescarte;
use App\Enums\OrigenPostulacion;
use App\Jobs\AvisarEstadoDePostulacion;
use App\Livewire\Entrevistas\Listado;
use App\Livewire\Postulaciones\Detalle;
use App\Livewire\Postulante\MisPostulaciones;
use App\Livewire\Seleccion\Central;
use App\Models\Candidato;
use App\Models\Empresa;
use App\Models\Entrevista;
use App\Models\Evaluacion;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Avisos\AvisoAlCandidato;
use App\Services\Entrevistas\ReprogramarEntrevista;
use App\Services\Postulaciones\MoverPostulacion;
use App\Support\Formato;
use App\Support\LoQueVeElCandidato;
use App\Support\RecorridoDelPostulante;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/*
 * El cambio de etapa visto desde los dos lados: lo que el candidato sabe (y cuándo se le avisa), «Deshacer» mientras
 * el aviso no sale, el «Siguiente» del postulante según su entrevista y lo que dice cada tarjeta del tablero.
 */

beforeEach(function () {
    config(['talentcloud.avisos.demora_minutos' => 10]);

    app(TenantContext::class)->ejecutarGlobal(function () {
        $this->nimbus = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
        $this->marta = User::factory()->deEmpresa($this->nimbus)->reclutador()->create(['name' => 'Marta Solís']);
        $this->vacante = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create(['titulo' => 'Analista de Datos']);
    });

    $this->renzo = User::factory()->postulante()->create(['name' => 'Renzo Paredes']);
    $this->candidato = Candidato::factory()->create(['nombre' => 'Renzo Paredes', 'user_id' => $this->renzo->id]);

    $this->postulacion = app(TenantContext::class)->ejecutarGlobal(fn () => Postulacion::factory()->create([
        'vacante_id' => $this->vacante->id,
        'candidato_id' => $this->candidato->id,
        'etapa' => EtapaPostulacion::Postulado,
        'origen' => OrigenPostulacion::Postulante,
    ]));
});

function entrevistaDeTransicion(object $prueba, EstadoEntrevista $estado, string $inicio): Entrevista
{
    return app(TenantContext::class)->ejecutarGlobal(fn () => Entrevista::factory()->create([
        'postulacion_id' => $prueba->postulacion->id,
        'entrevistador_id' => $prueba->marta->id,
        'inicia_at' => $inicio,
        'duracion_min' => 45,
        'estado' => $estado,
    ]));
}

it('el «Siguiente» de la etapa Entrevista depende de la entrevista: por realizar, ya pasada, cancelada o sin programar', function () {
    $estado = EstadoDeMiPostulacion::Entrevista;
    $con = fn (EstadoEntrevista $e, string $inicio) => [new Entrevista(['estado' => $e, 'inicia_at' => $inicio, 'duracion_min' => 45])];

    expect($estado->siguientePaso($con(EstadoEntrevista::Confirmada, now()->addDay()->toDateTimeString())))->toContain('prepara tu entrevista')
        ->and($estado->siguientePaso($con(EstadoEntrevista::Completada, now()->subDay()->toDateTimeString())))->toContain('ya pasó; la empresa está evaluando')
        // Pasó la hora y la empresa aún no la registró: para el postulante, ya pasó.
        ->and($estado->siguientePaso($con(EstadoEntrevista::Confirmada, now()->subHours(3)->toDateTimeString())))->toContain('ya pasó')
        ->and($estado->siguientePaso($con(EstadoEntrevista::Cancelada, now()->addDay()->toDateTimeString())))->toContain('se canceló')
        ->and($estado->siguientePaso())->toContain('la empresa programará tu entrevista');
});

it('Mis postulaciones muestra el «Siguiente» real tras la entrevista y cuándo cambió por última vez', function () {
    $this->postulacion->forceFill(['etapa' => EtapaPostulacion::Entrevista, 'etapa_cambiada_at' => now()->subDays(3)])->saveQuietly();
    entrevistaDeTransicion($this, EstadoEntrevista::Completada, now()->subDays(2)->toDateTimeString());

    actuarComo($this->renzo);
    Livewire::test(MisPostulaciones::class)
        ->assertSee('Siguiente: tu entrevista ya pasó; la empresa está evaluando', false)
        ->assertDontSee('prepara tu entrevista')
        ->assertSee('Actualizado hace 3 días');
});

it('la ficha dice qué ve el candidato y si el aviso aún está por salir', function () {
    Queue::fake();
    $this->travelTo(now()->setTime(13, 0));
    actuarComo($this->marta);

    // Postuló por su cuenta: no hay nada que avisarle.
    expect(LoQueVeElCandidato::de($this->postulacion->fresh())->textoDelAviso())->toBe('Postuló por su cuenta: no hace falta avisarle.');

    Livewire::test(Detalle::class, ['postulacion' => $this->postulacion])
        ->set('etapaDestino', EtapaPostulacion::EnRevision->value)
        ->call('moverA')
        ->assertSee('Renzo Paredes')
        ->assertSee('pasó a «En revisión»', false)
        ->assertSee('Se le avisará hacia las 13:10.')
        ->assertSee('Deshacer');

    // Cuando sale el aviso, ya está avisado.
    (new AvisarEstadoDePostulacion($this->nimbus->id, $this->postulacion->id))->handle(app(AvisoAlCandidato::class));
    expect(LoQueVeElCandidato::de($this->postulacion->fresh())->textoDelAviso())->toBe('Ya se le avisó.')
        ->and(LoQueVeElCandidato::de($this->postulacion->fresh())->estado)->toBe(EstadoDeMiPostulacion::EnRevision);
});

it('deshacer a tiempo devuelve la postulación y el candidato no recibe ningún aviso', function () {
    Queue::fake();
    actuarComo($this->marta);

    Livewire::test(Central::class, ['vacante' => $this->vacante])
        ->call('mover', $this->postulacion->id, EtapaPostulacion::Entrevista->value, 0)
        ->assertSee('pasó a «Entrevista»', false)
        ->call('deshacerMovimiento')
        ->assertSet('ultimoMovimiento', null)
        ->assertDontSee('pasó a «Entrevista»', false);

    expect($this->postulacion->fresh()->etapa)->toBe(EtapaPostulacion::Postulado);

    // Los avisos programados salen después: releen la postulación y no hay nada nuevo que contar.
    (new AvisarEstadoDePostulacion($this->nimbus->id, $this->postulacion->id))->handle(app(AvisoAlCandidato::class));
    expect($this->renzo->notifications()->count())->toBe(0);
});

it('no deshace si otra persona ya la movió, ni pasado el plazo del aviso', function () {
    Queue::fake();
    actuarComo($this->marta);

    $tablero = Livewire::test(Central::class, ['vacante' => $this->vacante])
        ->call('mover', $this->postulacion->id, EtapaPostulacion::EnRevision->value, 0);

    $otra = $this->postulacion->fresh();
    $otra->etapa = EtapaPostulacion::Entrevista;
    $otra->save();

    $tablero->call('deshacerMovimiento')->assertHasErrors('tablero');
    expect($this->postulacion->fresh()->etapa)->toBe(EtapaPostulacion::Entrevista);

    $tablero->call('mover', $this->postulacion->id, EtapaPostulacion::Oferta->value, 0);
    $tablero->call('mover', $this->postulacion->id, EtapaPostulacion::EnRevision->value, 0)->assertSee('Deshacer');
    $this->travel(11)->minutes();
    $tablero->call('deshacerMovimiento');
    expect($this->postulacion->fresh()->etapa)->toBe(EtapaPostulacion::EnRevision);
});

it('deshacer un descarte lo saca de Descartado y borra el motivo', function () {
    Queue::fake();
    actuarComo($this->marta);

    Livewire::test(Detalle::class, ['postulacion' => $this->postulacion])
        ->set('motivoDescarte', MotivoDescarte::cases()[0]->value)
        ->call('descartar')
        ->assertSee('pasó a «Descartado»', false)
        ->call('deshacerMovimiento');

    $postulacion = $this->postulacion->fresh();
    expect($postulacion->etapa)->toBe(EtapaPostulacion::Postulado)
        ->and($postulacion->motivo_descarte)->toBeNull();
});

it('la tarjeta de la columna Entrevista dice en qué va: sin programar, por cerrar, realizada sin evaluar y evaluada', function () {
    $this->postulacion->forceFill(['etapa' => EtapaPostulacion::Entrevista])->saveQuietly();
    actuarComo($this->marta);
    $tarjeta = fn () => Livewire::test(Central::class, ['vacante' => $this->vacante]);

    $tarjeta()->assertSee('Sin entrevista programada');

    $entrevista = entrevistaDeTransicion($this, EstadoEntrevista::Confirmada, now()->subHours(3)->toDateTimeString());
    $tarjeta()->assertSee('Entrevista por cerrar');

    $entrevista->forceFill(['estado' => EstadoEntrevista::Completada])->saveQuietly();
    $tarjeta()->assertSee('Entrevista realizada · falta evaluar');

    app(TenantContext::class)->ejecutarGlobal(fn () => Evaluacion::factory()->create([
        'postulacion_id' => $this->postulacion->id, 'evaluador_id' => $this->marta->id,
    ]));
    $tarjeta()->assertSee('Entrevista realizada · evaluada')->assertDontSee('falta evaluar');
});

it('las tarjetas de Contratado y Descartado dicen cuándo (y el motivo), sin la coincidencia', function () {
    $this->postulacion->forceFill([
        'etapa' => EtapaPostulacion::Descartado, 'etapa_cambiada_at' => now(), 'motivo_descarte' => MotivoDescarte::cases()[0],
        'match_score' => 77, 'match_calculado_at' => now(),
    ])->saveQuietly();
    actuarComo($this->marta);

    Livewire::test(Central::class, ['vacante' => $this->vacante])
        ->assertSee('Descartado el '.Formato::fechaCorta(now()))
        ->assertSee(MotivoDescarte::cases()[0]->etiqueta())
        ->assertDontSee('77%');
});

it('el recorrido del postulante tiene cada estado avisado con su fecha, sin los movimientos deshechos a tiempo', function () {
    Queue::fake();
    actuarComo($this->marta);
    $mover = fn (EtapaPostulacion $etapa) => app(MoverPostulacion::class)->ejecutar($this->postulacion->fresh(), $etapa, 0, $this->marta);

    $this->travel(1)->days();
    $mover(EtapaPostulacion::EnRevision);
    $this->travel(2)->minutes();
    $mover(EtapaPostulacion::Entrevista);   // un error…
    $this->travel(1)->minutes();
    $mover(EtapaPostulacion::EnRevision);   // …corregido antes de que saliera el aviso
    $this->travel(3)->days();
    $mover(EtapaPostulacion::Descartado);

    $postulacion = $this->postulacion->fresh(['vacante', 'etapas']);
    $estados = collect(RecorridoDelPostulante::de($postulacion, $postulacion->etapas))->pluck('estado')->all();

    expect($estados)->toBe([EstadoDeMiPostulacion::Postulado, EstadoDeMiPostulacion::EnRevision, EstadoDeMiPostulacion::NoSeleccionado]);

    // Aunque el primer paso dure poco, el día en que postuló siempre está.
    $rapida = app(TenantContext::class)->ejecutarGlobal(fn () => Postulacion::factory()->create([
        'vacante_id' => Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create()->id,
        'candidato_id' => $this->candidato->id,
    ]));
    $this->travel(1)->minutes();
    app(MoverPostulacion::class)->ejecutar($rapida->fresh(), EtapaPostulacion::EnRevision, 0, $this->marta);
    $rapida = $rapida->fresh(['vacante', 'etapas']);
    expect(collect(RecorridoDelPostulante::de($rapida, $rapida->etapas))->pluck('estado')->all())
        ->toBe([EstadoDeMiPostulacion::Postulado, EstadoDeMiPostulacion::EnRevision]);

    actuarComo($this->renzo);
    Livewire::test(MisPostulaciones::class)
        ->call('verDetalle', $this->postulacion->id)
        ->assertSeeHtml('data-recorrido')
        ->assertSee('No seleccionado');
});

it('una entrevista reprogramada dice la fecha anterior al postulante y al equipo', function () {
    Queue::fake();
    $this->postulacion->forceFill(['etapa' => EtapaPostulacion::Entrevista])->saveQuietly();
    $entrevista = entrevistaDeTransicion($this, EstadoEntrevista::Confirmada, now()->addDays(2)->setTime(10, 0)->toDateTimeString());
    actuarComo($this->marta);

    $antes = $entrevista->inicia_at;
    app(ReprogramarEntrevista::class)->ejecutar($entrevista, new ReprogramacionData(
        CarbonImmutable::now()->addDays(3)->setTime(16, 0), 45, ModalidadEntrevista::Videollamada, 'https://meet.example.com/x',
    ));

    expect($entrevista->fresh()->inicia_at_anterior->equalTo($antes))->toBeTrue();

    actuarComo($this->renzo);
    Livewire::test(MisPostulaciones::class)
        ->assertSee('Reprogramada: antes era el '.Formato::fechaHora($antes), false);

    actuarComo($this->marta);
    Livewire::test(Listado::class)
        ->assertSee('Reprogramada · antes '.Formato::fechaHora($antes), false);
});
