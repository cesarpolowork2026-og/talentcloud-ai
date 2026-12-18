<?php

use App\DTO\ResumenDelCv;
use App\Enums\EstadoEntrevista;
use App\Enums\EtapaPostulacion;
use App\Livewire\Postulaciones\Detalle;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Empresa;
use App\Models\Entrevista;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Entrevistas\CambiarEstadoEntrevista;
use App\Services\Postulaciones\MoverPostulacion;
use App\Tenancy\TenantContext;
use Livewire\Livewire;

/** Lo que MS2 guarda en cvs.datos_estructurados (forma del contrato, versión 1). */
function datosDeCvDePrueba(array $cambios = []): array
{
    return array_merge([
        'version' => 1,
        'experiencia_total_anios' => 3.7,
        'cargos' => [
            ['cargo' => 'Practicante de Sistemas', 'organizacion' => 'Municipalidad de Ate', 'desde' => 2024, 'hasta' => 2024, 'evidencia' => '…'],
            ['cargo' => 'Desarrollador Backend', 'organizacion' => 'Soluciones Web', 'desde' => 2025, 'hasta' => null, 'evidencia' => '…'],
            ['cargo' => 'Desarrollador freelance', 'organizacion' => null, 'desde' => null, 'hasta' => null, 'evidencia' => '…'],
        ],
        'certificaciones' => [['nombre' => 'Oracle Certified Associate, Java SE 8', 'evidencia' => '…']],
        'competencias' => [
            ['nombre' => 'Git', 'anios' => 1.7, 'dudosa' => false, 'competencia_id' => 1, 'seccion' => 'experiencia', 'evidencia' => '…'],
            ['nombre' => 'Java', 'anios' => 3.0, 'dudosa' => false, 'competencia_id' => 2, 'seccion' => 'experiencia', 'evidencia' => '…'],
            ['nombre' => 'Kubernetes', 'anios' => null, 'dudosa' => true, 'competencia_id' => 3, 'seccion' => 'perfil', 'evidencia' => '…'],
        ],
        'secciones' => [['orden' => 0, 'nombre' => 'encabezado', 'titulo' => null], ['orden' => 1, 'nombre' => 'experiencia', 'titulo' => 'Experiencia']],
    ], $cambios);
}

beforeEach(function () {
    $this->empresa = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
    $this->marta = User::factory()->deEmpresa($this->empresa)->reclutador()->create(['name' => 'Marta Solís']);
    $this->vacante = Vacante::factory()->deEmpresa($this->empresa)->create(['titulo' => 'Desarrollador Backend']);
    $this->candidato = Candidato::factory()->create(['nombre' => 'Elena Ruiz']);
    $this->cv = Cv::factory()->procesado('Desarrolladora con Java y Git.')->create([
        'candidato_id' => $this->candidato->id,
        'nombre_original' => 'CV_Elena.pdf',
        'datos_estructurados' => datosDeCvDePrueba(),
    ]);
    $this->postulacion = Postulacion::factory()->paraVacante($this->vacante)->create(['candidato_id' => $this->candidato->id, 'etapa' => EtapaPostulacion::Postulado, 'orden' => 0]);

    actuarComo($this->marta);
});

it('ordena lo que la IA extrajo del CV y dice lo que el CV no indica', function () {
    $resumen = ResumenDelCv::desde(datosDeCvDePrueba());

    expect($resumen->experienciaAnios)->toBe(3.7)
        // El cargo actual primero; la competencia dudosa no se muestra como acreditada.
        ->and(array_column($resumen->cargos, 'cargo'))->toBe(['Desarrollador Backend', 'Practicante de Sistemas', 'Desarrollador freelance'])
        ->and($resumen->cargos[0]['periodo'])->toBe('2025 – hoy')
        ->and(array_column($resumen->competencias, 'nombre'))->toBe(['Java', 'Git'])
        ->and($resumen->faltantes)->toBe(['Un cargo no indica fechas.', 'No indica formación académica.'])
        ->and(ResumenDelCv::anios(3.7))->toBe('3,7 años')
        ->and(ResumenDelCv::desde(null))->toBeNull();
});

it('la ficha lleva el nombre como título y el resumen del CV con el sello de IA', function () {
    Livewire::test(Detalle::class, ['postulacion' => $this->postulacion])
        ->assertSeeHtml('<h1')
        ->assertSee('Elena Ruiz')
        ->assertSee('Postulación a Desarrollador Backend')
        ->assertSee('Resumen del CV')
        ->assertSee('3,7 años')
        ->assertSee('Soluciones Web')->assertSee('2025 – hoy')
        ->assertSee('Oracle Certified Associate, Java SE 8')
        ->assertSee('Lo que el CV no dice')
        ->assertSee('No indica formación académica.');
});

it('sin datos estructurados no inventa un resumen', function () {
    $this->cv->forceFill(['datos_estructurados' => null])->save();

    Livewire::test(Detalle::class, ['postulacion' => $this->postulacion])->assertDontSee('Resumen del CV');
});

it('con la IA encendida y el CV sin analizar, dice que el resumen está pendiente', function () {
    config(['talentcloud.ia.habilitada' => true]);
    $this->cv->forceFill(['datos_estructurados' => null])->save();

    Livewire::test(Detalle::class, ['postulacion' => $this->postulacion])
        ->assertSeeHtml('data-analisis-pendiente')
        ->assertSee('La IA todavía no analiza este CV');
});

it('sugiere el siguiente paso y su atajo mueve con las reglas de siempre', function () {
    Livewire::test(Detalle::class, ['postulacion' => $this->postulacion])
        ->assertSee('Siguiente paso')
        ->assertSee('Pasar a En revisión')
        ->call('moverAEtapa', EtapaPostulacion::EnRevision->value)
        ->assertHasNoErrors()
        ->assertSee('Programar entrevista');

    expect($this->postulacion->fresh()->etapa)->toBe(EtapaPostulacion::EnRevision);

    // El atajo no salta reglas: Oferta exige una entrevista realizada.
    Livewire::test(Detalle::class, ['postulacion' => $this->postulacion])
        ->call('moverAEtapa', EtapaPostulacion::Oferta->value)
        ->assertHasErrors('etapaDestino');
});

it('pide cerrar una entrevista que ya pasó antes de cualquier otra cosa', function () {
    app(MoverPostulacion::class)->ejecutar($this->postulacion, EtapaPostulacion::Entrevista, 0, $this->marta);
    Entrevista::factory()->create([
        'postulacion_id' => $this->postulacion->id, 'entrevistador_id' => $this->marta->id,
        'inicia_at' => now()->subDay(), 'duracion_min' => 45, 'estado' => EstadoEntrevista::Pendiente,
    ]);

    Livewire::test(Detalle::class, ['postulacion' => $this->postulacion])
        ->assertSee('márcala como realizada')
        ->assertSee('Cerrar la entrevista');
});

it('muestra el historial con quién hizo cada cosa, también la entrevista realizada', function () {
    app(MoverPostulacion::class)->ejecutar($this->postulacion, EtapaPostulacion::Entrevista, 0, $this->marta);
    $entrevista = Entrevista::factory()->create([
        'postulacion_id' => $this->postulacion->id, 'entrevistador_id' => $this->marta->id,
        'inicia_at' => now()->subHours(3), 'duracion_min' => 45, 'estado' => EstadoEntrevista::Confirmada,
    ]);
    app(CambiarEstadoEntrevista::class)->completar($entrevista);

    Livewire::test(Detalle::class, ['postulacion' => $this->postulacion])
        ->assertSee('Historial')
        ->assertSee('Elena Ruiz avanzó a «Entrevista».')
        ->assertSee('Se realizó la entrevista de Elena Ruiz')
        ->assertSee('Marta Solís');
});

it('muestra los otros procesos de la persona en la misma empresa y nunca los de otra', function () {
    $otraVacante = Vacante::factory()->deEmpresa($this->empresa)->create(['titulo' => 'Analista de Datos']);
    Postulacion::factory()->paraVacante($otraVacante)->create(['candidato_id' => $this->candidato->id]);

    $ajena = Empresa::factory()->create(['nombre' => 'Vela Studio']);
    app(TenantContext::class)->ejecutarGlobal(function () use ($ajena) {
        $vacanteAjena = Vacante::factory()->deEmpresa($ajena)->create(['titulo' => 'Diseñadora UX']);
        Postulacion::factory()->paraVacante($vacanteAjena)->create(['candidato_id' => $this->candidato->id]);
    });

    Livewire::test(Detalle::class, ['postulacion' => $this->postulacion])
        ->assertSee('Otros procesos de esta persona')
        ->assertSee('Analista de Datos')
        ->assertDontSee('Diseñadora UX');
});
