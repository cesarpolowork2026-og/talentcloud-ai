<?php

namespace App\Services\Vacantes;

use App\Models\Requisito;
use App\Models\Vacante;
use App\Repositories\Contracts\VacanteRepository;
use App\Tenancy\EmpresaScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Competencias que se piden en vacantes de título parecido (las públicas de cualquier empresa y las de la propia) y que
 * esta vacante aún no pide. Ayuda a redactar sin empezar de cero; la empresa elige si las agrega. Una consulta.
 *
 * «Parecida» se decide por las palabras que dicen la especialidad, no por el cargo: «Analista de Datos» se parece a
 * «Ingeniero de Datos», no a «Analista Contable». Una vacante parecida debe compartir al menos la mitad de esas
 * palabras; una competencia se sugiere si la piden dos vacantes parecidas o una con todas las palabras, y las de la
 * propia empresa pesan el doble. Sin vacantes de verdad parecidas no se sugiere nada.
 */
class SugerenciasDeRequisitos
{
    /** Palabras del título que no dicen nada del puesto. */
    private const VACIAS = ['de', 'la', 'el', 'en', 'al', 'lo', 'un', 'of', 'to', 'in', 'at', 'or', 'by', 'para', 'con', 'del', 'los', 'las', 'una', 'and', 'the', 'senior', 'junior', 'semi', 'trainee',
        'practicante', 'remoto', 'remota', 'hibrido', 'hibrida', 'presencial', 'tiempo', 'completo', 'medio'];

    /** Palabras de cargo: dicen el nivel o el rol, no la especialidad (comparten título puestos que no se parecen). */
    private const CARGOS = ['analista', 'analyst', 'asistente', 'assistant', 'auxiliar', 'jefe', 'jefa', 'gerente', 'manager',
        'desarrollador', 'desarrolladora', 'developer', 'ingeniero', 'ingeniera', 'engineer', 'especialista', 'specialist',
        'supervisor', 'supervisora', 'coordinador', 'coordinadora', 'coordinator', 'ejecutivo', 'ejecutiva', 'tecnico',
        'tecnica', 'operario', 'operaria', 'encargado', 'encargada', 'lider', 'lead', 'responsable', 'consultor', 'consultora', 'licenciado', 'licenciada'];

    public function __construct(private readonly VacanteRepository $vacantes) {}

    /** @return list<string> nombres de competencias, las más pedidas primero */
    public function para(Vacante $vacante, int $limite = 6): array
    {
        return $this->paraTitulo($vacante->titulo, $vacante->empresa_id, $vacante->id, $limite);
    }

    /**
     * Lo mismo a partir del título, antes de que la vacante exista (formulario «Nueva vacante»). Con `$vacanteId`, deja
     * fuera esa vacante y lo que ya pide.
     *
     * @return list<string>
     */
    public function paraTitulo(string $titulo, int $empresaId, ?int $vacanteId = null, int $limite = 6): array
    {
        $palabras = self::palabrasDelTitulo($titulo);
        $especialidad = $palabras->reject(fn (string $p) => in_array($p, self::CARGOS, true))->values();
        // Un título hecho solo de cargos («Asistente», «Jefe de Zona» sin más) exige todas sus palabras.
        $claves = ($especialidad->isNotEmpty() ? $especialidad : $palabras)->take(4)->values();

        if ($claves->isEmpty()) {
            return [];
        }

        $total = $claves->count();
        $minimo = $especialidad->isNotEmpty() ? (int) ceil($total / 2) : $total;

        // Coincidencia al inicio de una palabra del título («dato» encuentra «datos»); una sigla corta, como palabra
        // completa («TI» no es «tienda»). Los caracteres que no son letras ni cifras (+ # .) se escapan para la
        // expresión regular.
        $condiciones = $claves->map(fn () => '(CASE WHEN unaccent(lower(vacantes.titulo)) ~ ? THEN 1 ELSE 0 END)')->implode(' + ');
        $patrones = $claves->map(fn (string $p) => '(?<![a-z0-9])'.preg_replace('/[^a-z0-9]/', '\\\\$0', $p).(mb_strlen($p) <= 3 ? '(?![a-z0-9])' : ''))->all();

        $parecidas = Vacante::sinFiltroDeEmpresa()
            ->when($vacanteId !== null, fn ($q) => $q->whereKeyNot($vacanteId))
            ->where(fn ($q) => $q
                ->whereIn('vacantes.id', $this->vacantes->publicadas()->setEagerLoads([])->select('vacantes.id'))
                ->orWhere('vacantes.empresa_id', $empresaId))
            ->whereRaw("($condiciones) >= ?", [...$patrones, $minimo])
            ->selectRaw("vacantes.id, ($condiciones) AS coincidencias, (vacantes.empresa_id = ?) AS propia", [...$patrones, $empresaId]);

        return Requisito::withoutGlobalScope(EmpresaScope::class)
            ->join('competencias', 'competencias.id', '=', 'requisitos.competencia_id')
            ->joinSub($parecidas, 'parecidas', 'parecidas.id', '=', 'requisitos.vacante_id')
            ->when($vacanteId !== null, fn ($q) => $q->whereNotIn('requisitos.competencia_id', Requisito::withoutGlobalScope(EmpresaScope::class)->where('vacante_id', $vacanteId)->select('competencia_id')))
            ->groupBy('competencias.nombre')
            ->havingRaw('COUNT(DISTINCT requisitos.vacante_id) >= 2 OR MAX(parecidas.coincidencias) >= ?', [$total])
            ->orderByRaw('SUM(parecidas.coincidencias * CASE WHEN parecidas.propia THEN 2 ELSE 1 END) DESC')
            ->orderBy('competencias.nombre')
            ->limit($limite)
            ->pluck('competencias.nombre')
            ->map(fn ($n) => (string) $n)
            ->values()
            ->all();
    }

    /**
     * Palabras del título en minúsculas y sin tildes, sin las vacías (las siglas de dos letras, como QA, UX o TI, sí
     * cuentan); el plural se recorta («datos» → «dato») para que
     * la coincidencia al inicio de palabra encuentre el singular y el plural.
     *
     * @return Collection<int, string>
     */
    private static function palabrasDelTitulo(string $titulo): Collection
    {
        return collect(preg_split('/[^\p{L}\p{N}+#.]+/u', Str::lower(Str::ascii($titulo))) ?: [])
            ->map(fn (string $p) => trim($p, '.'))
            ->filter(fn (string $p) => mb_strlen($p) >= 2 && ! in_array($p, self::VACIAS, true))
            ->map(fn (string $p) => mb_strlen($p) > 4 && str_ends_with($p, 's') && ! str_ends_with($p, 'ss') ? substr($p, 0, -1) : $p)
            ->unique()
            ->values();
    }
}
