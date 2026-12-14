<?php

namespace App\Services\Dashboard;

use App\DTO\MiDiaDelReclutador;
use App\Enums\EstadoEntrevista;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Models\Entrevista;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Repositories\Contracts\EvaluacionRepository;
use App\Services\Entrevistas\ResumenDeAgenda;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * «Mi día» del reclutador: lo suyo, no lo de toda la empresa. Sus entrevistas (las que él entrevista), las
 * evaluaciones que le faltan y las colas de postulaciones por revisar y sin avances: de las vacantes que lleva
 * (responsable) o, si no lleva ninguna activa, de toda la empresa. Se calcula en cada visita, sin caché: una lista de trabajo no puede estar desfasada.
 * Cada consulta pasa por el filtro por empresa del contexto vigente.
 */
class MiDiaDelReclutadorService
{
    /** Filas que se muestran de cada lista (el total aparece aparte y la pantalla completa está a un clic). */
    public const FILAS = 5;

    /** Responsable de vacantes activas: las colas se limitan a sus vacantes. */
    private ?User $responsable = null;

    public function __construct(private readonly EvaluacionRepository $evaluaciones) {}

    /** @param  Builder<Vacante>  $q */
    private function vacanteActiva(Builder $q): void
    {
        $q->whereIn('estado', EstadoVacante::activos())
            ->when($this->responsable !== null, fn (Builder $v) => $v->where('responsable_id', $this->responsable?->id));
    }

    public function calcular(User $reclutador): MiDiaDelReclutador
    {
        $cifras = Entrevista::query()
            ->where('entrevistador_id', $reclutador->id)
            ->toBase()
            ->selectRaw(
                'COUNT(*) FILTER (WHERE inicia_at BETWEEN ? AND ? AND estado IN (?, ?)) AS hoy,
                COUNT(*) FILTER (WHERE inicia_at >= ? AND inicia_at < ? AND estado IN (?, ?)) AS proximas,
                COUNT(*) FILTER (WHERE inicia_at >= ? AND estado = ?) AS sin_confirmar,
                COUNT(*) FILTER (WHERE estado IN (?, ?) AND '.Entrevista::SQL_TERMINA_AT.' < ?) AS por_cerrar,
                EXISTS (SELECT 1 FROM vacantes v WHERE v.responsable_id = ? AND v.estado IN ('.implode(', ', array_fill(0, count(EstadoVacante::activos()), '?')).')) AS lleva_vacantes',
                [
                    now()->startOfDay(), now()->endOfDay(), EstadoEntrevista::Pendiente->value, EstadoEntrevista::Confirmada->value,
                    now(), now()->addDays(ResumenDeAgenda::DIAS_PROXIMOS), EstadoEntrevista::Pendiente->value, EstadoEntrevista::Confirmada->value,
                    now(), EstadoEntrevista::Pendiente->value,
                    EstadoEntrevista::Pendiente->value, EstadoEntrevista::Confirmada->value, now(),
                    // La clave compuesta garantiza que sus vacantes son de su empresa.
                    $reclutador->id, ...array_map(fn (EstadoVacante $e) => $e->value, EstadoVacante::activos()),
                ],
            )
            ->first();

        $agenda = $this->agenda($reclutador);
        // Quien lleva vacantes activas ve las suyas; quien no lleva ninguna, la cola de toda la empresa.
        $this->responsable = (bool) ($cifras->lleva_vacantes ?? false) ? $reclutador : null;
        $sinAvances = $this->listaSinAvances();
        $porRevisar = $this->porRevisar()
            ->toBase()
            ->selectRaw('COUNT(*) AS total, COUNT(*) FILTER (WHERE COALESCE(postulaciones.etapa_cambiada_at, postulaciones.created_at) <= ?) AS atrasadas', [
                now()->subDays((int) EtapaPostulacion::Postulado->diasParaDetenerse()),
            ])
            ->first();

        return new MiDiaDelReclutador(
            entrevistasHoy: (int) ($cifras->hoy ?? 0),
            entrevistasProximas: (int) ($cifras->proximas ?? 0),
            sinConfirmar: (int) ($cifras->sin_confirmar ?? 0),
            agenda: $agenda,
            totalPorCerrar: (int) ($cifras->por_cerrar ?? 0),
            porCerrar: $this->porCerrar($reclutador),
            totalPorEvaluar: $this->evaluaciones->contarPorEvaluar($reclutador),
            porEvaluar: $this->evaluaciones->postulacionesPorEvaluar($reclutador, '', self::FILAS),
            totalPorRevisar: (int) ($porRevisar->total ?? 0),
            porRevisar: $this->colaPorRevisar(),
            // Solo con la agenda vacía (una consulta): la tarjeta sugiere a quién entrevistar en lugar de quedar vacía.
            paraEntrevistar: $agenda->isEmpty() ? $this->paraEntrevistar() : new Collection,
            // El total sale de la misma consulta (COUNT(*) OVER () se calcula antes del LIMIT).
            totalSinAvances: (int) ($sinAvances->first()?->getAttribute('total_sin_avances') ?? 0),
            sinAvances: $sinAvances,
            soloMisVacantes: $this->responsable !== null,
            porRevisarAtrasadas: (int) ($porRevisar->atrasadas ?? 0),
        );
    }

    /**
     * Quienes cumplen todo lo obligatorio según el análisis y siguen en Postulado o En revisión sin una entrevista
     * por realizar, de mejor a peor encaje: a quién conviene invitar. Solo sugiere.
     *
     * @return Collection<int, Postulacion>
     */
    private function paraEntrevistar(): Collection
    {
        return Postulacion::query()
            ->select(['postulaciones.id', 'postulaciones.empresa_id', 'postulaciones.vacante_id', 'postulaciones.candidato_id', 'postulaciones.match_score', 'postulaciones.etapa'])
            ->whereIn('etapa', [EtapaPostulacion::Postulado, EtapaPostulacion::EnRevision])
            ->whereNull('retirada_at')
            ->whereNotNull('match_calculado_at')
            ->where('obligatorios_faltantes', 0)
            ->whereHas('vacante', fn (Builder $q) => $q->whereIn('estado', EstadoVacante::activos()))
            ->whereDoesntHave('entrevistas', fn (Builder $q) => $q->whereIn('estado', [EstadoEntrevista::Pendiente, EstadoEntrevista::Confirmada]))
            ->with(['candidato:id,nombre', 'vacante:id,titulo'])
            ->orderByDesc('match_score')
            ->orderBy('postulaciones.id')
            ->limit(3)
            ->get();
    }

    /**
     * @return Collection<int, Entrevista>
     */
    private function agenda(User $reclutador): Collection
    {
        return Entrevista::query()
            ->with(['postulacion:id,empresa_id,candidato_id,vacante_id', 'postulacion.candidato:id,nombre', 'postulacion.vacante:id,titulo'])
            ->where('entrevistador_id', $reclutador->id)
            // Desde el inicio del día: la de las 09:00 sigue a la vista a las 09:30 por si se alargó.
            ->where('inicia_at', '>=', now()->startOfDay())
            ->whereIn('estado', [EstadoEntrevista::Pendiente, EstadoEntrevista::Confirmada])
            ->orderBy('inicia_at')
            ->limit(self::FILAS)
            ->get();
    }

    /**
     * Sus entrevistas que ya terminaron y siguen abiertas, la más antigua primero: sin darlas por completadas no se
     * pueden evaluar y nada más las señala.
     *
     * @return Collection<int, Entrevista>
     */
    private function porCerrar(User $reclutador): Collection
    {
        return Entrevista::query()
            ->with(['postulacion:id,empresa_id,candidato_id,vacante_id', 'postulacion.candidato:id,nombre', 'postulacion.vacante:id,titulo'])
            ->where('entrevistador_id', $reclutador->id)
            ->porCerrar()
            ->orderBy('inicia_at')
            ->limit(self::FILAS)
            ->get();
    }

    /**
     * Postulaciones que siguen en «Postulado» de vacantes activas, sin retirar: la misma definición de «por revisar»
     * que el resto del dashboard.
     *
     * @return Builder<Postulacion>
     */
    private function porRevisar(): Builder
    {
        return Postulacion::query()
            ->where('etapa', EtapaPostulacion::Postulado)
            ->whereNull('retirada_at')
            ->whereHas('vacante', fn (Builder $q) => $this->vacanteActiva($q));
    }

    /**
     * Detenidas después de «Postulado» (esas ya están en la cola por revisar) en vacantes activas: la regla es
     * Postulacion::condicionDetenida. Son de la empresa, como la cola: las postulaciones no se asignan a una persona.
     *
     * @return Builder<Postulacion>
     */
    private function sinAvances(): Builder
    {
        return Postulacion::query()
            ->detenidas([EtapaPostulacion::EnRevision, EtapaPostulacion::Entrevista, EtapaPostulacion::Oferta])
            ->whereHas('vacante', fn (Builder $q) => $this->vacanteActiva($q));
    }

    /**
     * La más antigua primero: es la que más se está enfriando.
     *
     * @return Collection<int, Postulacion>
     */
    private function listaSinAvances(): Collection
    {
        return $this->sinAvances()
            ->select(['postulaciones.id', 'postulaciones.empresa_id', 'postulaciones.vacante_id', 'postulaciones.candidato_id', 'postulaciones.etapa', 'postulaciones.created_at', 'postulaciones.etapa_cambiada_at', 'postulaciones.retirada_at'])
            ->selectRaw('COUNT(*) OVER () AS total_sin_avances')
            ->selectRaw("(SELECT MAX(e.inicia_at) FROM entrevistas e WHERE e.postulacion_id = postulaciones.id AND e.estado <> 'cancelada') AS ultima_entrevista")
            ->with(['candidato:id,nombre', 'vacante:id,titulo'])
            ->orderByRaw('COALESCE(postulaciones.etapa_cambiada_at, postulaciones.created_at)')
            ->limit(self::FILAS)
            ->get();
    }

    /**
     * Las más recientes primero (quien acaba de postular es lo primero que se revisa); el indicador «Por revisar»
     * cuenta todas. Una postulación nueva no tiene `etapa_cambiada_at`: espera desde que llegó.
     *
     * @return Collection<int, Postulacion>
     */
    private function colaPorRevisar(): Collection
    {
        return $this->porRevisar()
            ->select(['postulaciones.id', 'postulaciones.empresa_id', 'postulaciones.vacante_id', 'postulaciones.candidato_id', 'postulaciones.created_at', 'postulaciones.etapa_cambiada_at'])
            ->selectRaw('COALESCE(postulaciones.etapa_cambiada_at, postulaciones.created_at) AS en_espera_desde')
            ->with(['candidato:id,nombre', 'vacante:id,titulo'])
            ->orderByDesc('postulaciones.created_at')
            ->orderByDesc('postulaciones.id')
            ->limit(self::FILAS)
            ->get();
    }
}
