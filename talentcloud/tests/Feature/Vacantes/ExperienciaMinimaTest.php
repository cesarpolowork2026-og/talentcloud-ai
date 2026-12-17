<?php

use App\Enums\EstadoVacante;
use App\Livewire\Postulaciones\Detalle as FichaDePostulacion;
use App\Livewire\Seleccion\Central;
use App\Livewire\Vacantes\Detalle;
use App\Models\Candidato;
use App\Models\Competencia;
use App\Models\Cv;
use App\Models\Empresa;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Support\DatosEstructurados;
use App\Support\ExperienciaPedida;
use App\Tenancy\TenantContext;
use Livewire\Livewire;

/** Un CV procesado con el análisis de la IA: años totales y cargos (con o sin fecha de inicio). */
function cvConExperiencia(Candidato $candidato, ?float $anios, array $cargos = []): Cv
{
    return Cv::factory()->procesado()->create([
        'candidato_id' => $candidato->id,
        'datos_estructurados' => ['experiencia_total_anios' => $anios, 'cargos' => $cargos, 'competencias' => [], 'secciones' => []],
    ]);
}

beforeEach(function () {
    app(TenantContext::class)->ejecutarGlobal(function () {
        $this->empresa = Empresa::factory()->create(['nombre' => 'Andes Logística']);
        $this->reclutador = User::factory()->deEmpresa($this->empresa)->reclutador()->create();
        $this->vacante = Vacante::factory()->deEmpresa($this->empresa)->create([
            'titulo' => 'Asistente de Logística', 'estado' => EstadoVacante::Abierta, 'publicada_at' => now(),
        ]);
    });
    actuarComo($this->reclutador);
});

// — La comparación —

it('compara la experiencia del CV con la mínima sin afirmar lo que no sabe', function (?float $anios, array $cargos, string $estado, string $fragmento) {
    $experiencia = ExperienciaPedida::de(2, ['experiencia_total_anios' => $anios, 'cargos' => $cargos]);

    expect($experiencia->estado)->toBe($estado)
        ->and($experiencia->texto())->toContain($fragmento)
        ->and($experiencia->texto())->toContain('pide desde 2 años');
})->with([
    'cumple' => [3.5, [['desde' => 2021]], ExperienciaPedida::CUMPLE, '3,5 años de experiencia según el CV'],
    'justo el mínimo' => [2.0, [['desde' => 2022]], ExperienciaPedida::CUMPLE, '2 años de experiencia según el CV'],
    'no alcanza' => [1.0, [['desde' => 2024]], ExperienciaPedida::POR_DEBAJO, '1 año de experiencia según el CV'],
    'cargos sin fecha: por confirmar' => [1.0, [['desde' => 2024], ['desde' => null]], ExperienciaPedida::POR_CONFIRMAR, 'un cargo no indica fechas'],
    'sin cálculo' => [null, [], ExperienciaPedida::SIN_DATO, 'no pudo calcular'],
]);

it('sin experiencia mínima no hay comparación', function () {
    expect(ExperienciaPedida::de(null, ['experiencia_total_anios' => 5]))->toBeNull();
});

it('al postulante se lo dice en positivo y le sugiere qué completar', function () {
    expect(ExperienciaPedida::de(3, ['experiencia_total_anios' => 1, 'cargos' => []])->textoParaPostulante())
        ->toContain('tu CV muestra 1 año')
        ->toContain('agrégala con sus fechas')
        ->not->toContain('no cumples');
});

// — La vacante —

it('guarda la experiencia mínima (1 a 30, opcional) y la muestra en la ficha pública y en schema.org', function () {
    Livewire::test(Detalle::class, ['vacante' => $this->vacante])
        ->set('experienciaMinima', '0')->call('guardarDatos')->assertHasErrors(['experienciaMinima'])
        ->set('experienciaMinima', '31')->call('guardarDatos')->assertHasErrors(['experienciaMinima'])
        ->set('experienciaMinima', '2')->call('guardarDatos')->assertHasNoErrors();

    $vacante = $this->vacante->fresh();
    expect($vacante->experiencia_minima)->toBe(2)
        ->and(DatosEstructurados::ofertaDeEmpleo($vacante)['experienceRequirements']['monthsOfExperience'])->toBe(24);

    $this->get(route('empleos.show', $vacante->id))->assertOk()->assertSee('Desde 2 años');

    Livewire::test(Detalle::class, ['vacante' => $vacante])
        ->set('experienciaMinima', '')->call('guardarDatos')->assertHasNoErrors();
    expect($this->vacante->fresh()->experiencia_minima)->toBeNull();
});

// — Las pantallas que dependen de ella —

it('la ficha de la postulación y el ranking comparan con el CV enviado; el porcentaje no cambia', function () {
    $this->vacante->update(['experiencia_minima' => 3]);
    [$conExperiencia, $sinFechas] = app(TenantContext::class)->ejecutarGlobal(function () {
        $ana = Candidato::factory()->create(['nombre' => 'Ana Quispe']);
        $luis = Candidato::factory()->create(['nombre' => 'Luis Ramos']);
        $cvAna = cvConExperiencia($ana, 4.0, [['desde' => 2020]]);
        $cvLuis = cvConExperiencia($luis, 1.0, [['desde' => 2024], ['desde' => null]]);

        return [
            Postulacion::factory()->paraVacante($this->vacante)->create(['candidato_id' => $ana->id, 'cv_id' => $cvAna->id, 'match_score' => 60]),
            Postulacion::factory()->paraVacante($this->vacante)->create(['candidato_id' => $luis->id, 'cv_id' => $cvLuis->id, 'match_score' => 80]),
        ];
    });

    Livewire::test(FichaDePostulacion::class, ['postulacion' => $conExperiencia])
        ->assertSee('4 años de experiencia según el CV (la vacante pide desde 3 años)');

    $ranking = Livewire::withQueryParams(['vista' => 'ranking'])->test(Central::class, ['vacante' => $this->vacante])
        ->assertSee('4 años de exp.')
        ->assertSee('Exp. por confirmar (pide 3)');

    // El orden lo sigue dando la coincidencia: la experiencia solo informa.
    $html = $ranking->html();
    expect(strpos($html, 'Luis Ramos'))->toBeLessThan(strpos($html, 'Ana Quispe'))
        ->and($sinFechas->fresh()->match_score)->toEqual(80);
});

it('una vacante sin experiencia mínima no suma la consulta ni la etiqueta al ranking', function () {
    app(TenantContext::class)->ejecutarGlobal(function () {
        $ana = Candidato::factory()->create(['nombre' => 'Ana Quispe']);
        Postulacion::factory()->paraVacante($this->vacante)->create(['candidato_id' => $ana->id, 'cv_id' => cvConExperiencia($ana, 4.0)->id, 'match_score' => 60]);
    });

    Livewire::withQueryParams(['vista' => 'ranking'])->test(Central::class, ['vacante' => $this->vacante])
        ->assertDontSee('de exp.')
        ->assertDontSee('Exp. sin calcular');
});

// — El nombre con que queda una competencia —

it('al agregar un sinónimo con nivel dice con qué nombre quedó y dónde va el nivel', function () {
    app(TenantContext::class)->ejecutarGlobal(fn () => Competencia::create(['nombre' => 'Excel', 'categoria' => 'Datos', 'sinonimos' => ['Excel avanzado', 'Microsoft Excel']]));

    $pantalla = Livewire::test(Detalle::class, ['vacante' => $this->vacante])
        ->set('competencia', 'Excel avanzado')->call('agregarRequisito')
        ->assertHasNoErrors()
        ->assertSee('«Excel avanzado» se agregó como «Excel», su nombre en el catálogo. El nivel no es otra competencia');

    expect($this->vacante->requisitos()->with('competencia')->get()->pluck('competencia.nombre')->all())->toBe(['Excel']);

    // Otra vez, ya pedida: el error explica que es la misma.
    $pantalla->set('competencia', 'excel avanzado')->call('agregarRequisito')
        ->assertHasErrors(['competencia'])
        ->assertSee('«excel avanzado» es «Excel» en el catálogo, y la vacante ya la pide. Para pedir un nivel, edita ese requisito');

    // Con su nombre no hay aviso.
    $pantalla->set('competencia', 'Logística inversa')->call('agregarRequisito')->assertHasNoErrors()->assertSet('avisoRequisito', null);
});
