<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «Excel avanzado» pasa a llamarse «Excel»: el nivel no es una competencia distinta (se expresa en el requisito con los
 * años y la importancia). «Excel avanzado» y «Microsoft Excel» quedan como sinónimos, así lo que ya se escribió o dice un
 * CV se sigue reconociendo. Los requisitos apuntan a la competencia por id: no cambian.
 *
 * Si ya existiera otra competencia «Excel» (creada por una empresa), no se toca nada: el admin las fusiona desde
 * Competencias, que mueve requisitos y competencias de candidatos.
 */
return new class extends Migration
{
    public function up(): void
    {
        $avanzado = DB::table('competencias')->where('nombre_normalizado', 'excel avanzado')->first();

        if ($avanzado === null || DB::table('competencias')->where('nombre_normalizado', 'excel')->exists()) {
            return;
        }

        $sinonimos = array_values(array_unique(array_filter(
            [...(json_decode((string) $avanzado->sinonimos, true) ?: []), 'Excel avanzado', 'Microsoft Excel'],
            fn (string $s) => mb_strtolower(trim($s)) !== 'excel',
        )));

        DB::table('competencias')->where('id', $avanzado->id)->update([
            'nombre' => 'Excel',
            'nombre_normalizado' => 'excel',
            'sinonimos' => json_encode($sinonimos, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('competencias')->where('nombre_normalizado', 'excel')->whereJsonContains('sinonimos', 'Excel avanzado')->update([
            'nombre' => 'Excel avanzado',
            'nombre_normalizado' => 'excel avanzado',
            'sinonimos' => json_encode(['Excel']),
            'updated_at' => now(),
        ]);
    }
};
