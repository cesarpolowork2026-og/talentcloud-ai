<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Buscar talento»: el postulante decide si las empresas pueden encontrar su perfil (anónimo) e invitarlo a postular
 * (candidatos.buscable_desde, null = no). Cada invitación es de una empresa, a una vacante suya, una sola vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidatos', function (Blueprint $table) {
            $table->timestamp('buscable_desde')->nullable();
        });

        Schema::create('invitaciones_a_postular', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('vacante_id');
            $table->foreignId('candidato_id')->constrained('candidatos')->cascadeOnDelete();
            $table->foreignId('invitada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['vacante_id', 'candidato_id']);
            $table->index(['empresa_id', 'created_at']);
            // La vacante es de la misma empresa que invita.
            $table->foreign(['empresa_id', 'vacante_id'], 'invitaciones_a_postular_vacante_id_empresa_foreign')
                ->references(['empresa_id', 'id'])->on('vacantes')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitaciones_a_postular');

        Schema::table('candidatos', function (Blueprint $table) {
            $table->dropColumn('buscable_desde');
        });
    }
};
