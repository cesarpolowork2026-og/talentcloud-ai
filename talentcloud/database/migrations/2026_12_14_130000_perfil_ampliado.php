<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perfil ampliado, todo opcional: foto y cargo de cada cuenta; «Sobre mí», ciudad y enlace profesional en la ficha del
 * postulante (lo que ven las empresas). La experiencia, la formación y las competencias siguen saliendo del CV.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Ruta en el disco privado (talentcloud.fotos.disco); se sirve solo por FotoDePerfilController.
            $table->string('foto_path')->nullable();
            $table->string('cargo', 80)->nullable();
        });

        Schema::table('candidatos', function (Blueprint $table) {
            $table->string('sobre_mi', 600)->nullable();
            $table->string('ciudad', 80)->nullable();
            $table->string('enlace_profesional', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('candidatos', function (Blueprint $table) {
            $table->dropColumn(['sobre_mi', 'ciudad', 'enlace_profesional']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['foto_path', 'cargo']);
        });
    }
};
