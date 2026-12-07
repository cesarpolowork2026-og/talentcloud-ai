<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Encaje de un CV con una vacante abierta, calculado para el propio postulante ANTES de postular («Tu CV frente a esta
 * vacante», «Vacantes para ti»). Es un dato del postulante, no de la empresa: no lleva empresa_id y la empresa no lo
 * lee (cuando postula, su postulación tiene su propio matching). Se borra con el CV o con la vacante, y se olvida cuando
 * cambian los requisitos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('encajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cv_id')->constrained('cvs')->cascadeOnDelete();
            $table->foreignId('vacante_id')->constrained('vacantes')->cascadeOnDelete();
            $table->decimal('puntaje', 5, 2)->nullable();
            $table->jsonb('detalle')->nullable();
            $table->string('motor', 10)->nullable();
            $table->unsignedSmallInteger('requisitos_total')->nullable();
            $table->unsignedSmallInteger('requisitos_cubiertos')->nullable();
            $table->unsignedSmallInteger('obligatorios_faltantes')->nullable();
            $table->timestamp('calculado_at')->nullable();
            $table->timestamps();

            $table->unique(['cv_id', 'vacante_id']);
            $table->index('vacante_id');
        });

        DB::statement("ALTER TABLE encajes ADD CONSTRAINT encajes_motor_check CHECK (motor IS NULL OR motor IN ('http', 'fake'))");
        DB::statement('ALTER TABLE encajes ADD CONSTRAINT encajes_puntaje_check CHECK (puntaje IS NULL OR (puntaje >= 0 AND puntaje <= 100))');
    }

    public function down(): void
    {
        Schema::dropIfExists('encajes');
    }
};
