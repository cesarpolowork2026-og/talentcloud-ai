<?php

namespace App\Events;

use App\Models\Entrevista;
use Illuminate\Foundation\Events\Dispatchable;

/** El equipo registró que la persona no se presentó a la entrevista (solo actividad: al candidato no se le avisa). */
class CandidatoNoSePresento
{
    use Dispatchable;

    public function __construct(public readonly Entrevista $entrevista) {}
}
