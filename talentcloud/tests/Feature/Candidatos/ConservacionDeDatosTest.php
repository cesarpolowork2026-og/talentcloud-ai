<?php

use App\Enums\EstadoEntrevista;
use App\Livewire\Candidatos\Detalle;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Empresa;
use App\Models\Entrevista;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Cuenta\EliminarCuentaDePostulante;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('cvs');
    $this->empresa = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
    $this->marta = User::factory()->deEmpresa($this->empresa)->reclutador()->create(['name' => 'Marta Solís']);
    $this->vacante = Vacante::factory()->deEmpresa($this->empresa)->create(['titulo' => 'Desarrollador Backend']);

    // Un candidato registrado por Nimbus, sin cuenta, con su CV (archivo incluido) y una postulación.
    $this->registrado = Candidato::factory()->registradoPor($this->empresa)->create(['nombre' => 'Elena Ruiz']);
    $this->cv = Cv::factory()->procesado()->create(['candidato_id' => $this->registrado->id]);
    Storage::disk('cvs')->put($this->cv->ruta, 'pdf');
    $this->postulacion = Postulacion::factory()->paraVacante($this->vacante)->create(['candidato_id' => $this->registrado->id]);
});

it('la empresa que registró a un candidato sin cuenta puede eliminar sus datos, archivos incluidos', function () {
    actuarComo($this->marta);

    Livewire::test(Detalle::class, ['candidato' => $this->registrado])
        ->assertSee('Sus datos se conservan hasta el')
        ->call('confirmarEliminacion')
        ->assertSet('mostrarEliminacion', true)
        ->call('eliminar')
        ->assertRedirect(route('candidatos.index'));

    expect(Candidato::find($this->registrado->id))->toBeNull()
        ->and(Postulacion::sinFiltroDeEmpresa()->find($this->postulacion->id))->toBeNull()
        ->and(Storage::disk('cvs')->exists($this->cv->ruta))->toBeFalse();
});

it('avisa al entrevistador, sin el nombre, si tenía una entrevista por realizar', function () {
    Entrevista::factory()->create(['postulacion_id' => $this->postulacion->id, 'entrevistador_id' => $this->marta->id, 'inicia_at' => now()->addDay(), 'estado' => EstadoEntrevista::Pendiente]);
    actuarComo($this->marta);

    Livewire::test(Detalle::class, ['candidato' => $this->registrado])->call('eliminar');

    $aviso = $this->marta->fresh()->notifications()->latest()->first();
    expect($aviso?->data['mensaje'] ?? json_encode($aviso?->data))->toContain('se eliminaron los datos de la persona candidata')
        ->not->toContain('Elena Ruiz');
});

it('no deja eliminar a quien tiene cuenta, ni a quien registró otra empresa', function () {
    $conCuenta = Candidato::factory()->conCuenta(User::factory()->postulante()->create())->create();
    Postulacion::factory()->paraVacante($this->vacante)->create(['candidato_id' => $conCuenta->id]);
    $otra = Empresa::factory()->create();
    $deOtra = Candidato::factory()->registradoPor($otra)->create();
    Postulacion::factory()->paraVacante($this->vacante)->create(['candidato_id' => $deOtra->id]);

    actuarComo($this->marta);

    Livewire::test(Detalle::class, ['candidato' => $conCuenta])->assertDontSee('Eliminar sus datos')->call('eliminar')->assertForbidden();
    Livewire::test(Detalle::class, ['candidato' => $deOtra])->assertDontSee('Eliminar sus datos')->call('eliminar')->assertForbidden();
});

it('no elimina a quien también está en un proceso de otra empresa', function () {
    app(TenantContext::class)->ejecutarGlobal(function () {
        $otra = Empresa::factory()->create();
        $vacante = Vacante::factory()->deEmpresa($otra)->create();
        Postulacion::factory()->paraVacante($vacante)->create(['candidato_id' => $this->registrado->id]);
    });
    actuarComo($this->marta);

    Livewire::test(Detalle::class, ['candidato' => $this->registrado])
        ->call('eliminar')
        ->assertHasErrors('eliminacion')
        ->assertSee('también participa en procesos de otra empresa');

    expect(Candidato::find($this->registrado->id))->not->toBeNull();
});

it('elimina solos a los candidatos sin cuenta que superan el plazo de conservación', function () {
    config(['talentcloud.retencion.meses_sin_cuenta' => 12]);
    $antiguo = Candidato::factory()->registradoPor($this->empresa)->create(['nombre' => 'Antiguo']);
    $p = Postulacion::factory()->paraVacante($this->vacante)->create(['candidato_id' => $antiguo->id]);
    Candidato::query()->whereKey($antiguo->id)->update(['updated_at' => now()->subMonths(13)]);
    Postulacion::sinFiltroDeEmpresa()->whereKey($p->id)->update(['updated_at' => now()->subMonths(13)]);

    $conCuentaAntiguo = Candidato::factory()->conCuenta(User::factory()->postulante()->create())->create();
    Candidato::query()->whereKey($conCuentaAntiguo->id)->update(['updated_at' => now()->subMonths(18)]);

    $this->artisan('talentcloud:depurar-candidatos-sin-cuenta --simular')->expectsOutputToContain('1 candidatos sin cuenta')->assertSuccessful();
    expect(Candidato::find($antiguo->id))->not->toBeNull();

    $this->artisan('talentcloud:depurar-candidatos-sin-cuenta')->assertSuccessful();

    expect(Candidato::find($antiguo->id))->toBeNull()
        ->and(Candidato::find($this->registrado->id))->not->toBeNull() // actividad reciente
        ->and(Candidato::find($conCuentaAntiguo->id))->not->toBeNull(); // con cuenta decide la persona
});

it('una postulación reciente renueva el plazo de conservación', function () {
    Candidato::query()->whereKey($this->registrado->id)->update(['updated_at' => now()->subMonths(18)]);

    expect(Candidato::query()->sinCuentaVencidos(12)->pluck('id')->all())->toBe([])
        ->and($this->registrado->fresh()->conservarHasta()->toDateString())->toBe(Carbon::parse($this->postulacion->updated_at)->addMonths(12)->toDateString());
});

it('eliminar la cuenta del postulante sigue borrando su perfil y sus CV', function () {
    $usuario = User::factory()->postulante()->create();
    $candidato = Candidato::factory()->conCuenta($usuario)->create();
    $cv = Cv::factory()->procesado()->create(['candidato_id' => $candidato->id]);
    Storage::disk('cvs')->put($cv->ruta, 'pdf');
    Postulacion::factory()->paraVacante($this->vacante)->create(['candidato_id' => $candidato->id]);

    app(EliminarCuentaDePostulante::class)->ejecutar($usuario);

    expect(User::find($usuario->id))->toBeNull()
        ->and(Candidato::find($candidato->id))->toBeNull()
        ->and(Storage::disk('cvs')->exists($cv->ruta))->toBeFalse();
});

it('la política de privacidad informa el uso de IA, la revisión humana y el plazo de conservación', function () {
    $this->get(route('privacidad'))
        ->assertOk()
        ->assertSee('115-2025-PCM')
        ->assertSee('La IA orienta; no decide.')
        ->assertSee('Revisión humana y explicación')
        ->assertSee('hasta 12 meses desde la última actividad');
});

it('la política de privacidad describe las copias de seguridad que existen de verdad', function () {
    // Las copias de la base están en Google Cloud (Cloud SQL, 7 días). En AWS solo se lee el texto de los CV.
    $this->get(route('privacidad'))
        ->assertOk()
        ->assertSee('copias cifradas en Google Cloud (Chile) que se conservan 7 días')
        ->assertSee('lectura del texto de los CV, sin guardarlos, en Estados Unidos')
        ->assertDontSee('copias de seguridad cifradas, en Estados Unidos');
});
