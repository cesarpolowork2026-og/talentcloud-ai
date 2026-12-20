<?php

namespace App\Services\Cuenta;

use App\Models\User;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Support\Archivos\ArchivoSubido;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Foto de perfil (una por cuenta). La imagen subida nunca se guarda tal cual: se recorta al centro en un cuadrado de
 * `talentcloud.fotos.lado` px y se vuelve a codificar en JPEG, así pesa poco y pierde los metadatos (la foto de un
 * teléfono trae la ubicación GPS). Va al disco privado y solo se sirve con permiso (FotoDePerfilController).
 */
class FotoDePerfil
{
    /** Más píxeles que esto no se abren (una imagen pequeña en bytes puede ocupar gigas en memoria al decodificarla). */
    private const MAXIMO_PIXELES = 40_000_000;

    public function guardar(User $user, UploadedFile $archivo): void
    {
        // GD lee rutas: si la subida temporal está en un bucket, se trabaja sobre una copia local.
        [$rutaLocal, $copia] = ArchivoSubido::rutaLocal($archivo);
        $contenido = self::procesar($rutaLocal);
        unset($copia);
        $ruta = 'fotos/'.$user->id.'-'.Str::random(24).'.jpg';
        self::disco()->put($ruta, $contenido);

        $this->reemplazar($user, $ruta);
    }

    public function quitar(User $user): void
    {
        $this->reemplazar($user, null);
    }

    /** Borra el archivo de una foto (al eliminar una cuenta); una ruta vacía no hace nada. */
    public static function borrarArchivo(?string $ruta): void
    {
        if ($ruta !== null && $ruta !== '') {
            self::disco()->delete($ruta);
        }
    }

    public static function disco(): Filesystem
    {
        return Storage::disk((string) config('talentcloud.fotos.disco'));
    }

    private function reemplazar(User $user, ?string $ruta): void
    {
        $anterior = DB::transaction(function () use ($user, $ruta): ?string {
            $fila = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $anterior = $fila->foto_path;
            $fila->forceFill(['foto_path' => $ruta])->save();

            return $anterior;
        });

        $user->foto_path = $ruta;
        $user->syncOriginalAttribute('foto_path');

        if ($anterior !== $ruta) {
            self::borrarArchivo($anterior);
        }
    }

    /** JPEG cuadrado, sin metadatos; con la orientación de la cámara ya aplicada. */
    private static function procesar(string $ruta): string
    {
        $info = @getimagesize($ruta);
        $error = new OperacionNoPermitida('No pudimos leer la imagen. Sube una foto en JPG, PNG o WebP.', 'foto');

        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAXIMO_PIXELES) {
            throw $error;
        }

        $imagen = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($ruta),
            IMAGETYPE_PNG => @imagecreatefrompng($ruta),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($ruta) : false,
            default => false,
        };

        if ($imagen === false) {
            throw $error;
        }

        $imagen = self::enderezar($imagen, $ruta, $info[2]);
        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $corte = min($ancho, $alto);
        $lado = max(64, (int) config('talentcloud.fotos.lado', 256));

        $foto = imagecreatetruecolor($lado, $lado);
        // Fondo blanco: un PNG con transparencia no queda negro en JPEG.
        imagefill($foto, 0, 0, (int) imagecolorallocate($foto, 255, 255, 255));
        imagecopyresampled($foto, $imagen, 0, 0, intdiv($ancho - $corte, 2), intdiv($alto - $corte, 2), $lado, $lado, $corte, $corte);

        ob_start();
        imagejpeg($foto, null, 85);

        return (string) ob_get_clean();
    }

    /** Las fotos de un teléfono vienen giradas con una marca EXIF; al quitar los metadatos hay que aplicar el giro. */
    private static function enderezar(\GdImage $imagen, string $ruta, int $tipo): \GdImage
    {
        if ($tipo !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $imagen;
        }

        $exif = @exif_read_data($ruta);
        $grados = match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $grados === 0 ? $imagen : (imagerotate($imagen, $grados, 0) ?: $imagen);
    }
}
