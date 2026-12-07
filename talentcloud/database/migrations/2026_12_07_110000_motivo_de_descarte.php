<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Motivo opcional del descarte, que el postulante ve como retroalimentación. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('postulaciones', function (Blueprint $table) {
            $table->string('motivo_descarte', 30)->nullable();
        });

        // Valores fijos (no leídos del enum): una migración aplicada no debe cambiar si el enum cambia; un caso nuevo
        // exige otra migración (lo vigila IntegridadDeLaBaseTest).
        DB::statement("ALTER TABLE postulaciones ADD CONSTRAINT postulaciones_motivo_descarte_check CHECK (motivo_descarte IS NULL OR motivo_descarte IN ('requisitos', 'experiencia', 'otro_perfil', 'puesto_cubierto'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE postulaciones DROP CONSTRAINT IF EXISTS postulaciones_motivo_descarte_check');

        Schema::table('postulaciones', function (Blueprint $table) {
            $table->dropColumn('motivo_descarte');
        });
    }
};
