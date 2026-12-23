<?php

use App\Enums\EstadoEntrevista;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Enums\Modalidad;
use App\Enums\TipoRequisito;
use App\Livewire\Vacantes\Detalle;
use App\Livewire\Vacantes\Listado;
use App\Models\Candidato;
use App\Models\Competencia;
use App\Models\Empresa;
use App\Models\Entrevista;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Vacantes\SugerenciasDeRequisitos;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->nimbus = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
    $this->vela = Empresa::factory()->create(['nombre' => 'Vela Studio']);
    $this->marta = User::factory()->deEmpresa($this->nimbus)->reclutador()->create();

    $this->backend = Vacante::factory()->deEmpresa($this->nimbus)->create([
        'titulo' => 'Desarrollador Backend', 'ubicacion' => 'Remoto', 'created_at' => Carbon::parse('2026-09-02 09:00'),
    ]);
    $this->data = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::EnRevision)->create([
        'titulo' => 'Data Analyst', 'created_at' => Carbon::parse('2026-09-10 09:00'),
    ]);
    $this->designer = Vacante::factory()->deEmpresa($this->vela)->create(['titulo' => 'Product Designer']);

    Postulacion::factory()->count(2)->paraVacante($this->backend)->create();

    actuarComo($this->marta);
});

it('muestra la pantalla Vacantes del prototipo', function () {
    $this->get('/vacantes')
        ->assertOk()
        ->assertSee('+ Nueva vacante')
        // Al personal no le sirve la columna Empresa (siempre es la propia).
        ->assertSee('Buscar vacante…')
        ->assertSeeInOrder(['Todas', 'Abierta', 'Pausada', 'Borrador', 'Cerrada'])
        ->assertSeeInOrder(['Vacante', 'Responsable', 'Candidatos', 'Por revisar', 'Estado', 'Última actividad'])
        ->assertDontSee('<th>Empresa</th>', false);
});

it('muestra solo las vacantes de la propia empresa', function () {
    Livewire::test(Listado::class)
        ->assertSeeHtml('>Desarrollador Backend</button>')
        ->assertSeeHtml('>Data Analyst</button>')
        ->assertDontSeeHtml('>Product Designer</button>');
});

it('muestra al admin SaaS las vacantes de todas las empresas', function () {
    actuarComo(User::factory()->admin()->create());

    Livewire::test(Listado::class)
        ->assertSee('Todas las vacantes publicadas por las empresas de la plataforma.')
        ->assertSee('Product Designer')
        ->assertSee('Desarrollador Backend');
});

it('niega Vacantes al postulante', function () {
    $this->actingAs(User::factory()->postulante()->create())->get('/vacantes')->assertForbidden();
});

it('filtra, busca y ordena por candidatos', function () {
    Livewire::test(Listado::class)
        ->call('filtrarEstado', 'en_revision')
        ->assertSeeHtml('>Data Analyst</button>')
        ->assertDontSeeHtml('>Desarrollador Backend</button>')
        ->call('filtrarEstado', '')
        ->set('busqueda', 'backend')
        ->assertSeeHtml('>Desarrollador Backend</button>')
        ->assertDontSeeHtml('>Data Analyst</button>')
        ->set('busqueda', '')
        // Ordenar por candidatos empieza por la que tiene más.
        ->set('orden', 'candidatos')
        ->assertSeeInOrder(['Desarrollador Backend', 'Data Analyst']);
});

it('muestra la vista previa del prototipo', function () {
    Livewire::test(Listado::class)
        ->call('verVistaPrevia', $this->backend->id)
        ->assertSee('Nimbus Corp · Remoto')
        ->assertSee('2 candidatos · Estado: Abierta');
});

it('no muestra la vista previa de una vacante de otra empresa', function () {
    Livewire::test(Listado::class)->call('verVistaPrevia', $this->designer->id)->assertNotFound();
});

it('crea una vacante en borrador con las competencias como requisitos', function () {
    Livewire::test(Listado::class)
        ->call('abrirFormulario')
        ->set('titulo', 'QA Engineer')
        ->set('modalidad', 'hibrido')
        ->set('ubicacion', 'Lima')
        ->set('competencias', ['Selenium', 'cypress ', 'selenium', 'Testing de APIs'])
        ->call('crear')
        ->assertHasNoErrors()
        ->assertRedirect();

    $vacante = Vacante::where('titulo', 'QA Engineer')->firstOrFail();

    expect($vacante->empresa_id)->toBe($this->nimbus->id)
        ->and($vacante->estado)->toBe(EstadoVacante::Borrador)
        ->and($vacante->creada_por)->toBe($this->marta->id)
        ->and($vacante->requisitos()->with('competencia')->get()->pluck('competencia.nombre')->all())->toBe(['Selenium', 'cypress', 'Testing de APIs']);
});

it('exige ubicación en una vacante presencial o híbrida, pero no en una remota', function () {
    Livewire::test(Listado::class)
        ->call('abrirFormulario')
        ->set('titulo', 'QA Presencial')
        ->set('modalidad', 'presencial')
        ->set('competencias', ['Selenium'])
        ->call('crear')
        ->assertHasErrors(['ubicacion']);

    Livewire::test(Listado::class)
        ->call('abrirFormulario')
        ->set('titulo', 'QA Remoto')
        ->set('modalidad', 'remoto')
        ->set('competencias', ['Selenium'])
        ->call('crear')
        ->assertHasNoErrors();

    expect(Vacante::where('titulo', 'QA Presencial')->exists())->toBeFalse()
        ->and(Vacante::where('titulo', 'QA Remoto')->firstOrFail()->ubicacion)->toBeNull();
});

it('en una vacante remota la ubicación es una cobertura opcional y se muestra junto a la modalidad', function () {
    Livewire::test(Listado::class)
        ->call('abrirFormulario')
        ->set('titulo', 'Soporte')
        ->set('modalidad', 'remoto')
        ->set('ubicacion', ' Perú ')
        ->set('competencias', ['Soporte técnico'])
        ->call('crear')
        ->assertHasNoErrors();

    $soporte = Vacante::where('titulo', 'Soporte')->firstOrFail();
    $presencial = Vacante::factory()->make(['modalidad' => Modalidad::Presencial, 'ubicacion' => 'Lima']);
    $remota = Vacante::factory()->make(['modalidad' => Modalidad::Remoto, 'ubicacion' => 'Remoto']);

    expect($soporte->lugarYModalidad())->toBe('Perú · Remoto')
        ->and($presencial->lugarYModalidad())->toBe('Lima · Presencial')
        ->and($remota->lugarYModalidad())->toBe('Remoto');
});

it('al cambiar a remoto en el formulario se descarta la ubicación escrita', function () {
    Livewire::test(Listado::class)
        ->call('abrirFormulario')
        ->set('modalidad', 'presencial')
        ->set('ubicacion', 'Lima')
        ->set('modalidad', 'remoto')
        ->assertSet('ubicacion', '')
        ->set('modalidad', 'hibrido')
        ->set('ubicacion', 'Cusco')
        ->set('modalidad', 'presencial')
        ->assertSet('ubicacion', 'Cusco');
});

it('exige al menos una competencia y reconoce sinónimos del catálogo sin duplicarlas', function () {
    Livewire::test(Listado::class)
        ->call('abrirFormulario')
        ->set('titulo', 'Analista BI')
        ->set('competencias', [])
        ->call('crear')
        ->assertHasErrors(['competencias']);

    $powerBi = Competencia::obtenerOCrear('Power BI');
    $powerBi->update(['sinonimos' => ['PowerBI']]);

    Livewire::test(Listado::class)
        ->call('abrirFormulario')
        ->set('titulo', 'Analista BI')
        ->set('competencias', ['PowerBI', 'power bi', 'SQL'])
        ->call('crear')
        ->assertHasNoErrors();

    $vacante = Vacante::where('titulo', 'Analista BI')->firstOrFail();

    expect($vacante->requisitos()->with('competencia')->get()->pluck('competencia.nombre')->all())->toBe(['Power BI', 'SQL'])
        ->and(Competencia::where('nombre_normalizado', 'powerbi')->exists())->toBeFalse();
});

it('no deja al admin crear vacantes: solo las supervisa', function () {
    actuarComo(User::factory()->admin()->create());

    Livewire::test(Listado::class)
        ->set('titulo', 'QA')
        ->set('empresaId', (string) $this->vela->id)
        ->set('competencias', ['Selenium'])
        ->call('crear')
        ->assertForbidden();

    expect(Vacante::sinFiltroDeEmpresa()->where('titulo', 'QA')->exists())->toBeFalse();
});

it('abre el detalle de su vacante y da 404 con la de otra empresa', function () {
    $this->get('/vacantes/'.$this->backend->id)->assertOk()->assertSee('Desarrollador Backend')->assertSee('Requisitos');
    $this->get('/vacantes/'.$this->designer->id)->assertNotFound();
});

it('gestiona requisitos con alta rápida de competencias', function () {
    $componente = Livewire::test(Detalle::class, ['vacante' => $this->backend])
        ->set('competencia', 'Rust')
        ->set('tipo', 'deseable')
        ->set('peso', '4')
        ->set('aniosMinimos', '2')
        ->call('agregarRequisito')
        ->assertHasNoErrors();

    $requisito = Requisito::where('vacante_id', $this->backend->id)->firstOrFail();

    expect(Competencia::where('nombre', 'Rust')->exists())->toBeTrue()
        ->and($requisito->tipo)->toBe(TipoRequisito::Deseable)
        ->and($requisito->peso)->toBe(4)
        ->and($requisito->anios_minimos)->toBe(2)
        ->and($requisito->empresa_id)->toBe($this->nimbus->id);

    // No se repite la misma competencia (sin importar mayúsculas).
    $componente->set('competencia', 'rust')->call('agregarRequisito')->assertHasErrors(['competencia']);

    $componente->call('editarRequisito', $requisito->id)
        ->set('peso', '5')
        ->set('detalleRequisito', 'Servicios de alto rendimiento')
        ->call('guardarRequisito')
        ->assertHasNoErrors();

    expect($requisito->fresh()->peso)->toBe(5);

    $componente->call('confirmarQuitarRequisito', $requisito->id)->call('quitarRequisito');

    expect(Requisito::where('vacante_id', $this->backend->id)->exists())->toBeFalse();
});

it('recorre el ciclo de vida de la vacante', function () {
    $borrador = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Borrador)->create(['titulo' => 'Nueva']);

    $componente = Livewire::test(Detalle::class, ['vacante' => $borrador])
        ->call('cambiarEstado', 'abierta')
        ->assertHasErrors(['estado']);

    expect($borrador->fresh()->estado)->toBe(EstadoVacante::Borrador);

    Requisito::factory()->create(['vacante_id' => $borrador->id]);

    $componente->call('cambiarEstado', 'abierta')->assertHasNoErrors();
    expect($borrador->fresh()->estado)->toBe(EstadoVacante::Abierta)
        ->and($borrador->fresh()->publicada_at)->not->toBeNull();

    $componente->call('cambiarEstado', 'en_revision');
    expect($borrador->fresh()->estado)->toBe(EstadoVacante::EnRevision);

    $componente->call('cambiarEstado', 'cerrada');
    expect($borrador->fresh()->estado)->toBe(EstadoVacante::Cerrada);

    // Cerrada no se puede modificar; sin nadie avisado del cierre se puede reabrir.
    $componente->set('titulo', 'Cambiado')->call('guardarDatos')->assertHasErrors(['titulo']);

    expect($borrador->fresh()->estado)->toBe(EstadoVacante::Cerrada)
        ->and($borrador->fresh()->titulo)->toBe('Nueva')
        ->and($borrador->fresh()->cerrada_at)->not->toBeNull();

    Livewire::test(Detalle::class, ['vacante' => $borrador])->call('cambiarEstado', 'abierta')->assertHasNoErrors();

    expect($borrador->fresh()->estado)->toBe(EstadoVacante::Abierta)
        ->and($borrador->fresh()->cerrada_at)->toBeNull();
});

it('reabre una vacante cerrada solo si nadie recibió el aviso del cierre', function () {
    Requisito::factory()->create(['vacante_id' => $this->backend->id]);
    Postulacion::where('vacante_id', $this->backend->id)->update(['etapa' => EtapaPostulacion::Descartado]);
    Postulacion::factory()->paraVacante($this->backend)->enEtapa(EtapaPostulacion::Contratado)->create();
    Postulacion::factory()->paraVacante($this->backend)->enEtapa(EtapaPostulacion::Descartado)->create();
    $enRevision = Postulacion::factory()->paraVacante($this->backend)->enEtapa(EtapaPostulacion::EnRevision)->create();

    Livewire::test(Detalle::class, ['vacante' => $this->backend])->call('cambiarEstado', 'cerrada')->assertHasNoErrors();

    // Quien seguía en revisión recibió «el proceso se cerró»: reabrir se lo desmentiría.
    Livewire::test(Detalle::class, ['vacante' => $this->backend])
        ->assertSee('Reabrir')
        ->call('cambiarEstado', 'abierta')
        ->assertHasErrors('estado')
        ->assertSee('No se puede reabrir: 1 persona recibió el aviso de que el proceso se cerró. Publica una vacante nueva.');
    expect($this->backend->fresh()->estado)->toBe(EstadoVacante::Cerrada);

    // Con solo contratados y descartados nadie quedó a medias: se reabre.
    $enRevision->forceFill(['etapa' => EtapaPostulacion::Descartado])->save();
    Livewire::test(Detalle::class, ['vacante' => $this->backend])->call('cambiarEstado', 'abierta')->assertHasNoErrors();
    expect($this->backend->fresh()->estado)->toBe(EstadoVacante::Abierta);
});

it('reabrir suma una vacante activa y respeta el límite del plan', function () {
    $this->nimbus->forceFill(['plan' => 'gratis', 'prueba_hasta' => null, 'plan_vence_at' => null])->save();
    Requisito::factory()->create(['vacante_id' => $this->backend->id]);
    Postulacion::where('vacante_id', $this->backend->id)->update(['etapa' => EtapaPostulacion::Descartado]);
    Vacante::where('empresa_id', $this->nimbus->id)->where('id', '!=', $this->backend->id)->update(['estado' => EstadoVacante::Cerrada]);
    $this->backend->forceFill(['estado' => EstadoVacante::Cerrada, 'cerrada_at' => now()])->save();

    $otra = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create();
    Requisito::factory()->create(['vacante_id' => $otra->id]);

    Livewire::test(Detalle::class, ['vacante' => $this->backend])
        ->call('cambiarEstado', 'abierta')
        ->assertHasErrors('estado')
        ->assertSee('permite 1 vacante activa a la vez');
    expect($this->backend->fresh()->estado)->toBe(EstadoVacante::Cerrada);
});

it('guarda los datos de la vacante', function () {
    Livewire::test(Detalle::class, ['vacante' => $this->backend])
        ->set('descripcion', 'APIs REST con Java.')
        ->set('modalidad', 'hibrido')
        ->call('guardarDatos')
        ->assertHasNoErrors()
        ->assertDispatched('vacante-guardada');

    expect($this->backend->fresh()->descripcion)->toBe('APIs REST con Java.');
});

it('guarda cuántos puestos cubre la vacante (1 a 50) y los muestra en la ficha pública', function () {
    expect($this->backend->fresh()->puestos)->toBe(1);

    Livewire::test(Detalle::class, ['vacante' => $this->backend])
        ->assertSet('puestos', '1')
        ->set('puestos', '0')->call('guardarDatos')->assertHasErrors(['puestos'])
        ->set('puestos', '51')->call('guardarDatos')->assertHasErrors(['puestos'])
        ->set('puestos', '3')->call('guardarDatos')->assertHasNoErrors()
        ->assertSee('3 puestos');

    expect($this->backend->fresh()->puestos)->toBe(3);

    $this->backend->update(['estado' => EstadoVacante::Abierta, 'publicada_at' => now()]);
    $this->get(route('empleos.show', $this->backend->id))->assertOk()->assertSee('3 personas')->assertSee('"totalJobOpenings":3', false);
});

it('no cierra una vacante con entrevistas por realizar y nombra a quién', function () {
    $elena = Postulacion::factory()->paraVacante($this->backend)
        ->create(['candidato_id' => Candidato::factory()->create(['nombre' => 'Elena Ruiz'])->id]);
    Entrevista::factory()->count(2)->sequence(['inicia_at' => now()->addDay()], ['inicia_at' => now()->addDays(2)])
        ->create(['postulacion_id' => $elena->id, 'estado' => EstadoEntrevista::Pendiente]);

    Livewire::test(Detalle::class, ['vacante' => $this->backend])
        ->call('cambiarEstado', 'cerrada')
        ->assertHasErrors('estado')
        ->assertSee('La vacante tiene 2 entrevistas por realizar (Elena Ruiz). Cancélalas en «Entrevistas» antes de cerrarla.');

    expect($this->backend->fresh()->estado)->not->toBe(EstadoVacante::Cerrada);
});

it('no cierra una vacante con alguien en Oferta: antes se le contrata o se le descarta', function () {
    $lucia = Postulacion::factory()->paraVacante($this->backend)->enEtapa(EtapaPostulacion::Oferta)
        ->create(['candidato_id' => Candidato::factory()->create(['nombre' => 'Lucía Paredes'])->id]);

    Livewire::test(Detalle::class, ['vacante' => $this->backend])
        ->call('cambiarEstado', 'cerrada')
        ->assertHasErrors('estado')
        ->assertSee('Lucía Paredes está en «Oferta». Antes de cerrar la vacante, en «Selección» muévela a «Contratado» o «Descartado».');
    expect($this->backend->fresh()->estado)->not->toBe(EstadoVacante::Cerrada);

    $lucia->forceFill(['etapa' => EtapaPostulacion::Contratado])->save();
    Livewire::test(Detalle::class, ['vacante' => $this->backend])->call('cambiarEstado', 'cerrada')->assertHasNoErrors();
    expect($this->backend->fresh()->estado)->toBe(EstadoVacante::Cerrada);
});

it('sugiere requisitos de vacantes parecidas (públicas o propias) y no los de otra empresa en borrador', function () {
    app(TenantContext::class)->ejecutarGlobal(function () {
        $publica = Vacante::factory()->deEmpresa($this->vela)->enEstado(EstadoVacante::Abierta)->create(['titulo' => 'Backend Developer']);
        $borradorAjeno = Vacante::factory()->deEmpresa($this->vela)->enEstado(EstadoVacante::Borrador)->create(['titulo' => 'Desarrollador Backend Go']);
        foreach ([[$publica, 'Kotlin'], [$publica, 'SQL'], [$borradorAjeno, 'Golang Secreto']] as [$v, $nombre]) {
            Requisito::factory()->create(['vacante_id' => $v->id, 'competencia_id' => Competencia::obtenerOCrear($nombre)->id]);
        }
        Requisito::factory()->create(['vacante_id' => $this->backend->id, 'competencia_id' => Competencia::obtenerOCrear('SQL')->id]);
    });

    expect(app(SugerenciasDeRequisitos::class)->para($this->backend))->toBe(['Kotlin']);

    Livewire::test(Detalle::class, ['vacante' => $this->backend])
        ->assertSee('Se piden en vacantes parecidas')
        ->call('usarSugerencia', 'Kotlin')
        ->assertSet('competencia', 'Kotlin');
});

/** Crea una vacante abierta de Vela con esos requisitos (para las sugerencias). */
function vacanteParecidaCon(Empresa $empresa, string $titulo, array $competencias): Vacante
{
    return app(TenantContext::class)->ejecutarGlobal(function () use ($empresa, $titulo, $competencias) {
        $vacante = Vacante::factory()->deEmpresa($empresa)->enEstado(EstadoVacante::Abierta)->create(['titulo' => $titulo]);
        foreach ($competencias as $nombre) {
            Requisito::factory()->create(['vacante_id' => $vacante->id, 'competencia_id' => Competencia::obtenerOCrear($nombre)->id]);
        }

        return $vacante;
    });
}

it('las sugerencias se guían por la especialidad del título, no por el cargo', function () {
    $datos = app(TenantContext::class)->ejecutarGlobal(fn () => Vacante::factory()->deEmpresa($this->nimbus)->create(['titulo' => 'Analista de Datos Senior']));
    vacanteParecidaCon($this->vela, 'Analista Contable', ['NIIF', 'SAP']);
    vacanteParecidaCon($this->vela, 'Analista de Créditos', ['NIIF', 'Riesgo crediticio']);
    vacanteParecidaCon($this->vela, 'Ingeniero de Datos', ['SQL', 'Python']);
    vacanteParecidaCon($this->vela, 'Analista de datos (BI)', ['SQL', 'Power BI']);

    // «Datos» es la única palabra de especialidad: las dos vacantes «… de Datos» coinciden del todo y las contables no
    // cuentan aunque compartan «Analista». SQL va primero porque lo piden las dos.
    expect(app(SugerenciasDeRequisitos::class)->para($datos))->toBe(['SQL', 'Power BI', 'Python']);
});

it('no sugiere lo que pide una sola vacante que solo se parece a medias', function () {
    $react = app(TenantContext::class)->ejecutarGlobal(fn () => Vacante::factory()->deEmpresa($this->nimbus)->create(['titulo' => 'Desarrollador Frontend React']));
    vacanteParecidaCon($this->vela, 'Frontend Developer', ['Vue', 'CSS']);
    vacanteParecidaCon($this->vela, 'Desarrollador Frontend Angular', ['CSS', 'Angular']);
    vacanteParecidaCon($this->vela, 'Desarrollador Backend', ['Java']);

    expect(app(SugerenciasDeRequisitos::class)->para($react))->toBe(['CSS']);

    vacanteParecidaCon($this->vela, 'React Frontend Engineer', ['TypeScript']);
    expect(app(SugerenciasDeRequisitos::class)->para($react))->toBe(['CSS', 'TypeScript']);
});

it('las vacantes de la propia empresa pesan más y sin vacantes parecidas no se sugiere nada', function () {
    $qa = app(TenantContext::class)->ejecutarGlobal(fn () => Vacante::factory()->deEmpresa($this->nimbus)->create(['titulo' => 'QA Engineer']));
    expect(app(SugerenciasDeRequisitos::class)->para($qa))->toBe([]);

    vacanteParecidaCon($this->vela, 'QA Analyst', ['Selenium']);
    vacanteParecidaCon($this->nimbus, 'QA Automation', ['Cypress']);
    vacanteParecidaCon($this->vela, 'DevOps Engineer', ['Docker', 'Kubernetes']);

    expect(app(SugerenciasDeRequisitos::class)->para($qa))->toBe(['Cypress', 'Selenium']);
});

it('al crear una vacante sugiere requisitos mientras se escribe el título y los agrega con un clic', function () {
    vacanteParecidaCon($this->vela, 'Ingeniero de Datos', ['SQL', 'Python']);
    vacanteParecidaCon($this->vela, 'Analista de datos (BI)', ['SQL', 'Power BI']);

    $componente = Livewire::test(Listado::class)
        ->call('abrirFormulario')
        ->assertViewHas('sugeridas', [])
        ->set('titulo', 'Analista de Datos')
        ->assertViewHas('sugeridas', ['SQL', 'Power BI', 'Python'])
        ->assertSee('Se piden en vacantes parecidas')
        ->call('usarSugerencia', 'SQL')
        ->call('usarSugerencia', 'sql');

    // Elegida una vez (sin repetir por mayúsculas) y fuera de las sugerencias.
    expect($componente->get('competencias'))->toBe(['SQL']);
    $componente->assertViewHas('sugeridas', ['Power BI', 'Python']);
});
