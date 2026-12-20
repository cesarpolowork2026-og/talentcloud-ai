<?php

use App\Enums\EstadoProcesamientoCv;
use App\Events\CvProcesado;
use App\Models\Candidato;
use App\Services\Cvs\Extraccion\ArchivoIlegible;
use App\Services\Cvs\Extraccion\HttpServicioDeDocumentos;
use App\Services\Cvs\Extraccion\ServicioDeDocumentos;
use App\Services\Cvs\SubirCv;
use App\Support\Nube\CabecerasInternas;
use App\Support\Nube\FormatoCloudLogging;
use App\Support\Nube\Traza;
use Database\Seeders\Demo\DocumentosDePrueba;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Monolog\Level;
use Monolog\LogRecord;

/*
 * Lo que la aplicación necesita para operar en la nube: la traza distribuida, el token de identidad solo hacia
 * Cloud Run, el servicio de documentos en dos plataformas y el registro en el formato de Cloud Logging.
 */

const TRAZA_DE_PRUEBA = '4bf92f3577b34da6a3ce929d0e0e4736';

const TEXTO_CV_NUBE = "Elena Ruiz\nDesarrolladora backend con 5 años de experiencia con Java y Spring Boot.\nDiseñé esquemas en PostgreSQL.";

beforeEach(function () {
    Http::preventStrayRequests();
});

describe('traza distribuida', function () {
    beforeEach(function () {
        Route::middleware('web')->get('/_prueba-traza', fn () => response()->json(['traza' => Traza::actual()]));
    });

    it('toma la traza de la cabecera traceparent', function () {
        $this->get('/_prueba-traza', ['traceparent' => '00-'.TRAZA_DE_PRUEBA.'-00f067aa0ba902b7-01'])
            ->assertJson(['traza' => TRAZA_DE_PRUEBA]);
    });

    it('toma la traza de X-Cloud-Trace-Context', function () {
        $this->get('/_prueba-traza', ['X-Cloud-Trace-Context' => strtoupper(TRAZA_DE_PRUEBA).'/123;o=1'])
            ->assertJson(['traza' => TRAZA_DE_PRUEBA]);
    });

    it('ignora una traza mal formada o nula', function (string $cabecera) {
        $this->get('/_prueba-traza', ['traceparent' => $cabecera])->assertJson(['traza' => null]);
    })->with([
        'texto cualquiera' => 'hola',
        'traza en ceros' => '00-'.str_repeat('0', 32).'-00f067aa0ba902b7-01',
        'con inyección' => '00-'.TRAZA_DE_PRUEBA.'-00f067aa0ba902b7-01"; DROP',
    ]);

    it('continúa la traza en la llamada saliente con un tramo nuevo', function () {
        Context::add(Traza::CLAVE, TRAZA_DE_PRUEBA);

        $cabeceras = CabecerasInternas::para('http://analisis.test');

        expect($cabeceras['traceparent'])->toMatch('/^00-'.TRAZA_DE_PRUEBA.'-[0-9a-f]{16}-01$/')
            ->and($cabeceras)->toHaveKey('X-Request-Id');
    });
});

describe('token de identidad (IAM de Cloud Run)', function () {
    beforeEach(function () {
        config(['talentcloud.nube.autenticacion_iam' => true]);
    });

    $metadatos = fn () => Http::fake(['metadata.google.internal/*' => Http::response('token-de-prueba')]);

    it('lo pide al servidor de metadatos con el servicio como audiencia y lo envía a Cloud Run', function () use ($metadatos) {
        $metadatos();
        $cabeceras = CabecerasInternas::para('https://analisis-abc123-tl.a.run.app/cv/analizar');

        expect($cabeceras['Authorization'])->toBe('Bearer token-de-prueba');
        Http::assertSent(fn (Request $r) => $r->hasHeader('Metadata-Flavor', 'Google')
            && $r['audience'] === 'https://analisis-abc123-tl.a.run.app');
    });

    it('lo reutiliza mientras dura', function () use ($metadatos) {
        $metadatos();
        CabecerasInternas::para('https://analisis-abc123-tl.a.run.app');
        CabecerasInternas::para('https://analisis-abc123-tl.a.run.app/health');

        Http::assertSentCount(1);
    });

    it('nunca lo envía a otro host, como AWS', function (string $url) use ($metadatos) {
        $metadatos();
        expect(CabecerasInternas::para($url))->not->toHaveKey('Authorization');
        Http::assertNothingSent();
    })->with([
        'Lambda' => 'https://abc123.lambda-url.us-east-2.on.aws/',
        'http sin cifrar' => 'http://analisis-abc123-tl.a.run.app',
        'host que imita a run.app' => 'https://run.app.malicioso.com',
    ]);

    it('no lo pide si la autenticación IAM está apagada (local)', function () use ($metadatos) {
        $metadatos();
        config(['talentcloud.nube.autenticacion_iam' => false]);

        expect(CabecerasInternas::para('https://analisis-abc123-tl.a.run.app'))->not->toHaveKey('Authorization');
        Http::assertNothingSent();
    });

    it('sigue sin token si el servidor de metadatos falla', function () {
        Http::fake(['metadata.google.internal/*' => Http::response('', 500)]);

        expect(CabecerasInternas::para('https://analisis-abc123-tl.a.run.app'))->not->toHaveKey('Authorization');
    });
});

describe('servicio de documentos en dos plataformas', function () {
    beforeEach(function () {
        Storage::fake('cvs');
        Event::fake([CvProcesado::class]);
        config([
            'talentcloud.documentos.habilitado' => true,
            'talentcloud.documentos.url' => 'https://abc123.lambda-url.us-east-2.on.aws',
            'talentcloud.documentos.api_key' => 'clave-aws',
            'talentcloud.documentos.url_respaldo' => 'https://documentos-abc123-tl.a.run.app',
            'talentcloud.documentos.api_key_respaldo' => 'clave-gcp',
        ]);
    });

    $respuesta = fn (string $texto) => Http::response([
        'version' => 1, 'formato' => 'pdf', 'texto' => $texto, 'caracteres' => mb_strlen($texto), 'paginas' => 1,
        'sha256' => str_repeat('a', 64),
    ]);

    $subir = fn () => app(SubirCv::class)->ejecutar(
        Candidato::factory()->create(),
        UploadedFile::fake()->createWithContent('cv.pdf', DocumentosDePrueba::pdf(TEXTO_CV_NUBE)),
        null,
    )->refresh();

    it('lee el CV en AWS, con su clave', function () use ($respuesta, $subir) {
        Http::fake(['*.on.aws/*' => $respuesta(TEXTO_CV_NUBE)]);

        expect($subir()->estado_procesamiento)->toBe(EstadoProcesamientoCv::Procesado);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '.on.aws/documentos/extraer')
            && $r->hasHeader('X-Api-Key', 'clave-aws') && ! $r->hasHeader('Authorization'));
        Http::assertSentCount(1);
    });

    it('si AWS no responde, lo lee en Cloud Run', function () use ($respuesta, $subir) {
        Http::fake([
            '*.on.aws/*' => Http::response('', 503),
            '*.run.app/*' => $respuesta(TEXTO_CV_NUBE),
        ]);

        expect($subir()->texto_extraido)->toContain('Spring Boot');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '.run.app/documentos/extraer')
            && $r->hasHeader('X-Api-Key', 'clave-gcp'));
    });

    it('si ninguno responde, usa el lector local', function () use ($subir) {
        Http::fake(['*.on.aws/*' => Http::response('', 503), '*.run.app/*' => Http::response('', 503)]);

        expect($subir()->texto_extraido)->toContain('Spring Boot');
        Http::assertSentCount(2);
    });

    it('un archivo ilegible no se reintenta en la otra plataforma', function () {
        Http::fake(['*.on.aws/*' => Http::response(['codigo' => 'ilegible'], 422)]);

        expect(fn () => app(ServicioDeDocumentos::class)->extraer('%PDF-1.4', 'cv.pdf'))
            ->toThrow(ArchivoIlegible::class);
        Http::assertSentCount(1);
    });

    it('si la plataforma rechaza el tamaño (sin el código del servicio), lo lee en Cloud Run', function () use ($respuesta, $subir) {
        Http::fake([
            '*.on.aws/*' => Http::response(['message' => 'Request Too Long'], 413),
            '*.run.app/*' => $respuesta(TEXTO_CV_NUBE),
        ]);

        expect($subir()->estado_procesamiento)->toBe(EstadoProcesamientoCv::Procesado);
        Http::assertSentCount(2);
    });

    it('reconoce la plataforma por el host', function () {
        expect(HttpServicioDeDocumentos::plataforma('https://abc.lambda-url.us-east-2.on.aws'))->toBe('aws')
            ->and(HttpServicioDeDocumentos::plataforma('https://documentos-abc-tl.a.run.app'))->toBe('gcp')
            ->and(HttpServicioDeDocumentos::plataforma('http://127.0.0.1:8003'))->toBe('otro');
    });
});

describe('formato de Cloud Logging', function () {
    it('escribe severidad, mensaje, traza enlazada y el identificador de la petición', function () {
        config(['talentcloud.nube.proyecto' => 'talentcloud-prod-2026']);
        $registro = new LogRecord(
            datetime: new DateTimeImmutable('2026-12-21 10:00:00'),
            channel: 'production',
            level: Level::Warning,
            message: 'Servicio de documentos no disponible',
            context: ['plataforma' => 'aws'],
            extra: ['peticion_id' => 'abc-123', Traza::CLAVE => TRAZA_DE_PRUEBA],
        );

        $linea = (new FormatoCloudLogging)->format($registro);
        $json = json_decode($linea, true);

        expect($linea)->toEndWith("\n")
            ->and($json)->toMatchArray([
                'severity' => 'WARNING',
                'message' => 'Servicio de documentos no disponible',
                'logging.googleapis.com/trace' => 'projects/talentcloud-prod-2026/traces/'.TRAZA_DE_PRUEBA,
                'peticion_id' => 'abc-123',
                'contexto' => ['plataforma' => 'aws'],
            ])
            ->and($json)->not->toHaveKey(Traza::CLAVE)
            ->and($json)->not->toHaveKey('stack_trace');
    });

    it('marca los errores con excepción para Error Reporting', function () {
        $registro = new LogRecord(
            datetime: new DateTimeImmutable,
            channel: 'production',
            level: Level::Error,
            message: 'Falló algo',
            context: ['exception' => new RuntimeException('Falló algo')],
        );

        $json = json_decode((new FormatoCloudLogging)->format($registro), true);

        expect($json['severity'])->toBe('ERROR')
            ->and($json['@type'])->toBe('type.googleapis.com/google.devtools.clouderrorreporting.v1beta1.ReportedErrorEvent')
            ->and($json['stack_trace'])->toStartWith('PHP Fatal error: RuntimeException: Falló algo in ')
            ->and($json['stack_trace'])->toContain("\nStack trace:\n#0 ")
            ->and($json['contexto']['exception'])->not->toHaveKey('trace');
    });

    it('nunca escribe una línea que PHP-FPM tendría que partir (64 KB)', function () {
        $crear = function (int $n) use (&$crear): Throwable {
            return $n === 0 ? new RuntimeException(str_repeat('mensaje largo ', 5_000), 0, new LogicException(str_repeat('previa ', 3_000))) : $crear($n - 1);
        };
        $registro = new LogRecord(
            datetime: new DateTimeImmutable,
            channel: 'production',
            level: Level::Error,
            message: 'Falló algo',
            context: ['exception' => $crear(300)],
        );

        $linea = (new FormatoCloudLogging)->format($registro);

        $json = json_decode($linea, true);
        expect(strlen($linea))->toBeLessThan(65_536)
            ->and($json['stack_trace'])->toStartWith('PHP Fatal error: RuntimeException: mensaje largo')
            ->and($json['contexto']['exception']['previa'])->toStartWith('LogicException: previa');
    });
});
