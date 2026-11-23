<?php

use App\Http\Controllers\DocumentacionDeLaApiController;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

/*
 * /api/docs: página pública con las cuatro especificaciones OpenAPI. Los archivos servidos (public/api/) son copia
 * de docs/api/ y la especificación de la aplicación describe exactamente las rutas de routes/api.php.
 */

function rutaDeEspecificacion(string $carpeta, string $archivo): string
{
    return $carpeta === 'public' ? public_path('api/'.$archivo) : base_path('../docs/api/'.$archivo);
}

it('muestra la documentación sin iniciar sesión', function () {
    $respuesta = $this->get('/api/docs')->assertOk();

    foreach (DocumentacionDeLaApiController::ESPECIFICACIONES as $especificacion) {
        $respuesta->assertSee($especificacion['nombre'])->assertSee('api/'.$especificacion['archivo']);
    }
    $respuesta->assertSee('Documentación de las API');
});

it('elige la especificación de la URL y, si no existe, la de la aplicación', function () {
    $this->get('/api/docs?api=matching')->assertOk()
        ->assertSee(DocumentacionDeLaApiController::ESPECIFICACIONES['matching']['nota']);
    $this->get('/api/docs?api=<script>')->assertOk()
        ->assertSee(DocumentacionDeLaApiController::ESPECIFICACIONES['aplicacion']['nota'])
        ->assertDontSee('<script>', false);
});

it('sirve cada especificación y es la misma que la de docs/api', function (string $archivo) {
    $publicada = rutaDeEspecificacion('public', $archivo);
    $original = rutaDeEspecificacion('docs', $archivo);

    expect($publicada)->toBeFile();
    if (! is_file($original)) {
        $this->markTestSkipped('docs/api no está disponible (solo la carpeta talentcloud).');
    }
    expect(file_get_contents($publicada))->toBe(
        file_get_contents($original),
        "public/api/{$archivo} no coincide con docs/api/{$archivo}: cópialo (los de los microservicios los escribe scripts/exportar_openapi.py)."
    );
})->with(array_column(DocumentacionDeLaApiController::ESPECIFICACIONES, 'archivo'));

it('documenta exactamente las rutas de la API pública', function () {
    $especificacion = Yaml::parseFile(rutaDeEspecificacion('public', 'aplicacion.openapi.yaml'));

    $documentadas = collect($especificacion['paths'])
        ->flatMap(fn (array $metodos, string $ruta) => collect(array_keys($metodos))->map(fn ($m) => strtoupper($m).' /api/v1'.$ruta))
        ->sort()->values()->all();
    $registradas = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($ruta) => str_starts_with($ruta->uri(), 'api/v1/'))
        ->flatMap(fn ($ruta) => collect($ruta->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => $m.' /'.$ruta->uri()))
        ->sort()->values()->all();

    expect($documentadas)->toBe($registradas);
});
