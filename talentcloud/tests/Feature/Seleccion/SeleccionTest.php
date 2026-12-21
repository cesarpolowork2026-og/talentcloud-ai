<?php

use App\Enums\EstadoEntrevista;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Enums\MotivoDescarte;
use App\Enums\MotorMatching;
use App\Enums\NivelCoincidencia;
use App\Enums\TipoRequisito;
use App\Events\PostulacionCambioDeEtapa;
use App\Jobs\CalcularMatch;
use App\Livewire\Postulaciones\Detalle;
use App\Livewire\Seleccion\Central;
use App\Livewire\Seleccion\Redescubrir;
use App\Matching\CumplimientoDeRequisitos;
use App\Matching\MatchResult;
use App\Matching\RequisitoMatch;
use App\Models\Candidato;
use App\Models\Competencia;
use App\Models\Cv;
use App\Models\Empresa;
use App\Models\Entrevista;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Postulaciones\MoverPostulacion;
use App\Services\Postulaciones\PostularCandidato;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->nimbus = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
    $this->marta = User::factory()->deEmpresa($this->nimbus)->reclutador()->create();
    $this->backend = Vacante::factory()->deEmpresa($this->nimbus)->create(['titulo' => 'Desarrollador Backend']);

    $crear = fn (string $nombre, EtapaPostulacion $etapa, int $orden, ?int $match = null) => Postulacion::factory()
        ->paraVacante($this->backend)
        ->create([
            'candidato_id' => Candidato::factory()->create(['nombre' => $nombre, 'titular' => 'Backend'])->id,
            'etapa' => $etapa,
            'orden' => $orden,
            'match_score' => $match,
        ]);

    $this->elena = $crear('Elena Ruiz', EtapaPostulacion::Postulado, 0, 88);
    $this->marco = $crear('Marco Díaz', EtapaPostulacion::Postulado, 1, 64);
    $this->sofia = $crear('Sofía Nieto', EtapaPostulacion::EnRevision, 0, 91);
    $this->pablo = $crear('Pablo Vega', EtapaPostulacion::Descartado, 0, 42);

    actuarComo($this->marta);
});

function columna(Vacante $vacante, EtapaPostulacion $etapa): array
{
    return Postulacion::where('vacante_id', $vacante->id)
        ->where('etapa', $etapa)
        ->orderBy('orden')
        ->with('candidato')
        ->get()
        ->map(fn (Postulacion $p) => $p->candidato->nombre.':'.$p->orden)
        ->all();
}

it('muestra el tablero con las seis columnas y el match de cada tarjeta', function () {
    $this->get(route('kanban.show', $this->backend))
        ->assertOk()
        ->assertSee('Selección · Desarrollador Backend')
        ->assertSee('Nimbus Corp — 3 postulaciones activas.')
        ->assertSeeInOrder(['Postulado', 'En revisión', 'Entrevista', 'Oferta', 'Contratado', 'Descartado'])
        ->assertSee('88%')
        // Descartar no es una «×» en la tarjeta (se leía como «cerrar»): está rotulado en el panel de la postulación.
        ->assertDontSee('aria-label="Descartar a Elena Ruiz"', false);
});

it('al abrir una tarjeta ofrece la ficha completa y «Descartar…» rotulado', function () {
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('abrir', $this->elena->id)
        ->assertSee('Abrir ficha completa')
        ->assertSee('Descartar…')
        ->call('confirmarDescarte', $this->elena->id)
        ->assertSet('mostrarDetalle', false)
        ->assertSet('mostrarDescarte', true);
});

it('abre desde el menú la vacante activa más reciente', function () {
    $this->get('/seleccion')->assertOk()->assertSee('Selección · Desarrollador Backend');
    $this->get('/kanban')->assertOk()->assertSee('Selección · Desarrollador Backend');
});

it('abre la vacante con más postulaciones en curso y no una recién creada y vacía', function () {
    // Más reciente que la de Backend, pero sin nadie que revisar.
    Vacante::factory()->deEmpresa($this->nimbus)->create(['titulo' => 'Diseñador', 'updated_at' => now()->addMinute()]);

    $this->get('/seleccion')->assertOk()
        ->assertSee('Selección · Desarrollador Backend')
        ->assertDontSee('Selección · Diseñador');
});

it('muestra un estado vacío si no hay vacantes activas', function () {
    $this->backend->update(['estado' => EstadoVacante::Cerrada]);

    $this->get('/kanban')->assertOk()
        ->assertSee('Aún no hay nada que seleccionar')
        ->assertSee('Cuando tengas una vacante abierta')
        ->assertSeeHtml('class="btn ')
        ->assertDontSee('No hay vacantes abiertas para mostrar su selección.');
});

it('mueve entre columnas y renumera ambas sin huecos', function () {
    Event::fake([PostulacionCambioDeEtapa::class]);

    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('mover', $this->elena->id, 'en_revision', 0)
        ->assertHasNoErrors();

    expect(columna($this->backend, EtapaPostulacion::Postulado))->toBe(['Marco Díaz:0'])
        ->and(columna($this->backend, EtapaPostulacion::EnRevision))->toBe(['Elena Ruiz:0', 'Sofía Nieto:1'])
        ->and($this->elena->fresh()->etapa_cambiada_at)->not->toBeNull();

    Event::assertDispatched(PostulacionCambioDeEtapa::class, fn ($e) => $e->origen === EtapaPostulacion::Postulado
        && $e->destino === EtapaPostulacion::EnRevision
        && $e->actor->is($this->marta));
});

it('reordena dentro de la misma columna sin disparar el evento', function () {
    Event::fake([PostulacionCambioDeEtapa::class]);

    app(MoverPostulacion::class)->ejecutar($this->marco, EtapaPostulacion::Postulado, 0, $this->marta);

    expect(columna($this->backend, EtapaPostulacion::Postulado))->toBe(['Marco Díaz:0', 'Elena Ruiz:1']);
    Event::assertNotDispatched(PostulacionCambioDeEtapa::class);
});

it('ajusta posiciones fuera de rango al final de la columna', function () {
    app(MoverPostulacion::class)->ejecutar($this->elena, EtapaPostulacion::EnRevision, 99, $this->marta);

    expect(columna($this->backend, EtapaPostulacion::EnRevision))->toBe(['Sofía Nieto:0', 'Elena Ruiz:1']);
});

it('descarta con la confirmación del prototipo, al final de Descartado', function () {
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('confirmarDescarte', $this->elena->id)
        ->assertSet('mostrarDescarte', true)
        ->assertSee('Descartar a Elena Ruiz')
        ->assertSee('El candidato se moverá fuera del proceso de esta vacante. Esta acción no elimina su perfil ni su CV.')
        ->call('descartar');

    expect(columna($this->backend, EtapaPostulacion::Descartado))->toBe(['Pablo Vega:0', 'Elena Ruiz:1'])
        ->and(Candidato::where('nombre', 'Elena Ruiz')->exists())->toBeTrue();
});

it('al descartar se puede dar un motivo para el candidato, que se borra si vuelve al proceso', function () {
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('confirmarDescarte', $this->elena->id)
        ->assertSee('Motivo para el candidato (opcional)')
        ->set('motivoDescarte', MotivoDescarte::Experiencia->value)
        ->call('descartar');

    expect($this->elena->fresh()->motivo_descarte)->toBe(MotivoDescarte::Experiencia);

    // Un valor que no es del enum se ignora (la propiedad la controla el cliente).
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('confirmarDescarte', $this->marco->id)
        ->set('motivoDescarte', 'cualquier-cosa')
        ->call('descartar');
    expect($this->marco->fresh()->etapa)->toBe(EtapaPostulacion::Descartado)
        ->and($this->marco->fresh()->motivo_descarte)->toBeNull();

    app(MoverPostulacion::class)->ejecutar($this->elena->fresh(), EtapaPostulacion::EnRevision, 0, $this->marta);
    expect($this->elena->fresh()->motivo_descarte)->toBeNull();
});

it('mueve desde el diálogo con "Mover a…" (alternativa al arrastre)', function () {
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('abrir', $this->marco->id)
        ->assertSee('Columna: Postulado.')
        ->assertSee('64% de coincidencia con la vacante.')
        ->set('etapaDestino', 'entrevista')
        ->call('moverA')
        ->assertSet('mostrarDetalle', false);

    expect($this->marco->fresh()->etapa)->toBe(EtapaPostulacion::Entrevista);
});

it('no permite mover en una vacante cerrada', function () {
    $this->backend->update(['estado' => EstadoVacante::Cerrada]);

    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->assertSee('La vacante está cerrada: la selección es de solo lectura.')
        ->call('mover', $this->elena->id, 'oferta', 0)
        ->assertHasErrors(['tablero']);

    expect($this->elena->fresh()->etapa)->toBe(EtapaPostulacion::Postulado);
});

it('rechaza etapas inexistentes', function () {
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('mover', $this->elena->id, 'aprobado-por-ia', 0)
        ->assertNotFound();
});

it('no deja mover postulaciones de otra vacante ni de otra empresa', function () {
    // Datos de otra empresa: desde el contexto de Nimbus no se pueden crear (lo impide BelongsToEmpresa).
    $ajena = app(TenantContext::class)->ejecutarGlobal(
        fn () => Postulacion::factory()->paraVacante(Vacante::factory()->deEmpresa(Empresa::factory()->create())->create())->create()
    );
    $otraPropia = Postulacion::factory()->paraVacante(Vacante::factory()->deEmpresa($this->nimbus)->create())->create();

    Livewire::test(Central::class, ['vacante' => $this->backend])->call('mover', $ajena->id, 'oferta', 0)->assertNotFound();
    Livewire::test(Central::class, ['vacante' => $this->backend])->call('mover', $otraPropia->id, 'oferta', 0)->assertNotFound();

    $this->get(route('kanban.show', $ajena->vacante_id))->assertNotFound();
});

it('niega el Kanban al postulante', function () {
    $this->actingAs(User::factory()->postulante()->create())->get('/kanban')->assertForbidden();
});

it('bloquea movimientos en una vacante cerrada también desde el servicio', function () {
    $this->backend->update(['estado' => EstadoVacante::Cerrada]);

    app(MoverPostulacion::class)->ejecutar($this->elena->fresh(), EtapaPostulacion::Oferta, 0, $this->marta);
})->throws(OperacionNoPermitida::class);

// — Descartar con entrevistas por realizar —

it('no descarta a quien tiene entrevistas por realizar y explica qué hacer', function () {
    Entrevista::factory()->create(['postulacion_id' => $this->sofia->id, 'estado' => EstadoEntrevista::Confirmada]);

    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('confirmarDescarte', $this->sofia->id)
        ->call('descartar')
        ->assertHasErrors('tablero')
        ->assertSee('Sofía Nieto tiene 1 entrevista por realizar. Cancélala en «Entrevistas» y vuelve a descartar.');

    expect($this->sofia->fresh()->etapa)->toBe(EtapaPostulacion::EnRevision);
});

it('descarta cuando sus entrevistas ya están realizadas o canceladas', function () {
    foreach ([EstadoEntrevista::Completada, EstadoEntrevista::Cancelada] as $estado) {
        Entrevista::factory()->create(['postulacion_id' => $this->sofia->id, 'inicia_at' => now()->subDay(), 'estado' => $estado]);
    }

    app(MoverPostulacion::class)->descartar($this->sofia, $this->marta);

    expect($this->sofia->fresh()->etapa)->toBe(EtapaPostulacion::Descartado);
});

// — Oferta y Contratado exigen una entrevista realizada —

it('no pasa a Oferta ni a Contratado a quien no tiene una entrevista realizada y explica qué hacer', function (string $destino, string $etiqueta) {
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('mover', $this->elena->id, $destino, 0)
        ->assertHasErrors('tablero')
        ->assertSee("Elena Ruiz todavía no tiene una entrevista realizada. Para pasar a «{$etiqueta}», programa la entrevista y márcala como realizada.");

    // Una entrevista solo programada (o cancelada) no basta.
    Entrevista::factory()->create(['postulacion_id' => $this->elena->id, 'estado' => EstadoEntrevista::Pendiente]);
    Entrevista::factory()->create(['postulacion_id' => $this->elena->id, 'inicia_at' => now()->subDay(), 'estado' => EstadoEntrevista::Cancelada]);
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('abrir', $this->elena->id)->set('etapaDestino', $destino)->call('moverA')
        ->assertHasErrors('etapaDestino')
        ->assertSet('mostrarDetalle', true);

    expect($this->elena->fresh()->etapa)->toBe(EtapaPostulacion::Postulado);
})->with([['oferta', 'Oferta'], ['contratado', 'Contratado']]);

it('pasa a Oferta con una entrevista realizada, pero no contrata con otra entrevista pendiente', function () {
    Entrevista::factory()->create(['postulacion_id' => $this->sofia->id, 'inicia_at' => now()->subDay(), 'estado' => EstadoEntrevista::Completada]);
    $pendiente = Entrevista::factory()->create(['postulacion_id' => $this->sofia->id, 'inicia_at' => now()->addDay(), 'estado' => EstadoEntrevista::Confirmada]);

    app(MoverPostulacion::class)->ejecutar($this->sofia->fresh(), EtapaPostulacion::Oferta, 0, $this->marta);
    expect($this->sofia->fresh()->etapa)->toBe(EtapaPostulacion::Oferta);

    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('mover', $this->sofia->id, 'contratado', 0)
        ->assertSee('Sofía Nieto tiene 1 entrevista por realizar. Márcala como realizada o cancélala en «Entrevistas» antes de contratar.');
    expect($this->sofia->fresh()->etapa)->toBe(EtapaPostulacion::Oferta);

    $pendiente->update(['estado' => EstadoEntrevista::Cancelada]);
    app(MoverPostulacion::class)->ejecutar($this->sofia->fresh(), EtapaPostulacion::Contratado, 0, $this->marta);
    expect($this->sofia->fresh()->etapa)->toBe(EtapaPostulacion::Contratado);
});

it('ofrece "Evaluar" solo a quien ya tuvo una entrevista realizada', function () {
    $tablero = Livewire::test(Central::class, ['vacante' => $this->backend]);

    $tablero->call('abrir', $this->sofia->id)->assertDontSee('Evaluar');

    Entrevista::factory()->create(['postulacion_id' => $this->sofia->id, 'inicia_at' => now()->subDay(), 'estado' => EstadoEntrevista::Completada]);

    $tablero->call('abrir', $this->sofia->id)->assertSee('Evaluar');
});

it('abre la tarjeta con el teclado: el nombre es un botón', function () {
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->assertSeeHtml('wire:click.stop="abrir('.$this->sofia->id.')"');
});

it('ordena el ranking por coincidencia y oculta a los descartados salvo que se pida', function () {
    $pantalla = Livewire::test(Central::class, ['vacante' => $this->backend])->set('vista', 'ranking');
    $html = $pantalla->html();

    $posicion = fn (string $nombre) => mb_strpos($html, $nombre);

    expect($posicion('Sofía Nieto'))->toBeLessThan($posicion('Elena Ruiz'))
        ->and($posicion('Elena Ruiz'))->toBeLessThan($posicion('Marco Díaz'))
        ->and($posicion('Pablo Vega'))->toBeFalse();

    $pantalla->set('verDescartados', true)->assertSee('Pablo Vega');
});

it('el ranking solo ordena: no mueve ni descarta a nadie', function () {
    $antes = Postulacion::where('vacante_id', $this->backend->id)->pluck('etapa', 'id')->all();

    Livewire::test(Central::class, ['vacante' => $this->backend])->set('vista', 'ranking')->call('alternarGrupo', 'cumplen');

    expect(Postulacion::where('vacante_id', $this->backend->id)->pluck('etapa', 'id')->all())->toEqual($antes);
});

it('muestra qué requisitos de la vacante cubre cada CV y filtra por los obligatorios', function () {
    $java = Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('Java')->id, 'tipo' => TipoRequisito::Obligatorio]);
    $docker = Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('Docker')->id, 'tipo' => TipoRequisito::Deseable]);

    $detalle = fn (NivelCoincidencia $nivelJava, NivelCoincidencia $nivelDocker) => (new MatchResult(80, [
        new RequisitoMatch($java->id, 'Java', 80, $nivelJava, 'Java 5 años', 'ok'),
        new RequisitoMatch($docker->id, 'Docker', 50, $nivelDocker, null, 'ok'),
    ], MotorMatching::Fake))->aArreglo();

    // Como CalcularMatch: guarda el matching y su resumen indexado (lo que usan el tablero y los filtros).
    $guardar = function (Postulacion $postulacion, array $detalle) {
        $postulacion->update(['match_detalle' => $detalle, 'match_calculado_at' => now(), ...CumplimientoDeRequisitos::de($detalle, $this->backend->requisitos()->with('competencia')->get())->columnas()]);
    };
    $guardar($this->elena, $detalle(NivelCoincidencia::Coincide, NivelCoincidencia::NoEncontrado));
    $guardar($this->sofia, $detalle(NivelCoincidencia::NoEncontrado, NivelCoincidencia::Coincide));

    $pantalla = Livewire::test(Central::class, ['vacante' => $this->backend])
        // La tarjeta dice solo lo que pide atención (el porcentaje ya resume cuánto cubre).
        ->assertSee('Falta 1 obligatorio')
        ->assertDontSee('1 de 2 requisitos');

    // Solo Elena cubre el obligatorio (Java): Sofía y quienes no tienen análisis quedan fuera.
    $pantalla->call('alternarGrupo', 'cumplen')
        ->assertSee('Elena Ruiz')
        ->assertDontSee('Sofía Nieto')
        ->assertDontSee('Marco Díaz')
        ->assertSee('postulaciones ocultas por el filtro');

    // La otra cifra del recuadro: solo a quienes les falta algo obligatorio (Sofía); pulsarla de nuevo muestra a todas.
    $pantalla->call('alternarGrupo', 'faltan')
        ->assertSet('grupo', 'faltan')
        ->assertSee('Sofía Nieto')
        ->assertDontSee('Elena Ruiz')
        ->assertSee('Solo a quienes les falta algo obligatorio')
        ->call('alternarGrupo', 'faltan')
        ->assertSet('grupo', '')
        ->assertSee('Elena Ruiz');

    // Los procesos en curso en tres grupos (Pablo, descartado, no cuenta) y por dónde empezar.
    $html = Livewire::test(Central::class, ['vacante' => $this->backend])
        ->assertSee('3 en curso')
        ->assertSee('empieza por la persona que cumple lo obligatorio')
        ->html();
    expect($html)->toMatch('/cumplen lo obligatorio<\/button><\/dt><dd[^>]*>1</')
        ->and($html)->toMatch('/les falta algo obligatorio<\/button><\/dt><dd[^>]*>1</')
        ->and($html)->toMatch('/sin análisis<\/dt><dd[^>]*>1</');

    // El botón lleva justo a quienes nombra la sugerencia: cumplen lo obligatorio y siguen antes de la entrevista.
    $pantalla = Livewire::test(Central::class, ['vacante' => $this->backend])
        ->assertSee('Ver a esa persona')
        ->call('verQuienesCumplen')
        ->assertSet('vista', 'ranking')
        ->assertSet('grupo', 'cumplen')
        ->assertSet('soloPorRevisar', true)
        ->assertSee('Solo Postulado y En revisión')
        ->assertSee('Elena Ruiz')
        ->assertDontSee('Sofía Nieto');

    // Si Elena pasa a entrevista, ya no está «por revisar»: el filtro por etapa la deja fuera.
    $this->elena->etapa = EtapaPostulacion::Entrevista;
    $this->elena->save();
    $pantalla->call('$refresh')->assertDontSee('Elena Ruiz');

    // Quitar «solo lo obligatorio» o ir al tablero quita también el filtro por etapa.
    $pantalla->call('alternarGrupo', 'cumplen')->assertSet('grupo', '')->assertSet('soloPorRevisar', false);
    $pantalla->call('verQuienesCumplen')->assertSet('soloPorRevisar', false)->assertSee('Elena Ruiz');

    // Con quienes cumplen repartidos entre fases, la sugerencia dice de dónde sale la cifra (Elena en entrevista, Sofía por revisar).
    $guardar($this->sofia->fresh(), $detalle(NivelCoincidencia::Coincide, NivelCoincidencia::Coincide));
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->assertSee('de las 2 que cumplen lo obligatorio, 1 ya está en entrevista u oferta y 1 aún no pasa a entrevista: empieza por esa persona.')
        ->assertSee('Ver a esa persona')
        ->assertDontSee('no cumple el filtro de la vacante');

    // Si esa persona respondió distinto a lo esperado en las preguntas de filtro, la sugerencia lo dice (no la descuenta).
    $sofia = $this->sofia->fresh();
    $sofia->cumple_filtro = false;
    $sofia->save();
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->assertSee('empieza por esa persona.')
        ->assertSee('Esa persona no cumple el filtro de la vacante: revisa sus respuestas antes de decidir.');
});

it('los criterios del recuadro se marcan y desmarcan para explorar, sin tocar la vacante ni mover a nadie', function () {
    $java = Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('Java')->id, 'tipo' => TipoRequisito::Obligatorio]);
    $docker = Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('Docker')->id, 'tipo' => TipoRequisito::Deseable]);

    $detalle = fn (NivelCoincidencia $nivelJava, NivelCoincidencia $nivelDocker) => (new MatchResult(80, [
        new RequisitoMatch($java->id, 'Java', 80, $nivelJava, 'Java 5 años', 'ok'),
        new RequisitoMatch($docker->id, 'Docker', 50, $nivelDocker, null, 'ok'),
    ], MotorMatching::Fake))->aArreglo();
    $guardar = function (Postulacion $postulacion, array $detalle) {
        $postulacion->update(['match_detalle' => $detalle, 'match_calculado_at' => now(), ...CumplimientoDeRequisitos::de($detalle, $this->backend->requisitos()->with('competencia')->get())->columnas()]);
    };
    // Elena: Java sí, Docker no. Sofía: Java no, Docker sí. Marco: Java y Docker (y «revisar» no cuenta como falta).
    $guardar($this->elena, $detalle(NivelCoincidencia::Coincide, NivelCoincidencia::NoEncontrado));
    $guardar($this->sofia, $detalle(NivelCoincidencia::NoEncontrado, NivelCoincidencia::Coincide));
    $guardar($this->marco, $detalle(NivelCoincidencia::Coincide, NivelCoincidencia::Revisar));
    $etapas = Postulacion::where('vacante_id', $this->backend->id)->orderBy('id')->pluck('etapa', 'id')->all();

    $cifras = function ($pantalla): array {
        $html = $pantalla->html();
        preg_match('/cumplen (?:lo obligatorio|los criterios marcados)<\/button><\/dt><dd[^>]*>(\d+)</', $html, $cumplen);
        preg_match('/(?:les falta algo obligatorio|les falta algún criterio)<\/button><\/dt><dd[^>]*>(\d+)</', $html, $faltan);

        return [(int) $cumplen[1], (int) $faltan[1]];
    };

    // Por defecto, los obligatorios (Java): como siempre. Java viene marcado y Docker no.
    $pantalla = Livewire::test(Central::class, ['vacante' => $this->backend])
        ->assertSet('criterios', '')
        ->assertSeeHtml('aria-pressed="true"')
        ->assertSee('Criterios:');
    expect($cifras($pantalla))->toBe([2, 1]);

    // Exigir también Docker: Elena deja de cumplir. El texto ya no dice «obligatorio».
    $pantalla->call('alternarCriterio', $docker->id)
        ->assertSet('criterios', $java->id.','.$docker->id)
        ->assertSee('cumplen los criterios marcados')
        ->assertSee('Volver a lo obligatorio');
    expect($cifras($pantalla))->toBe([1, 2]);

    // Solo Docker (sin Java): Sofía pasa a cumplir y el filtro del ranking lo sigue.
    $pantalla->call('alternarCriterio', $java->id)->assertSet('criterios', (string) $docker->id);
    expect($cifras($pantalla))->toBe([2, 1]);
    $pantalla->set('vista', 'ranking')->call('alternarGrupo', 'cumplen')
        ->assertSee('Sofía Nieto')->assertSee('Marco Díaz')->assertDontSee('Elena Ruiz')
        ->assertSee('Solo quienes cumplen los criterios marcados');

    // Sin ningún criterio nadie queda fuera: no se separa en «cumplen / les falta» ni se sugiere por dónde empezar, y el
    // filtro por grupo se quita (ya no separaría a nadie). «Volver a lo obligatorio» deja todo como estaba.
    $pantalla->call('alternarCriterio', $docker->id)
        ->assertSet('criterios', '-')
        ->assertSet('grupo', '')
        ->assertSee('no hay ningún criterio marcado, así que nadie queda fuera')
        ->assertDontSee('cumplen los criterios marcados')
        ->assertDontSee('Ver a esa persona');
    expect($pantalla->html())->toMatch('/con análisis<\/dt><dd[^>]*>3</');
    $pantalla->call('criteriosObligatorios')->assertSet('criterios', '')->assertSee('cumplen lo obligatorio');
    expect($cifras($pantalla))->toBe([2, 1]);

    // Explorar no cambia nada: ni qué es obligatorio en la vacante ni la etapa de nadie.
    expect($java->fresh()->tipo)->toBe(TipoRequisito::Obligatorio)
        ->and($docker->fresh()->tipo)->toBe(TipoRequisito::Deseable)
        ->and(Postulacion::where('vacante_id', $this->backend->id)->orderBy('id')->pluck('etapa', 'id')->all())->toBe($etapas);
});

it('los criterios solo aceptan requisitos de la vacante abierta', function () {
    $java = Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('Java')->id, 'tipo' => TipoRequisito::Obligatorio]);
    $otra = Vacante::factory()->deEmpresa($this->nimbus)->create();
    $ajeno = Requisito::factory()->create(['vacante_id' => $otra->id, 'competencia_id' => Competencia::obtenerOCrear('Go')->id]);

    // Un requisito de otra vacante: 404, como cualquier identificador ajeno.
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('alternarCriterio', $ajeno->id)
        ->assertNotFound();

    // Desde la dirección se queda solo lo que es de esta vacante (SQL nunca recibe texto suelto); si no queda nada, vuelve
    // a lo obligatorio en vez de mostrar una vista sin criterios.
    Livewire::withQueryParams(['criterios' => $ajeno->id.',1 OR 1=1,abc'])
        ->test(Central::class, ['vacante' => $this->backend])
        ->assertSet('criterios', '')
        ->assertSee('cumplen lo obligatorio');
    Livewire::withQueryParams(['criterios' => $ajeno->id.',abc,'.$java->id])
        ->test(Central::class, ['vacante' => $this->backend])
        ->assertSet('criterios', '');
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->set('criterios', $ajeno->id.','.$java->id)
        ->assertSet('criterios', '');
});

it('cuenta como «sin calcular» el requisito que se agregó después del cálculo', function () {
    $java = Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('Java')->id, 'tipo' => TipoRequisito::Obligatorio]);
    $detalle = (new MatchResult(70, [new RequisitoMatch($java->id, 'Java', 70, NivelCoincidencia::Coincide, 'x', 'ok')], MotorMatching::Fake))->aArreglo();

    Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('Terraform')->id, 'tipo' => TipoRequisito::Deseable]);

    $cumplimiento = CumplimientoDeRequisitos::de($detalle, $this->backend->requisitos()->with('competencia')->get());

    expect($cumplimiento->total())->toBe(2)
        ->and($cumplimiento->cumplidos())->toBe(1)
        ->and($cumplimiento->cubreLosObligatorios())->toBeTrue()
        ->and(CumplimientoDeRequisitos::de(null, $this->backend->requisitos()->with('competencia')->get())->hayCalculo())->toBeFalse();
});

it('la vista del ranking se abre desde la dirección y /matching lleva a ella', function () {
    $this->get('/seleccion?vista=ranking')->assertOk()->assertSee('Ordenado por encaje');
    $this->get('/matching')->assertRedirect('/seleccion?vista=ranking');
});

it('una vacante masiva muestra de a 25 tarjetas por columna y cuenta todas', function () {
    Postulacion::factory()->count(60)->paraVacante($this->backend)->enEtapa(EtapaPostulacion::EnRevision)->create();

    $pantalla = Livewire::test(Central::class, ['vacante' => $this->backend]);

    // La columna cuenta las 61 (60 + Sofía) y dibuja 25; el resto, tras «Ver más».
    expect(substr_count($pantalla->html(), 'wire:key="postulacion-'))->toBe(25 + 2 + 1 + 0) // en revisión (25) + postulado (2) + descartado (1)
        ->and($pantalla->html())->toContain('Ver más (25 de 36 restantes)');

    $pantalla->call('verMas', 'en_revision');

    expect(substr_count($pantalla->html(), 'wire:key="postulacion-'))->toBe(50 + 2 + 1)
        ->and($pantalla->html())->toContain('Ver más (11 de 11 restantes)');
});

it('un cliente no puede pedir más tarjetas de las permitidas manipulando la propiedad', function () {
    Postulacion::factory()->count(30)->paraVacante($this->backend)->enEtapa(EtapaPostulacion::EnRevision)->create();

    $pantalla = Livewire::test(Central::class, ['vacante' => $this->backend])
        ->set('mostrando', ['en_revision' => 100000000, 'postulado' => -5, 'entrevista' => 'muchas']);

    // En revisión hay 31 (30 + Sofía): se pintan las 31 (tope 500, no 100 millones); los valores absurdos vuelven a un bloque.
    expect(substr_count($pantalla->html(), 'wire:key="postulacion-'))->toBe(31 + 2 + 1);

    // Ni siquiera repitiendo «Ver más» se pasa del tope.
    foreach (range(1, 30) as $_) {
        $pantalla->call('verMas', 'en_revision');
    }

    expect($pantalla->get('mostrando')['en_revision'])->toBe(Central::MAXIMO_POR_COLUMNA);
});

it('el ranking se pagina en SQL y ordena por coincidencia sin leer a toda la vacante', function () {
    Postulacion::factory()->count(40)->paraVacante($this->backend)->create(['match_score' => 5]);

    $pantalla = Livewire::test(Central::class, ['vacante' => $this->backend])->set('vista', 'ranking');
    $html = $pantalla->html();

    // Primera página: 25 filas, empezando por la mejor (Sofía, 91 %).
    expect(substr_count($html, 'wire:key="ranking-'))->toBe(25)
        ->and(mb_strpos($html, 'Sofía Nieto'))->toBeLessThan(mb_strpos($html, 'Elena Ruiz'));

    $pantalla->call('gotoPage', 2);
    expect(substr_count($pantalla->html(), 'wire:key="ranking-'))->toBe(18); // 43 sin descartados (Pablo) − 25
});

it('mover una tarjeta no carga ni bloquea a toda la vacante y deja cada columna numerada sin huecos', function () {
    Postulacion::factory()->count(30)->paraVacante($this->backend)->enEtapa(EtapaPostulacion::Postulado)->create();
    app(MoverPostulacion::class)->ejecutar($this->elena->fresh(['vacante']), EtapaPostulacion::Entrevista, 0, $this->marta);
    app(MoverPostulacion::class)->ejecutar($this->marco->fresh(['vacante']), EtapaPostulacion::Entrevista, 0, $this->marta);

    $ordenes = Postulacion::where('vacante_id', $this->backend->id)->where('etapa', EtapaPostulacion::Entrevista)->orderBy('orden')->pluck('orden', 'id')->values()->all();
    $postulado = Postulacion::where('vacante_id', $this->backend->id)->where('etapa', EtapaPostulacion::Postulado)->orderBy('orden')->pluck('orden')->all();

    expect($ordenes)->toBe([0, 1])
        ->and($postulado)->toBe(range(0, 29))
        ->and(Postulacion::find($this->marco->id)->orden)->toBe(0);
});

it('el resumen de cumplimiento se guarda al calcular el matching', function () {
    $java = Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('Java')->id, 'tipo' => TipoRequisito::Obligatorio]);
    Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('Terraform')->id, 'tipo' => TipoRequisito::Obligatorio]);

    $cv = Cv::factory()->procesado('5 años de experiencia con Java en proyectos de alto tráfico.')->create(['candidato_id' => $this->elena->candidato_id]);
    $this->elena->update(['cv_id' => $cv->id]);

    CalcularMatch::dispatchSync($this->nimbus->id, $this->elena->id);

    $elena = $this->elena->fresh();
    expect($elena->requisitos_total)->toBe(2)
        ->and($elena->requisitos_cubiertos)->toBe(1)
        ->and($elena->obligatorios_faltantes)->toBe(1)
        ->and($elena->tieneResumenDeCumplimiento())->toBeTrue()
        ->and($elena->resumenDeCumplimiento())->toBe('1 de 2 requisitos');
});

it('el ranking dibuja el mapa de calor de cobertura solo si hay dos o más análisis que comparar', function () {
    $java = Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('Java')->id, 'tipo' => TipoRequisito::Obligatorio]);
    $docker = Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('Docker')->id, 'tipo' => TipoRequisito::Deseable]);

    $guardar = function (Postulacion $postulacion, NivelCoincidencia $nivelJava, NivelCoincidencia $nivelDocker) use ($java, $docker) {
        $detalle = (new MatchResult(70, [
            new RequisitoMatch($java->id, 'Java', 80, $nivelJava, 'Java 5 años', 'ok'),
            new RequisitoMatch($docker->id, 'Docker', 50, $nivelDocker, null, 'ok'),
        ], MotorMatching::Fake))->aArreglo();
        $postulacion->update(['match_detalle' => $detalle, 'match_calculado_at' => now(), ...CumplimientoDeRequisitos::de($detalle, $this->backend->requisitos()->with('competencia')->get())->columnas()]);
    };

    // Un solo análisis: no hay con quién comparar, el mapa no aparece.
    $guardar($this->elena, NivelCoincidencia::Coincide, NivelCoincidencia::NoEncontrado);
    Livewire::test(Central::class, ['vacante' => $this->backend])->set('vista', 'ranking')
        ->assertDontSee('Cobertura de requisitos')
        ->assertDontSeeHtml('class="viz"');

    // Con dos, aparece como tabla con las dos filas y los dos requisitos.
    $guardar($this->sofia, NivelCoincidencia::Revisar, NivelCoincidencia::Coincide);
    $html = Livewire::test(Central::class, ['vacante' => $this->backend])->set('vista', 'ranking')
        ->assertSee('Cobertura de requisitos')
        ->html();

    expect(substr_count($html, 'wire:key="mapa-'))->toBe(2)
        ->and($html)->toContain('Java: Coincide')->toContain('Java: Revisar')->toContain('Docker: No encontrado')->toContain('Docker: Coincide');

    // Sin calcular a nadie más: Marco no aparece en el mapa (solo quienes tienen análisis).
    expect($html)->not->toContain('mapa-'.$this->marco->id);
});

// — Después de contratar —

it('con alguien contratado sugiere cerrar la vacante y cuenta a quienes siguen esperando', function () {
    Postulacion::factory()->paraVacante($this->backend)->enEtapa(EtapaPostulacion::Contratado)->create();

    // Elena, Marco y Sofía siguen en el proceso (Pablo está descartado).
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->assertSee('Ya cubriste el puesto.')
        ->assertSee('a las 3 personas que siguen en el proceso se les avisará que terminó.')
        ->assertSee('Ir a cerrar la vacante');
});

it('al sugerir cerrar, anticipa lo que lo impediría: una oferta sin responder', function () {
    Postulacion::factory()->paraVacante($this->backend)->enEtapa(EtapaPostulacion::Contratado)->create();
    Postulacion::factory()->paraVacante($this->backend)->enEtapa(EtapaPostulacion::Oferta)->create();

    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->assertSee('Antes de cerrarla, registra la respuesta de la oferta abierta');
});

it('no sugiere cerrar sin contratados, con la vacante cerrada ni a quien solo supervisa', function () {
    Livewire::test(Central::class, ['vacante' => $this->backend])->assertDontSee('Ya cubriste');

    Postulacion::factory()->paraVacante($this->backend)->enEtapa(EtapaPostulacion::Contratado)->create();
    actuarComo(User::factory()->admin()->create());
    Livewire::test(Central::class, ['vacante' => $this->backend])->assertDontSee('Ir a cerrar la vacante');

    actuarComo($this->marta);
    $this->backend->update(['estado' => EstadoVacante::Cerrada]);
    Livewire::test(Central::class, ['vacante' => $this->backend])->assertDontSee('Ya cubriste');
});

it('con varios puestos, cuenta el avance y solo sugiere cerrar cuando están todos cubiertos', function () {
    $this->backend->update(['puestos' => 3]);
    Postulacion::factory()->paraVacante($this->backend)->enEtapa(EtapaPostulacion::Contratado)->create();

    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->assertSee('Llevas 1 de 3 puestos cubiertos.')
        ->assertSee('Falta contratar a 2 personas')
        ->assertDontSee('Ir a cerrar la vacante');

    Postulacion::factory()->count(2)->paraVacante($this->backend)->enEtapa(EtapaPostulacion::Contratado)->create();

    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->assertSee('Ya cubriste los 3 puestos.')
        ->assertSee('Ir a cerrar la vacante');
});

it('un movimiento que se guarda borra el aviso de uno rechazado antes', function () {
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('mover', $this->elena->id, 'contratado', 0)
        ->assertHasErrors('tablero')
        ->call('mover', $this->elena->id, 'en_revision', 0)
        ->assertHasNoErrors()
        ->assertDontSee('todavía no tiene una entrevista realizada');
});

// — Lo más reciente, primero —

it('una postulación nueva entra arriba de «Postulado» y lleva la etiqueta «Nueva»', function () {
    $rosa = Candidato::factory()->create(['nombre' => 'Rosa Quispe']);
    app(PostularCandidato::class)->ejecutar($this->backend, $rosa);

    expect(columna($this->backend, EtapaPostulacion::Postulado))->toBe(['Rosa Quispe:0', 'Elena Ruiz:1', 'Marco Díaz:2']);

    $html = Livewire::test(Central::class, ['vacante' => $this->backend])->html();
    expect(strpos($html, 'Rosa Quispe'))->toBeLessThan(strpos($html, 'Elena Ruiz'))
        ->and($html)->toContain('Nueva');
});

it('«Mover a…» deja la postulación arriba de la columna destino', function () {
    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->call('abrir', $this->marco->id)->set('etapaDestino', 'en_revision')->call('moverA');

    expect(columna($this->backend, EtapaPostulacion::EnRevision))->toBe(['Marco Díaz:0', 'Sofía Nieto:1']);
});

it('busca postulantes de la vacante por nombre (sin tildes) o correo en todas las columnas', function () {
    // Correos fijos: los del generador son al azar y alguno podría contener el texto buscado.
    Candidato::query()->get()->each(fn (Candidato $c) => $c->forceFill(['email' => 'c'.$c->id.'@prueba.test'])->save());

    Livewire::test(Central::class, ['vacante' => $this->backend])
        ->set('buscarPostulante', 'sofia')
        ->assertSee('1 postulación coincide con «sofia»')
        ->assertSeeHtml('wire:key="postulacion-'.$this->sofia->id.'"')
        ->assertDontSeeHtml('wire:key="postulacion-'.$this->elena->id.'"')
        ->set('buscarPostulante', 'nadie-asi')
        ->assertSee('Nadie coincide con «nadie-asi»')
        ->set('buscarPostulante', '')
        ->assertSeeHtml('wire:key="postulacion-'.$this->elena->id.'"');
});

it('la migración ordena cada columna de la más reciente a la más antigua', function () {
    $this->elena->forceFill(['etapa_cambiada_at' => now()->subDays(5), 'orden' => 0])->save();
    $this->marco->forceFill(['etapa_cambiada_at' => now()->subDay(), 'orden' => 1])->save();

    (require database_path('migrations/2026_10_25_110000_tablero_de_la_mas_reciente_a_la_mas_antigua.php'))->up();

    expect(columna($this->backend, EtapaPostulacion::Postulado))->toBe(['Marco Díaz:0', 'Elena Ruiz:1']);
});

// — Acciones desde la ficha de la postulación —

it('desde la ficha se mueve la postulación con las mismas reglas del tablero', function () {
    $ficha = Livewire::test(Detalle::class, ['postulacion' => $this->elena])
        ->assertSee('Mover a')
        ->assertSee('Programar entrevista')
        ->set('etapaDestino', 'en_revision')
        ->call('moverA')
        ->assertHasNoErrors()
        ->assertDispatched('postulacion-movida');

    expect($this->elena->fresh()->etapa)->toBe(EtapaPostulacion::EnRevision);

    // Contratar sin entrevista realizada: el mismo motivo que en el tablero.
    $ficha->set('etapaDestino', 'contratado')->call('moverA')
        ->assertHasErrors('etapaDestino')
        ->assertSee('todavía no tiene una entrevista realizada');
    expect($this->elena->fresh()->etapa)->toBe(EtapaPostulacion::EnRevision);
});

it('desde la ficha se descarta con confirmación', function () {
    Livewire::test(Detalle::class, ['postulacion' => $this->marco])
        ->call('confirmarDescarte')
        ->assertSet('mostrarDescarte', true)
        ->call('descartar');

    expect($this->marco->fresh()->etapa)->toBe(EtapaPostulacion::Descartado);
});

it('la ficha no ofrece acciones al admin SaaS ni sobre una postulación retirada', function () {
    $this->sofia->forceFill(['retirada_at' => now(), 'etapa' => EtapaPostulacion::Descartado])->save();
    Livewire::test(Detalle::class, ['postulacion' => $this->sofia])
        ->assertDontSee('Programar entrevista')
        ->assertSee('ya no se puede mover');

    actuarComo(User::factory()->admin()->create());
    app(TenantContext::class)->ejecutarGlobal(fn () => Livewire::test(Detalle::class, ['postulacion' => $this->elena])
        ->assertDontSee('Programar entrevista')
        ->assertDontSee('Descartar')
        ->assertDontSeeHtml('wire:submit="moverA"'));
});

// — Redescubrir —

it('redescubre a personas de la base que encajan con una vacante abierta y las agrega con un clic', function () {
    Queue::fake();
    $abierta = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create(['titulo' => 'Backend Java', 'creada_por' => $this->marta->id]);
    Requisito::factory()->create(['vacante_id' => $abierta->id, 'competencia_id' => Competencia::obtenerOCrear('Java')->id, 'tipo' => TipoRequisito::Obligatorio]);
    Cv::factory()->procesado('Cinco años con Java y Spring.')->create(['candidato_id' => $this->pablo->candidato_id]);
    Cv::factory()->procesado('Diseño gráfico y branding.')->create(['candidato_id' => $this->elena->candidato_id]);
    // Otra empresa: su candidato no es visible para Nimbus.
    $ajeno = app(TenantContext::class)->ejecutarGlobal(fn () => Postulacion::factory()->paraVacante(Vacante::factory()->deEmpresa(Empresa::factory()->create())->create())->create());
    Cv::factory()->procesado('Java experto.')->create(['candidato_id' => $ajeno->candidato_id]);

    Livewire::withoutLazyLoading()->test(Redescubrir::class, ['vacanteId' => $abierta->id])
        ->assertSee('Pablo Vega')
        ->assertSee('antes: Desarrollador Backend (descartado)')
        ->assertDontSee('Elena Ruiz')
        ->assertDontSee($ajeno->candidato->nombre)
        ->call('agregar', $this->pablo->candidato_id)
        ->assertHasNoErrors()
        ->assertSee('Agregaste a Pablo Vega a la vacante.')
        ->assertDispatched('postulacion-agregada');

    expect(Postulacion::where('vacante_id', $abierta->id)->where('candidato_id', $this->pablo->candidato_id)->exists())->toBeTrue();
});

it('no deja agregar desde Redescubrir a alguien de otra empresa', function () {
    $abierta = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create(['creada_por' => $this->marta->id]);
    Requisito::factory()->create(['vacante_id' => $abierta->id, 'competencia_id' => Competencia::obtenerOCrear('Java')->id]);
    $ajeno = app(TenantContext::class)->ejecutarGlobal(fn () => Postulacion::factory()->paraVacante(Vacante::factory()->deEmpresa(Empresa::factory()->create())->create())->create());

    Livewire::withoutLazyLoading()->test(Redescubrir::class, ['vacanteId' => $abierta->id])
        ->call('agregar', $ajeno->candidato_id)
        ->assertForbidden();
});

it('la revisión a ciegas oculta los nombres en el tablero y en el ranking', function () {
    foreach (['tablero', 'ranking'] as $vista) {
        Livewire::test(Central::class, ['vacante' => $this->backend])
            ->set('vista', $vista)
            ->assertSee('Elena Ruiz')
            ->set('aCiegas', true)
            ->assertDontSee('Elena Ruiz')
            ->assertSee('Candidato #'.$this->elena->id);
    }
});
