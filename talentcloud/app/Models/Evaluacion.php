<?php

namespace App\Models;

use App\Enums\EstadoEntrevista;
use App\Enums\EstadoEvaluacion;
use App\Tenancy\BelongsToEmpresa;
use Database\Factories\EvaluacionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evaluación de un candidato por criterios; el puntaje (0–10) es su promedio.
 *
 * @property int $id
 * @property int $postulacion_id
 * @property int $evaluador_id
 * @property list<array{nombre: string, puntaje: int|float}> $criterios
 * @property string|null $puntaje
 * @property EstadoEvaluacion $estado
 */
class Evaluacion extends Model
{
    /**
     * Opinión independiente: quien entrevistó a una persona (entrevista realizada) y aún no registra su evaluación no ve
     * las de los demás sobre esa postulación, para que no lo influyan. La suya siempre la ve. Ids de esas postulaciones.
     */
    public static function postulacionesPorOpinarDe(User $usuario): \Illuminate\Database\Query\Builder
    {
        return Entrevista::query()
            ->toBase()
            ->select('entrevistas.postulacion_id')
            ->where('entrevistas.entrevistador_id', $usuario->id)
            ->where('entrevistas.estado', EstadoEntrevista::Completada->value)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('evaluaciones as propia')
                ->whereColumn('propia.postulacion_id', 'entrevistas.postulacion_id')
                ->where('propia.evaluador_id', $usuario->id));
    }

    /**
     * Las evaluaciones que esta persona puede ver ahora (ver postulacionesPorOpinarDe).
     *
     * @param  Builder<static>  $consulta
     */
    public function scopeVisiblesPara(Builder $consulta, User $usuario): void
    {
        $consulta->where(fn (Builder $q) => $q
            ->where('evaluaciones.evaluador_id', $usuario->id)
            ->orWhereNotIn('evaluaciones.postulacion_id', self::postulacionesPorOpinarDe($usuario)));
    }

    /**
     * Las de otras personas que aún no puede ver (para decirle cuántas hay y por qué).
     *
     * @param  Builder<static>  $consulta
     */
    public function scopeOcultasPara(Builder $consulta, User $usuario): void
    {
        $consulta->where('evaluaciones.evaluador_id', '!=', $usuario->id)
            ->whereIn('evaluaciones.postulacion_id', self::postulacionesPorOpinarDe($usuario));
    }

    /** @use HasFactory<EvaluacionFactory> */
    use BelongsToEmpresa, HasFactory;

    protected $table = 'evaluaciones';

    protected $fillable = [
        'postulacion_id',
        'evaluador_id',
        'criterios',
        'puntaje',
        'comentario',
        'estado',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'criterios' => '[]',
        'estado' => 'pendiente',
    ];

    protected function casts(): array
    {
        return [
            'criterios' => 'array',
            'puntaje' => 'decimal:1',
            'estado' => EstadoEvaluacion::class,
        ];
    }

    /**
     * @return BelongsTo<Postulacion, $this>
     */
    public function postulacion(): BelongsTo
    {
        return $this->belongsTo(Postulacion::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function evaluador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluador_id');
    }

    /**
     * Promedio de los puntajes de los criterios, con un decimal.
     *
     * @param  list<array{nombre: string, puntaje: int|float}>  $criterios
     */
    public static function promediar(array $criterios): ?float
    {
        if ($criterios === []) {
            return null;
        }

        return round(array_sum(array_column($criterios, 'puntaje')) / count($criterios), 1);
    }
}
