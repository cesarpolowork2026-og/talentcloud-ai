<?php

use App\Enums\EstadoVacante;
use App\Enums\TamanoEmpresa;
use App\Livewire\Empresas\Listado as EmpresasDelAdmin;
use App\Livewire\MiEmpresa\Panel as MiEmpresa;
use App\Models\Empresa;
use App\Models\User;
use App\Models\Vacante;
use App\Rules\RucPeruano;
use App\Tenancy\TenantContext;
use Livewire\Livewire;

beforeEach(function () {
    app(TenantContext::class)->ejecutarGlobal(function () {
        $this->empresa = Empresa::factory()->create(['nombre' => 'Distribuidora Ancash']);
        $this->cuenta = User::factory()->deEmpresa($this->empresa)->empresa()->create();
        $this->otra = Empresa::factory()->create(['nombre' => 'Otra SAC', 'ruc' => '20131312955']);
    });
});

it('valida el RUC con su dígito verificador', function (string $ruc, bool $valido) {
    expect(RucPeruano::esValido($ruc))->toBe($valido);
})->with([
    'persona jurídica real' => ['20100047218', true],
    'SUNAT' => ['20131312955', true],
    'dígito verificador incorrecto' => ['20100047219', false],
    'prefijo inválido' => ['30100047218', false],
    'menos de 11 dígitos' => ['2010004721', false],
]);

it('la cuenta de empresa guarda RUC, ciudad y tamaño; el RUC acepta espacios y guiones', function () {
    actuarComo($this->cuenta);

    Livewire::test(MiEmpresa::class)
        ->call('abrirDatos')
        ->set('ruc', '20-100047218')
        ->set('ciudad', 'Chimbote, Áncash')
        ->set('tamano', 'pequena')
        ->call('guardarDatos')
        ->assertHasNoErrors()
        ->assertSee('RUC 20100047218')
        ->assertSee('Chimbote, Áncash')
        ->assertSee('11 a 50 trabajadores');

    $empresa = $this->empresa->fresh();
    expect($empresa->ruc)->toBe('20100047218')
        ->and($empresa->ciudad)->toBe('Chimbote, Áncash')
        ->and($empresa->tamano)->toBe(TamanoEmpresa::Pequena);
});

it('rechaza un RUC inválido o ya registrado por otra empresa', function () {
    actuarComo($this->cuenta);

    Livewire::test(MiEmpresa::class)
        ->call('abrirDatos')
        ->set('ruc', '20100047219')->call('guardarDatos')->assertHasErrors(['ruc'])
        ->set('ruc', '20131312955')->call('guardarDatos')->assertHasErrors(['ruc' => 'unique'])
        ->set('ruc', '')->set('tamano', 'gigante')->call('guardarDatos')->assertHasErrors(['tamano']);

    expect($this->empresa->fresh()->ruc)->toBeNull();
});

it('la ficha pública muestra ciudad y tamaño, nunca el RUC', function () {
    app(TenantContext::class)->ejecutarGlobal(function () {
        $this->empresa->forceFill(['ruc' => '20100047218', 'ciudad' => 'Huaraz, Áncash', 'tamano' => TamanoEmpresa::Mediana])->save();
        $this->vacante = Vacante::factory()->for($this->empresa)->create(['estado' => EstadoVacante::Abierta, 'publicada_at' => now()]);
    });

    $this->get(route('empleos.show', $this->vacante->id))
        ->assertOk()
        ->assertSee('Huaraz, Áncash')
        ->assertSee('51 a 200 trabajadores')
        ->assertDontSee('20100047218');
});

it('el admin SaaS ve el RUC en el detalle y puede buscar por RUC', function () {
    $admin = app(TenantContext::class)->ejecutarGlobal(fn () => User::factory()->admin()->create());
    actuarComo($admin);

    Livewire::test(EmpresasDelAdmin::class)
        ->set('busqueda', '20131312955')
        ->assertSee('Otra SAC')
        ->assertDontSee('Distribuidora Ancash')
        ->call('verDetalle', $this->otra->id)
        ->assertSee('20131312955');
});
