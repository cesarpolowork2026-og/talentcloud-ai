<?php

namespace App\Models;

use App\Enums\MotorMatching;
use App\Enums\NivelCoincidencia;
use App\Enums\TipoRequisito;
use App\Matching\MatchResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Encaje de un CV con una vacante abierta, para el propio postulante (antes de postular). No es de ninguna empresa:
 * sin BelongsToEmpresa, y solo lo leen las pantallas del postulante dueño del CV.
 *
 * @property int $id
 * @property int $cv_id
 * @property int $vacante_id
 * @property float|null $puntaje
 * @property array<string, mixed>|null $detalle
 * @property MotorMatching|null $motor
 * @property int|null $requisitos_total
 * @property int|null $requisitos_cubiertos
 * @property int|null $obligatorios_faltantes
 * @property Carbon|null $calculado_at
 * @property Carbon|null $avisado_at
 */
class Encaje extends Model
{
    /**
     * Un encaje hecho con el análisis básico porque la IA no respondió se rehace pasado este tiempo, cuando el motor
     * configurado es el servicio de IA (sin esto quedaría con el básico para siempre: el cálculo salta lo ya hecho).
     */
    public const REHACER_BASICO_TRAS_MINUTOS = 10;

    protected $fillable = ['cv_id', 'vacante_id', 'puntaje', 'detalle', 'motor', 'requisitos_total', 'requisitos_cubiertos', 'obligatorios_faltantes', 'calculado_at'];

    protected function casts(): array
    {
        return [
            'puntaje' => 'float',
            'detalle' => 'array',
            'motor' => MotorMatching::class,
            'calculado_at' => 'datetime',
            'avisado_at' => 'datetime',
        ];
    }

    /** Calculado con el análisis básico hace más de REHACER_BASICO_TRAS_MINUTOS (solo tiene sentido con la IA activa). */
    public function basicoParaRehacer(): bool
    {
        return $this->motor === MotorMatching::Fake
            && $this->calculado_at?->lt(now()->subMinutes(self::REHACER_BASICO_TRAS_MINUTOS)) === true;
    }

    /**
     * Encajes que ya no hace falta calcular: todos los calculados salvo los básicos viejos (si se rehacen).
     *
     * @param  Builder<Encaje>  $consulta
     */
    public function scopeAlDia(Builder $consulta, bool $rehacerBasicos): void
    {
        $consulta->whereNotNull('calculado_at')->when($rehacerBasicos, fn (Builder $q) => $q->where(fn (Builder $q) => $q
            ->whereNull('motor')
            ->orWhere('motor', '!=', MotorMatching::Fake->value)
            ->orWhere('calculado_at', '>=', now()->subMinutes(self::REHACER_BASICO_TRAS_MINUTOS))));
    }

    public function calculado(): bool
    {
        return $this->calculado_at !== null && $this->detalle !== null;
    }

    /**
     * Tiene un porcentaje calculado. A diferencia de calculado(), no exige el detalle por requisito: sirve con los
     * resúmenes ligeros (EncajesDelPostulante::resumenes) con que se ordenan y filtran todas las vacantes.
     */
    public function tienePuntaje(): bool
    {
        return $this->calculado_at !== null && $this->puntaje !== null;
    }

    /**
     * Lo calculó el servicio de IA. Si no respondió, el encaje sale del análisis básico (motor «fake»): entonces la
     * pantalla no lo presenta como IA.
     */
    public function conIa(): bool
    {
        return $this->motor === MotorMatching::Http;
    }

    public function resultado(): ?MatchResult
    {
        return $this->detalle === null ? null : MatchResult::desdeArreglo($this->detalle);
    }

    public function porcentaje(): ?int
    {
        return $this->puntaje === null ? null : (int) round($this->puntaje);
    }

    public function cumpleObligatorios(): bool
    {
        return $this->tienePuntaje() && (int) $this->obligatorios_faltantes === 0;
    }

    /** Nivel en palabras, para no leer el porcentaje como una nota: alto (≥ 70), medio (≥ 40) o bajo. */
    public function nivel(): ?string
    {
        return $this->calculado() ? self::nivelDe($this->porcentaje()) : null;
    }

    /** El mismo nivel a partir solo del porcentaje (para los resúmenes, que no cargan el detalle por requisito). */
    public static function nivelDe(?int $porcentaje): ?string
    {
        return match (true) {
            $porcentaje === null => null,
            $porcentaje >= 70 => 'alto',
            $porcentaje >= 40 => 'medio',
            default => 'bajo',
        };
    }

    /**
     * En palabras y en positivo: el nivel cuando es alto o medio; si es bajo, lo que sí cumple (repetir «Encaje bajo»
     * en cada tarjeta desanima y no ayuda a elegir).
     */
    public function etiquetaDelNivel(): ?string
    {
        $total = (int) $this->requisitos_total;
        $enParte = collect($this->resultado()->requisitos ?? [])->filter(fn ($r) => $r->nivel === NivelCoincidencia::Revisar)->count();

        return match (true) {
            $this->nivel() === null => null,
            $this->nivel() === 'alto' => 'Encaje alto',
            $this->nivel() === 'medio' => 'Encaje medio',
            (int) $this->requisitos_cubiertos > 0 && $enParte > 0 => "Cumples {$this->requisitos_cubiertos} de {$total} requisitos y {$enParte} en parte",
            (int) $this->requisitos_cubiertos > 0 => "Cumples {$this->requisitos_cubiertos} de {$total} requisitos",
            $enParte > 0 => "Cumples en parte {$enParte} de {$total} requisitos",
            default => 'Poco en común con tu CV',
        };
    }

    /**
     * Obligatorios que el CV menciona pero sin cubrirlos del todo (nivel «Revisar»: p. ej. menos años de los pedidos).
     * Con alguno así no se dice «Cumples lo obligatorio», aunque ninguno falte.
     *
     * @param  Collection<int, Requisito>  $requisitos  los de la vacante (con tipo)
     */
    public function obligatoriosEnParte(Collection $requisitos): int
    {
        $obligatorios = $requisitos->filter(fn (Requisito $r) => $r->tipo === TipoRequisito::Obligatorio)->keyBy('id');

        return collect($this->resultado()->requisitos ?? [])
            ->filter(fn ($r) => $r->nivel === NivelCoincidencia::Revisar && $obligatorios->has($r->requisitoId))
            ->count();
    }

    /**
     * Competencias pedidas que la IA no encontró en el CV, primero las obligatorias.
     *
     * @param  Collection<int, Requisito>  $requisitos  los de la vacante (con tipo y competencia)
     * @return list<string>
     */
    public function noEncontradas(Collection $requisitos, bool $soloObligatorias = false): array
    {
        $resultado = $this->resultado();

        if ($resultado === null) {
            return [];
        }

        $tipos = $requisitos->mapWithKeys(fn (Requisito $r) => [$r->id => $r->tipo]);

        return collect($resultado->requisitos)
            ->filter(fn ($r) => $r->nivel === NivelCoincidencia::NoEncontrado && $tipos->has($r->requisitoId))
            ->filter(fn ($r) => ! $soloObligatorias || $tipos[$r->requisitoId] === TipoRequisito::Obligatorio)
            ->sortBy(fn ($r) => $tipos[$r->requisitoId] === TipoRequisito::Obligatorio ? 0 : 1)
            ->map(fn ($r) => $r->competencia)
            ->values()
            ->all();
    }

    /** @return BelongsTo<Cv, $this> */
    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }

    /** @return BelongsTo<Vacante, $this> */
    public function vacante(): BelongsTo
    {
        return $this->belongsTo(Vacante::class);
    }
}
