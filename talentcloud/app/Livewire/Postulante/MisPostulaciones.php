<?php

namespace App\Livewire\Postulante;

use App\Enums\EstadoDeMiPostulacion;
use App\Enums\EstadoEntrevista;
use App\Enums\NivelCoincidencia;
use App\Livewire\Concerns\SeActualizaSola;
use App\Models\Candidato;
use App\Models\Entrevista;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Repositories\Contracts\EntrevistaRepository;
use App\Services\Postulaciones\EncajesDelPostulante;
use App\Services\Postulaciones\OcultarPostulaciones;
use App\Services\Postulaciones\RetirarPostulacion;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Tenancy\EmpresaScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * "Mis postulaciones" del prototipo (isPostulante). El postulante no tiene
 * contexto de empresa: sus postulaciones se leen sin ese filtro, siempre a
 * través de su propio perfil de candidato.
 */
#[Title('Mis postulaciones')]
class MisPostulaciones extends Component
{
    use SeActualizaSola;

    public bool $mostrarDetalle = false;

    public bool $mostrarRetiro = false;

    public bool $mostrarQuitar = false;

    public bool $mostrarQuitarFinalizadas = false;

    /** La lista muestra las que el postulante quitó (para volver a mostrarlas) en lugar de las demás. */
    #[Url(as: 'quitadas', except: false)]
    public bool $verQuitadas = false;

    #[Locked]
    public ?int $postulacionSeleccionada = null;

    public function verDetalle(int $id): void
    {
        abort_unless($this->consulta()?->whereKey($id)->exists(), 404);

        $this->postulacionSeleccionada = $id;
        $this->mostrarDetalle = true;
    }

    public function confirmarRetiro(): void
    {
        $this->authorize('retirar', $this->seleccionada());

        $this->resetErrorBag();
        // Un diálogo a la vez: el del detalle atraparía el foco del de confirmación.
        $this->mostrarDetalle = false;
        $this->mostrarRetiro = true;
    }

    public function retirar(RetirarPostulacion $retirar): void
    {
        $postulacion = $this->seleccionada();
        $this->authorize('retirar', $postulacion);

        $this->mostrarRetiro = false;
        // Vuelve al detalle, que muestra el resultado (estado "Retirada" o el motivo).
        $this->mostrarDetalle = true;

        try {
            /** @var User $usuario */
            $usuario = auth()->user();
            $retirar->ejecutar($postulacion, $usuario);
        } catch (OperacionNoPermitida $e) {
            $this->addError('retiro', $e->getMessage());

            return;
        }

        $this->dispatch('postulacion-retirada');
    }

    /** «Quitar de mi lista»: si la postulación sigue en curso, el diálogo avisa que antes se retira. */
    public function confirmarQuitar(): void
    {
        $this->authorize('ocultar', $this->seleccionada());

        $this->resetErrorBag();
        $this->mostrarDetalle = false;
        $this->mostrarQuitar = true;
    }

    public function quitar(OcultarPostulaciones $ocultar): void
    {
        $postulacion = $this->seleccionada();
        $this->authorize('ocultar', $postulacion);

        $this->mostrarQuitar = false;

        try {
            $ocultar->ocultar($postulacion, $this->postulante());
        } catch (OperacionNoPermitida $e) {
            // No se pudo retirar (p. ej. la vacante cerró en ese momento): vuelve al detalle con el motivo.
            $this->mostrarDetalle = true;
            $this->addError('retiro', $e->getMessage());

            return;
        }

        $this->postulacionSeleccionada = null;
        $this->dispatch('postulaciones-quitadas');
    }

    public function quitarFinalizadas(OcultarPostulaciones $ocultar): void
    {
        $this->mostrarQuitarFinalizadas = false;

        if ($ocultar->ocultarFinalizadas($this->postulante()) > 0) {
            $this->dispatch('postulaciones-quitadas');
        }
    }

    public function volverAMostrar(OcultarPostulaciones $ocultar): void
    {
        $postulacion = $this->seleccionada();
        $this->authorize('ocultar', $postulacion);

        $ocultar->mostrar($postulacion);
        $this->mostrarDetalle = false;
        $this->postulacionSeleccionada = null;
    }

    public function alternarQuitadas(): void
    {
        $this->verQuitadas = ! $this->verQuitadas;
        $this->mostrarDetalle = false;
        $this->postulacionSeleccionada = null;
    }

    public function render(EntrevistaRepository $entrevistasRepo, EncajesDelPostulante $encajes): View
    {
        $postulaciones = $this->postulaciones();
        /** @var User $usuario */
        $usuario = auth()->user();
        $entrevistas = $usuario->candidato ? $entrevistasRepo->delCandidato($usuario->candidato) : collect();
        $proximas = $entrevistas
            ->filter(fn (Entrevista $e) => in_array($e->estado, [EstadoEntrevista::Pendiente, EstadoEntrevista::Confirmada], true) && $e->inicia_at->isFuture())
            ->values();
        $estados = $postulaciones->map(fn (Postulacion $p) => EstadoDeMiPostulacion::de($p));

        return view('livewire.postulante.mis-postulaciones', [
            'postulaciones' => $postulaciones,
            'quitadas' => $this->consulta()?->whereNotNull('postulaciones.oculta_para_postulante_at')->count() ?? 0,
            // Las que ya terminaron y siguen en la lista: «Quitar las finalizadas».
            'finalizadas' => $this->verQuitadas ? 0 : $postulaciones->reject(fn (Postulacion $p) => EstadoDeMiPostulacion::de($p)->puedeRetirarse())->count(),
            // Solo la abierta en el detalle trae el análisis completo (match_detalle); la lista, no.
            'seleccionada' => $this->postulacionSeleccionada !== null && ($this->mostrarDetalle || $this->mostrarRetiro || $this->mostrarQuitar) ? $this->seleccionada() : null,
            'entrevistasPorPostulacion' => $entrevistas->groupBy('postulacion_id'),
            // Próximas: pendientes o confirmadas y aún por celebrarse.
            'proximas' => $proximas,
            'resumen' => [
                'en_curso' => $estados->filter(fn (EstadoDeMiPostulacion $e) => $e->puedeRetirarse())->count(),
                'entrevistas' => $proximas->count(),
                'finalizadas' => $estados->reject(fn (EstadoDeMiPostulacion $e) => $e->puedeRetirarse())->count(),
            ],
            'paraTi' => $this->vacantesParaTi($encajes),
            // Nombre del CV actual (null sin CV): la tarjeta breve que lleva a «Mi CV».
            'nombreCv' => $nombreCv = $usuario->candidato?->cvActual()->value('nombre_original'),
            // Solo cuando la lista está vacía: sin CV, el primer paso es subirlo (no ir a ver vacantes).
            'sinCv' => $postulaciones->isEmpty() && ! $this->verQuitadas && $nombreCv === null,
        ]);
    }

    /**
     * «Vacantes para ti»: las de mejor encaje con su CV a las que aún no postuló.
     *
     * @return Collection<int, Vacante>
     */
    private function vacantesParaTi(EncajesDelPostulante $encajes): Collection
    {
        $candidatoId = $this->postulante()->candidato?->id;

        return $candidatoId === null ? collect() : $encajes->mejoresPara($candidatoId);
    }

    private function postulante(): User
    {
        /** @var User $usuario */
        $usuario = auth()->user();

        return $usuario;
    }

    /**
     * Retroalimentación de un proceso que no siguió: lo que su CV cumplió y qué reforzar, según el análisis guardado
     * (solo competencias de la vacante: nunca notas, evaluaciones ni comparaciones con otras personas).
     *
     * @return array{cumpliste: list<string>, reforzar: list<string>}
     */
    public static function retroalimentacion(Postulacion $postulacion): array
    {
        $requisitos = collect((array) ($postulacion->match_detalle['requisitos'] ?? []))->filter(fn ($r) => is_array($r));

        return [
            'cumpliste' => $requisitos->where('nivel', NivelCoincidencia::Coincide->value)->pluck('competencia')->map(fn ($c) => (string) $c)->values()->all(),
            'reforzar' => $requisitos->whereIn('nivel', [NivelCoincidencia::NoEncontrado->value, NivelCoincidencia::Revisar->value])->pluck('competencia')->map(fn ($c) => (string) $c)->values()->all(),
        ];
    }

    /**
     * Requisitos de la vacante que el CV cumple, que cumple en parte («Revisar») y el total, según el matching
     * guardado: «Cumples 2 de 6 requisitos y 1 en parte» (null sin matching).
     *
     * @return array{0: int, 1: int, 2: int}|null
     */
    public static function competenciasIdentificadas(Postulacion $postulacion): ?array
    {
        $requisitos = (array) ($postulacion->match_detalle['requisitos'] ?? []);

        if ($requisitos === []) {
            return null;
        }

        $contar = fn (NivelCoincidencia $nivel) => count(array_filter($requisitos, fn ($r) => is_array($r) && ($r['nivel'] ?? null) === $nivel->value));

        return [$contar(NivelCoincidencia::Coincide), $contar(NivelCoincidencia::Revisar), count($requisitos)];
    }

    /** La postulación abierta en el detalle, completa; siempre una del propio postulante. */
    private function seleccionada(): Postulacion
    {
        $postulacion = $this->consulta()?->find($this->postulacionSeleccionada);

        abort_if($postulacion === null, 404);

        // Solo la abierta en el detalle: su recorrido con fechas (RecorridoDelPostulante). El postulante no tiene
        // contexto de empresa: el historial se lee sin ese filtro, acotado a su propia postulación (ya autorizada).
        return $postulacion->load(['etapas' => fn ($q) => $q->withoutGlobalScope(EmpresaScope::class)->select(['id', 'postulacion_id', 'etapa', 'desde'])]);
    }

    /**
     * La lista, sin el análisis de matching (jsonb de ~2 KB por fila que solo usa el detalle).
     *
     * @return Collection<int, Postulacion>
     */
    private function postulaciones(): Collection
    {
        return $this->consulta()
            ?->select(['postulaciones.id', 'postulaciones.empresa_id', 'postulaciones.vacante_id', 'postulaciones.candidato_id', 'postulaciones.etapa', 'postulaciones.created_at', 'postulaciones.etapa_cambiada_at', 'postulaciones.retirada_at', 'postulaciones.estado_avisado', 'postulaciones.oculta_para_postulante_at'])
            ->when(
                $this->verQuitadas,
                fn ($q) => $q->whereNotNull('postulaciones.oculta_para_postulante_at'),
                fn ($q) => $q->whereNull('postulaciones.oculta_para_postulante_at'),
            )
            ->latest()
            ->get() ?? collect();
    }

    /**
     * Lo que la empresa cambia en sus procesos: etapa, entrevistas y cierre de la vacante (sin contexto de empresa:
     * las postulaciones del propio candidato en todas las empresas).
     */
    protected function partesDeLaFirma(): array
    {
        $ids = $this->consulta()?->toBase()->select('postulaciones.id');

        if ($ids === null) {
            return [];
        }

        $postulaciones = Postulacion::query()->withoutGlobalScope(EmpresaScope::class)->whereIn('id', $ids)
            ->toBase()->selectRaw('COUNT(*) AS n, MAX(updated_at) AS u')->first();
        $entrevistas = Entrevista::query()->withoutGlobalScope(EmpresaScope::class)->whereIn('postulacion_id', $ids)
            ->toBase()->selectRaw('COUNT(*) AS n, MAX(updated_at) AS u')->first();
        $vacantes = DB::table('vacantes')->whereIn('id', Postulacion::query()->withoutGlobalScope(EmpresaScope::class)
            ->whereIn('id', $ids)->select('vacante_id'))->max('updated_at');

        return [
            [$postulaciones->n ?? 0, $postulaciones->u ?? null],
            [$entrevistas->n ?? 0, $entrevistas->u ?? null],
            [0, $vacantes],
        ];
    }

    /** @return HasMany<Postulacion, Candidato>|null */
    private function consulta(): ?HasMany
    {
        /** @var User $usuario */
        $usuario = auth()->user();

        return $usuario->candidato?->postulacionesEnTodasLasEmpresas()
            ->with(['vacante' => fn ($q) => $q->withoutGlobalScope(EmpresaScope::class)->with('empresa')]);
    }
}
