<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Datos opcionales de la empresa: RUC (solo lo ven la empresa y el admin), ciudad o sede y tamaño (los ve quien postula,
 * en «Sobre la empresa»). El RUC es único: dos cuentas no pueden declarar la misma empresa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $table) {
            $table->char('ruc', 11)->nullable()->unique()->after('nombre');
            $table->string('ciudad', 80)->nullable()->after('sector');
            $table->string('tamano', 20)->nullable()->after('ciudad');
        });

        DB::statement("ALTER TABLE empresas ADD CONSTRAINT empresas_ruc_formato_check CHECK (ruc IS NULL OR ruc ~ '^(10|15|16|17|20)[0-9]{9}$')");
        DB::statement("ALTER TABLE empresas ADD CONSTRAINT empresas_tamano_check CHECK (tamano IS NULL OR tamano IN ('micro', 'pequena', 'mediana', 'grande'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE empresas DROP CONSTRAINT IF EXISTS empresas_tamano_check');
        DB::statement('ALTER TABLE empresas DROP CONSTRAINT IF EXISTS empresas_ruc_formato_check');

        Schema::table('empresas', function (Blueprint $table) {
            $table->dropUnique(['ruc']);
            $table->dropColumn(['ruc', 'ciudad', 'tamano']);
        });
    }
};
