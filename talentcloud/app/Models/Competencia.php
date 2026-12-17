<?php

namespace App\Models;

use Database\Factories\CompetenciaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Competencia del catálogo compartido (Java, Figma, SQL…).
 *
 * @property int $id
 * @property string $nombre
 * @property string $nombre_normalizado
 * @property string|null $categoria
 * @property list<string> $sinonimos
 */
class Competencia extends Model
{
    /** @use HasFactory<CompetenciaFactory> */
    use HasFactory;

    private const CLAVE_NOMBRES = 'competencias:nombres';

    private const CLAVE_CATALOGO = 'competencias:catalogo';

    protected $table = 'competencias';

    protected $fillable = ['nombre', 'categoria', 'sinonimos'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'sinonimos' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'sinonimos' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Competencia $competencia): void {
            $competencia->nombre = trim($competencia->nombre);
            $competencia->nombre_normalizado = self::normalizar($competencia->nombre);
        });

        static::saved(fn () => self::olvidarCatalogo());
        static::deleted(fn () => self::olvidarCatalogo());
    }

    /**
     * Nombres del catálogo, para los `<datalist>`. Cambia casi nunca y se pedía en cada
     * render de Livewire: se recuerda una hora y se olvida al guardar o borrar una competencia.
     *
     * @return list<string>
     */
    public static function nombres(): array
    {
        return Cache::remember(self::CLAVE_NOMBRES, 3600, fn () => self::orderBy('nombre')->pluck('nombre')->all());
    }

    /**
     * Catálogo completo (nombre, categoría y sinónimos) para el selector de competencias.
     *
     * @return list<array{nombre: string, categoria: string|null, sinonimos: list<string>}>
     */
    public static function catalogoCompleto(): array
    {
        return Cache::remember(self::CLAVE_CATALOGO, 3600, fn () => self::orderBy('nombre')->get(['nombre', 'categoria', 'sinonimos'])
            ->map(fn (self $c) => ['nombre' => $c->nombre, 'categoria' => $c->categoria, 'sinonimos' => $c->sinonimos])
            ->all());
    }

    public static function olvidarCatalogo(): void
    {
        Cache::forget(self::CLAVE_NOMBRES);
        Cache::forget(self::CLAVE_CATALOGO);
    }

    /** Clave de unicidad: minúsculas, sin tildes ni espacios repetidos. */
    public static function normalizar(string $nombre): string
    {
        return Str::of($nombre)->ascii()->lower()->squish()->toString();
    }

    /**
     * La competencia del catálogo que corresponde a ese texto: por nombre o por uno de
     * sus sinónimos ("PowerBI" => Power BI). Sin tildes ni diferencia de mayúsculas.
     */
    public static function resolver(string $nombre): ?self
    {
        $clave = self::normalizar($nombre);

        return self::where('nombre_normalizado', $clave)->first()
            ?? self::whereRaw(
                'exists (select 1 from jsonb_array_elements_text(sinonimos) as s(valor) where lower(unaccent(s.valor)) = ?)',
                [$clave],
            )->first();
    }

    /** Busca por nombre o sinónimo, o la crea ("alta rápida" del editor de requisitos). */
    /** Palabras que expresan un nivel: no forman otra competencia (el nivel va en el detalle del requisito). */
    private const PALABRAS_DE_NIVEL = ['basico', 'basica', 'intermedio', 'intermedia', 'avanzado', 'avanzada', 'experto', 'experta', 'junior', 'senior', 'nivel'];

    /** Lo escrito no es el nombre de la competencia sino otro (un sinónimo o una corrección): conviene decirlo. */
    public function seEscribioDistinto(string $escrito): bool
    {
        return self::normalizar($escrito) !== $this->nombre_normalizado;
    }

    public static function mencionaNivel(string $escrito): bool
    {
        return array_intersect(preg_split('/[^a-z0-9]+/', self::normalizar($escrito)) ?: [], self::PALABRAS_DE_NIVEL) !== [];
    }

    /** «"Excel avanzado" se agregó como "Excel", su nombre en el catálogo…» (null si se escribió su nombre). */
    public function avisoDeNombre(string $escrito): ?string
    {
        if (! $this->seEscribioDistinto($escrito)) {
            return null;
        }

        return '«'.trim($escrito).'» se agregó como «'.$this->nombre.'», su nombre en el catálogo'
            .(self::mencionaNivel($escrito)
                ? '. El nivel no es otra competencia: indícalo en el detalle del requisito (con «Editar»).'
                : ': así la IA la reconoce aunque el CV use otro nombre.');
    }

    public static function obtenerOCrear(string $nombre, ?string $categoria = null): self
    {
        return self::resolver($nombre) ?? self::firstOrCreate(
            ['nombre_normalizado' => self::normalizar($nombre)],
            ['nombre' => $nombre, 'categoria' => $categoria],
        );
    }
}
