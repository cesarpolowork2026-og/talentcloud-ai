<?php

use App\Enums\EstadoEntrevista;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Enums\MotorMatching;
use App\Livewire\Dashboard\ActividadReciente;
use App\Livewire\Dashboard\Panel;
use App\Models\Actividad;
use App\Models\Candidato;
use App\Models\Empresa;
use App\Models\Entrevista;
use App\Models\Evaluacion;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Dashboard\DashboardService;
use App\Services\Dashboard\MiDiaDelReclutadorService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-09-24 09:00');

    $this->nimbus = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
    $this->marta = User::factory()->deEmpresa($this->nimbus)->reclutador()->create(['name' => 'Marta Solís']);
    $this->cuenta = User::factory()->deEmpresa($this->nimbus)->empresa()->create(['name' => 'Nora Cuenta']);

    $this->backend = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create(['titulo' => 'Desarrollador Backend']);
    $this->analyst = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::EnRevision)->create(['titulo' => 'Data Analyst']);
    Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Cerrada)->create(['titulo' => 'DevOps Engineer']);

    // Elena: analizada con IA hace dos días; Sofía, hace diez; la tercera, hace dos meses (fuera de los 30 días).
    $this->elena = Postulacion::factory()->paraVacante($this->backend)->create([
        'candidato_id' => Candidato::factory()->create(['nombre' => 'Elena Ruiz'])->id,
        'match_score' => 80, 'match_motor' => MotorMatching::Http, 'match_calculado_at' => now()->subDays(2),
    ]);
    $this->sofia = Postulacion::factory()->paraVacante($this->backend)->create([
        'match_score' => 91, 'match_motor' => MotorMatching::Http, 'match_calculado_at' => now()->subDays(10),
    ]);
    Postulacion::factory()->paraVacante($this->backend)->create([
        'match_score' => 10, 'match_motor' => MotorMatching::Http, 'match_calculado_at' => now()->subDays(60),
    ]);

    // Hoy: una confirmada y una cancelada (no cuenta); mañana: una pendiente.
    Entrevista::factory()->create(['postulacion_id' => $this->elena->id, 'inicia_at' => '2026-09-24 15:00', 'estado' => EstadoEntrevista::Confirmada]);
    Entrevista::factory()->create(['postulacion_id' => $this->sofia->id, 'inicia_at' => '2026-09-24 11:00', 'estado' => EstadoEntrevista::Cancelada]);
    Entrevista::factory()->create(['postulacion_id' => $this->sofia->id, 'inicia_at' => '2026-09-25 11:00']);

    // Otra empresa: no debe contar para Nimbus.
    app(TenantContext::class)->ejecutarGlobal(function () {
        $vela = Empresa::factory()->create(['nombre' => 'Vela Studio']);
        $vacante = Vacante::factory()->deEmpresa($vela)->enEstado(EstadoVacante::Abierta)->create(['titulo' => 'Product Designer']);
        Postulacion::factory()->paraVacante($vacante)->create(['match_score' => 20, 'match_motor' => MotorMatching::Http, 'match_calculado_at' => now()]);
        $actividad = new Actividad(['tipo' => 'vacante.creada', 'descripcion' => 'Vela Studio creó la vacante Product Designer.']);
        $actividad->empresa_id = $vela->id;
        $actividad->save();
    });

    $actividad = new Actividad(['tipo' => 'postulacion.etapa', 'descripcion' => 'Sofía Nieto avanzó a la etapa de entrevista.']);
    $actividad->empresa_id = $this->nimbus->id;
    $actividad->save();

    // El dashboard de gerencia es el de la cuenta de empresa; el reclutador tiene «Mi día» (más abajo).
    actuarComo($this->cuenta);
});

afterEach(fn () => Carbon::setTestNow());

it('calcula los indicadores con el alcance de la empresa', function () {
    $resumen = app(DashboardService::class)->resumen();

    expect($resumen->vacantesActivas)->toBe(2)
        ->and($resumen->postulantes)->toBe(3)
        ->and($resumen->postulacionesNuevas)->toBe(3)
        ->and($resumen->porRevisar)->toBe(3)
        ->and($resumen->entrevistasHoy)->toBe(1)
        ->and($resumen->entrevistasProximas)->toBe(2) // la confirmada de hoy a las 15:00 y la pendiente de mañana
        ->and($resumen->analizadasConIa)->toBe(2) // la de hace dos meses queda fuera de los 30 días
        ->and($resumen->vacantesConMovimiento->pluck('titulo')->all())->not->toContain('Product Designer', 'DevOps Engineer');
});

it('no pide atención por una entrevista de hoy que ya se realizó, aunque siga contando en la agenda del día', function () {
    Entrevista::query()->where('estado', EstadoEntrevista::Confirmada)->update(['estado' => EstadoEntrevista::Completada]);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSeeInOrder(['Entrevistas hoy', '1'])
        ->assertDontSee('Tienes 1 entrevista hoy.');
});

it('calcula las horas ahorradas con el supuesto de minutos por CV y lo declara', function () {
    config(['talentcloud.ahorro.minutos_por_cv' => 6]);

    $resumen = app(DashboardService::class)->resumen();

    expect($resumen->horasAhorradas())->toBe(0.2) // 2 CV × 6 min = 12 min
        ->and($resumen->minutosPorCv)->toBe(6);

    Livewire::test(Panel::class)->assertSee('2 postulaciones analizadas con IA en 30 días, a 6 min de lectura por CV (supuesto)');
});

it('muestra el dashboard con lo que pide atención primero', function () {
    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('Resumen de la actividad de selección de Nimbus Corp.')
        ->assertSeeInOrder(['Vacantes activas', '2', 'Postulantes', '3', 'Por revisar', '3', 'Entrevistas hoy', '1'])
        ->assertSeeInOrder(['Requiere tu atención', 'Tienes 1 entrevista hoy.', '1 entrevista por confirmar.'])
        ->assertSeeInOrder(['Tiempo ahorrado con IA', 'Vacantes en curso', 'Actividad reciente'])
        ->assertSee('Sofía Nieto avanzó a la etapa de entrevista.')
        ->assertDontSee('Vela Studio creó la vacante')
        // Se retiraron los indicadores que informaban pero no ayudaban a decidir.
        ->assertDontSee('Match promedio')
        ->assertDontSee('Candidatos evaluados');
});

it('avisa de las postulaciones que llevan días sin revisarse y de las vacantes sin postulaciones', function () {
    $this->elena->forceFill(['etapa_cambiada_at' => now()->subDays(5)])->save();
    $this->sofia->forceFill(['etapa_cambiada_at' => now()->subDays(1)])->save();
    // Una entrevista programada cuenta como avance: sin ella, Elena lleva 5 días sin revisar.
    Entrevista::query()->where('postulacion_id', $this->elena->id)->delete();

    // Una abierta hace dos semanas sin ninguna postulación.
    $vacia = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create(['titulo' => 'Soporte TI', 'publicada_at' => now()->subDays(14)]);

    $textos = collect(app(DashboardService::class)->resumen()->atencion)->pluck('texto')->all();

    // La tercera postulación nunca cambió de etapa y llegó ahora: tampoco cuenta como atrasada.
    expect($textos)->toContain('Desarrollador Backend: 1 postulación lleva más de 3 días sin revisar.')
        ->and(collect($textos)->first(fn ($t) => str_contains($t, 'Soporte TI')))->toContain('más de 7 días abierta sin postulaciones');

    Livewire::test(Panel::class)
        ->assertSee('Desarrollador Backend: 1 postulación lleva más de 3 días sin revisar.')
        ->assertSeeHtml(route('seleccion.show', $this->backend))
        ->assertSeeHtml(route('vacantes.show', $vacia));
});

it('no cuenta como por revisar a quien retiró su postulación ni a las vacantes cerradas', function () {
    $this->elena->forceFill(['retirada_at' => now(), 'etapa' => 'descartado'])->save();
    $cerrada = Vacante::sinFiltroDeEmpresa()->where('titulo', 'DevOps Engineer')->firstOrFail();
    Postulacion::factory()->paraVacante($cerrada)->create();

    expect(app(DashboardService::class)->resumen()->porRevisar)->toBe(2);
});

it('dice que todo está al día cuando no hay nada pendiente', function () {
    Entrevista::query()->delete();
    Postulacion::query()->update(['etapa' => EtapaPostulacion::EnRevision]);

    Livewire::test(Panel::class)->assertSee('Todo al día');
});

it('ordena las vacantes en curso por lo que tienen por revisar y muestra su mejor match', function () {
    Postulacion::factory()->paraVacante($this->analyst)->enEtapa(EtapaPostulacion::EnRevision)->create(['match_score' => 55]);

    $filas = app(DashboardService::class)->resumen()->vacantesConMovimiento;

    expect($filas->pluck('titulo')->all())->toBe(['Desarrollador Backend', 'Data Analyst'])
        ->and((int) $filas[0]->por_revisar)->toBe(3)
        ->and((int) round((float) $filas[0]->mejor_match))->toBe(91)
        ->and((int) $filas[1]->por_revisar)->toBe(0);

    Livewire::test(Panel::class)->assertSeeInOrder(['Vacante', 'Postulantes', 'Por revisar', 'Mejor encaje', 'Estado'])->assertSee('91%');
});

it('la actividad reciente es un componente que se refresca solo y muestra solo lo de la empresa', function () {
    $html = Livewire::test(ActividadReciente::class)
        ->assertSee('Sofía Nieto avanzó a la etapa de entrevista.')
        ->assertDontSee('Vela Studio creó la vacante')
        ->html();

    expect($html)->toContain('wire:poll.30s.visible');
});

it('muestra el plan de la empresa con su uso y, en la prueba, los días que quedan', function () {
    $this->nimbus->forceFill(['plan' => 'gratis', 'prueba_hasta' => now()->addDays(5)])->save();

    Livewire::test(Panel::class)
        ->assertSee('Tu plan · Pro (prueba)')
        ->assertSee('quedan 5 días de prueba del plan Pro')
        ->assertSee('Vacantes activas')
        ->assertSee('Ver planes y gestionar');
});

it('abre la vista previa de una vacante de la lista', function () {
    Livewire::test(Panel::class)
        ->call('verVistaPrevia', $this->backend->id)
        ->assertSet('mostrarVistaPrevia', true)
        ->assertSee('Ver vacante');

    $ajena = app(TenantContext::class)->ejecutarGlobal(fn () => Vacante::where('titulo', 'Product Designer')->value('id'));
    Livewire::test(Panel::class)->call('verVistaPrevia', $ajena)->assertNotFound();
});

it('muestra al admin SaaS el panel de la plataforma, de lo general a lo particular', function () {
    actuarComo(User::factory()->admin()->create());

    $html = Livewire::test(Panel::class)
        ->assertSee('Panel de la plataforma')
        ->assertDontSee('Tu plan ·')
        // El embudo y la actividad de selección son de cada empresa: el admin los supervisa desde «Panorama».
        ->assertDontSee('Embudo de selección')
        ->assertDontSee('Requiere tu atención')
        ->html();

    $orden = array_map(fn (string $texto) => mb_strpos($html, $texto), ['1 · Empresas cliente', '2 · Uso y crecimiento', '3 · Estado del sistema']);
    expect($orden)->not->toContain(false)->and($orden)->toBe(collect($orden)->sort()->values()->all());
});

it('no deja entrar al postulante', function () {
    $this->actingAs(User::factory()->postulante()->create())->get('/dashboard')->assertForbidden();
});

// — «Mi día» del reclutador: lo suyo, no lo de la empresa —

it('al reclutador le muestra «Mi día» y no las métricas de gerencia ni el plan', function () {
    actuarComo($this->marta);

    Livewire::test(Panel::class)
        ->assertSee('Lo que te toca hoy en Nimbus Corp')
        ->assertSeeInOrder(['Mis entrevistas hoy', 'Mis próximos 7 días', 'Por evaluar', 'Por revisar (empresa)'])
        ->assertSee('Mi agenda')
        ->assertSee('Evaluaciones pendientes')
        ->assertSee('Postulaciones por revisar')
        // Lo que sigue siendo común: las vacantes en curso y la actividad del equipo.
        ->assertSee('Vacantes en curso')
        ->assertSee('Actividad reciente')
        // Gerencia: queda en el dashboard de la cuenta de empresa.
        ->assertDontSee('Tu plan ·')
        ->assertDontSee('Evolución de postulaciones')
        ->assertDontSee('Embudo de selección')
        ->assertDontSee('Tiempo medio hasta contratar')
        ->assertDontSee('Fuentes de las postulaciones');
});

it('la cuenta de empresa conserva su dashboard de gerencia', function () {
    Livewire::test(Panel::class)
        ->assertSee('Tu plan ·')
        ->assertSee('Evolución de postulaciones')
        ->assertSee('Embudo de selección')
        ->assertDontSee('Mi agenda')
        ->assertDontSee('Mis entrevistas hoy');
});

it('«Mi día» cuenta solo las entrevistas del propio reclutador', function () {
    $otro = User::factory()->deEmpresa($this->nimbus)->reclutador()->create(['name' => 'Diego Paz']);
    // Setup: 1 confirmada hoy (de otra persona) y 1 pendiente mañana; las dos son del entrevistador de la factory.
    Entrevista::query()->update(['entrevistador_id' => $otro->id]);
    $mia = Entrevista::factory()->create([
        'postulacion_id' => $this->elena->id, 'entrevistador_id' => $this->marta->id,
        'inicia_at' => '2026-09-24 16:00', 'estado' => EstadoEntrevista::Pendiente,
    ]);

    $dia = app(MiDiaDelReclutadorService::class)->calcular($this->marta);

    expect($dia->entrevistasHoy)->toBe(1)
        ->and($dia->entrevistasProximas)->toBe(1)
        ->and($dia->sinConfirmar)->toBe(1)
        ->and($dia->agenda->pluck('id')->all())->toBe([$mia->id]);

    actuarComo($this->marta);
    Livewire::test(Panel::class)->assertSee('Elena Ruiz')->assertSee('Desarrollador Backend');

    $suya = app(MiDiaDelReclutadorService::class)->calcular($otro);
    expect($suya->entrevistasHoy)->toBe(1)->and($suya->agenda)->toHaveCount(2); // la confirmada de hoy y la de mañana
});

it('la agenda deja fuera lo cancelado, lo completado y lo de otra empresa', function () {
    Entrevista::query()->update(['entrevistador_id' => $this->marta->id]);
    Entrevista::factory()->create(['postulacion_id' => $this->elena->id, 'entrevistador_id' => $this->marta->id, 'inicia_at' => '2026-09-24 10:00', 'estado' => EstadoEntrevista::Completada]);
    Entrevista::factory()->create(['postulacion_id' => $this->elena->id, 'entrevistador_id' => $this->marta->id, 'inicia_at' => '2026-09-26 10:00', 'estado' => EstadoEntrevista::Cancelada]);
    // Una entrevista pasada (ayer) tampoco figura.
    Entrevista::factory()->create(['postulacion_id' => $this->elena->id, 'entrevistador_id' => $this->marta->id, 'inicia_at' => '2026-09-23 10:00', 'estado' => EstadoEntrevista::Pendiente]);

    $dia = app(MiDiaDelReclutadorService::class)->calcular($this->marta);

    // Solo la confirmada de hoy (15:00) y la pendiente de mañana (11:00); la cancelada de hoy (11:00) del setup no.
    expect($dia->agenda->pluck('inicia_at')->map->format('Y-m-d H:i')->all())->toBe(['2026-09-24 15:00', '2026-09-25 11:00']);
});

it('las evaluaciones pendientes son las entrevistas que hizo y aún no evaluó', function () {
    Entrevista::factory()->create(['postulacion_id' => $this->elena->id, 'entrevistador_id' => $this->marta->id, 'inicia_at' => '2026-09-20 10:00', 'estado' => EstadoEntrevista::Completada]);
    // Sofía tuvo una entrevista realizada, pero la propia Marta ya la evaluó.
    Entrevista::factory()->create(['postulacion_id' => $this->sofia->id, 'entrevistador_id' => $this->marta->id, 'inicia_at' => '2026-09-20 11:00', 'estado' => EstadoEntrevista::Completada]);
    Evaluacion::factory()->create(['postulacion_id' => $this->sofia->id, 'evaluador_id' => $this->marta->id]);

    $dia = app(MiDiaDelReclutadorService::class)->calcular($this->marta);

    expect($dia->totalPorEvaluar)->toBe(1)
        ->and($dia->porEvaluar->pluck('id')->all())->toBe([$this->elena->id]);

    // Para otra persona, ambas siguen pendientes: nadie ha evaluado por ella.
    $otro = User::factory()->deEmpresa($this->nimbus)->reclutador()->create();
    expect(app(MiDiaDelReclutadorService::class)->calcular($otro)->totalPorEvaluar)->toBe(2);
});

it('la cola por revisar pone primero la postulación más reciente y no incluye retiradas ni vacantes cerradas', function () {
    $this->elena->forceFill(['etapa_cambiada_at' => now()->subDays(6)])->save();
    $this->sofia->forceFill(['etapa_cambiada_at' => now()->subDays(2)])->save();
    $retirada = Postulacion::factory()->paraVacante($this->backend)->create(['retirada_at' => now(), 'etapa' => EtapaPostulacion::Descartado]);
    $cerrada = Vacante::sinFiltroDeEmpresa()->where('titulo', 'DevOps Engineer')->firstOrFail();
    $deCerrada = Postulacion::factory()->paraVacante($cerrada)->create();
    $recienLlegada = Postulacion::factory()->paraVacante($this->backend)->create(['created_at' => now()->addMinute()]);

    $dia = app(MiDiaDelReclutadorService::class)->calcular($this->marta);

    expect($dia->totalPorRevisar)->toBe(4)
        ->and($dia->porRevisar->first()->id)->toBe($recienLlegada->id)
        ->and($dia->porRevisar->pluck('id')->all())->toContain($this->elena->id)
        ->and($dia->porRevisar->pluck('id')->all())->not->toContain($retirada->id, $deCerrada->id);

    actuarComo($this->marta);
    Livewire::test(Panel::class)->assertSee('espera desde hace 6 días')->assertSeeHtml(route('postulaciones.show', $this->elena->id));
});

it('«Mi día» no muestra nada de otra empresa', function () {
    app(TenantContext::class)->ejecutarGlobal(function () {
        $vela = Empresa::where('nombre', 'Vela Studio')->firstOrFail();
        $ajeno = User::factory()->deEmpresa($vela)->reclutador()->create();
        $postulacion = Postulacion::query()->withoutGlobalScopes()->where('empresa_id', $vela->id)->firstOrFail();
        Entrevista::factory()->create(['postulacion_id' => $postulacion->id, 'entrevistador_id' => $ajeno->id, 'inicia_at' => '2026-09-24 17:00', 'estado' => EstadoEntrevista::Confirmada]);
    });

    actuarComo($this->marta);
    $dia = app(MiDiaDelReclutadorService::class)->calcular($this->marta);

    expect($dia->agenda->pluck('postulacion.vacante.titulo')->all())->not->toContain('Product Designer')
        ->and($dia->porRevisar->pluck('vacante.titulo')->all())->not->toContain('Product Designer');
});

it('dice que está al día cuando al reclutador no le toca nada', function () {
    Entrevista::query()->delete();
    Postulacion::query()->update(['etapa' => EtapaPostulacion::EnRevision]);

    actuarComo($this->marta);

    Livewire::test(Panel::class)
        ->assertSee('No tienes entrevistas programadas.')
        ->assertSee('No tienes evaluaciones pendientes.')
        ->assertSee('No hay postulaciones esperando revisión.');
});

it('«Mi día» destaca solo las entrevistas propias que ya terminaron y siguen abiertas', function () {
    $otro = User::factory()->deEmpresa($this->nimbus)->reclutador()->create();
    $mias = Entrevista::factory()->create([
        'postulacion_id' => $this->elena->id, 'entrevistador_id' => $this->marta->id,
        'inicia_at' => '2026-09-23 10:00', 'estado' => EstadoEntrevista::Confirmada,
    ]);
    // Una vencida de otra persona y una propia ya completada: no cuentan.
    Entrevista::factory()->create(['postulacion_id' => $this->sofia->id, 'entrevistador_id' => $otro->id, 'inicia_at' => '2026-09-23 11:00', 'estado' => EstadoEntrevista::Pendiente]);
    Entrevista::factory()->create(['postulacion_id' => $this->sofia->id, 'entrevistador_id' => $this->marta->id, 'inicia_at' => '2026-09-22 11:00', 'estado' => EstadoEntrevista::Completada]);

    $dia = app(MiDiaDelReclutadorService::class)->calcular($this->marta);

    expect($dia->totalPorCerrar)->toBe(1)->and($dia->porCerrar->pluck('id')->all())->toBe([$mias->id])
        ->and($dia->estaAlDia())->toBeFalse();

    actuarComo($this->marta);
    Livewire::test(Panel::class)
        ->assertSee('Entrevistas por cerrar')
        ->assertSee('márcala como realizada')
        ->assertSee('Elena Ruiz')
        ->assertSeeHtml(route('entrevistas.index', ['vencidas' => 1]));

    expect(app(MiDiaDelReclutadorService::class)->calcular($otro)->totalPorCerrar)->toBe(1);
});

it('«Mi día» no muestra la tarjeta «Entrevistas por cerrar» si no hay ninguna', function () {
    actuarComo($this->marta);

    Livewire::test(Panel::class)->assertDontSee('Entrevistas por cerrar');
});

it('con la agenda vacía, «Mi día» sugiere a quién entrevistar: cumplen lo obligatorio y aún no tienen entrevista', function () {
    Entrevista::query()->delete();
    // Elena cumple lo obligatorio; Sofía cumple, pero ya tiene una entrevista pendiente; la tercera no cumple.
    $this->elena->update(['etapa' => EtapaPostulacion::EnRevision, 'requisitos_total' => 2, 'requisitos_cubiertos' => 2, 'obligatorios_faltantes' => 0]);
    $this->sofia->update(['requisitos_total' => 2, 'requisitos_cubiertos' => 2, 'obligatorios_faltantes' => 0]);
    Entrevista::factory()->create(['postulacion_id' => $this->sofia->id, 'inicia_at' => '2026-09-20 11:00']);
    Postulacion::where('match_score', 10)->update(['obligatorios_faltantes' => 1]);

    $dia = app(MiDiaDelReclutadorService::class)->calcular($this->marta);
    expect($dia->paraEntrevistar->pluck('id')->all())->toBe([$this->elena->id]);

    actuarComo($this->marta);
    Livewire::test(Panel::class)
        ->assertSee('Estas personas cumplen lo obligatorio y aún no tienen entrevista')
        ->assertSee('Elena Ruiz')
        ->assertSee('Encaje 80 %');
});

it('la cuenta de empresa que no terminó de ponerse en marcha ve sus pasos; al terminarlos dejan de mostrarse', function () {
    $this->nimbus->forceFill(['onboarding' => ['perfil' => true, 'vacante' => false, 'invitar' => false]])->save();

    Livewire::test(Panel::class)
        ->assertSee('Pon en marcha tu cuenta')
        ->assertSee('1 de 3 pasos listos.')
        ->assertSee('Crear vacante');

    $this->nimbus->forceFill(['onboarding' => ['perfil' => true, 'vacante' => true, 'invitar' => true]])->save();
    actuarComo($this->cuenta->fresh());

    Livewire::test(Panel::class)->assertDontSee('Pon en marcha tu cuenta');

    // El reclutador no administra la cuenta: no ve los pasos aunque falten.
    $this->nimbus->forceFill(['onboarding' => null])->save();
    actuarComo($this->marta->fresh());

    Livewire::test(Panel::class)->assertDontSee('Pon en marcha tu cuenta');
});

it('sin vacantes abiertas no dice «Todo al día»: invita a publicar la primera', function () {
    Postulacion::query()->delete();
    Vacante::query()->update(['estado' => EstadoVacante::Cerrada]);

    Livewire::test(Panel::class)
        ->assertSee('Aún no tienes vacantes abiertas')
        ->assertDontSee('Todo al día');
});
