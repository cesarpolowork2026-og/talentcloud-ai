<?php

namespace App\Events;

use App\Models\Vacante;
use Illuminate\Foundation\Events\Dispatchable;

/** Una vacante se publicó por primera vez: los postulantes donde encaja reciben el aviso. */
class VacantePublicada
{
    use Dispatchable;

    public function __construct(public readonly Vacante $vacante) {}
}
