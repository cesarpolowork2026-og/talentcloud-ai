<?php

use App\Enums\MotorMatching;
use App\Livewire\Plataforma\EstadoServicios;
use App\Models\Empresa;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Plataforma\EstadoDeLosServicios;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
 * Observabilidad de la Unidad II: tarjeta «Estado de los servicios» de «Calidad de la IA» (solo admin SaaS).
 */

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'talentcloud.documentos.habilitado' => true,
        'talentcloud.documentos.url' => 'http://documentos.test',
        'talentcloud.ia.habilitada' => true,
        'talentcloud.ia.url' => 'http://analisis.test',
        'talentcloud.ia.matching_url' => 'http://matching.test',
        'talentcloud.matching.motor' => MotorMatching::Http->value,
    ]);
});

function fakeDeSalud(array $caidos = [], ?string $matchingEstado = 'ok'): void
{
    Http::fake(function (Request $request) use ($caidos, $matchingEstado) {
        foreach ($caidos as $caido) {
            if (str_contains($request->url(), $caido)) {
                throw new ConnectionException('Connection refused');
            }
        }

        return Http::response(['estado' => str_contains($request->url(), 'matching') ? $matchingEstado : 'ok', 'version' => '2.0.0']);
    });
}

it('consulta el /health de los tres microservicios con el identificador de petición', function () {
    fakeDeSalud();

    $servicios = app(EstadoDeLosServicios::class)->servicios();

    expect(array_map(fn ($s) => $s->nombre, $servicios))->toBe(['Documentos', 'Análisis', 'Matching'])
        ->and(array_map(fn ($s) => $s->enLinea, $servicios))->toBe([true, true, true])
        ->and($servicios[0]->version)->toBe('2.0.0');
    Http::assertSentCount(3);
    foreach (['documentos', 'analisis', 'matching'] as $servicio) {
        Http::assertSent(fn (Request $request) => $request->url() === "http://{$servicio}.test/health" && $request->hasHeader('X-Request-Id'));
    }
});

it('también consulta el servicio de documentos de respaldo, si lo hay', function () {
    config(['talentcloud.documentos.url_respaldo' => 'http://documentos-respaldo.test']);
    fakeDeSalud(caidos: ['documentos-respaldo.test']);

    $servicios = app(EstadoDeLosServicios::class)->servicios();

    expect(array_map(fn ($s) => $s->nombre, $servicios))->toBe(['Documentos', 'Documentos (respaldo)', 'Análisis', 'Matching'])
        ->and(array_map(fn ($s) => $s->enLinea, $servicios))->toBe([true, false, true, true]);
});

it('marca sin respuesta al servicio caído y degradado a matching sin análisis', function () {
    fakeDeSalud(caidos: ['analisis.test'], matchingEstado: 'degradado');

    [$documentos, $analisis, $matching] = app(EstadoDeLosServicios::class)->servicios();

    expect($documentos->enLinea)->toBeTrue()
        ->and($analisis->enLinea)->toBeFalse()
        ->and($analisis->version)->toBeNull()
        ->and($matching->enLinea)->toBeTrue()
        ->and($matching->degradado)->toBeTrue();
});

it('cuenta las postulaciones de los últimos 7 días que usaron el respaldo, sin las del cupo del plan', function () {
    app(TenantContext::class)->ejecutarGlobal(function () {
        $vacante = Vacante::factory()->deEmpresa(Empresa::factory()->create())->create();
        $crear = fn (array $datos) => Postulacion::factory()->paraVacante($vacante)->create($datos);
        $crear(['match_motor' => MotorMatching::Fake, 'match_calculado_at' => now()->subDays(2)]);
        $crear(['match_motor' => MotorMatching::Fake, 'match_calculado_at' => now()->subDays(6)]);
        $crear(['match_motor' => MotorMatching::Fake, 'match_calculado_at' => now()->subDays(10)]);
        $crear(['match_motor' => MotorMatching::Fake, 'match_calculado_at' => now()->subDay(), 'ia_sin_cupo' => true]);
        $crear(['match_motor' => MotorMatching::Http, 'match_calculado_at' => now()->subDay()]);
    });

    expect(app(EstadoDeLosServicios::class)->postulacionesConRespaldo())->toBe(2);

    // Con la IA apagada, el análisis básico es a propósito: no se cuenta como respaldo.
    config(['talentcloud.ia.habilitada' => false]);
    expect(app(EstadoDeLosServicios::class)->postulacionesConRespaldo())->toBeNull();
});

it('el admin ve la tarjeta con cada servicio y lo que pasa si no responde', function () {
    fakeDeSalud(caidos: ['documentos.test']);
    actuarComo(User::factory()->admin()->create());

    Livewire::withoutLazyLoading()->test(EstadoServicios::class)
        ->assertSee('Estado de los servicios')
        ->assertSee('Sin respuesta')
        ->assertSee('Se usa el lector local, que da el mismo texto.')
        ->assertSee('En línea')
        ->assertSee('Versión 2.0.0')
        ->assertSee('Ninguna postulación de los últimos 7 días necesitó el análisis básico.')
        ->call('comprobar')
        ->assertOk();

    // Al abrir y al comprobar de nuevo: dos rondas de tres consultas (la del servicio caído no queda registrada).
    Http::assertSentCount(4);
});

it('dice cuándo la aplicación no usa un servicio', function () {
    config(['talentcloud.documentos.habilitado' => false]);
    fakeDeSalud();
    actuarComo(User::factory()->admin()->create());

    Livewire::withoutLazyLoading()->test(EstadoServicios::class)->assertSee('La aplicación no lo usa (desactivado en la configuración).');
});

it('solo la ve el admin SaaS', function (string $rol) {
    Http::fake();
    $empresa = app(TenantContext::class)->ejecutarGlobal(fn () => Empresa::factory()->create());
    actuarComo(User::factory()->deEmpresa($empresa)->{$rol}()->create());

    Livewire::withoutLazyLoading()->test(EstadoServicios::class)->assertForbidden();
    Http::assertNothingSent();
})->with(['empresa', 'reclutador']);
