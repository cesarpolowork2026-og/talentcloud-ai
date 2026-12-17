<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nuevo estado de entrevista «No se presentó» (y su tipo de actividad): las
 * restricciones de dominio admiten exactamente los valores de cada enum.
 */
return new class extends Migration
{
    private const ESTADOS = ['pendiente', 'confirmada', 'completada', 'cancelada'];

    private const TIPOS = [
        'postulacion.etapa', 'cv.analizado', 'evaluacion.aprobada', 'entrevista.programada', 'entrevista.cancelada',
        'entrevista.reprogramada', 'entrevista.confirmada', 'entrevista.realizada', 'postulacion.nota', 'vacante.creada',
        'postulacion.propia', 'postulacion.registrada', 'empresa.plan', 'empresa.plan_solicitado', 'postulacion.retirada',
    ];

    public function up(): void
    {
        $this->restringir('entrevistas', 'entrevistas_estado_check', 'estado', [...self::ESTADOS, 'no_se_presento']);
        $this->restringir('actividades', 'actividades_tipo_check', 'tipo', [...self::TIPOS, 'entrevista.no_se_presento']);
    }

    public function down(): void
    {
        DB::table('entrevistas')->where('estado', 'no_se_presento')->update(['estado' => 'cancelada']);
        DB::table('actividades')->where('tipo', 'entrevista.no_se_presento')->update(['tipo' => 'entrevista.cancelada']);

        $this->restringir('entrevistas', 'entrevistas_estado_check', 'estado', self::ESTADOS);
        $this->restringir('actividades', 'actividades_tipo_check', 'tipo', self::TIPOS);
    }

    /** @param  list<string>  $valores */
    private function restringir(string $tabla, string $nombre, string $columna, array $valores): void
    {
        DB::statement("ALTER TABLE {$tabla} DROP CONSTRAINT IF EXISTS {$nombre}");
        DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$nombre} CHECK ({$columna} IN ('".implode("', '", $valores)."'))");
    }
};
