<?php

use App\Enums\TipoActividad;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El historial de la postulación anota también cuándo se confirmó y cuándo se realizó una entrevista
 * (TipoActividad::EntrevistaConfirmada y EntrevistaRealizada): el CHECK de actividades.tipo los admite.
 */
return new class extends Migration
{
    private const NUEVOS = ['entrevista.confirmada', 'entrevista.realizada'];

    public function up(): void
    {
        $this->restriccion(array_map(fn (TipoActividad $t) => $t->value, TipoActividad::cases()));
    }

    public function down(): void
    {
        DB::table('actividades')->whereIn('tipo', self::NUEVOS)->delete();

        $this->restriccion(array_values(array_diff(array_map(fn (TipoActividad $t) => $t->value, TipoActividad::cases()), self::NUEVOS)));
    }

    /** @param  list<string>  $tipos */
    private function restriccion(array $tipos): void
    {
        DB::statement('ALTER TABLE actividades DROP CONSTRAINT IF EXISTS actividades_tipo_check');
        DB::statement("ALTER TABLE actividades ADD CONSTRAINT actividades_tipo_check CHECK (tipo IN ('".implode("', '", $tipos)."'))");
    }
};
