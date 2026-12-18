<?php

use App\Enums\MotorMatching;
use App\Events\CvAnalizado;
use App\Jobs\AnalizarCvConIa;
use App\Jobs\CalcularMatch;
use App\Matching\MotorConRespaldo;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Postulacion;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Lo que quedó sin IA mientras el servicio no respondía se rehace solo (talentcloud:recuperar-ia, cada 10 minutos).
 */

beforeEach(function () {
    config([
        'talentcloud.ia.habilitada' => true,
        'talentcloud.ia.url' => 'http://ia.test',
        'talentcloud.ia.matching_url' => 'http://matching.test',
        'talentcloud.matching.motor' => 'http',
    ]);
    Http::fake(['*/health' => Http::response(['estado' => 'ok'])]);
});

function postulacionConAnalisisBasico(array $atributos = []): Postulacion
{
    return app(TenantContext::class)->ejecutarGlobal(fn () => Postulacion::factory()->create(['match_motor' => MotorMatching::Fake, ...$atributos]));
}

it('encola los CV sin analizar y las postulaciones con el análisis básico', function () {
    Queue::fake();
    $sinAnalizar = Cv::factory()->procesado()->create();
    Cv::factory()->procesado()->create(['datos_estructurados' => ['competencias' => []]]);
    Cv::factory()->conError()->create();
    $basica = postulacionConAnalisisBasico();
    postulacionConAnalisisBasico(['ia_sin_cupo' => true]); // la rehace un cambio de plan, no esto
    app(TenantContext::class)->ejecutarGlobal(fn () => Postulacion::factory()->create(['match_motor' => MotorMatching::Http]));

    $this->artisan('talentcloud:recuperar-ia')->expectsOutputToContain('Encolados: 1 CV y 1 postulaciones')->assertSuccessful();

    Queue::assertPushed(AnalizarCvConIa::class, fn (AnalizarCvConIa $job) => $job->cvId === $sinAnalizar->id);
    Queue::assertPushed(AnalizarCvConIa::class, 1);
    Queue::assertPushed(CalcularMatch::class, fn (CalcularMatch $job) => $job->postulacionId === $basica->id);
    Queue::assertPushed(CalcularMatch::class, 1);
});

it('solo toma el CV vigente del candidato o el que se envió en una postulación', function () {
    Queue::fake();
    $candidato = Candidato::factory()->create();
    $anterior = Cv::factory()->procesado()->create(['candidato_id' => $candidato->id, 'created_at' => now()->subMonth()]);
    $vigente = Cv::factory()->procesado()->create(['candidato_id' => $candidato->id]);

    $this->artisan('talentcloud:recuperar-ia')->assertSuccessful();

    Queue::assertPushed(AnalizarCvConIa::class, fn (AnalizarCvConIa $job) => $job->cvId === $vigente->id);
    Queue::assertNotPushed(AnalizarCvConIa::class, fn (AnalizarCvConIa $job) => $job->cvId === $anterior->id);
});

it('no repite un intento reciente ni pasa del límite por vuelta', function () {
    Queue::fake();
    Cv::factory()->count(3)->procesado()->create();

    $this->artisan('talentcloud:recuperar-ia --limite=2')->expectsOutputToContain('Encolados: 2 CV')->assertSuccessful();
    Queue::assertPushed(AnalizarCvConIa::class, 2);

    // La segunda vuelta corre con la cola vacía (el trabajo terminó sin éxito): solo queda el que no se intentó.
    Queue::fake();
    $this->artisan('talentcloud:recuperar-ia --limite=2')->expectsOutputToContain('Encolados: 1 CV')->assertSuccessful();
});

it('espera si la IA no responde, si cayó hace poco o si la cola tiene trabajo', function (Closure $preparar, string $motivo) {
    Queue::fake();
    $cv = Cv::factory()->procesado()->create();
    $preparar();

    $this->artisan('talentcloud:recuperar-ia')->expectsOutputToContain($motivo)->assertSuccessful();

    Queue::assertNotPushed(AnalizarCvConIa::class, fn (AnalizarCvConIa $job) => $job->cvId === $cv->id);
})->with([
    'servicio caído' => [fn () => Http::fake(fn () => throw new ConnectionException('Connection refused')), 'no responden'],
    'caída reciente' => [fn () => Cache::put(MotorConRespaldo::CLAVE_DE_CAIDA, true, 60), 'falló hace poco'],
    'cola ocupada' => [fn () => AnalizarCvConIa::dispatch(999_999), 'todavía tiene trabajo'],
    'IA apagada' => [fn () => config(['talentcloud.ia.habilitada' => false]), 'deshabilitada'],
]);

it('un CV viejo se completa sin avisos; uno reciente avisa como la primera vez', function () {
    Queue::fake();
    $viejo = Cv::factory()->procesado()->create(['procesado_at' => now()->subDays(3)]);
    $reciente = Cv::factory()->procesado()->create(['procesado_at' => now()->subHour()]);

    $this->artisan('talentcloud:recuperar-ia')->assertSuccessful();

    Queue::assertPushed(AnalizarCvConIa::class, fn (AnalizarCvConIa $job) => $job->cvId === $viejo->id && ! $job->avisar);
    Queue::assertPushed(AnalizarCvConIa::class, fn (AnalizarCvConIa $job) => $job->cvId === $reciente->id && $job->avisar);
});

it('el análisis sin avisar guarda el resultado pero sale como reanálisis', function () {
    Event::fake([CvAnalizado::class]);
    Http::fake(['ia.test/*' => Http::response(ejemploDeContrato('analisis_cv'))]);
    $cv = Cv::factory()->procesado()->create();

    AnalizarCvConIa::dispatchSync($cv->id, avisar: false);

    expect($cv->fresh()->datos_estructurados)->not->toBeNull();
    Event::assertDispatched(CvAnalizado::class, fn (CvAnalizado $e) => $e->primeraVez === false);
});
