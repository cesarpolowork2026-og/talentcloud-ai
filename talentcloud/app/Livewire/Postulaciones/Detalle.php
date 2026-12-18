<?php

namespace App\Livewire\Postulaciones;

use App\DTO\ResumenDelCv;
use App\Enums\EstadoEntrevista;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Enums\MotivoDescarte;
use App\Enums\MotorMatching;
use App\Enums\TipoActividad;
use App\Ia\ServicioIa;
use App\Livewire\Concerns\DeshaceMovimiento;
use App\Livewire\Concerns\PreguntaSiCancelarEntrevistas;
use App\Livewire\Concerns\SeActualizaSola;
use App\Matching\MatchResult;
use App\Models\Actividad;
use App\Models\Cv;
use App\Models\Entrevista;
use App\Models\Evaluacion;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Services\Entrevistas\PreguntasSugeridas;
use App\Services\Evaluaciones\GuardarEvaluacion;
use App\Services\Postulaciones\AnalisisBasicoDeRequisitos;
use App\Services\Postulaciones\MoverPostulacion;
use App\Services\Postulaciones\SiguientePasoDeLaPostulacion;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Support\BuscadorDeTerminos;
use App\Support\ExperienciaPedida;
use App\Support\Formato;
use App\Support\LoQueVeElCandidato;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Una postulación vista de cerca: en qué etapa está, el CV, las entrevistas, las evaluaciones y las notas internas
 * del equipo. Es la ficha a la que llevan la selección, los candidatos y los avisos.
 */
class Detalle extends Component
{
    use DeshaceMovimiento, PreguntaSiCancelarEntrevistas, SeActualizaSola;

    #[Locked]
    public int $postulacionId;

    /** «Mover a…» desde la ficha (las mismas reglas que el tablero: MoverPostulacion). */
    public string $etapaDestino = '';

    public bool $mostrarDescarte = false;

    /** Motivo opcional del descarte (valor de MotivoDescarte o vacío): el postulante lo verá. */
    public string $motivoDescarte = '';

    public function mount(Postulacion $postulacion): void
    {
        $this->authorize('viewAny', Vacante::class);
        $this->authorize('view', $postulacion);

        $this->postulacionId = $postulacion->id;
    }

    public function moverA(MoverPostulacion $mover): void
    {
        $postulacion = $this->postulacion();
        $this->authorize('update', $postulacion);

        $this->validate(['etapaDestino' => ['required', Rule::enum(EtapaPostulacion::class)]], attributes: ['etapaDestino' => 'etapa']);
        $destino = EtapaPostulacion::from($this->etapaDestino);

        if ($destino === $postulacion->etapa) {
            return;
        }

        try {
            // Arriba de la columna destino, como «Mover a…» del tablero.
            $desde = $postulacion->etapa;
            if (! $this->moverOPreguntar($mover, $postulacion, $destino, 0, $this->usuario())) {
                return;
            }
            $this->anotarMovimiento($postulacion->id, $desde);
        } catch (OperacionNoPermitida $e) {
            $this->addError('etapaDestino', $e->getMessage());

            return;
        }

        $this->etapaDestino = '';
        $this->dispatch('postulacion-movida', etapa: $destino->etiqueta());
    }

    /** Atajo del «siguiente paso»: mueve a la etapa sugerida con las mismas reglas que «Mover a». */
    public function moverAEtapa(string $etapa, MoverPostulacion $mover): void
    {
        $this->etapaDestino = $etapa;
        $this->moverA($mover);
    }

    /** Respuesta a «¿Cancelar la entrevista?» al devolver la postulación antes de «Entrevista». */
    public function confirmarRetroceso(bool $cancelar, MoverPostulacion $mover): void
    {
        $pendiente = $this->tomarRetroceso();

        if ($pendiente === null || $pendiente['postulacion'] !== $this->postulacionId) {
            return;
        }

        $postulacion = $this->postulacion();
        $this->authorize('update', $postulacion);

        $desde = $postulacion->etapa;

        try {
            $mover->ejecutar($postulacion, $pendiente['destino'], 0, $this->usuario(), $cancelar);
            $this->anotarMovimiento($postulacion->id, $desde);
        } catch (OperacionNoPermitida $e) {
            $this->addError('etapaDestino', $e->getMessage());

            return;
        }

        $this->etapaDestino = '';
        $this->dispatch('postulacion-movida', etapa: $pendiente['destino']->etiqueta());
    }

    public function confirmarDescarte(): void
    {
        $this->authorize('update', $this->postulacion());

        $this->resetErrorBag();
        $this->motivoDescarte = '';
        $this->mostrarDescarte = true;
    }

    public function descartar(MoverPostulacion $mover): void
    {
        $postulacion = $this->postulacion();
        $this->authorize('update', $postulacion);

        $this->mostrarDescarte = false;

        $desde = $postulacion->etapa;

        try {
            $mover->descartar($postulacion, $this->usuario(), MotivoDescarte::tryFrom($this->motivoDescarte));
            $this->anotarMovimiento($postulacion->id, $desde);
        } catch (OperacionNoPermitida $e) {
            $this->addError('etapaDestino', $e->getMessage());

            return;
        }

        $this->dispatch('postulacion-movida', etapa: EtapaPostulacion::Descartado->etiqueta());
    }

    /**
     * Historial de la postulación, lo más reciente primero: lo que ya anota la actividad (etapas, entrevistas, notas…)
     * más cada evaluación con su resultado (la actividad solo registraba las aprobadas).
     *
     * @return Collection<int, array{fecha: Carbon, texto: string, actor: string|null, icono: string}>
     */
    private function historial(Postulacion $postulacion): Collection
    {
        $actividad = Actividad::query()
            ->where('sujeto_type', $postulacion->getMorphClass())
            ->where('sujeto_id', $postulacion->id)
            ->where('tipo', '!=', TipoActividad::EvaluacionAprobada->value)
            ->with('actor:id,name')
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (Actividad $a) => [
                'fecha' => $a->created_at,
                'texto' => $a->descripcion,
                'actor' => $a->actor?->name,
                'icono' => TipoActividad::tryFrom($a->tipo)?->icono() ?? 'circle',
            ]);

        $evaluaciones = $postulacion->evaluaciones->map(fn (Evaluacion $e) => [
            'fecha' => $e->created_at,
            'texto' => 'Evaluación: '.Formato::puntaje($e->puntaje).' · '.$e->estado->etiqueta().'.',
            'actor' => $e->evaluador?->name,
            'icono' => 'clipboard-text',
        ]);

        return $actividad->concat($evaluaciones)->filter(fn (array $f) => $f['fecha'] !== null)->sortByDesc('fecha')->values();
    }

    private function postulacion(): Postulacion
    {
        $postulacion = Postulacion::query()->with('vacante')->find($this->postulacionId);
        abort_if($postulacion === null, 404);

        return $postulacion;
    }

    private function usuario(): User
    {
        /** @var User $usuario */
        $usuario = auth()->user();

        return $usuario;
    }

    /** «Evaluar» solo cuando se puede: entrevista realizada, no retirada y aún sin evaluar por esta persona. */
    private function puedeEvaluar(Postulacion $postulacion): bool
    {
        if (! $this->usuario()->can('create', Evaluacion::class)) {
            return false;
        }

        try {
            app(GuardarEvaluacion::class)->verificarEvaluable($postulacion, $this->usuario());

            return true;
        } catch (OperacionNoPermitida) {
            return false;
        }
    }

    /** La etapa (la mueve otra persona o la retira el postulante), sus entrevistas y evaluaciones. */
    protected function partesDeLaFirma(): array
    {
        return [
            $this->parteDeFila(Postulacion::query(), $this->postulacionId),
            $this->parteDe(Entrevista::query()->where('postulacion_id', $this->postulacionId)),
            $this->parteDe(Evaluacion::query()->where('postulacion_id', $this->postulacionId)),
        ];
    }

    public function render(AnalisisBasicoDeRequisitos $analisis): View
    {
        // Con el filtro por empresa, una postulación de otra empresa no se encuentra.
        $postulacion = Postulacion::query()
            ->with([
                'cv' => Cv::ligero(),
                'candidato.cvActual' => Cv::ligero(),
                'vacante.empresa',
                'vacante.requisitos.competencia',
                'entrevistas.entrevistador:id,name',
                // Opinión independiente: sin las ajenas si entrevistó y aún no evalúa (Evaluacion::visiblesPara).
                'evaluaciones' => fn ($q) => $q->visiblesPara($this->usuario()),
                'evaluaciones.evaluador:id,name',
            ])
            ->find($this->postulacionId);

        abort_if($postulacion === null, 404);

        // El CV con el que se postuló (no el último que subió el candidato). La relación «ligera» solo trae un extracto: el
        // texto completo se lee aparte, para el análisis y para leerlo en pantalla.
        $cv = $postulacion->cvEnviado();
        $texto = $cv ? (string) Cv::query()->whereKey($cv->id)->value('texto_extraido') : '';
        $cobertura = $analisis->para(
            $postulacion->vacante,
            $texto,
            $postulacion->candidato ? ($analisis->anotadas([$postulacion->candidato_id])[$postulacion->candidato_id] ?? []) : [],
        );
        $terminos = collect($cobertura->items)->flatMap(fn (array $i) => $analisis->terminos($i['requisito']))->all();

        // El resultado guardado del matching (el mismo del porcentaje y de la selección) manda en la ficha: mostrar aquí
        // la búsqueda básica de palabras, con otro resultado, confundía. La básica queda para cuando no hay cálculo.
        $porRequisito = $postulacion->match_detalle
            ? collect(MatchResult::desdeArreglo($postulacion->match_detalle)->requisitos)->keyBy('requisitoId')
            : collect();

        $entrevistas = $postulacion->entrevistas->sortByDesc('inicia_at');
        $puedeEvaluar = $this->puedeEvaluar($postulacion);
        $editable = $postulacion->vacante?->estado !== EstadoVacante::Cerrada
            && ! $postulacion->estaRetirada()
            && $this->usuario()->can('update', $postulacion);

        $datosDelCv = $cv ? Cv::query()->find($cv->id, ['id', 'datos_estructurados'])?->datos_estructurados : null;

        return view('livewire.postulaciones.detalle', [
            // Lo que la IA extrajo del CV enviado (experiencia, cargos, certificaciones y lo que no dice).
            'resumenDelCv' => ResumenDelCv::desde($datosDelCv),
            // CV con texto y aún sin análisis (la IA no respondía o está en cola): RecuperacionDeLaIa lo completa sola.
            'analisisPendiente' => $datosDelCv === null && $texto !== '' && app(ServicioIa::class)->habilitado(),
            // La experiencia mínima de la vacante frente a la del CV (solo informa).
            'experiencia' => ExperienciaPedida::de($postulacion->vacante?->experiencia_minima, $datosDelCv),
            'siguientePaso' => $editable
                ? app(SiguientePasoDeLaPostulacion::class)->para($postulacion, $entrevistas, $postulacion->evaluaciones->count(), $puedeEvaluar)
                : null,
            'historial' => $this->historial($postulacion),
            'evaluacionesOcultas' => Evaluacion::query()->where('postulacion_id', $postulacion->id)->ocultasPara($this->usuario())->count(),
            'diasSinAvances' => $postulacion->diasSinAvances(
                $entrevistas->where('estado', '!=', EstadoEntrevista::Cancelada)->max('inicia_at'),
            ),
            'porRequisito' => $porRequisito,
            'conIa' => $postulacion->match_motor === MotorMatching::Http,
            'cv' => $cv,
            // Subió otro CV después de postular: se avisa, el de esta postulación sigue siendo el enviado.
            'cvMasReciente' => $cv !== null && $postulacion->candidato?->cvActual !== null && $postulacion->candidato->cvActual->id !== $cv->id
                ? $postulacion->candidato->cvActual
                : null,
            'cobertura' => $cobertura,
            // Guía para entrevistar (sin IA nueva): solo mientras el proceso sigue y antes de decidir.
            'preguntasSugeridas' => ! $postulacion->estaRetirada() && in_array($postulacion->etapa, [EtapaPostulacion::Postulado, EtapaPostulacion::EnRevision, EtapaPostulacion::Entrevista], true)
                ? app(PreguntasSugeridas::class)->para($postulacion, $cobertura)
                : [],
            // Acciones: el personal de la empresa, con la vacante abierta y la postulación no retirada (el admin SaaS solo supervisa).
            'editable' => $editable,
            'puedeEvaluar' => $puedeEvaluar,
            'etapas' => EtapaPostulacion::opciones(),
            'textoDelCv' => $texto,
            'tramosDelCv' => BuscadorDeTerminos::tramos($texto, $terminos),
            'postulacion' => $postulacion,
            'entrevistas' => $entrevistas,
            'loQueVe' => LoQueVeElCandidato::de($postulacion, $entrevistas),
            'evaluaciones' => $postulacion->evaluaciones->sortByDesc('created_at'),
            // Vista global (admin SaaS): los procesos del mismo candidato en otras vacantes, de cualquier empresa.
            // Otros procesos de la misma persona: el personal ve los de su empresa (lo hace el filtro por empresa) y el
            // admin SaaS, los de todas.
            'otrosProcesos' => Postulacion::query()
                ->where('candidato_id', $postulacion->candidato_id)
                ->whereKeyNot($postulacion->id)
                ->with('vacante.empresa:id,nombre')
                ->latest()
                ->limit(10)
                ->get(),
        ])->title('Postulación · '.$postulacion->candidato?->nombre);
    }

    protected function campoDeErrorDeMovimiento(): string
    {
        return 'etapaDestino';
    }
}
