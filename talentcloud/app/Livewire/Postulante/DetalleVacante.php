<?php

namespace App\Livewire\Postulante;

use App\Enums\EstadoProcesamientoCv;
use App\Livewire\Concerns\EsperaElAnalisisDelCv;
use App\Livewire\Concerns\SeActualizaSola;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Encaje;
use App\Models\InvitacionAPostular;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Repositories\Contracts\VacanteRepository;
use App\Services\Postulaciones\EncajesDelPostulante;
use App\Services\Postulaciones\PostularmeAVacante;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Support\ExperienciaPedida;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Detalle de una vacante publicada y "Postular con mi CV" (ampliación sobre el
 * prototipo). La vacante se lee por su id con VacanteRepository::buscarPublicada:
 * si no existe o ya no es pública, 404.
 */
class DetalleVacante extends Component
{
    use EsperaElAnalisisDelCv;
    use SeActualizaSola;

    #[Locked]
    public int $vacanteId;

    public bool $mostrarConfirmacion = false;

    /** @var array<int, string> Respuestas a las preguntas de filtro (índice => 'si' | 'no'). */
    public array $respuestas = [];

    /** Recién postulado en esta visita: muestra la confirmación. */
    public bool $postulado = false;

    /**
     * Subió el CV desde esta página para postular: al quedar listo se abre una vez la confirmación y, si la cierra,
     * se le recuerda que aún no postuló (subir el CV no es postular, y había quien lo creía).
     */
    public bool $cvSubidoAqui = false;

    public bool $confirmacionOfrecida = false;

    public function mount(int $id, VacanteRepository $vacantes): void
    {
        $this->authorize('verPublicadas', Vacante::class);

        // Solo se comprueba aquí: render() la carga una vez, con sus requisitos.
        abort_unless($vacantes->existePublicada($id), 404);

        $this->vacanteId = $id;
    }

    public function confirmar(): void
    {
        $this->authorize('postular', Vacante::class);

        $this->resetErrorBag();
        $this->mostrarConfirmacion = true;
    }

    public function postular(PostularmeAVacante $postularme): void
    {
        $this->authorize('postular', Vacante::class);

        $this->resetErrorBag(['postulacion', 'respuestas']);
        $this->mostrarConfirmacion = false;

        try {
            $postularme->ejecutar($this->usuario(), $this->vacanteId, $this->respuestas);
        } catch (OperacionNoPermitida $e) {
            // Faltan respuestas: el diálogo sigue abierto y el aviso va dentro; cualquier otro motivo, en la página.
            $this->mostrarConfirmacion = $e->campo === 'respuestas';
            $this->addError($this->mostrarConfirmacion ? 'respuestas' : 'postulacion', $e->getMessage());

            return;
        }

        $this->postulado = true;
    }

    /** El CV se subió desde esta misma página: se vuelve a pintar (y a esperar su análisis). */
    #[On('cv-subido')]
    public function cvSubido(): void
    {
        $this->cvSubidoAqui = true;
    }

    /** La vacante (si cierra o cambia) y la propia postulación (si la empresa la mueve). */
    protected function partesDeLaFirma(): array
    {
        return [
            $this->parteDeFila(Vacante::sinFiltroDeEmpresa(), $this->vacanteId),
            $this->parteDe(Postulacion::sinFiltroDeEmpresa()->where('vacante_id', $this->vacanteId)->where('candidato_id', $this->candidatoDelCv() ?? 0)),
            // El encaje con IA llega unos segundos después de abrir la vacante.
            $this->parteDe(Encaje::where('vacante_id', $this->vacanteId)->whereIn('cv_id', Cv::where('candidato_id', $this->candidatoDelCv() ?? 0)->select('id'))),
        ];
    }

    public function render(VacanteRepository $vacantes, EncajesDelPostulante $encajes): View
    {
        // Null si dejó de ser pública mientras el postulante la miraba: la vista lo explica.
        $vacante = $vacantes->buscarPublicada($this->vacanteId);
        $candidato = $this->usuario()->candidato;
        $suPostulacion = $candidato?->postulacionesEnTodasLasEmpresas()->where('vacante_id', $this->vacanteId)->first(['id', 'retirada_at']);
        $cv = $candidato?->load(['cvActual' => Cv::ligero()])->cvActual;

        if ($this->cvSubidoAqui && ! $this->confirmacionOfrecida && $vacante !== null && $suPostulacion === null
            && $cv?->estado_procesamiento === EstadoProcesamientoCv::Procesado) {
            $this->confirmacionOfrecida = true;
            $this->mostrarConfirmacion = true;
        }

        $encaje = null;
        $calculando = false;

        if ($vacante !== null && $cv?->estado_procesamiento === EstadoProcesamientoCv::Procesado) {
            $encaje = $encajes->de($cv->id, $vacante->id);
            $calculando = $encaje === null && $encajes->pedirSiFaltan($cv->id, 1, 0);
            if ($encaje !== null) {
                $encajes->rehacerBasicos($cv->id, [$encaje]);
            }
        }

        return view('livewire.postulante.detalle-vacante', [
            'vacante' => $vacante,
            'encaje' => $encaje,
            'calculando' => $calculando,
            // La experiencia que pide la vacante frente a la de su CV actual (orienta, nunca impide postular).
            'experiencia' => $vacante?->experiencia_minima && $cv?->estado_procesamiento === EstadoProcesamientoCv::Procesado
                ? ExperienciaPedida::de($vacante->experiencia_minima, ExperienciaPedida::datosDelCv($cv->id))
                : null,
            'cv' => $cv,
            'yaPostulo' => $suPostulacion !== null,
            'laRetiro' => $suPostulacion?->estaRetirada() ?? false,
            // La empresa lo invitó desde «Buscar talento» (solo si aún no postuló).
            'invitado' => $vacante !== null && $suPostulacion === null && $candidato !== null
                && InvitacionAPostular::sinFiltroDeEmpresa()->where('vacante_id', $vacante->id)->where('candidato_id', $candidato->id)->exists(),
        ])->title($vacante->titulo ?? 'Vacante');
    }

    protected function candidatoDelCv(): ?int
    {
        return Candidato::where('user_id', auth()->id())->value('id');
    }

    private function usuario(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
