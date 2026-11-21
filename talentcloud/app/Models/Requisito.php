<?php

namespace App\Models;

use App\Enums\TipoRequisito;
use App\Support\BolsaPublica;
use App\Tenancy\BelongsToEmpresa;
use Database\Factories\RequisitoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pgvector\Laravel\Vector;

/**
 * Requisito de una vacante: una competencia del catálogo, obligatoria o
 * deseable, con su importancia (de 1 a 5) y los años mínimos de experiencia.
 *
 * @property int $id
 * @property int $vacante_id
 * @property int $competencia_id
 * @property TipoRequisito $tipo
 * @property int $peso Importancia del requisito, de 1 (baja) a 5 (alta).
 * @property int|null $anios_minimos
 * @property string|null $descripcion
 * @property Vector|null $embedding Lo calcula el servicio de IA (no asignable en masa).
 * @property string|null $embedding_modelo
 */
class Requisito extends Model
{
    /** @use HasFactory<RequisitoFactory> */
    use BelongsToEmpresa, HasFactory;

    protected $table = 'requisitos';

    protected $fillable = [
        'vacante_id',
        'competencia_id',
        'descripcion',
        'tipo',
        'peso',
        'anios_minimos',
        'orden',
    ];

    /** El embedding solo lo usan el servicio de IA y las consultas de pgvector. */
    protected $hidden = ['embedding'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'tipo' => 'obligatorio',
        'peso' => 3,
    ];

    protected static function booted(): void
    {
        static::saved(fn () => BolsaPublica::olvidar());
        static::deleted(fn () => BolsaPublica::olvidar());
    }

    protected function casts(): array
    {
        return [
            'tipo' => TipoRequisito::class,
            'peso' => 'integer',
            'anios_minimos' => 'integer',
            'embedding' => Vector::class,
        ];
    }

    /**
     * @return BelongsTo<Vacante, $this>
     */
    public function vacante(): BelongsTo
    {
        return $this->belongsTo(Vacante::class);
    }

    /**
     * @return BelongsTo<Competencia, $this>
     */
    public function competencia(): BelongsTo
    {
        return $this->belongsTo(Competencia::class);
    }
}
