<?php

namespace App\Support\Archivos;

use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/**
 * Lectura de un archivo subido sin suponer que está en el disco del servidor.
 *
 * Con varias instancias de la aplicación (Cloud Run), la subida temporal de Livewire va a un bucket: la petición que
 * sube el archivo y la que lo guarda pueden caer en instancias distintas. Ahí `getRealPath()` no es una ruta local,
 * así que todo lo que lea el archivo pasa por aquí.
 */
class ArchivoSubido
{
    /**
     * Flujo de lectura del contenido.
     *
     * @return resource
     */
    public static function flujo(UploadedFile $archivo)
    {
        $flujo = $archivo instanceof TemporaryUploadedFile
            ? $archivo->readStream()
            : fopen((string) $archivo->getRealPath(), 'rb');

        if (! is_resource($flujo)) {
            throw new RuntimeException('No se pudo leer el archivo subido.');
        }

        return $flujo;
    }

    /**
     * Ruta de una copia local (para funciones que solo leen rutas, como las de imágenes). La copia es un archivo
     * temporal que PHP borra al terminar la petición; el segundo valor mantiene vivo su manejador hasta entonces.
     *
     * @return array{0: string, 1: resource|null}
     */
    public static function rutaLocal(UploadedFile $archivo): array
    {
        $ruta = (string) $archivo->getRealPath();

        if (! $archivo instanceof TemporaryUploadedFile || is_file($ruta)) {
            return [$ruta, null];
        }

        $copia = tmpfile();
        if ($copia === false) {
            throw new RuntimeException('No se pudo crear un archivo temporal.');
        }

        $origen = self::flujo($archivo);
        try {
            stream_copy_to_stream($origen, $copia);
        } finally {
            fclose($origen);
        }

        return [stream_get_meta_data($copia)['uri'], $copia];
    }
}
