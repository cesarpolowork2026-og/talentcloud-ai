<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preguntas de filtro (sí o no) de una vacante y las respuestas de cada postulación. La postulación guarda una copia de
 * las preguntas: si la empresa las cambia después, lo respondido no cambia de sentido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vacantes', function (Blueprint $table) {
            $table->jsonb('preguntas_filtro')->nullable();
        });

        Schema::table('postulaciones', function (Blueprint $table) {
            $table->jsonb('respuestas_filtro')->nullable();
            $table->boolean('cumple_filtro')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('postulaciones', function (Blueprint $table) {
            $table->dropColumn(['respuestas_filtro', 'cumple_filtro']);
        });

        Schema::table('vacantes', function (Blueprint $table) {
            $table->dropColumn('preguntas_filtro');
        });
    }
};
