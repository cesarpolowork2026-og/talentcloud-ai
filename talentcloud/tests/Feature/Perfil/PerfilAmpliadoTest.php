<?php

use App\Livewire\Candidatos\Detalle;
use App\Models\Candidato;
use App\Models\Empresa;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Cuenta\EliminarCuentaDePostulante;
use App\Services\Cuenta\ExportarMisDatos;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('cvs');

    $this->nimbus = Empresa::factory()->create(['nombre' => 'Nimbus']);
    $this->vela = Empresa::factory()->create(['nombre' => 'Vela']);
    $this->marta = User::factory()->deEmpresa($this->nimbus)->reclutador()->create(['name' => 'Marta Solís']);
    $this->diego = User::factory()->deEmpresa($this->nimbus)->reclutador()->create();
    $this->clara = User::factory()->deEmpresa($this->vela)->reclutador()->create();
    $this->renzo = User::factory()->postulante()->create(['name' => 'Renzo Quispe']);
    $this->candidato = Candidato::factory()->conCuenta($this->renzo)->create(['nombre' => 'Renzo Quispe']);

    // Renzo postuló a Nimbus, no a Vela.
    app(TenantContext::class)->ejecutarGlobal(function () {
        $vacante = Vacante::factory()->deEmpresa($this->nimbus)->create();
        Postulacion::factory()->paraVacante($vacante)->create(['candidato_id' => $this->candidato->id]);
    });
});

/** Una foto de 400 × 300 con metadatos EXIF falsos (un comentario con «GPS»), para ver que no sobreviven. */
function fotoDePrueba(string $nombre = 'yo.jpg'): UploadedFile
{
    $imagen = imagecreatetruecolor(400, 300);
    imagefill($imagen, 0, 0, (int) imagecolorallocate($imagen, 200, 40, 40));
    ob_start();
    imagejpeg($imagen);
    $jpeg = (string) ob_get_clean();
    // Segmento COM tras el SOI: lo conservaría una copia tal cual del archivo.
    $comentario = 'GPSLatitude -12.0464';
    $jpeg = substr($jpeg, 0, 2)."\xFF\xFE".pack('n', strlen($comentario) + 2).$comentario.substr($jpeg, 2);

    return UploadedFile::fake()->createWithContent($nombre, $jpeg);
}

it('cualquier rol sube su foto: se guarda cuadrada, en JPEG y sin metadatos; cambiarla borra la anterior', function () {
    actuarComo($this->marta);

    Volt::test('profile.foto-de-perfil')->set('foto', fotoDePrueba())->assertHasNoErrors()->assertDispatched('foto-actualizada');

    $ruta = $this->marta->fresh()->foto_path;
    expect($ruta)->toStartWith('fotos/')->and(Storage::disk('cvs')->exists($ruta))->toBeTrue();
    $contenido = Storage::disk('cvs')->get($ruta);
    [$ancho, $alto, $tipo] = getimagesizefromstring($contenido) ?: [0, 0, 0];
    expect([$ancho, $alto, $tipo])->toBe([256, 256, IMAGETYPE_JPEG])
        ->and($contenido)->not->toContain('GPSLatitude');

    Volt::test('profile.foto-de-perfil')->set('foto', fotoDePrueba('otra.jpg'));
    expect(Storage::disk('cvs')->exists($ruta))->toBeFalse();

    Volt::test('profile.foto-de-perfil')->call('quitarFoto');
    expect($this->marta->fresh()->foto_path)->toBeNull()->and(Storage::disk('cvs')->allFiles('fotos'))->toBe([]);
});

it('rechaza lo que no es una imagen y las fotos demasiado chicas', function () {
    actuarComo($this->renzo);

    Volt::test('profile.foto-de-perfil')->set('foto', UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf'))->assertHasErrors('foto');
    Volt::test('profile.foto-de-perfil')->set('foto', UploadedFile::fake()->image('mini.png', 40, 40))->assertHasErrors('foto');

    expect($this->renzo->fresh()->foto_path)->toBeNull();
});

it('la foto solo la ven la persona, su equipo, las empresas donde postuló y el admin', function () {
    actuarComo($this->marta);
    Volt::test('profile.foto-de-perfil')->set('foto', fotoDePrueba());
    actuarComo($this->renzo);
    Volt::test('profile.foto-de-perfil')->set('foto', fotoDePrueba());

    $marta = $this->marta->fresh();
    $renzo = $this->renzo->fresh();
    $admin = User::factory()->admin()->create();

    $this->actingAs($marta)->get($marta->urlDeFoto())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->actingAs($this->diego)->get($marta->urlDeFoto())->assertOk();
    $this->actingAs($this->diego)->get($renzo->urlDeFoto())->assertOk();
    $this->actingAs($admin)->get($renzo->urlDeFoto())->assertOk();

    $this->actingAs($this->clara)->get($marta->urlDeFoto())->assertForbidden();
    $this->actingAs($this->clara)->get($renzo->urlDeFoto())->assertForbidden();
    $this->actingAs($renzo)->get($marta->urlDeFoto())->assertForbidden();
    $this->actingAs(User::factory()->postulante()->create())->get($renzo->urlDeFoto())->assertForbidden();

    auth()->logout();
    $this->get($renzo->urlDeFoto())->assertRedirect();
    $this->actingAs($this->diego)->get(route('usuarios.foto', $this->clara))->assertForbidden();
    $this->actingAs($this->diego)->get(route('usuarios.foto', $this->marta->id))->assertOk();
    $this->actingAs($this->marta)->get(route('usuarios.foto', $this->diego))->assertNotFound();
});

it('el postulante completa su ficha y la empresa la ve en la ficha del candidato', function () {
    actuarComo($this->renzo);

    Volt::test('profile.update-profile-information-form')
        ->set('ciudad', 'Arequipa')
        ->set('sobre_mi', 'Me gusta el backend bien hecho.')
        ->set('enlace_profesional', 'javascript:alert(1)')
        ->call('updateProfileInformation')
        ->assertHasErrors('enlace_profesional')
        ->set('enlace_profesional', 'https://www.linkedin.com/in/renzo-prueba')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($this->candidato->fresh())
        ->ciudad->toBe('Arequipa')
        ->sobre_mi->toBe('Me gusta el backend bien hecho.')
        ->enlace_profesional->toBe('https://www.linkedin.com/in/renzo-prueba');

    actuarComo($this->marta);
    Livewire::test(Detalle::class, ['candidato' => $this->candidato])
        ->assertSee('Sobre la persona')
        ->assertSee('Arequipa')
        ->assertSee('Me gusta el backend bien hecho.')
        ->assertSeeHtml('href="https://www.linkedin.com/in/renzo-prueba"');

    // Vaciar un campo lo borra (todo es opcional).
    actuarComo($this->renzo);
    Volt::test('profile.update-profile-information-form')->set('ciudad', '  ')->call('updateProfileInformation')->assertHasNoErrors();
    expect($this->candidato->fresh()->ciudad)->toBeNull();
});

it('sin datos de perfil la ficha del candidato no muestra la tarjeta', function () {
    actuarComo($this->marta);
    Livewire::test(Detalle::class, ['candidato' => $this->candidato])->assertDontSee('Sobre la persona');
});

it('el personal indica su cargo y su equipo lo ve; el postulante no tiene cargo', function () {
    actuarComo($this->marta);
    Volt::test('profile.update-profile-information-form')
        ->assertSee('Cargo (opcional)')
        ->set('cargo', 'Reclutadora senior')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();
    expect($this->marta->fresh()->cargo)->toBe('Reclutadora senior');

    actuarComo($this->renzo);
    Volt::test('profile.update-profile-information-form')->assertDontSee('Cargo (opcional)')->set('cargo', 'Jefe')->call('updateProfileInformation');
    expect($this->renzo->fresh()->cargo)->toBeNull();
});

it('«Descargar mis datos» incluye la ficha ampliada y eliminar la cuenta borra la foto', function () {
    $this->candidato->update(['ciudad' => 'Cusco', 'sobre_mi' => 'Hola', 'enlace_profesional' => 'https://ejemplo.pe']);
    actuarComo($this->renzo);
    Volt::test('profile.foto-de-perfil')->set('foto', fotoDePrueba());
    $renzo = $this->renzo->fresh();

    $datos = app(ExportarMisDatos::class)->de($renzo);
    expect($datos['cuenta']['tiene_foto_de_perfil'])->toBeTrue()
        ->and($datos['ficha_de_candidato'])->toMatchArray(['ciudad' => 'Cusco', 'sobre_mi' => 'Hola', 'enlace_profesional' => 'https://ejemplo.pe']);

    app(EliminarCuentaDePostulante::class)->ejecutar($renzo);
    expect(Storage::disk('cvs')->allFiles('fotos'))->toBe([]);
});

it('el postulante elimina su cuenta desde «Mi perfil» con su contraseña y el inicio de sesión lo confirma', function () {
    $this->actingAs($this->renzo);

    Volt::test('profile.delete-user-form')
        ->set('password', 'clave-equivocada')
        ->call('deleteUser')
        ->assertHasErrors('password');
    expect(User::find($this->renzo->id))->not->toBeNull();

    Volt::test('profile.delete-user-form')
        ->set('password', 'password')
        ->call('deleteUser')
        ->assertRedirect(route('login'));

    expect(User::find($this->renzo->id))->toBeNull()
        ->and(Candidato::find($this->candidato->id))->toBeNull()
        ->and(session('status'))->toContain('Eliminamos tu cuenta y todos tus datos');
    $this->get(route('login'))->assertSee('Eliminamos tu cuenta y todos tus datos');
});

it('solo un postulante puede eliminar su cuenta desde «Mi perfil»', function () {
    $this->actingAs($this->marta);

    Volt::test('profile.delete-user-form')->set('password', 'password')->call('deleteUser')->assertForbidden();
    expect(User::find($this->marta->id))->not->toBeNull();
});
