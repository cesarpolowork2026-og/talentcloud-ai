<?php

namespace App\Models;

use App\Enums\EstadoDeMiPostulacion;
use App\Enums\EstadoEntrevista;
use App\Enums\EtapaPostulacion;
use App\Enums\FuentePostulacion;
use App\Enums\MotivoDescarte;
use App\Enums\MotorMatching;
use App\Enums\OrigenPostulacion;
use App\Observers\PostulacionObserver;
use App\Tenancy\BelongsToEmpresa;
use Carbon\CarbonInterface;
use Database\Factories\PostulacionFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Postulación de un candidato a una vacante: su etapa en el Kanban y el
 * resultado del matching (sugerencia de la IA; la decisión es del reclutador).
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $vacante_id
 * @property int $candidato_id
 * @property int|null $cv_id
 * @property EtapaPostulacion $etapa
 * @property MotivoDescarte|null $motivo_descarte
 * @property list<array{texto: string, esperada: bool, respuesta: bool}>|null $respuestas_filtro
 * @property bool|null $cumple_filtro
 * @property int $orden
 * @property string|null $match_score
 * @property array<string, mixed>|null $match_detalle
 * @property MotorMatching|null $match_motor
 * @property Carbon|null $match_calculado_at
 * @property int|null $requisitos_total Requisitos de la vacante al calcular el matching (resumen indexado; lo escribe CalcularMatch).
 * @property int|null $requisitos_cubiertos Los que el CV respalda («Coincide»).
 * @property int|null $obligatorios_faltantes Obligatorios que el CV no menciona.
 * @property Carbon|null $etapa_cambiada_at
 * @property OrigenPostulacion $origen
 * @property FuentePostulacion|null $fuente
 * @property Carbon|null $retirada_at La retiró el propio postulante (no asignable en masa).
 * @property Carbon $created_at
 * @property EstadoDeMiPostulacion|null $estado_avisado Último estado comunicado al postulante (no asignable en masa).
 * @property Carbon|null $ia_cupo_at Cuándo consumió su lugar del cupo mensual de IA (CupoDeIa; no asignable en masa).
 * @property bool $ia_sin_cupo Se evaluó con el análisis básico por cupo de IA agotado (no asignable en masa).
 */
#[ObservedBy(PostulacionObserver::class)]
class Postulacion extends Model
{
    /** @use HasFactory<PostulacionFactory> */
    use BelongsToEmpresa, HasFactory;

    protected $table = 'postulaciones';

    protected $fillable = [
        'vacante_id',
        'candidato_id',
        'cv_id',
        'etapa',
        'orden',
        'etapa_cambiada_at',
        'origen',
        'match_score',
        'match_detalle',
        'match_motor',
        'match_calculado_at',
        'requisitos_total',
        'requisitos_cubiertos',
        'obligatorios_faltantes',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'etapa' => 'postulado',
        'orden' => 0,
        'origen' => 'equipo',
    ];

    protected function casts(): array
    {
        return [
            'etapa' => EtapaPostulacion::class,
            'motivo_descarte' => MotivoDescarte::class,
            'orden' => 'integer',
            'etapa_cambiada_at' => 'datetime',
            'origen' => OrigenPostulacion::class,
            'fuente' => FuentePostulacion::class,
            'retirada_at' => 'datetime',
            'estado_avisado' => EstadoDeMiPostulacion::class,
            'oculta_para_postulante_at' => 'datetime',
            'match_score' => 'decimal:2',
            'match_detalle' => 'array',
            'match_motor' => MotorMatching::class,
            'match_calculado_at' => 'datetime',
            'ia_cupo_at' => 'datetime',
            'ia_sin_cupo' => 'boolean',
            'respuestas_filtro' => 'array',
            'cumple_filtro' => 'boolean',
        ];
    }

    /**
     * Condición SQL de «detenida en esta etapa»: en curso, sin retirar, sin cambiar de etapa hace
     * EtapaPostulacion::diasParaDetenerse() días y sin una entrevista (no cancelada) en ese tiempo ni por delante. Una
     * entrevista reciente o programada cuenta como avance. Es la misma regla que diasSinAvances(), para listas y conteos.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    public static function condicionDetenida(EtapaPostulacion $etapa, ?CarbonInterface $ahora = null): array
    {
        $corte = ($ahora ?? now())->copy()->subDays((int) $etapa->diasParaDetenerse());

        return [
            "postulaciones.etapa = ? AND postulaciones.retirada_at IS NULL
                AND COALESCE(postulaciones.etapa_cambiada_at, postulaciones.created_at) <= ?
                AND NOT EXISTS (SELECT 1 FROM entrevistas WHERE entrevistas.postulacion_id = postulaciones.id
                    AND entrevistas.estado <> '".EstadoEntrevista::Cancelada->value."' AND entrevistas.inicia_at > ?)",
            [$etapa->value, $corte, $corte],
        ];
    }

    /**
     * Postulaciones detenidas en cualquier etapa con límite (o solo en las indicadas).
     *
     * @param  Builder<static>  $consulta
     * @param  list<EtapaPostulacion>|null  $etapas
     */
    public function scopeDetenidas(Builder $consulta, ?array $etapas = null): void
    {
        $etapas ??= array_values(array_filter(EtapaPostulacion::cases(), fn (EtapaPostulacion $e) => $e->diasParaDetenerse() !== null));

        $consulta->where(function (Builder $q) use ($etapas) {
            foreach ($etapas as $etapa) {
                [$sql, $valores] = self::condicionDetenida($etapa);
                $q->orWhereRaw('('.$sql.')', $valores);
            }
        });
    }

    /**
     * Días sin avances si la postulación está detenida (null si no lo está). $ultimaEntrevista es la entrevista no
     * cancelada más reciente, pasada o futura: una entrevista reciente o programada cuenta como avance.
     */
    public function diasSinAvances(mixed $ultimaEntrevista = null): ?int
    {
        $limite = $this->etapa->diasParaDetenerse();
        if ($limite === null || $this->estaRetirada()) {
            return null;
        }

        $ultimo = Carbon::parse($this->etapa_cambiada_at ?? $this->created_at);
        if ($ultimaEntrevista !== null && Carbon::parse($ultimaEntrevista)->gt($ultimo)) {
            $ultimo = Carbon::parse($ultimaEntrevista);
        }

        return $ultimo->lte(now()->subDays($limite)) ? (int) floor($ultimo->diffInDays(now())) : null;
    }

    /** Horas durante las que una postulación se marca «Nueva» (tablero, «Mi día» y Candidatos). */
    public const HORAS_NUEVA = 48;

    /** Llegó hace menos de HORAS_NUEVA: el reclutador la encuentra de un vistazo. */
    public function esNueva(): bool
    {
        return self::esFechaNueva($this->created_at);
    }

    public static function esFechaNueva(mixed $fecha): bool
    {
        return $fecha !== null && Carbon::parse($fecha)->gte(now()->subHours(self::HORAS_NUEVA));
    }

    /**
     * El CV que la empresa debe ver en esta postulación: el enviado y, si no quedó registrado (una postulación anterior a
     * ese registro o un CV que se borró), el actual del candidato. Requiere cargadas `cv` y `candidato.cvActual`.
     */
    public function cvEnviado(): ?Cv
    {
        return $this->cv ?? $this->candidato?->cvActual;
    }

    /**
     * @return BelongsTo<Vacante, $this>
     */
    public function vacante(): BelongsTo
    {
        return $this->belongsTo(Vacante::class);
    }

    /**
     * @return BelongsTo<Candidato, $this>
     */
    public function candidato(): BelongsTo
    {
        return $this->belongsTo(Candidato::class);
    }

    /**
     * Notas internas del equipo, de la más reciente a la más antigua.
     *
     * @return HasMany<Nota, $this>
     */
    public function notas(): HasMany
    {
        return $this->hasMany(Nota::class)->latest()->latest('id');
    }

    /**
     * Historial de etapas, de la más antigua a la más reciente.
     *
     * @return HasMany<PostulacionEtapa, $this>
     */
    public function etapas(): HasMany
    {
        return $this->hasMany(PostulacionEtapa::class)->orderBy('desde')->orderBy('id');
    }

    /**
     * El CV con el que se envió la postulación. Queda registrado al postular para que las empresas vean siempre ese
     * archivo, aunque el candidato suba otro después.
     *
     * @return BelongsTo<Cv, $this>
     */
    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }

    /**
     * @return HasMany<Entrevista, $this>
     */
    public function entrevistas(): HasMany
    {
        return $this->hasMany(Entrevista::class);
    }

    /**
     * @return HasMany<Evaluacion, $this>
     */
    public function evaluaciones(): HasMany
    {
        return $this->hasMany(Evaluacion::class);
    }

    /** La retiró el propio postulante (está en Descartado, pero no la descartó la empresa). */
    /**
     * Por nombre del candidato o título de la vacante (sin importar tildes ni mayúsculas): para los
     * buscadores, que no pueden listar todas las postulaciones de una empresa.
     *
     * @param  Builder<static>  $consulta
     */
    public function scopeBuscar(Builder $consulta, string $texto): void
    {
        $patron = '%'.addcslashes(trim($texto), '%_\\').'%';

        $consulta->where(fn (Builder $q) => $q
            ->whereHas('candidato', fn (Builder $c) => $c->whereRaw('unaccent(candidatos.nombre) ilike unaccent(?)', [$patron]))
            ->orWhereHas('vacante', fn (Builder $v) => $v->whereRaw('unaccent(vacantes.titulo) ilike unaccent(?)', [$patron])));
    }

    /** ¿Hay un resumen de cumplimiento guardado (se calculó el matching sobre los requisitos)? */
    public function tieneResumenDeCumplimiento(): bool
    {
        return $this->match_calculado_at !== null && $this->requisitos_total !== null;
    }

    /** «4 de 6 requisitos»: lo que el CV respalda sobre lo que pide la vacante, sin leer el JSON del matching. */
    public function resumenDeCumplimiento(): string
    {
        $total = (int) $this->requisitos_total;

        return (int) $this->requisitos_cubiertos.' de '.$total.' '.($total === 1 ? 'requisito' : 'requisitos');
    }

    public function estaRetirada(): bool
    {
        return $this->retirada_at !== null;
    }

    /** Etapa para el personal de selección: "Retirada" si la retiró el candidato (está en Descartado). */
    public function etapaVisible(): string
    {
        return $this->estaRetirada() ? 'Retirada' : $this->etapa->etiqueta();
    }

    /** Porcentaje de coincidencia redondeado («Encaje 88 %»), o null si no se calculó. */
    public function matchPorcentaje(): ?int
    {
        return $this->match_score === null ? null : (int) round((float) $this->match_score);
    }
}
