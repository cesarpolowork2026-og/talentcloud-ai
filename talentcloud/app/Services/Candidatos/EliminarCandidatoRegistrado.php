<?php

namespace App\Services\Candidatos;

use App\Models\Candidato;
use App\Models\Postulacion;
use App\Services\Cuenta\BorrarDatosDelCandidato;
use App\Services\Vacantes\OperacionNoPermitida;

/**
 * «Eliminar sus datos»: la empresa que registró a un candidato sin cuenta borra su perfil, sus CV, sus postulaciones y
 * todo lo relacionado (p. ej. porque la persona lo pidió). La autorización (CandidatoPolicy::delete) ya comprobó que
 * es suyo y no tiene cuenta; aquí, que ninguna otra empresa tenga un proceso con esa persona.
 */
class EliminarCandidatoRegistrado
{
    public function __construct(private readonly BorrarDatosDelCandidato $borrar) {}

    public function ejecutar(Candidato $candidato): void
    {
        $deOtraEmpresa = Postulacion::sinFiltroDeEmpresa()
            ->where('candidato_id', $candidato->id)
            ->where('empresa_id', '!=', $candidato->empresa_origen_id)
            ->exists();

        if ($deOtraEmpresa) {
            throw new OperacionNoPermitida('Esta persona también participa en procesos de otra empresa: escríbenos a soporte para eliminar sus datos.');
        }

        $this->borrar->ejecutar($candidato, 'se eliminaron los datos de la persona candidata.');
    }
}
