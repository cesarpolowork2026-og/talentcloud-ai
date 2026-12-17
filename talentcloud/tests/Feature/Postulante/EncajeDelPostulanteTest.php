<?php

use App\Enums\EstadoVacante;
use App\Enums\MotorMatching;
use App\Enums\TipoRequisito;
use App\Events\CvProcesado;
use App\Events\RequisitosActualizados;
use App\Jobs\AvisarVacanteParaTi;
use App\Jobs\CalcularEncajes;
use App\Livewire\Postulante\DetalleVacante;
use App\Livewire\Postulante\MiCv;
use App\Livewire\Postulante\Vacantes;
use App\Matching\FakeMatchingEngine;
use App\Matching\MatchingEngineInterface;
use App\Matching\MatchInput;
use App\Matching\MatchResult;
use App\Models\Candidato;
use App\Models\Competencia;
use App\Models\Cv;
use App\Models\Empresa;
use App\Models\Encaje;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\User;
use App\Models\Vacante;
use App\Notifications\AvisoVacanteParaTi;
use App\Services\Postulaciones\EncajesDelPostulante;
use App\Services\Postulaciones\PostularmeAVacante;
use App\Services\Vacantes\CambiarEstadoVacante;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/*
 * Encaje del CV del postulante con las vacantes abiertas, antes de postular: lo calcula el mismo motor que el matching
 * de las postulaciones, es del postulante (no de la empresa), no consume el cupo de IA y nunca impide postular.
 */

beforeEach(function () {
    Queue::fake();

    app(TenantContext::class)->ejecutarGlobal(function () {
        $this->nimbus = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
        $marta = User::factory()->deEmpresa($this->nimbus)->reclutador()->create();
        $this->vacante = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create([
            'titulo' => 'Desarrollador Backend', 'creada_por' => $marta->id, 'publicada_at' => now()->subDay(),
        ]);
        foreach ([['Java', TipoRequisito::Obligatorio], ['Kubernetes', TipoRequisito::Obligatorio], ['Docker', TipoRequisito::Deseable]] as $i => [$nombre, $tipo]) {
            Requisito::factory()->create(['vacante_id' => $this->vacante->id, 'competencia_id' => Competencia::obtenerOCrear($nombre)->id, 'tipo' => $tipo, 'orden' => $i]);
        }
        $this->borrador = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Borrador)->create(['creada_por' => $marta->id]);
    });

    $this->renzo = User::factory()->postulante()->create();
    $this->candidato = Candidato::factory()->create(['user_id' => $this->renzo->id]);
    $this->cv = Cv::factory()->procesado('Cinco años con Java y Spring Boot. Uso de Docker en producción.')
        ->create(['candidato_id' => $this->candidato->id]);

    actuarComo($this->renzo);
});

function calcularEncajesDelCv(Cv $cv): void
{
    app()->call([new CalcularEncajes($cv->id), 'handle']);
}

it('calcula el encaje con las vacantes abiertas (no con borradores) y guarda el resumen', function () {
    calcularEncajesDelCv($this->cv);

    $encaje = Encaje::sole();
    expect($encaje->vacante_id)->toBe($this->vacante->id)
        ->and($encaje->motor)->toBe(MotorMatching::Fake)
        ->and($encaje->requisitos_total)->toBe(3)
        ->and($encaje->requisitos_cubiertos)->toBe(2)
        ->and($encaje->obligatorios_faltantes)->toBe(1)
        ->and($encaje->noEncontradas($this->vacante->requisitos()->withoutGlobalScopes()->with('competencia')->get()))->toBe(['Kubernetes']);
});

it('no consume el cupo de IA de la empresa ni crea postulaciones', function () {
    calcularEncajesDelCv($this->cv);

    expect(Postulacion::sinFiltroDeEmpresa()->count())->toBe(0)
        ->and(Encaje::count())->toBe(1);
});

it('es idempotente: volver a calcular no duplica ni rehace lo calculado', function () {
    calcularEncajesDelCv($this->cv);
    $antes = Encaje::sole()->calculado_at;
    $this->travel(5)->minutes();
    calcularEncajesDelCv($this->cv);

    expect(Encaje::count())->toBe(1)->and(Encaje::sole()->calculado_at->equalTo($antes))->toBeTrue();
});

it('solo usa el CV actual y olvida el encaje de los anteriores', function () {
    calcularEncajesDelCv($this->cv);
    $nuevo = Cv::factory()->procesado('Experto en Kubernetes y Java.')->create(['candidato_id' => $this->candidato->id]);

    calcularEncajesDelCv($this->cv); // el anterior ya no se calcula
    expect(Encaje::where('cv_id', $nuevo->id)->count())->toBe(0);

    calcularEncajesDelCv($nuevo);
    expect(Encaje::pluck('cv_id')->all())->toBe([$nuevo->id])
        ->and(Encaje::sole()->obligatorios_faltantes)->toBe(0);
});

it('un CV procesado de alguien con cuenta pide el cálculo; el de un candidato sin cuenta, no', function () {
    event(new CvProcesado($this->cv));
    Queue::assertPushed(CalcularEncajes::class, 1);

    $sinCuenta = app(TenantContext::class)->ejecutarGlobal(fn () => Cv::factory()->procesado('Java')->create(['candidato_id' => Candidato::factory()->create(['user_id' => null])->id]));
    event(new CvProcesado($sinCuenta));
    Queue::assertPushed(CalcularEncajes::class, 1);
});

it('si cambian los requisitos, el encaje se olvida y se vuelve a calcular', function () {
    calcularEncajesDelCv($this->cv);
    event(new RequisitosActualizados($this->vacante));

    expect(Encaje::count())->toBe(0);
});

it('el detalle de la vacante explica requisito por requisito, con la frase del CV y lo que conviene destacar', function () {
    Livewire::test(DetalleVacante::class, ['id' => $this->vacante->id])
        ->assertSee('Tu CV frente a esta vacante')
        ->assertSee('La IA está leyendo tu CV');
    Queue::assertPushed(CalcularEncajes::class);

    calcularEncajesDelCv($this->cv);

    Livewire::test(DetalleVacante::class, ['id' => $this->vacante->id])
        ->assertSee('Encaje medio')
        ->assertSee('La empresa verá este mismo análisis')
        ->assertSee('Si lo tienes, cuéntalo en tu CV')
        ->assertSee('Postular con mi CV');
});

it('después de postular, el detalle sigue explicando cómo ve la IA su CV, sin invitar a postular', function () {
    calcularEncajesDelCv($this->cv);
    app(PostularmeAVacante::class)->ejecutar($this->renzo, $this->vacante->id);

    Livewire::test(DetalleVacante::class, ['id' => $this->vacante->id])
        ->assertSee('Ya postulaste')
        ->assertSee('Tu CV frente a esta vacante')
        ->assertSee('Así ve la IA tu CV actual frente a esta vacante')
        ->assertDontSee('tú puedes postular igual')
        ->assertDontSee('Postular con mi CV');
});

it('el postulante nunca ve el encaje de otra persona', function () {
    $otro = User::factory()->postulante()->create();
    $otroCv = Cv::factory()->procesado('Kubernetes, Java y Docker.')
        ->create(['candidato_id' => Candidato::factory()->create(['user_id' => $otro->id])->id]);
    calcularEncajesDelCv($otroCv);

    // Renzo aún no tiene el suyo: ve «calculando», no el 100 % del otro.
    Livewire::test(DetalleVacante::class, ['id' => $this->vacante->id])
        ->assertSee('La IA está leyendo tu CV')
        ->assertDontSee('Cumples lo obligatorio');
});

// — Vacante nueva donde encajas y brechas —

/** Publica el borrador con requisitos que el CV de Renzo cubre (Java y Docker). */
function publicarBorradorQueEncaja(object $prueba): void
{
    app(TenantContext::class)->ejecutarGlobal(function () use ($prueba) {
        foreach ([['Java', TipoRequisito::Obligatorio], ['Docker', TipoRequisito::Deseable]] as $i => [$nombre, $tipo]) {
            Requisito::factory()->create(['vacante_id' => $prueba->borrador->id, 'competencia_id' => Competencia::obtenerOCrear($nombre)->id, 'tipo' => $tipo, 'orden' => $i]);
        }
        app(CambiarEstadoVacante::class)->ejecutar($prueba->borrador->fresh(), EstadoVacante::Abierta);
    });
}

it('al publicar una vacante, avisa una sola vez a quien encaja alto', function () {
    Notification::fake();
    publicarBorradorQueEncaja($this);
    Queue::assertPushed(AvisarVacanteParaTi::class, fn ($job) => $job->vacanteId === $this->borrador->id);

    app()->call([new AvisarVacanteParaTi($this->borrador->id), 'handle']);
    app()->call([new AvisarVacanteParaTi($this->borrador->id), 'handle']);

    Notification::assertSentToTimes($this->renzo, AvisoVacanteParaTi::class, 1);
    expect(Encaje::where('vacante_id', $this->borrador->id)->sole()->avisado_at)->not->toBeNull();
});

it('no avisa a quien ya postuló, a quien encaja bajo ni a un candidato sin cuenta', function () {
    Notification::fake();
    publicarBorradorQueEncaja($this);
    app(TenantContext::class)->ejecutarGlobal(fn () => Postulacion::factory()->paraVacante($this->borrador->fresh())->create(['candidato_id' => $this->candidato->id]));
    $sinCuenta = Candidato::factory()->create(['user_id' => null]);
    Cv::factory()->procesado('Java y Docker en producción.')->create(['candidato_id' => $sinCuenta->id]);
    $otro = User::factory()->postulante()->create();
    Cv::factory()->procesado('Cocina y atención al cliente.')->create(['candidato_id' => Candidato::factory()->create(['user_id' => $otro->id])->id]);

    app()->call([new AvisarVacanteParaTi($this->borrador->id), 'handle']);

    Notification::assertNothingSent();
});

it('muestra las competencias que más se repiten entre lo que le falta («Para abrir más puertas»)', function () {
    // Dos vacantes abiertas que piden Kubernetes: la IA no lo encuentra en su CV.
    app(TenantContext::class)->ejecutarGlobal(function () {
        $otra = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create(['creada_por' => $this->vacante->creada_por, 'publicada_at' => now()]);
        foreach ([['Java', TipoRequisito::Obligatorio], ['Kubernetes', TipoRequisito::Deseable]] as $i => [$nombre, $tipo]) {
            Requisito::factory()->create(['vacante_id' => $otra->id, 'competencia_id' => Competencia::obtenerOCrear($nombre)->id, 'tipo' => $tipo, 'orden' => $i]);
        }
    });
    calcularEncajesDelCv($this->cv);

    expect(app(EncajesDelPostulante::class)->brechas($this->cv->id))->toBe([['competencia' => 'Kubernetes', 'vacantes' => 2]]);

    Livewire::test(Vacantes::class)
        ->assertSee('Para abrir más puertas')
        ->assertSee('Kubernetes · 2 vacantes');
});

it('«Mi CV» reúne lo que la IA encontró, qué le abriría más puertas y dónde encaja hoy', function () {
    app(TenantContext::class)->ejecutarGlobal(function () {
        $otra = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create(['creada_por' => $this->vacante->creada_por, 'publicada_at' => now()]);
        foreach ([['Java', TipoRequisito::Obligatorio], ['Kubernetes', TipoRequisito::Deseable]] as $i => [$nombre, $tipo]) {
            Requisito::factory()->create(['vacante_id' => $otra->id, 'competencia_id' => Competencia::obtenerOCrear($nombre)->id, 'tipo' => $tipo, 'orden' => $i]);
        }
    });
    $this->candidato->todasLasCompetencias()->attach(Competencia::obtenerOCrear('Java')->id, ['fuente' => 'extraccion', 'anios' => 5, 'evidencia' => 'Cinco años con Java y Spring Boot.']);
    calcularEncajesDelCv($this->cv);

    $this->get(route('postulante.cv'))->assertOk()->assertSee('Mi CV');

    Livewire::test(MiCv::class)
        ->assertSee('Lo que la IA encontró en tu CV')
        ->assertSee('Java')
        ->assertSee('5 años')
        ->assertSee('«Cinco años con Java y Spring Boot.»', escape: false)
        ->assertSee('Con experiencia acreditada')
        ->assertSee('Para abrir más puertas')
        ->assertSee('2 vacantes')
        ->assertSee('Tu CV en cifras')
        ->assertSee('Mi currículo')
        ->assertSee('Descargar mis datos');
});

it('no dice «Cumples lo obligatorio» si la IA deja un obligatorio en «Revisar» (p. ej. menos años de los pedidos)', function () {
    $requisitos = Requisito::sinFiltroDeEmpresa()->where('vacante_id', $this->vacante->id)->with('competencia')->orderBy('orden')->get();
    [$java, $kubernetes, $docker] = $requisitos->all();
    $encaje = function (string $nivelKubernetes) use ($java, $kubernetes, $docker) {
        return new Encaje([
            'puntaje' => 30, 'motor' => MotorMatching::Http, 'calculado_at' => now(), 'requisitos_total' => 3,
            'requisitos_cubiertos' => 1, 'obligatorios_faltantes' => 0,
            'detalle' => ['version' => 1, 'score' => 30, 'motor' => 'http', 'resumen' => null, 'requisitos' => [
                ['requisito_id' => $java->id, 'competencia' => 'Java', 'porcentaje' => 100, 'nivel' => 'coincide', 'evidencia' => 'Java', 'motivo' => null],
                ['requisito_id' => $kubernetes->id, 'competencia' => 'Kubernetes', 'porcentaje' => 60, 'nivel' => $nivelKubernetes, 'evidencia' => 'Kubernetes', 'motivo' => 'El CV acredita 0,5 años; se piden 2.'],
                ['requisito_id' => $docker->id, 'competencia' => 'Docker', 'porcentaje' => 0, 'nivel' => 'no_encontrado', 'evidencia' => null, 'motivo' => null],
            ]],
        ]);
    };

    $enParte = $encaje('revisar');
    expect($enParte->obligatoriosEnParte($requisitos))->toBe(1)
        ->and($enParte->etiquetaDelNivel())->toBe('Cumples 1 de 3 requisitos y 1 en parte');
    $this->blade('<x-postulante.encaje-resumen :encaje="$e" :requisitos="$r" />', ['e' => $enParte, 'r' => $requisitos])
        ->assertSee('Lo obligatorio, en parte')
        ->assertDontSee('Cumples lo obligatorio')
        ->assertSee('IA');

    $this->blade('<x-postulante.encaje-resumen :encaje="$e" :requisitos="$r" />', ['e' => $encaje('coincide'), 'r' => $requisitos])
        ->assertSee('Cumples lo obligatorio')
        ->assertDontSee('Lo obligatorio, en parte');
});

/** Motor que responde como el servicio de IA (el análisis básico con la marca del motor http). */
function motorDeIaParaEncajes(): void
{
    app()->instance(MatchingEngineInterface::class, new class implements MatchingEngineInterface
    {
        public function evaluar(MatchInput $entrada): MatchResult
        {
            $basico = app(FakeMatchingEngine::class)->evaluar($entrada);

            return new MatchResult($basico->score, $basico->requisitos, MotorMatching::Http, $basico->resumen);
        }
    });
}

it('un encaje hecho con el análisis básico porque la IA no respondía se rehace con la IA cuando vuelve', function () {
    calcularEncajesDelCv($this->cv); // la IA no estaba: análisis básico
    expect(Encaje::sole()->motor)->toBe(MotorMatching::Fake);

    motorDeIaParaEncajes();

    // Recién calculado no se rehace (si la IA sigue caída, no se reintenta en bucle).
    calcularEncajesDelCv($this->cv);
    expect(Encaje::sole()->motor)->toBe(MotorMatching::Fake);

    $this->travel(Encaje::REHACER_BASICO_TRAS_MINUTOS + 1)->minutes();

    // Al abrir el detalle de la vacante se pide en segundo plano, sin dejar de mostrar el básico.
    Livewire::test(DetalleVacante::class, ['id' => $this->vacante->id])->assertSee('Desarrollador Backend');
    Queue::assertPushed(CalcularEncajes::class, fn (CalcularEncajes $job) => $job->cvId === $this->cv->id);

    calcularEncajesDelCv($this->cv);
    expect(Encaje::count())->toBe(1)->and(Encaje::sole()->motor)->toBe(MotorMatching::Http);
});

it('con la IA apagada, un encaje básico no se pide de nuevo', function () {
    calcularEncajesDelCv($this->cv);
    $this->travel(Encaje::REHACER_BASICO_TRAS_MINUTOS + 1)->minutes();

    Livewire::test(Vacantes::class);
    Livewire::test(DetalleVacante::class, ['id' => $this->vacante->id]);

    Queue::assertNotPushed(CalcularEncajes::class);
});
