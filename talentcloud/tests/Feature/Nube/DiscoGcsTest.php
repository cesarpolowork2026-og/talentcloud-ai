<?php

use App\Models\Candidato;
use App\Models\Cv;
use App\Models\User;
use App\Rules\ArchivoDeCv;
use App\Services\Cuenta\FotoDePerfil;
use App\Services\Cvs\SubirCv;
use Database\Seeders\Demo\DocumentosDePrueba;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/*
 * Disco «gcs» (Cloud Storage) contra un emulador local. NO corre con `composer check`: es opt-in.
 *
 *     docker run -d --rm --name tc-fake-gcs -p 127.0.0.1:4443:4443 fsouza/fake-gcs-server -scheme http -port 4443
 *     curl -X POST -H "Content-Type: application/json" -d '{"name":"talentcloud-pruebas"}' http://127.0.0.1:4443/storage/v1/b
 *     GCS_EMULADOR=http://127.0.0.1:4443 php artisan test --filter=DiscoGcs
 *
 * Comprueba lo que cambia en la nube: el CV y la subida temporal de Livewire viven en un bucket, no en el disco del
 * servidor, y aun así se valida, se guarda, se lee y se descarga igual.
 */

beforeEach(function () {
    $emulador = getenv('GCS_EMULADOR');
    if (! is_string($emulador) || $emulador === '') {
        $this->markTestSkipped('Opt-in: GCS_EMULADOR=http://127.0.0.1:4443 (fake-gcs-server).');
    }

    $disco = fn (string $prefijo) => [
        'driver' => 'gcs',
        'bucket' => 'talentcloud-pruebas',
        'prefix' => $prefijo.'-'.Str::random(8),
        'project_id' => 'pruebas',
        'api_endpoint' => $emulador,
        'throw' => true,
    ];

    config([
        'filesystems.disks.cvs' => $disco('cvs'),
        'filesystems.disks.subidas' => $disco('subidas'),
        'livewire.temporary_file_upload.disk' => 'subidas',
    ]);
    Storage::forgetDisk(['cvs', 'subidas']);
});

/** Una subida temporal de Livewire guardada en el bucket, como la dejaría su controlador de subidas. */
function subidaTemporalEnGcs(string $nombre, string $contenido): TemporaryUploadedFile
{
    // Mismo formato de nombre que usa Livewire (el original va codificado dentro). En pruebas, Livewire fuerza su
    // propio disco temporal al crear el archivo: por eso se construye indicando el disco «subidas».
    $archivo = Str::random(30).'-meta'.str_replace('/', '_', base64_encode($nombre)).'-.'.pathinfo($nombre, PATHINFO_EXTENSION);
    Storage::disk('subidas')->put('livewire-tmp/'.$archivo, $contenido);

    return new TemporaryUploadedFile($archivo, 'subidas');
}

it('guarda, lee, lista y borra en el bucket', function () {
    $disco = Storage::disk('cvs');

    $disco->put('candidatos/1/prueba.txt', 'hola, ñandú');

    expect($disco->exists('candidatos/1/prueba.txt'))->toBeTrue()
        ->and($disco->get('candidatos/1/prueba.txt'))->toBe('hola, ñandú')
        ->and($disco->files('candidatos/1'))->toBe(['candidatos/1/prueba.txt']);

    $disco->delete('candidatos/1/prueba.txt');

    expect($disco->exists('candidatos/1/prueba.txt'))->toBeFalse();
});

it('valida un PDF y un DOCX cuya subida temporal está en el bucket', function () {
    $pdf = subidaTemporalEnGcs('CV Elena.pdf', DocumentosDePrueba::pdf('Elena Ruiz, backend con Java'));
    $docx = subidaTemporalEnGcs('CV Elena.docx', DocumentosDePrueba::docx('Elena Ruiz, backend con Java'));
    $falso = subidaTemporalEnGcs('CV falso.pdf', 'esto no es un pdf');

    $validar = fn ($archivo) => Validator::make(['cv' => $archivo], ['cv' => [new ArchivoDeCv]])->passes();

    expect($pdf->getRealPath())->not->toBeFile()
        ->and($validar($pdf))->toBeTrue()
        ->and($validar($docx))->toBeTrue()
        ->and($validar($falso))->toBeFalse();
});

it('sube un CV desde el bucket temporal al de CV y lo descarga por la aplicación', function () {
    Queue::fake();
    $contenido = DocumentosDePrueba::pdf('Elena Ruiz, backend con Java');
    $candidato = Candidato::factory()->create();

    $cv = app(SubirCv::class)->ejecutar($candidato, subidaTemporalEnGcs('CV Elena Ruiz.pdf', $contenido), null);

    expect(Storage::disk('cvs')->get($cv->ruta))->toBe($contenido)
        ->and($cv->disco)->toBe('cvs');

    $admin = User::factory()->admin()->create();
    $respuesta = $this->actingAs($admin)->get(route('cvs.descargar', $cv));

    $respuesta->assertOk();
    expect($respuesta->streamedContent())->toBe($contenido)
        ->and($respuesta->headers->get('content-disposition'))->toContain('CV Elena Ruiz.pdf');

    expect(Cv::count())->toBe(1);
});

it('procesa una foto de perfil cuya subida temporal está en el bucket', function () {
    $imagen = imagecreatetruecolor(400, 300);
    ob_start();
    imagepng($imagen);
    $png = (string) ob_get_clean();
    $user = User::factory()->create();

    app(FotoDePerfil::class)->guardar($user, subidaTemporalEnGcs('yo.png', $png));

    $guardada = Storage::disk('cvs')->get((string) $user->fresh()->foto_path);
    expect(getimagesizefromstring((string) $guardada))->toMatchArray([0 => 256, 1 => 256, 'mime' => 'image/jpeg']);
});
