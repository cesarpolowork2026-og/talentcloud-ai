<?php

namespace App\Services\Cvs\Extraccion;

use Illuminate\Support\Facades\Log;

/**
 * Lee el texto del CV con el microservicio de documentos si está habilitado y,
 * si no responde, con el extractor local del tipo de archivo (dan el mismo
 * texto). En los dos casos normaliza igual y exige un mínimo de caracteres. Un
 * PDF escaneado (solo imagen) no tiene texto: se informa como error, el OCR
 * queda fuera del alcance actual.
 */
class LectorDeCv
{
    /** Menos caracteres útiles que esto se considera "sin texto". */
    private const MINIMO_CARACTERES = 40;

    /**
     * Tope de caracteres que se conservan (MAX_TEXTO_CV del contrato con el servicio de IA):
     * un CV real es mucho menor; un documento más largo se recorta en vez de quedar sin análisis.
     */
    public const MAXIMO_CARACTERES = 200_000;

    public const MENSAJE_FORMATO_NO_ADMITIDO = 'Formato no admitido. Sube el CV en PDF o Word (.docx).';

    /** Nombre que se envía al servicio: solo indica el formato (nunca el nombre real del archivo). */
    private const NOMBRES = ['application/pdf' => 'cv.pdf'];

    /** @var list<ExtractorDeTexto> */
    private array $extractores;

    public function __construct(ExtractorPdf $pdf, ExtractorDocx $docx, private readonly ServicioDeDocumentos $servicio)
    {
        $this->extractores = [$pdf, $docx];
    }

    /**
     * @throws ArchivoIlegible
     */
    public function leer(string $contenido, string $mime): string
    {
        foreach ($this->extractores as $extractor) {
            if ($extractor->soporta($mime)) {
                $texto = self::normalizar($this->extraer($extractor, $contenido, $mime));

                if (mb_strlen(preg_replace('/\s+/u', '', $texto) ?? '') < self::MINIMO_CARACTERES) {
                    throw new ArchivoIlegible('El archivo no contiene texto seleccionable (parece un documento escaneado). Sube una versión en PDF con texto o en Word.');
                }

                return mb_substr($texto, 0, self::MAXIMO_CARACTERES);
            }
        }

        throw new ArchivoIlegible(self::MENSAJE_FORMATO_NO_ADMITIDO);
    }

    /** Texto sin normalizar: del servicio si está habilitado y responde; si no, del extractor local. */
    private function extraer(ExtractorDeTexto $local, string $contenido, string $mime): string
    {
        if ($this->servicio->habilitado()) {
            try {
                return $this->servicio->extraer($contenido, self::NOMBRES[$mime] ?? 'cv.docx');
            } catch (ServicioDeDocumentosNoDisponible $e) {
                Log::warning('Servicio de documentos no disponible; se usa el lector local', ['motivo' => $e->getMessage()]);
            }
        }

        return $local->extraer($contenido);
    }

    /** Une espacios repetidos, conserva saltos de párrafo y quita caracteres de control. */
    public static function normalizar(string $texto): string
    {
        $texto = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $texto);
        $texto = preg_replace('/[^\P{C}\n\t]+/u', '', $texto) ?? $texto;
        $texto = preg_replace('/[ \t]+/u', ' ', $texto) ?? $texto;
        $texto = preg_replace('/ *\n */u', "\n", $texto) ?? $texto;
        $texto = preg_replace('/\n{3,}/u', "\n\n", $texto) ?? $texto;

        return trim($texto);
    }
}
