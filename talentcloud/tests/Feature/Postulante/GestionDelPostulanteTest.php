<?php

use App\Enums\EstadoDeMiPostulacion;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Enums\Jornada;
use App\Enums\Modalidad;
use App\Enums\MotivoDescarte;
use App\Enums\MotorMatching;
use App\Enums\NivelCoincidencia;
use App\Enums\TipoRequisito;
use App\Jobs\CalcularEncajes;
use App\Livewire\Postulante\MisPostulaciones;
use App\Livewire\Postulante\Vacantes;
use App\Matching\MatchResult;
use App\Matching\RequisitoMatch;
use App\Models\Candidato;
use App\Models\Competencia;
use App\Models\Cv;
use App\Models\Empresa;
use App\Models\Encaje;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\User;
use App\Models\Vacante;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/*
 * El postulante ordena su lista («Quitar de mi lista», que solo oculta) y encuentra vacantes según lo que dice su CV
 * (análisis básico: los requisitos que el CV nombra, con sus sinónimos).
 */

beforeEach(function () {
    Queue::fake();

    app(TenantContext::class)->ejecutarGlobal(function () {
        $this->nimbus = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
        $this->marta = User::factory()->deEmpresa($this->nimbus)->reclutador()->create();

        $requisitos = fn (Vacante $v, array $lista) => collect($lista)->each(fn ($r, $i) => Requisito::factory()->create([
            'vacante_id' => $v->id, 'competencia_id' => Competencia::obtenerOCrear($r[0])->id, 'tipo' => $r[1], 'orden' => $i,
        ]));

        $this->backend = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create([
            'titulo' => 'Desarrollador Backend', 'modalidad' => Modalidad::Remoto, 'ubicacion' => null, 'jornada' => Jornada::Completa,
            'creada_por' => $this->marta->id, 'publicada_at' => now()->subDays(5),
        ]);
        $requisitos($this->backend, [['Java', TipoRequisito::Obligatorio], ['Docker', TipoRequisito::Deseable]]);

        $this->cocina = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create([
            'titulo' => 'Cocinero de Línea', 'modalidad' => Modalidad::Presencial, 'ubicacion' => 'Trujillo', 'jornada' => Jornada::Parcial,
            'creada_por' => $this->marta->id, 'publicada_at' => now()->subDay(),
        ]);
        $requisitos($this->cocina, [['Manipulación de alimentos', TipoRequisito::Obligatorio]]);
    });

    $this->renzo = User::factory()->postulante()->create(['name' => 'Renzo Paredes']);
    $this->candidato = Candidato::factory()->create(['nombre' => 'Renzo Paredes', 'user_id' => $this->renzo->id]);
    $this->cv = Cv::factory()->procesado('Cinco años con Java y Spring Boot. Uso de Docker en producción.')
        ->create(['candidato_id' => $this->candidato->id]);

    actuarComo($this->renzo);
});

function postulacionDeRenzo(object $prueba, Vacante $vacante, EtapaPostulacion $etapa): Postulacion
{
    return app(TenantContext::class)->ejecutarGlobal(fn () => Postulacion::factory()->paraVacante($vacante)
        ->enEtapa($etapa)->create(['candidato_id' => $prueba->candidato->id]));
}

// — Quitar de mi lista —

it('quita de su lista una postulación finalizada sin borrarla: la empresa la sigue viendo', function () {
    $descartada = postulacionDeRenzo($this, $this->backend, EtapaPostulacion::Descartado);

    Livewire::test(MisPostulaciones::class)
        ->assertSee('Desarrollador Backend')
        ->assertSee('Quitar las finalizadas (1)')
        ->call('verDetalle', $descartada->id)
        ->call('confirmarQuitar')
        ->assertSee('No se borra nada')
        ->call('quitar')
        ->assertDispatched('postulaciones-quitadas')
        ->assertDontSeeHtml('wire:key="mi-postulacion-'.$descartada->id.'"')
        ->assertSee('Ver las que quitaste (1)');

    $fila = Postulacion::sinFiltroDeEmpresa()->find($descartada->id);
    expect($fila)->not->toBeNull()
        ->and($fila->oculta_para_postulante_at)->not->toBeNull()
        ->and($fila->etapa)->toBe(EtapaPostulacion::Descartado)
        ->and($fila->retirada_at)->toBeNull();
});

it('quitar una postulación en curso primero la retira (la empresa la ve como retirada)', function () {
    $enCurso = postulacionDeRenzo($this, $this->backend, EtapaPostulacion::EnRevision);

    Livewire::test(MisPostulaciones::class)
        ->call('verDetalle', $enCurso->id)
        ->call('confirmarQuitar')
        ->assertSee('primero se retira')
        ->assertSee('Retirar y quitar')
        ->call('quitar');

    $fila = Postulacion::sinFiltroDeEmpresa()->find($enCurso->id);
    expect($fila->retirada_at)->not->toBeNull()
        ->and($fila->etapa)->toBe(EtapaPostulacion::Descartado)
        ->and($fila->oculta_para_postulante_at)->not->toBeNull();
});

it('el detalle ordena el proceso: pasos con fecha, siguiente paso destacado y datos en filas', function () {
    $enCurso = postulacionDeRenzo($this, $this->backend, EtapaPostulacion::EnRevision);

    Livewire::test(MisPostulaciones::class)
        ->call('verDetalle', $enCurso->id)
        ->assertSeeHtml('aria-current="step"')
        ->assertSee('Siguiente paso')
        ->assertSee('Si avanzas, te invitarán a una entrevista.')
        ->assertSee('Recorrido')
        ->assertSee('Retirar postulación')
        ->assertDontSee('Estado: En revisión');
});

it('«Quitar las finalizadas» no toca las que siguen en curso', function () {
    $descartada = postulacionDeRenzo($this, $this->backend, EtapaPostulacion::Descartado);
    $enCurso = postulacionDeRenzo($this, $this->cocina, EtapaPostulacion::Entrevista);

    Livewire::test(MisPostulaciones::class)->call('quitarFinalizadas')->assertSee('Cocinero de Línea');

    expect(Postulacion::sinFiltroDeEmpresa()->find($descartada->id)->oculta_para_postulante_at)->not->toBeNull()
        ->and(Postulacion::sinFiltroDeEmpresa()->find($enCurso->id)->oculta_para_postulante_at)->toBeNull()
        ->and(Postulacion::sinFiltroDeEmpresa()->find($enCurso->id)->retirada_at)->toBeNull();
});

it('puede ver las que quitó y volver a mostrarlas', function () {
    $descartada = postulacionDeRenzo($this, $this->backend, EtapaPostulacion::Descartado);
    $pantalla = Livewire::test(MisPostulaciones::class)->call('quitarFinalizadas');

    $pantalla->call('alternarQuitadas')
        ->assertSee('Estas son las postulaciones que quitaste')
        ->assertSee('Desarrollador Backend')
        ->call('verDetalle', $descartada->id)
        ->assertSee('Volver a mostrar en mi lista')
        ->call('volverAMostrar')
        ->call('alternarQuitadas')
        ->assertSee('Desarrollador Backend');

    expect(Postulacion::sinFiltroDeEmpresa()->find($descartada->id)->oculta_para_postulante_at)->toBeNull();
});

it('no puede quitar la postulación de otra persona', function () {
    $ajena = app(TenantContext::class)->ejecutarGlobal(fn () => Postulacion::factory()->paraVacante($this->backend)
        ->enEtapa(EtapaPostulacion::Descartado)->create(['candidato_id' => Candidato::factory()->create()->id]));

    Livewire::test(MisPostulaciones::class)->call('verDetalle', $ajena->id)->assertNotFound();
    expect(Postulacion::sinFiltroDeEmpresa()->find($ajena->id)->oculta_para_postulante_at)->toBeNull();
});

// — Resumen, siguiente paso y vacantes para ti —

it('muestra un resumen, el siguiente paso de cada proceso y las vacantes donde mejor encaja', function () {
    postulacionDeRenzo($this, $this->cocina, EtapaPostulacion::EnRevision);
    calcularEncajesDe($this->cv);

    Livewire::test(MisPostulaciones::class)
        ->assertSee('En curso')
        ->assertSee('Finalizadas')
        ->assertSee(EstadoDeMiPostulacion::EnRevision->siguientePaso())
        ->assertSee('Vacantes para ti')
        ->assertSeeHtml('wire:key="para-ti-'.$this->backend->id.'"')
        ->assertDontSeeHtml('wire:key="para-ti-'.$this->cocina->id.'"');
});

it('sin postulaciones igual le sugiere vacantes (la pantalla nunca queda vacía)', function () {
    calcularEncajesDe($this->cv);

    Livewire::test(MisPostulaciones::class)
        ->assertSee('Todavía no tienes postulaciones')
        ->assertSee('Vacantes para ti')
        ->assertDontSee('Entrevistas próximas');
});

// — Retroalimentación al no ser seleccionado —

it('si no siguió, ve el motivo, lo que su CV mostró y qué reforzar (nunca las notas internas)', function () {
    $descartada = postulacionDeRenzo($this, $this->backend, EtapaPostulacion::Descartado);
    $requisitos = app(TenantContext::class)->ejecutarGlobal(fn () => $this->backend->requisitos()->orderBy('orden')->get());
    $detalle = (new MatchResult(50, [
        new RequisitoMatch($requisitos[0]->id, 'Java', 90, NivelCoincidencia::Coincide, 'Java 5 años', 'ok'),
        new RequisitoMatch($requisitos[1]->id, 'Docker', 0, NivelCoincidencia::NoEncontrado, null, 'no'),
    ], MotorMatching::Fake))->aArreglo();
    app(TenantContext::class)->ejecutarGlobal(fn () => Postulacion::whereKey($descartada->id)->update([
        'match_detalle' => json_encode($detalle), 'motivo_descarte' => MotivoDescarte::Experiencia->value,
    ]));

    Livewire::test(MisPostulaciones::class)
        ->call('verDetalle', $descartada->id)
        ->assertSee('Para tus próximas postulaciones')
        ->assertSee(MotivoDescarte::Experiencia->paraElPostulante())
        ->assertSee('Tu CV mostró: Java.')
        ->assertSee('Si tienes experiencia en Docker')
        ->assertDontSee(MotivoDescarte::Experiencia->etiqueta());
});

it('una postulación en curso no muestra retroalimentación', function () {
    $enCurso = postulacionDeRenzo($this, $this->backend, EtapaPostulacion::EnRevision);

    Livewire::test(MisPostulaciones::class)->call('verDetalle', $enCurso->id)->assertDontSee('Para tus próximas postulaciones');
});

// — Vacantes según el CV —

it('muestra el encaje de su CV con cada vacante y recomienda solo donde encaja', function () {
    // La primera carga muestra lo que el CV nombra y pide el encaje con IA.
    Livewire::test(Vacantes::class)
        ->assertSee('Tu CV nombra lo obligatorio')
        ->assertSee('Tu CV nombra 2 de 2 requisitos')
        ->assertSee('Tu CV nombra 0 de 1 requisito')
        ->assertSeeHtml('La IA ya comparó tu CV con <strong class="tabular">0 de 2</strong> vacantes')
        ->assertSee('Calculando encaje…')
        ->assertSee('Según lo que nombra tu CV');
    Queue::assertPushed(CalcularEncajes::class, fn (CalcularEncajes $job) => $job->cvId === $this->cv->id);
    calcularEncajesDe($this->cv);

    Livewire::test(Vacantes::class)
        ->assertSee('Recomendadas para ti')
        ->assertSeeHtml('wire:key="recomendada-'.$this->backend->id.'"')
        ->assertDontSeeHtml('wire:key="recomendada-'.$this->cocina->id.'"')
        ->assertSee('Encaje alto')
        ->assertSee('Cumples lo obligatorio')
        ->assertSee('Para encajar mejor: Manipulación de alimentos')
        ->assertDontSee('La IA ya comparó')
        ->assertDontSee('Calculando encaje…')
        // Lo calculó el análisis básico de respaldo (la IA no respondió): no se presenta como IA.
        ->assertSee('Análisis básico')
        ->assertSee('Según lo que nombra tu CV')
        ->assertDontSee('Elegidas con IA');

    // Calculado por el servicio de IA: violeta y sello.
    Encaje::query()->update(['motor' => MotorMatching::Http->value]);
    Livewire::test(Vacantes::class)
        ->assertSee('Elegidas con IA')
        ->assertDontSee('Análisis básico')
        ->assertDontSee('Según lo que nombra tu CV');
});

it('con el encaje calculado, ordena por su porcentaje y no por el del análisis básico', function () {
    calcularEncajesDe($this->cv);
    // El análisis básico pone primero la de backend; el encaje calculado dice lo contrario.
    Encaje::where('vacante_id', $this->cocina->id)->update(['puntaje' => 95, 'obligatorios_faltantes' => 0]);
    Encaje::where('vacante_id', $this->backend->id)->update(['puntaje' => 10, 'obligatorios_faltantes' => 0]);

    $html = Livewire::test(Vacantes::class)->set('ordenar', 'compatibles')->html();
    expect(strpos($html, 'Cocinero de Línea'))->toBeLessThan(strpos($html, 'Desarrollador Backend'));
});

it('ordena por compatibilidad y filtra las que su CV cumple en lo obligatorio', function () {
    // Por fecha, la de cocina (más reciente) va primero; por compatibilidad, la de backend.
    $porEncaje = Livewire::test(Vacantes::class)->set('ordenar', 'compatibles');
    $html = $porEncaje->html();
    expect(strpos($html, 'Desarrollador Backend'))->toBeLessThan(strpos($html, 'Cocinero de Línea'));
    // La lista ya empieza por las de mejor encaje: no se repiten arriba como recomendadas.
    $porEncaje->assertDontSee('Recomendadas para ti')->assertSee('Todas las vacantes');

    Livewire::test(Vacantes::class)->set('soloCompatibles', true)
        ->assertSee('Desarrollador Backend')
        ->assertDontSee('Cocinero de Línea')
        ->assertSee('1 vacante abierta con esos filtros');
});

it('no recomienda una vacante a la que ya postuló', function () {
    postulacionDeRenzo($this, $this->backend, EtapaPostulacion::EnRevision);

    // La de cocina no encaja con el CV: sin candidata, no hay recomendación.
    calcularEncajesDe($this->cv);
    Livewire::test(Vacantes::class)->assertDontSee('Recomendadas para ti');
});

it('filtra por lugar y por jornada', function () {
    Livewire::test(Vacantes::class)->set('lugar', 'Trujillo')->assertSee('Cocinero de Línea')->assertDontSee('Desarrollador Backend');
    Livewire::test(Vacantes::class)->set('jornada', 'completa')->assertSee('Desarrollador Backend')->assertDontSee('Cocinero de Línea');
});

it('sin un CV listo invita a subirlo y no ofrece ordenar por compatibilidad', function () {
    $this->cv->delete();

    Livewire::test(Vacantes::class)
        ->assertSee('Subir mi CV')
        ->assertDontSee('Recomendadas para ti')
        ->assertDontSee('Mejor encaje con mi CV')
        ->assertDontSee('Tu CV nombra');
});

/** Ejecuta el cálculo del encaje (la cola está simulada en este archivo). */
function calcularEncajesDe(Cv $cv): void
{
    app()->call([new CalcularEncajes($cv->id), 'handle']);
}
