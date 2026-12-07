<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cuándo se avisó al postulante de una vacante nueva donde encaja (una sola vez por CV y vacante). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('encajes', function (Blueprint $table) {
            $table->timestamp('avisado_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('encajes', function (Blueprint $table) {
            $table->dropColumn('avisado_at');
        });
    }
};
