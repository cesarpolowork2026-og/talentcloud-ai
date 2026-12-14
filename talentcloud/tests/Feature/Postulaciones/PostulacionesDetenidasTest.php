<?php

use App\Enums\EstadoEntrevista;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Livewire\Dashboard\Panel;
use App\Livewire\Entrevistas\Listado;
use App\Livewire\Postulaciones\Detalle;
use App\Livewire\Seleccion\Central;
use App\Models\Candidato;
use App\Models\Empresa;
use App\Models\Entrevista;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Dashboard\DashboardService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-14 09:00');

    $this->empresa = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
    $this->marta = User::factory()->deEmpresa($this->empresa)->reclutador()->create(['name' => 'Marta Solís']);
    $this->vacante = Vacante::factory()->deEmpresa($this->empresa)->enEstado(EstadoVacante::Abierta)->create(['titulo' => 'Desarrollador Backend']);

    // Una postulación en una etapa, con su último cambio de etapa hace $dias días.
    $this->enEtapa = function (string $nombre, EtapaPostulacion $etapa, int $dias): Postulacion {
        $p = Postulacion::factory()->paraVacante($this->vacante)->create([
            'candidato_id' => Candidato::factory()->create(['nombre' => $nombre])->id,
            'etapa' => $etapa,
            'created_at' => now()->subDays($dias + 1),
        ]);
        $p->forceFill(['etapa_cambiada_at' => now()->subDays($dias)])->saveQuietly();

        return $p->fresh();
    };

    actuarComo($this->marta);
});

it('cada etapa tiene su plazo: pasado ese tiempo sin avances, la postulación está detenida', function () {
    $sinRevisar = ($this->enEtapa)('Ana', EtapaPostulacion::Postulado, 4);
    $enRevisionReciente = ($this->enEtapa)('Beto', EtapaPostulacion::EnRevision, 4);
    $enRevisionVieja = ($this->enEtapa)('Carla', EtapaPostulacion::EnRevision, 6);
    $enOferta = ($this->enEtapa)('Dina', EtapaPostulacion::Oferta, 5);
    $contratada = ($this->enEtapa)('Eva', EtapaPostulacion::Contratado, 60);

    expect($sinRevisar->diasSinAvances())->toBe(4)
        ->and($enRevisionReciente->diasSinAvances())->toBeNull()
        ->and($enRevisionVieja->diasSinAvances())->toBe(6)
        ->and($enOferta->diasSinAvances())->toBe(5)
        ->and($contratada->diasSinAvances())->toBeNull()
        // La consulta usa la misma regla.
        ->and(Postulacion::query()->detenidas()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$sinRevisar->id, $enRevisionVieja->id, $enOferta->id])->sort()->values()->all());
});

it('una entrevista reciente o programada cuenta como avance; una cancelada, no', function () {
    $conEntrevistaReciente = ($this->enEtapa)('Ana', EtapaPostulacion::Entrevista, 10);
    Entrevista::factory()->create(['postulacion_id' => $conEntrevistaReciente->id, 'inicia_at' => now()->subDays(2), 'estado' => EstadoEntrevista::Completada]);

    $conEntrevistaCancelada = ($this->enEtapa)('Beto', EtapaPostulacion::Entrevista, 10);
    Entrevista::factory()->create(['postulacion_id' => $conEntrevistaCancelada->id, 'inicia_at' => now()->subDays(2), 'estado' => EstadoEntrevista::Cancelada]);

    $retirada = ($this->enEtapa)('Carla', EtapaPostulacion::Postulado, 10);
    $retirada->forceFill(['retirada_at' => now()])->saveQuietly();

    expect(Postulacion::query()->detenidas()->pluck('id')->all())->toBe([$conEntrevistaCancelada->id])
        ->and($conEntrevistaReciente->diasSinAvances(now()->subDays(2)))->toBeNull()
        ->and($conEntrevistaCancelada->diasSinAvances())->toBe(10);
});

it('«Requiere tu atención» dice en qué etapa está detenida cada postulación', function () {
    expect(DashboardService::textoDetenidas(['postulado' => 1]))->toBe('1 postulación lleva más de 3 días sin revisar')
        ->and(DashboardService::textoDetenidas(['postulado' => 2, 'oferta' => 1]))->toBe('2 sin revisar hace más de 3 días y 1 en oferta sin respuesta hace más de 5 días');

    ($this->enEtapa)('Ana', EtapaPostulacion::Oferta, 6);
    $cuenta = User::factory()->deEmpresa($this->empresa)->empresa()->create();
    actuarComo($cuenta);

    Livewire::test(Panel::class)->assertSee('Desarrollador Backend: 1 postulación lleva más de 5 días en oferta sin respuesta.');
});

it('en el tablero, el rosa es solo para lo detenido', function () {
    ($this->enEtapa)('Ana Detenida', EtapaPostulacion::EnRevision, 9);
    ($this->enEtapa)('Beto Al Día', EtapaPostulacion::EnRevision, 2);

    $html = Livewire::test(Central::class, ['vacante' => $this->vacante])->html();

    expect(substr_count($html, 'Sin avances · 9 días'))->toBe(1)
        ->and($html)->toContain('En esta etapa hace 2 días');
});

it('la ficha avisa que la postulación está detenida', function () {
    $p = ($this->enEtapa)('Ana', EtapaPostulacion::Oferta, 8);

    Livewire::test(Detalle::class, ['postulacion' => $p])->assertSee('Sin avances · 8 días');
});

it('«Mi día» lista las detenidas después de Postulado y cierra una entrevista sin salir del panel', function () {
    ($this->enEtapa)('Ana Oferta', EtapaPostulacion::Oferta, 7);
    ($this->enEtapa)('Beto Postulado', EtapaPostulacion::Postulado, 7); // ya está en la cola «por revisar»
    $enEntrevista = ($this->enEtapa)('Carla Entrevista', EtapaPostulacion::Entrevista, 1);
    $vencida = Entrevista::factory()->create([
        'postulacion_id' => $enEntrevista->id, 'entrevistador_id' => $this->marta->id,
        'inicia_at' => now()->subDay(), 'duracion_min' => 45, 'estado' => EstadoEntrevista::Confirmada,
    ]);

    $panel = Livewire::test(Panel::class)
        ->assertSee('Sin avances')
        ->assertSee('Ana Oferta')
        ->assertSee('7 días sin avances')
        ->assertSee('Se realizó');

    $panel->call('marcarRealizada', $vencida->id)->assertHasNoErrors();

    expect($vencida->fresh()->estado)->toBe(EstadoEntrevista::Completada);
});

it('no deja cerrar desde el panel una entrevista de otra empresa', function () {
    $ajena = app(TenantContext::class)->ejecutarGlobal(function () {
        $otra = Empresa::factory()->create();
        $vacante = Vacante::factory()->deEmpresa($otra)->create();
        $p = Postulacion::factory()->paraVacante($vacante)->create();

        return Entrevista::factory()->create(['postulacion_id' => $p->id, 'inicia_at' => now()->subDay(), 'estado' => EstadoEntrevista::Confirmada]);
    });

    Livewire::test(Panel::class)->call('marcarRealizada', $ajena->id)->assertNotFound();
});

it('Entrevistas muestra primero lo de hoy y lo que viene, y filtra «Solo las mías»', function () {
    $otro = User::factory()->deEmpresa($this->empresa)->reclutador()->create();
    $p = ($this->enEtapa)('Ana', EtapaPostulacion::Entrevista, 1);
    $q = ($this->enEtapa)('Beto', EtapaPostulacion::Entrevista, 1);
    Entrevista::factory()->create(['postulacion_id' => $p->id, 'entrevistador_id' => $this->marta->id, 'inicia_at' => now()->subDays(20), 'estado' => EstadoEntrevista::Completada]);
    Entrevista::factory()->create(['postulacion_id' => $p->id, 'entrevistador_id' => $this->marta->id, 'inicia_at' => now()->addDays(3), 'estado' => EstadoEntrevista::Pendiente]);
    Entrevista::factory()->create(['postulacion_id' => $q->id, 'entrevistador_id' => $otro->id, 'inicia_at' => now()->addDay(), 'estado' => EstadoEntrevista::Pendiente]);

    $filas = Livewire::test(Listado::class)->viewData('filas');
    expect($filas->pluck('inicia_at')->map->toDateString()->all())->toBe(['2026-12-15', '2026-12-17', '2026-11-24']);

    $mias = Livewire::test(Listado::class)->set('soloMias', true)->viewData('filas');
    expect($mias->pluck('entrevistador_id')->unique()->all())->toBe([$this->marta->id])
        ->and($mias)->toHaveCount(2);
});
