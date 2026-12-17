<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cuántas personas se contratan con una vacante (1 por defecto): «Ya contrataste 1 de 3». */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vacantes', function (Blueprint $table) {
            $table->unsignedSmallInteger('puestos')->default(1)->after('sueldo_maximo');
        });

        DB::statement('ALTER TABLE vacantes ADD CONSTRAINT vacantes_puestos_check CHECK (puestos BETWEEN 1 AND 50)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE vacantes DROP CONSTRAINT IF EXISTS vacantes_puestos_check');

        Schema::table('vacantes', function (Blueprint $table) {
            $table->dropColumn('puestos');
        });
    }
};
