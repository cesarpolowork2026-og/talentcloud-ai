<?php

use App\Enums\EstadoProcesamientoCv;
use App\Events\CvProcesado;
use App\Models\Candidato;
use App\Models\Cv;
use App\Services\Cvs\Extraccion\ArchivoIlegible;
use App\Services\Cvs\Extraccion\ExtractorDocx;
use App\Services\Cvs\Extraccion\ExtractorPdf;
use App\Services\Cvs\Extraccion\LectorDeCv;
use App\Services\Cvs\SubirCv;
use App\Support\IdDePeticion;
use Database\Seeders\Demo\DocumentosDePrueba;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/*
 * Lectura del CV con el microservicio de documentos (talentcloud-documentos) y respaldo en el lector local.
 */

const TEXTO_CV_SERVICIO = "Elena Ruiz\nDesarrolladora backend con 5 años de experiencia con Java y Spring Boot.\nDiseñé esquemas en PostgreSQL.";

function respuestaDeDocumentos(string $texto, string $formato = 'pdf'): array
{
    return [
        'version' => 1, 'formato' => $formato, 'texto' => $texto, 'caracteres' => mb_strlen($texto),
        'paginas' => $formato === 'pdf' ? 1 : null, 'sha256' => str_repeat('a', 64),
    ];
}

function subirCvDePrueba(string $nombre, string $contenido): Cv
{
    return app(SubirCv::class)
        ->ejecutar(Candidato::factory()->create(), UploadedFile::fake()->createWithContent($nombre, $contenido), null)
        ->refresh();
}

beforeEach(function () {
    Storage::fake('cvs');
    Event::fake([CvProcesado::class]);
    Http::preventStrayRequests();
    config([
        'talentcloud.documentos.habilitado' => true,
        'talentcloud.documentos.url' => 'http://documentos.test',
        'talentcloud.documentos.api_key' => 'clave-documentos',
    ]);
});

it('lee el CV con el servicio y normaliza su texto igual que el lector local', function () {
    Http::fake(['documentos.test/documentos/extraer' => Http::response(respuestaDeDocumentos("  Elena   Ruiz \r\n\r\n\r\n\r\nDesarrolladora backend con 5 años de experiencia con Java y Spring Boot.\u{00A0}"))]);
    $id = IdDePeticion::actual();

    $cv = subirCvDePrueba('Elena Ruiz CV.pdf', DocumentosDePrueba::pdf(TEXTO_CV_SERVICIO));

    expect($cv->estado_procesamiento)->toBe(EstadoProcesamientoCv::Procesado)
        ->and($cv->texto_extraido)->toBe("Elena Ruiz\n\nDesarrolladora backend con 5 años de experiencia con Java y Spring Boot.");
    Http::assertSent(fn (Request $request) => $request->url() === 'http://documentos.test/documentos/extraer'
        && $request->hasHeader('X-Api-Key', 'clave-documentos')
        && $request->hasHeader('X-Request-Id', $id)
        && $request->isMultipart()
        // Solo el formato: el nombre real del archivo no sale de la aplicación.
        && $request[0]['name'] === 'archivo'
        && $request[0]['filename'] === 'cv.pdf');
    Http::assertSentCount(1);
});

it('envía un Word con su formato', function () {
    Http::fake(['documentos.test/*' => Http::response(respuestaDeDocumentos(TEXTO_CV_SERVICIO, 'docx'))]);

    subirCvDePrueba('cv.docx', DocumentosDePrueba::docx(TEXTO_CV_SERVICIO));

    Http::assertSent(fn (Request $request) => $request[0]['filename'] === 'cv.docx');
});

it('aplica el mínimo de caracteres al texto del servicio', function () {
    Http::fake(['documentos.test/*' => Http::response(respuestaDeDocumentos(' '))]);

    $cv = subirCvDePrueba('escaneado.pdf', DocumentosDePrueba::pdf(null));

    expect($cv->estado_procesamiento)->toBe(EstadoProcesamientoCv::Error)
        ->and($cv->error)->toContain('escaneado');
});

it('un archivo que el servicio rechaza deja el CV en error con el mensaje de la aplicación', function (int $estado, string $codigo, string $nombre, string $mensaje) {
    // El texto que llegue por la red nunca se muestra: se usa el mensaje propio de la aplicación.
    Http::fake(['documentos.test/*' => Http::response(['detail' => '<b>otro texto</b>', 'codigo' => $codigo], $estado)]);

    $cv = subirCvDePrueba($nombre, str_ends_with($nombre, '.pdf') ? DocumentosDePrueba::pdf(TEXTO_CV_SERVICIO) : DocumentosDePrueba::docx(TEXTO_CV_SERVICIO));

    expect($cv->estado_procesamiento)->toBe(EstadoProcesamientoCv::Error)
        ->and($cv->error)->toBe($mensaje);
    Http::assertSentCount(1);
})->with([
    'PDF dañado o con contraseña' => [422, 'ilegible', 'cv.pdf', ExtractorPdf::MENSAJE_ILEGIBLE],
    'Word dañado' => [422, 'ilegible', 'cv.docx', ExtractorDocx::MENSAJE_ILEGIBLE],
    'bomba ZIP' => [422, 'comprimido_sospechoso', 'cv.docx', ExtractorDocx::MENSAJE_DEMASIADO_GRANDE],
    'formato no admitido' => [415, 'formato_no_admitido', 'cv.pdf', LectorDeCv::MENSAJE_FORMATO_NO_ADMITIDO],
    'demasiado grande' => [413, 'demasiado_grande', 'cv.pdf', 'El archivo supera el tamaño permitido.'],
]);

it('si el servicio no responde, lee el CV con el lector local y lo registra', function (Closure $falla) {
    Http::fake(['documentos.test/*' => $falla]);
    Log::spy();

    $cv = subirCvDePrueba('cv.pdf', DocumentosDePrueba::pdf(TEXTO_CV_SERVICIO));

    expect($cv->estado_procesamiento)->toBe(EstadoProcesamientoCv::Procesado)
        ->and($cv->texto_extraido)->toContain('Spring Boot');
    Log::shouldHaveReceived('warning')->withArgs(fn ($mensaje) => $mensaje === 'Servicio de documentos no disponible; se usa el lector local')->once();
    // Sin reintentos: el respaldo es inmediato (una conexión fallida no queda registrada como enviada).
    expect(count(Http::recorded()))->toBeLessThan(2);
})->with([
    'sin conexión' => fn () => fn () => throw new ConnectionException('Connection refused'),
    'error 500' => fn () => fn () => Http::response(['detail' => 'Error interno del servicio.'], 500),
    'clave rechazada' => fn () => fn () => Http::response(['detail' => 'Clave de API no válida.'], 401),
    'petición mal formada' => fn () => fn () => Http::response(['detail' => 'Envía un solo archivo.', 'codigo' => 'sin_archivo'], 422),
    'fuera de contrato' => fn () => fn () => Http::response(['version' => 1]),
]);

it('con el servicio apagado no hace ninguna petición', function () {
    config(['talentcloud.documentos.habilitado' => false]);
    Http::fake();

    $cv = subirCvDePrueba('cv.docx', DocumentosDePrueba::docx(TEXTO_CV_SERVICIO));

    expect($cv->estado_procesamiento)->toBe(EstadoProcesamientoCv::Procesado);
    Http::assertNothingSent();
});

it('un formato que la aplicación no admite no llega al servicio', function () {
    Http::fake();

    expect(fn () => app(LectorDeCv::class)->leer('texto plano', 'text/plain'))
        ->toThrow(ArchivoIlegible::class, LectorDeCv::MENSAJE_FORMATO_NO_ADMITIDO);
    Http::assertNothingSent();
});
