<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Experiencia laboral mínima que pide la vacante (opcional, en años). Es información para decidir: se compara con la
 * experiencia que el análisis del CV calcula, nunca cambia el porcentaje de coincidencia ni descarta a nadie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vacantes', function (Blueprint $table) {
            $table->unsignedSmallInteger('experiencia_minima')->nullable()->after('puestos');
        });

        DB::statement('ALTER TABLE vacantes ADD CONSTRAINT vacantes_experiencia_minima_check CHECK (experiencia_minima IS NULL OR experiencia_minima BETWEEN 1 AND 30)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE vacantes DROP CONSTRAINT IF EXISTS vacantes_experiencia_minima_check');

        Schema::table('vacantes', function (Blueprint $table) {
            $table->dropColumn('experiencia_minima');
        });
    }
};
