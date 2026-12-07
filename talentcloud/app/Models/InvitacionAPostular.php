<?php

namespace App\Models;

use App\Tenancy\BelongsToEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una empresa invitó a postular a una vacante suya a un postulante que se dejó encontrar («Buscar talento»). La
 * empresa no conoce su nombre: solo lo verá si la persona postula.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $vacante_id
 * @property int $candidato_id
 * @property int|null $invitada_por
 * @property Carbon $created_at
 */
class InvitacionAPostular extends Model
{
    use BelongsToEmpresa;

    protected $table = 'invitaciones_a_postular';

    protected $fillable = ['vacante_id', 'candidato_id', 'invitada_por'];

    /** @return BelongsTo<Vacante, $this> */
    public function vacante(): BelongsTo
    {
        return $this->belongsTo(Vacante::class);
    }
}
