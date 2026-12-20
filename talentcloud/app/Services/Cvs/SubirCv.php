<?php

namespace App\Services\Cvs;

use App\Enums\EstadoProcesamientoCv;
use App\Jobs\ExtraerTextoCv;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\User;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Support\Archivos\ArchivoSubido;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Guarda el CV en el disco privado (nombre aleatorio; el original solo se
 * usa al descargar) y encola la extracción de texto.
 *
 * Cada subida (o reintento) pone a trabajar la extracción, el análisis con IA, el matching de sus postulaciones y sus
 * encajes con todas las vacantes abiertas: por eso hay un máximo por candidato y hora.
 */
class SubirCv
{
    public const MIMES = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public const MAXIMO_POR_HORA = 10;

    public function ejecutar(Candidato $candidato, UploadedFile $archivo, ?User $subidoPor): Cv
    {
        $this->contarSubida($candidato->id);

        $extension = strtolower($archivo->getClientOriginalExtension()) === 'docx' ? 'docx' : 'pdf';
        $disco = config('talentcloud.cvs.disco');
        $ruta = 'candidatos/'.$candidato->id.'/'.Str::uuid().'.'.$extension;

        // Por flujo y no con putFileAs(): en la nube la subida temporal está en un bucket, no en este servidor.
        $flujo = ArchivoSubido::flujo($archivo);
        try {
            Storage::disk($disco)->put($ruta, $flujo);
        } finally {
            if (is_resource($flujo)) {
                fclose($flujo);
            }
        }

        $cv = Cv::create([
            'candidato_id' => $candidato->id,
            'subido_por' => $subidoPor?->id,
            'disco' => $disco,
            'ruta' => $ruta,
            'nombre_original' => Str::limit($archivo->getClientOriginalName(), 200, ''),
            'mime' => self::MIMES[$extension],
            'tamano' => (int) $archivo->getSize(),
            'estado_procesamiento' => EstadoProcesamientoCv::Pendiente,
        ]);

        ExtraerTextoCv::dispatch($cv->id);

        return $cv;
    }

    /** "Reintentar análisis" del prototipo. */
    public function reintentar(Cv $cv): Cv
    {
        $this->contarSubida($cv->candidato_id);

        $cv->update(['estado_procesamiento' => EstadoProcesamientoCv::Pendiente, 'error' => null]);

        ExtraerTextoCv::dispatch($cv->id);

        return $cv;
    }

    private function contarSubida(int $candidatoId): void
    {
        $clave = 'subir-cv|'.$candidatoId;

        if (RateLimiter::tooManyAttempts($clave, self::MAXIMO_POR_HORA)) {
            throw new OperacionNoPermitida('Se subieron muchos CV en poco tiempo. Espera unos minutos y vuelve a intentarlo.', 'archivoCv');
        }

        RateLimiter::hit($clave, 3600);
    }
}
