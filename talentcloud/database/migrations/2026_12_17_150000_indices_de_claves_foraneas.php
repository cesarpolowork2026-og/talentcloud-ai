<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices para las claves foráneas que no tenían uno. PostgreSQL no los crea solo: al borrar un candidato, un usuario
 * o una empresa, el ON DELETE (cascada o null) recorría estas tablas enteras para encontrar las filas que apuntan a él.
 * Lo vigila tests/Feature/Datos/IndicesDeClavesForaneasTest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auditoria', function (Blueprint $table) {
            $table->index('empresa_id');
            $table->index('usuario_id');
        });

        Schema::table('invitaciones_a_postular', function (Blueprint $table) {
            $table->index('candidato_id');
            $table->index('invitada_por');
        });
    }

    public function down(): void
    {
        Schema::table('auditoria', function (Blueprint $table) {
            $table->dropIndex(['empresa_id']);
            $table->dropIndex(['usuario_id']);
        });

        Schema::table('invitaciones_a_postular', function (Blueprint $table) {
            $table->dropIndex(['candidato_id']);
            $table->dropIndex(['invitada_por']);
        });
    }
};
