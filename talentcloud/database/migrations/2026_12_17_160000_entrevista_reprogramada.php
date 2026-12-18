<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La fecha que tenía una entrevista antes de su último cambio de horario (null = nunca se reprogramó). Así el
 * postulante y el equipo ven que cambió y desde qué fecha, sin buscar el aviso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entrevistas', function (Blueprint $table) {
            $table->timestamp('inicia_at_anterior')->nullable()->after('inicia_at');
        });
    }

    public function down(): void
    {
        Schema::table('entrevistas', function (Blueprint $table) {
            $table->dropColumn('inicia_at_anterior');
        });
    }
};
