<?php

namespace App\Services\Vacantes;

use App\Models\Requisito;
use App\Models\Vacante;
use App\Repositories\Contracts\VacanteRepository;
use App\Tenancy\EmpresaScope;
use Illuminate\Support\Str;

/**
 * Competencias que se piden en vacantes de título parecido (las públicas de cualquier empresa y las de la propia) y que
 * esta vacante aún no pide. Ayuda a redactar sin empezar de cero; la empresa elige si las agrega. Una consulta.
 */
class SugerenciasDeRequisitos
{
    /** Palabras del título que no dicen nada del puesto. */
    private const VACIAS = ['para', 'con', 'del', 'los', 'las', 'una', 'senior', 'junior', 'semi', 'practicante', 'remoto', 'hibrido'];

    public function __construct(private readonly VacanteRepository $vacantes) {}

    /** @return list<string> nombres de competencias, las más pedidas primero */
    public function para(Vacante $vacante, int $limite = 6): array
    {
        $palabras = collect(preg_split('/[^\p{L}\p{N}+#.]+/u', Str::lower(Str::ascii($vacante->titulo))) ?: [])
            ->filter(fn (string $p) => mb_strlen($p) >= 3 && ! in_array($p, self::VACIAS, true))
            ->unique()->take(4)->values();

        if ($palabras->isEmpty()) {
            return [];
        }

        $parecidas = Vacante::sinFiltroDeEmpresa()
            ->whereKeyNot($vacante->id)
            ->where(fn ($q) => $q
                ->whereIn('vacantes.id', $this->vacantes->publicadas()->setEagerLoads([])->select('vacantes.id'))
                ->orWhere('vacantes.empresa_id', $vacante->empresa_id))
            ->where(function ($q) use ($palabras) {
                // Las palabras solo llevan letras, cifras y + # . (sin comodines de LIKE).
                foreach ($palabras as $palabra) {
                    $q->orWhereRaw('unaccent(lower(vacantes.titulo)) LIKE ?', ['%'.$palabra.'%']);
                }
            })
            ->select('vacantes.id');

        return Requisito::withoutGlobalScope(EmpresaScope::class)
            ->join('competencias', 'competencias.id', '=', 'requisitos.competencia_id')
            ->whereIn('requisitos.vacante_id', $parecidas)
            ->whereNotIn('requisitos.competencia_id', Requisito::withoutGlobalScope(EmpresaScope::class)->where('vacante_id', $vacante->id)->select('competencia_id'))
            ->groupBy('competencias.nombre')
            ->orderByRaw('COUNT(DISTINCT requisitos.vacante_id) DESC')
            ->orderBy('competencias.nombre')
            ->limit($limite)
            ->pluck('competencias.nombre')
            ->map(fn ($n) => (string) $n)
            ->values()
            ->all();
    }
}
