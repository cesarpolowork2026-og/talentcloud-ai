<?php

use App\Enums\EstadoVacante;
use App\Enums\TipoRequisito;
use App\Jobs\CalcularEncajes;
use App\Livewire\Postulante\DetalleVacante;
use App\Livewire\Seleccion\BuscarTalento;
use App\Models\Candidato;
use App\Models\Competencia;
use App\Models\Cv;
use App\Models\Empresa;
use App\Models\InvitacionAPostular;
use App\Models\Requisito;
use App\Models\User;
use App\Models\Vacante;
use App\Notifications\AvisoInvitacionAPostular;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\Volt\Volt;

/*
 * «Buscar talento»: perfiles anónimos de postulantes que aceptaron que las empresas los encuentren, con «Invitar a
 * postular». Sin aceptarlo, nadie aparece; la empresa nunca ve el nombre.
 */

beforeEach(function () {
    Queue::fake();
    Notification::fake();

    app(TenantContext::class)->ejecutarGlobal(function () {
        $this->nimbus = Empresa::factory()->create(['nombre' => 'Nimbus Corp']);
        $this->vela = Empresa::factory()->create(['nombre' => 'Vela Studio']);
        $this->marta = User::factory()->deEmpresa($this->nimbus)->reclutador()->create();
        $this->clara = User::factory()->deEmpresa($this->vela)->reclutador()->create();
        $this->vacante = Vacante::factory()->deEmpresa($this->nimbus)->enEstado(EstadoVacante::Abierta)->create(['titulo' => 'Desarrollador Java', 'creada_por' => $this->marta->id, 'publicada_at' => now()]);
        Requisito::factory()->create(['vacante_id' => $this->vacante->id, 'competencia_id' => Competencia::obtenerOCrear('Java')->id, 'tipo' => TipoRequisito::Obligatorio]);
    });

    $this->renzo = User::factory()->postulante()->create(['name' => 'Renzo Quispe']);
    $this->candidato = Candidato::factory()->create(['user_id' => $this->renzo->id, 'nombre' => 'Renzo Quispe', 'titular' => 'Backend con Java', 'buscable_desde' => now()]);
    $cv = Cv::factory()->procesado('Cinco años con Java y Spring Boot.')->create(['candidato_id' => $this->candidato->id]);
    app()->call([new CalcularEncajes($cv->id), 'handle']);

    actuarComo($this->marta);
});

function buscarTalentoDe(Vacante $vacante): Testable
{
    return Livewire::withoutLazyLoading()->test(BuscarTalento::class, ['vacanteId' => $vacante->id]);
}

it('muestra el perfil anónimo de quien se dejó encontrar y lo invita una sola vez', function () {
    buscarTalentoDe($this->vacante)
        ->assertSee('Talento en TalentCloud que encaja')
        ->assertSee('Backend con Java')
        ->assertSee('cumple lo obligatorio')
        ->assertDontSee('Renzo')
        ->call('invitar', $this->candidato->id)
        ->assertHasNoErrors()
        ->assertSee('Invitación enviada')
        ->call('invitar', $this->candidato->id)
        ->assertHasErrors('talento');

    Notification::assertSentToTimes($this->renzo, AvisoInvitacionAPostular::class, 1);
    expect(InvitacionAPostular::count())->toBe(1);

    // El postulante lo ve en la vacante.
    actuarComo($this->renzo);
    Livewire::test(DetalleVacante::class, ['id' => $this->vacante->id])->assertSee('Nimbus Corp te invitó a postular');
});

it('sin aceptarlo en su perfil, nadie aparece ni se puede invitar', function () {
    $this->candidato->update(['buscable_desde' => null]);

    buscarTalentoDe($this->vacante)
        ->assertDontSee('Backend con Java')
        ->call('invitar', $this->candidato->id)
        ->assertHasErrors('talento');

    Notification::assertNothingSent();
});

it('el postulante activa y desactiva la opción desde «Mi perfil»', function () {
    $this->candidato->update(['buscable_desde' => null]);
    actuarComo($this->renzo);

    Volt::test('profile.update-profile-information-form')
        ->assertSet('buscable', false)
        ->set('buscable', true)
        ->call('updateProfileInformation')
        ->assertHasNoErrors();
    expect($this->candidato->fresh()->buscable_desde)->not->toBeNull();

    Volt::test('profile.update-profile-information-form')
        ->set('buscable', false)
        ->call('updateProfileInformation');
    expect($this->candidato->fresh()->buscable_desde)->toBeNull();
});

it('otra empresa no puede abrir la búsqueda de una vacante ajena ni ve sus invitaciones', function () {
    buscarTalentoDe($this->vacante)->call('invitar', $this->candidato->id);

    actuarComo($this->clara);
    expect(InvitacionAPostular::count())->toBe(0);
    Livewire::withoutLazyLoading()->test(BuscarTalento::class, ['vacanteId' => $this->vacante->id])->assertStatus(404);
});
