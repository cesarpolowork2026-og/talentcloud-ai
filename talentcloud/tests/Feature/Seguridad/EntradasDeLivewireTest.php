<?php

use App\Livewire\Matching\Detalle as DetalleDelMatching;
use App\Livewire\Postulante\MiCurriculo;
use App\Livewire\Seleccion\Central;
use App\Models\Candidato;
use App\Models\Empresa;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Cvs\SubirCv;
use Database\Seeders\Demo\DocumentosDePrueba;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * Lo que manda el navegador a un componente Livewire (propiedades públicas, parámetros de la URL, archivos) no se
 * confía: revisión de seguridad de Livewire del 18-12-2026.
 */

beforeEach(function () {
    Storage::fake('cvs');
    Queue::fake();
});

function cvDePrueba(int $n): UploadedFile
{
    return UploadedFile::fake()->createWithContent("CV_{$n}.pdf", DocumentosDePrueba::pdf("Marco Díaz\nJava y MySQL."));
}

it('limita las subidas de CV por candidato y hora (cada una pone a trabajar a la IA)', function () {
    $user = User::factory()->postulante()->create();
    $candidato = Candidato::factory()->conCuenta($user)->create();
    actuarComo($user);

    foreach (range(1, SubirCv::MAXIMO_POR_HORA) as $n) {
        app(SubirCv::class)->ejecutar($candidato, cvDePrueba($n), $user);
    }

    Livewire::test(MiCurriculo::class)
        ->set('archivoCv', cvDePrueba(99))
        ->call('subir')
        ->assertHasErrors('archivoCv')
        ->assertSee('Se subieron muchos CV en poco tiempo');

    expect($candidato->cvs()->count())->toBe(SubirCv::MAXIMO_POR_HORA);

    $this->travel(61)->minutes();
    Livewire::test(MiCurriculo::class)->set('archivoCv', cvDePrueba(100))->call('subir')->assertHasNoErrors();
});

it('un rol que no existe en la URL de Usuarios se ignora, sin error 500', function () {
    actuarComo(User::factory()->admin()->create());

    $this->get(route('usuarios.index', ['rol' => 'xyz']))->assertOk();
});

it('una vista desconocida en la URL vuelve a la de siempre', function () {
    $empresa = Empresa::factory()->create();
    $reclutador = User::factory()->deEmpresa($empresa)->reclutador()->create();
    $vacante = Vacante::factory()->deEmpresa($empresa)->create();
    actuarComo($reclutador);

    Livewire::withQueryParams(['vista' => 'xyz'])->test(Central::class, ['vacante' => $vacante])->assertSet('vista', 'tablero');
    $this->get(route('evaluaciones.index', ['vista' => 'xyz']))->assertOk();
});

it('el aviso del recálculo no se puede escribir desde el navegador', function () {
    $empresa = Empresa::factory()->create();
    $reclutador = User::factory()->deEmpresa($empresa)->reclutador()->create();
    $postulacion = Postulacion::factory()->paraVacante(Vacante::factory()->deEmpresa($empresa)->create())->create();
    actuarComo($reclutador);

    Livewire::test(DetalleDelMatching::class, ['postulacion' => $postulacion])
        ->set('aviso', ['tono' => 'ok', 'texto' => 'Texto inventado']);
})->throws(CannotUpdateLockedPropertyException::class);
