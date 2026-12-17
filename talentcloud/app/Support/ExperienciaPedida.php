<?php

namespace App\Support;

use App\DTO\ResumenDelCv;
use Illuminate\Support\Facades\DB;

/**
 * La experiencia mínima que pide una vacante frente a la que calcula el análisis del CV.
 *
 * El análisis suma los periodos de los cargos con fechas y, si no hay ninguno, toma los años que el perfil declara
 * («8 años de experiencia»): es una estimación. Por eso solo informa (nunca cambia el porcentaje de coincidencia ni
 * descarta) y no afirma lo que no sabe: sin cálculo no hay veredicto, y si faltan fechas en algún cargo una cifra
 * menor queda «por confirmar» en vez de «no alcanza».
 */
final readonly class ExperienciaPedida
{
    public const CUMPLE = 'cumple';

    public const POR_DEBAJO = 'por_debajo';

    public const POR_CONFIRMAR = 'por_confirmar';

    public const SIN_DATO = 'sin_dato';

    private function __construct(
        public int $minima,
        public ?float $anios,
        public int $cargosSinFechas,
        public string $estado,
    ) {}

    /**
     * Null si la vacante no pide experiencia.
     *
     * @param  array<string, mixed>|null  $datosDelCv  `cvs.datos_estructurados` (o solo sus claves `experiencia_total_anios` y `cargos`)
     */
    public static function de(?int $minima, ?array $datosDelCv): ?self
    {
        if ($minima === null || $minima < 1) {
            return null;
        }

        $anios = $datosDelCv['experiencia_total_anios'] ?? null;
        $anios = is_numeric($anios) ? (float) $anios : null;
        $cargos = is_array($datosDelCv['cargos'] ?? null) ? $datosDelCv['cargos'] : [];
        $sinFechas = count(array_filter($cargos, fn ($c) => is_array($c) && ($c['desde'] ?? null) === null));

        $estado = match (true) {
            $anios === null => self::SIN_DATO,
            round($anios, 1) >= $minima => self::CUMPLE,
            $sinFechas > 0 => self::POR_CONFIRMAR,
            default => self::POR_DEBAJO,
        };

        return new self($minima, $anios, $sinFechas, $estado);
    }

    /**
     * Lo que hace falta del análisis del CV de cada postulación (los años y si los cargos tienen fechas), en una sola
     * consulta y sin traer el JSON entero. Es el mismo CV que compara el matching: el enviado con la postulación o,
     * si no hay, el último procesado del candidato (`ConstructorDeMatchInput::cvDe`).
     *
     * @param  list<int>  $postulacionIds
     * @return array<int, array{experiencia_total_anios: float|null, cargos: list<array{desde: mixed}>}>
     */
    public static function datosPorPostulacion(array $postulacionIds): array
    {
        if ($postulacionIds === []) {
            return [];
        }

        $filas = DB::table('postulaciones AS p')
            ->leftJoin('cvs AS c', 'c.id', '=', DB::raw("COALESCE(p.cv_id, (SELECT u.id FROM cvs u WHERE u.candidato_id = p.candidato_id AND u.estado_procesamiento = 'procesado' ORDER BY u.id DESC LIMIT 1))"))
            ->whereIn('p.id', $postulacionIds)
            ->select('p.id')
            ->selectRaw("c.datos_estructurados->'experiencia_total_anios' AS anios")
            ->selectRaw(self::SQL_CARGOS_SIN_FECHAS.' AS sin_fechas')
            ->get();

        $datos = [];
        foreach ($filas as $fila) {
            $datos[(int) $fila->id] = self::leer($fila);
        }

        return $datos;
    }

    /**
     * Cuántos cargos del análisis no tienen fecha de inicio (sobre el alias `c` de la tabla cvs).
     */
    private const SQL_CARGOS_SIN_FECHAS = "(SELECT COUNT(*) FROM jsonb_array_elements(CASE WHEN jsonb_typeof(c.datos_estructurados->'cargos') = 'array' THEN c.datos_estructurados->'cargos' ELSE '[]'::jsonb END) AS e WHERE e->'desde' IS NULL OR e->'desde' = 'null'::jsonb)";

    /** @return array{experiencia_total_anios: float|null, cargos: list<array{desde: null}>} */
    private static function leer(object $fila): array
    {
        $anios = json_decode((string) ($fila->anios ?? ''), true);

        return [
            'experiencia_total_anios' => is_numeric($anios) ? (float) $anios : null,
            'cargos' => array_fill(0, (int) ($fila->sin_fechas ?? 0), ['desde' => null]),
        ];
    }

    /**
     * Lo mismo para un CV concreto (el CV actual del postulante, en «Tu CV frente a esta vacante»).
     *
     * @return array{experiencia_total_anios: float|null, cargos: list<array{desde: null}>}|null
     */
    public static function datosDelCv(int $cvId): ?array
    {
        $fila = DB::table('cvs AS c')->where('c.id', $cvId)
            ->selectRaw("c.datos_estructurados->'experiencia_total_anios' AS anios")
            ->selectRaw(self::SQL_CARGOS_SIN_FECHAS.' AS sin_fechas')
            ->first();

        return $fila === null ? null : self::leer($fila);
    }

    /** «desde 2 años». */
    public function pedida(): string
    {
        return 'desde '.ResumenDelCv::anios($this->minima);
    }

    /** Para el equipo de selección: la cifra del CV y lo que pide la vacante, sin adornos. */
    public function texto(): string
    {
        $pide = '(la vacante pide '.$this->pedida().')';

        return match ($this->estado) {
            self::CUMPLE, self::POR_DEBAJO => ResumenDelCv::anios((float) $this->anios).' de experiencia según el CV '.$pide.'.',
            self::POR_CONFIRMAR => ResumenDelCv::anios((float) $this->anios).' con fechas en el CV '.$pide.'; '
                .($this->cargosSinFechas === 1 ? 'un cargo no indica fechas' : "{$this->cargosSinFechas} cargos no indican fechas")
                .': puede ser más. Confírmalo en la entrevista.',
            default => 'El análisis no pudo calcular su experiencia '.$pide.': revísala en el CV o en la entrevista.',
        };
    }

    /** Versión corta para listas y tarjetas. */
    public function etiqueta(): string
    {
        return match ($this->estado) {
            self::CUMPLE => ResumenDelCv::anios((float) $this->anios).' de exp.',
            self::POR_DEBAJO => ResumenDelCv::anios((float) $this->anios).' de exp. (pide '.$this->minima.')',
            self::POR_CONFIRMAR => 'Exp. por confirmar (pide '.$this->minima.')',
            default => 'Exp. sin calcular',
        };
    }

    /** Para quien postula, en positivo y sin juzgar: orienta, nunca impide postular. */
    public function textoParaPostulante(): string
    {
        return match ($this->estado) {
            self::CUMPLE => 'Pide experiencia '.$this->pedida().'; tu CV muestra '.ResumenDelCv::anios((float) $this->anios).'.',
            self::POR_DEBAJO => 'Pide experiencia '.$this->pedida().'; tu CV muestra '.ResumenDelCv::anios((float) $this->anios)
                .'. Si tienes más (prácticas, trabajos independientes), agrégala con sus fechas.',
            self::POR_CONFIRMAR => 'Pide experiencia '.$this->pedida().'. Algunos cargos de tu CV no indican fechas: agrégalas para que se cuente toda tu experiencia.',
            default => 'Pide experiencia '.$this->pedida().'. Indica en tu CV las fechas de cada cargo para que se cuente tu experiencia.',
        };
    }

    public function tono(): string
    {
        return match ($this->estado) {
            self::CUMPLE => 'exito',
            self::POR_DEBAJO => 'aviso',
            default => 'neutral',
        };
    }

    public function cumple(): bool
    {
        return $this->estado === self::CUMPLE;
    }
}
