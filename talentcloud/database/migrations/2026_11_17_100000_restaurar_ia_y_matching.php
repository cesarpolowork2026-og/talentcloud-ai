<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Segunda unidad: vuelven el análisis de CV y el matching con IA. Esta migración recrea lo que retiró
 * `2026_10_20_100000_quitar_ia_y_matching` (resultado del matching y cupo de IA en las postulaciones, fragmentos y
 * vectores de los CV, marcas de resultado incorrecto, competencias extraídas de un CV) con sus restricciones e índices.
 *
 * Es una migración nueva y no una edición de aquella, que ya está aplicada en las bases existentes. La estructura
 * vuelve vacía: el matching de las postulaciones que ya había se calcula con `talentcloud:recalcular-matching`.
 */
return new class extends Migration
{
    /** Tipos de actividad sin «cv.analizado», para poder deshacer. */
    private const TIPOS_SIN_IA = [
        'postulacion.etapa', 'evaluacion.aprobada', 'entrevista.programada', 'entrevista.cancelada',
        'entrevista.reprogramada', 'postulacion.nota', 'vacante.creada', 'postulacion.propia',
        'postulacion.registrada', 'empresa.plan', 'empresa.plan_solicitado', 'postulacion.retirada',
    ];

    public function up(): void
    {
        // Actividad: vuelve «CV analizado».
        DB::statement('ALTER TABLE actividades DROP CONSTRAINT IF EXISTS actividades_tipo_check');
        DB::statement("ALTER TABLE actividades ADD CONSTRAINT actividades_tipo_check CHECK (tipo IN ('".implode("', '", [...self::TIPOS_SIN_IA, 'cv.analizado'])."'))");

        // Competencias del candidato: además de las anotadas por una empresa, las extraídas del CV (con años y evidencia).
        DB::statement('ALTER TABLE candidato_competencia DROP CONSTRAINT IF EXISTS candidato_competencia_fuente_check');
        Schema::table('candidato_competencia', function (Blueprint $table) {
            $table->decimal('anios', 4, 1)->nullable();
            $table->text('evidencia')->nullable();
        });
        DB::statement("ALTER TABLE candidato_competencia ADD CONSTRAINT candidato_competencia_fuente_check CHECK (fuente IN ('manual', 'extraccion'))");
        DB::statement('ALTER TABLE candidato_competencia ADD CONSTRAINT candidato_competencia_anios_check CHECK (anios IS NULL OR anios >= 0)');

        // CV: datos estructurados del análisis, y sus fragmentos con vector.
        Schema::table('cvs', function (Blueprint $table) {
            $table->jsonb('datos_estructurados')->nullable();
        });

        Schema::create('cv_fragmentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cv_id')->constrained('cvs')->cascadeOnDelete();
            $table->string('seccion', 40)->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->text('texto');
            $table->timestamps();
            $table->index(['cv_id', 'orden']);
        });
        DB::statement('ALTER TABLE cv_fragmentos ADD COLUMN embedding vector(384)');
        DB::statement('ALTER TABLE cv_fragmentos ADD COLUMN embedding_modelo varchar(120)');

        // Requisitos: su vector, para comparar por significado.
        DB::statement('ALTER TABLE requisitos ADD COLUMN embedding vector(384)');
        DB::statement('ALTER TABLE requisitos ADD COLUMN embedding_modelo varchar(120)');

        // Postulaciones: resultado del matching, resumen de cumplimiento y cupo de IA.
        DB::statement('DROP INDEX IF EXISTS postulaciones_tablero_index');
        Schema::table('postulaciones', function (Blueprint $table) {
            $table->decimal('match_score', 5, 2)->nullable();
            $table->jsonb('match_detalle')->nullable();
            $table->string('match_motor', 10)->nullable();
            $table->timestamp('match_calculado_at')->nullable();
            $table->timestamp('ia_cupo_at')->nullable();
            $table->boolean('ia_sin_cupo')->default(false);
            $table->unsignedSmallInteger('requisitos_total')->nullable();
            $table->unsignedSmallInteger('requisitos_cubiertos')->nullable();
            $table->unsignedSmallInteger('obligatorios_faltantes')->nullable();
        });
        DB::statement("ALTER TABLE postulaciones ADD CONSTRAINT postulaciones_match_motor_check CHECK (match_motor IS NULL OR match_motor IN ('http', 'fake'))");
        DB::statement('ALTER TABLE postulaciones ADD CONSTRAINT postulaciones_match_score_check CHECK (match_score IS NULL OR match_score BETWEEN 0 AND 100)');
        DB::statement(
            'ALTER TABLE postulaciones ADD CONSTRAINT postulaciones_resumen_check CHECK (requisitos_total IS NULL OR '
            .'(requisitos_total >= 0 AND requisitos_cubiertos BETWEEN 0 AND requisitos_total AND obligatorios_faltantes BETWEEN 0 AND requisitos_total))'
        );
        DB::statement(
            'CREATE INDEX postulaciones_tablero_index ON postulaciones (empresa_id, vacante_id, etapa, orden) '
            .'INCLUDE (retirada_at, etapa_cambiada_at, created_at, match_score)'
        );
        DB::statement('CREATE INDEX postulaciones_vacante_match_index ON postulaciones (empresa_id, vacante_id, match_score DESC NULLS LAST, id)');
        DB::statement('CREATE INDEX postulaciones_empresa_id_ia_cupo_at_index ON postulaciones (empresa_id, ia_cupo_at)');

        // Marcas de «resultado incorrecto» del reclutador. La postulación debe ser de la misma empresa.
        Schema::create('match_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->unsignedBigInteger('postulacion_id');
            $table->foreignId('requisito_id')->constrained('requisitos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('comentario')->nullable();
            $table->timestamps();
            $table->unique(['postulacion_id', 'requisito_id', 'user_id']);
            $table->index('empresa_id');
            $table->index('requisito_id');
            $table->index('user_id');
            $table->foreign(['empresa_id', 'postulacion_id'], 'match_feedback_postulacion_id_empresa_foreign')
                ->references(['empresa_id', 'id'])->on('postulaciones')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // Trabajos y avisos de las clases que dejan de existir: fallarían al ejecutarse o al pintarse.
        foreach (['AnalizarCvConIa', 'CalcularMatch', 'GenerarEmbeddingsDeRequisitos'] as $trabajo) {
            DB::table('jobs')->where('payload', 'like', '%'.$trabajo.'%')->delete();
            DB::table('failed_jobs')->where('payload', 'like', '%'.$trabajo.'%')->delete();
        }
        DB::table('notifications')->where('type', 'like', '%AvisoCvAnalizado')->delete();

        Schema::dropIfExists('match_feedback');

        DB::statement('DROP INDEX IF EXISTS postulaciones_tablero_index');
        DB::statement('DROP INDEX IF EXISTS postulaciones_vacante_match_index');
        DB::statement('DROP INDEX IF EXISTS postulaciones_empresa_id_ia_cupo_at_index');
        Schema::table('postulaciones', function (Blueprint $table) {
            // Las restricciones CHECK que usan estas columnas se van con ellas.
            $table->dropColumn([
                'match_score', 'match_detalle', 'match_motor', 'match_calculado_at', 'ia_cupo_at', 'ia_sin_cupo',
                'requisitos_total', 'requisitos_cubiertos', 'obligatorios_faltantes',
            ]);
        });
        DB::statement(
            'CREATE INDEX postulaciones_tablero_index ON postulaciones (empresa_id, vacante_id, etapa, orden) '
            .'INCLUDE (retirada_at, etapa_cambiada_at, created_at)'
        );

        Schema::table('requisitos', function (Blueprint $table) {
            $table->dropColumn(['embedding', 'embedding_modelo']);
        });

        Schema::dropIfExists('cv_fragmentos');

        Schema::table('cvs', function (Blueprint $table) {
            $table->dropColumn('datos_estructurados');
        });

        DB::table('candidato_competencia')->where('fuente', 'extraccion')->delete();
        DB::statement('ALTER TABLE candidato_competencia DROP CONSTRAINT IF EXISTS candidato_competencia_fuente_check');
        Schema::table('candidato_competencia', function (Blueprint $table) {
            $table->dropColumn(['anios', 'evidencia']);
        });
        DB::statement("ALTER TABLE candidato_competencia ADD CONSTRAINT candidato_competencia_fuente_check CHECK (fuente IN ('manual'))");

        DB::table('actividades')->where('tipo', 'cv.analizado')->delete();
        DB::statement('ALTER TABLE actividades DROP CONSTRAINT IF EXISTS actividades_tipo_check');
        DB::statement("ALTER TABLE actividades ADD CONSTRAINT actividades_tipo_check CHECK (tipo IN ('".implode("', '", self::TIPOS_SIN_IA)."'))");
    }
};
