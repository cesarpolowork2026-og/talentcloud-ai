<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Responsable de la vacante: una persona del equipo que la lleva (por defecto, quien la creó). Pertenece a la misma
 * empresa (clave compuesta, como entrevistador y evaluador); si su usuario se borra, la vacante queda sin responsable.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE vacantes ADD COLUMN responsable_id bigint NULL');

        // Las vacantes existentes: quien las creó, si es de esa misma empresa (el admin SaaS no lleva vacantes).
        DB::statement('UPDATE vacantes v SET responsable_id = v.creada_por FROM users u WHERE u.id = v.creada_por AND u.empresa_id = v.empresa_id');

        DB::statement('ALTER TABLE vacantes ADD CONSTRAINT vacantes_responsable_id_empresa_foreign '
            .'FOREIGN KEY (empresa_id, responsable_id) REFERENCES users (empresa_id, id) ON DELETE SET NULL (responsable_id)');
        DB::statement('CREATE INDEX vacantes_responsable_id_index ON vacantes (responsable_id)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE vacantes DROP COLUMN responsable_id');
    }
};
