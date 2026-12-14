<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fuente de la postulación (FuentePostulacion). Las existentes se rellenan con lo que se sabe: quien postuló por su
 * cuenta vino de la bolsa de empleos, o de una invitación si la empresa lo había invitado a esa vacante; las que
 * registró el equipo quedan sin indicar.
 */
return new class extends Migration
{
    private const VALORES = ['bolsa', 'invitacion', 'base', 'linkedin', 'referido', 'portal', 'feria', 'otra'];

    public function up(): void
    {
        DB::statement('ALTER TABLE postulaciones ADD COLUMN fuente varchar(20) NULL');
        DB::statement("UPDATE postulaciones p SET fuente = CASE WHEN EXISTS (
                SELECT 1 FROM invitaciones_a_postular i WHERE i.vacante_id = p.vacante_id AND i.candidato_id = p.candidato_id
            ) THEN 'invitacion' ELSE 'bolsa' END
            WHERE p.origen = 'postulante'");
        DB::statement("ALTER TABLE postulaciones ADD CONSTRAINT postulaciones_fuente_check CHECK (fuente IN ('".implode("', '", self::VALORES)."'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE postulaciones DROP COLUMN fuente');
    }
};
