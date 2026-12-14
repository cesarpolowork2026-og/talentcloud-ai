<?php

namespace App\DTO;

/**
 * Lo que la IA extrajo del CV (cvs.datos_estructurados, servicio de análisis), ordenado para leerlo de un vistazo en la
 * ficha: experiencia, últimos cargos, certificaciones y competencias con años, más lo que el CV no dice. No calcula nada
 * nuevo: solo lee lo guardado. Sin datos estructurados (CV sin analizar o IA apagada) no hay resumen.
 */
final readonly class ResumenDelCv
{
    /**
     * @param  list<array{cargo: string, organizacion: string|null, periodo: string|null}>  $cargos  los más recientes primero
     * @param  list<string>  $certificaciones
     * @param  list<array{nombre: string, anios: float|null}>  $competencias  las acreditadas, con más años primero
     * @param  list<string>  $faltantes  lo que conviene preguntar porque el CV no lo dice
     */
    public function __construct(
        public ?float $experienciaAnios,
        public array $cargos,
        public int $totalCargos,
        public array $certificaciones,
        public int $totalCertificaciones,
        public array $competencias,
        public int $totalCompetencias,
        public array $faltantes,
    ) {}

    public const CARGOS = 3;

    public const CERTIFICACIONES = 4;

    public const COMPETENCIAS = 8;

    /** @param  array<string, mixed>|null  $datos */
    public static function desde(?array $datos): ?self
    {
        if ($datos === null || $datos === []) {
            return null;
        }

        $cargos = collect(is_array($datos['cargos'] ?? null) ? $datos['cargos'] : [])
            ->filter(fn ($c) => is_array($c) && trim((string) ($c['cargo'] ?? '')) !== '')
            // Sin «hasta» = cargo actual: va primero; luego por año de fin y de inicio.
            ->sortByDesc(fn (array $c) => [($c['hasta'] ?? null) === null && ($c['desde'] ?? null) !== null ? 1 : 0, (int) ($c['hasta'] ?? 0), (int) ($c['desde'] ?? 0)])
            ->values();

        $certificaciones = collect(is_array($datos['certificaciones'] ?? null) ? $datos['certificaciones'] : [])
            ->map(fn ($c) => is_array($c) ? trim((string) ($c['nombre'] ?? '')) : '')
            ->filter()
            ->values();

        $competencias = collect(is_array($datos['competencias'] ?? null) ? $datos['competencias'] : [])
            ->filter(fn ($c) => is_array($c) && ! ($c['dudosa'] ?? false) && trim((string) ($c['nombre'] ?? '')) !== '')
            ->unique(fn (array $c) => mb_strtolower((string) $c['nombre']))
            ->sortByDesc(fn (array $c) => (float) ($c['anios'] ?? 0))
            ->values();

        $secciones = collect(is_array($datos['secciones'] ?? null) ? $datos['secciones'] : [])
            ->map(fn ($s) => is_array($s) ? (string) ($s['nombre'] ?? '') : '')
            ->all();

        $faltantes = [];
        if ($cargos->isEmpty()) {
            $faltantes[] = 'No describe experiencia laboral con cargos.';
        } elseif (($sinFechas = $cargos->filter(fn (array $c) => ($c['desde'] ?? null) === null)->count()) > 0) {
            $faltantes[] = $sinFechas === 1 ? 'Un cargo no indica fechas.' : "{$sinFechas} cargos no indican fechas.";
        }
        if (! in_array('educacion', $secciones, true)) {
            $faltantes[] = 'No indica formación académica.';
        }

        $anios = $datos['experiencia_total_anios'] ?? null;

        return new self(
            experienciaAnios: is_numeric($anios) ? (float) $anios : null,
            cargos: $cargos->take(self::CARGOS)->map(fn (array $c) => [
                'cargo' => trim((string) $c['cargo']),
                'organizacion' => isset($c['organizacion']) && trim((string) $c['organizacion']) !== '' ? trim((string) $c['organizacion']) : null,
                'periodo' => self::periodo($c['desde'] ?? null, $c['hasta'] ?? null),
            ])->all(),
            totalCargos: $cargos->count(),
            certificaciones: $certificaciones->take(self::CERTIFICACIONES)->all(),
            totalCertificaciones: $certificaciones->count(),
            competencias: $competencias->take(self::COMPETENCIAS)->map(fn (array $c) => [
                'nombre' => trim((string) $c['nombre']),
                'anios' => is_numeric($c['anios'] ?? null) && (float) $c['anios'] > 0 ? (float) $c['anios'] : null,
            ])->all(),
            totalCompetencias: $competencias->count(),
            faltantes: $faltantes,
        );
    }

    /** «2023 – 2024», «2025 – hoy» o null si no hay fechas. */
    private static function periodo(mixed $desde, mixed $hasta): ?string
    {
        if (! is_numeric($desde)) {
            return null;
        }

        return (int) $desde.' – '.(is_numeric($hasta) ? (int) $hasta : 'hoy');
    }

    /** «3,7 años» / «1 año» (coma decimal). */
    public static function anios(float $anios): string
    {
        $redondeado = round($anios, 1);
        $texto = str_replace('.', ',', rtrim(rtrim(number_format($redondeado, 1, '.', ''), '0'), '.'));

        return $texto.' '.($redondeado == 1.0 ? 'año' : 'años');
    }
}
