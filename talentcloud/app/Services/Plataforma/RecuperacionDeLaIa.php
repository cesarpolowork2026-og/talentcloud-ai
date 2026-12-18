<?php

namespace App\Services\Plataforma;

use App\Enums\EstadoProcesamientoCv;
use App\Ia\ServicioIa;
use App\Jobs\AnalizarCvConIa;
use App\Jobs\CalcularMatch;
use App\Matching\MotorConRespaldo;
use App\Models\Cv;
use App\Models\Postulacion;
use App\Services\Postulaciones\RecalculoDeMatching;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

/**
 * Rehace lo que quedó sin IA mientras el servicio no respondía: los CV sin analizar y las postulaciones con el análisis
 * básico. La programa `talentcloud:recuperar-ia` (cada 10 minutos), así nadie tiene que acordarse de «Rehacer con IA».
 *
 * Trabaja por tandas y solo con la cola de IA vacía (no se suma a un lote en curso ni a una caída reciente). Cada
 * elemento se intenta como mucho una vez cada HORAS_ENTRE_INTENTOS: uno que falla siempre no ocupa todas las vueltas.
 * Las postulaciones pasan por CalcularMatch, que aplica el cupo de IA del plan igual que la primera vez.
 */
class RecuperacionDeLaIa
{
    public const POR_VUELTA = 50;

    public const HORAS_ENTRE_INTENTOS = 6;

    /** Un CV que se analiza mucho después de subirse no es una novedad: se completa sin avisos ni actividad. */
    public const HORAS_PARA_AVISAR = 24;

    public function __construct(
        private readonly ServicioIa $ia,
        private readonly RecalculoDeMatching $recalculo,
    ) {}

    /**
     * @return array{motivo: string|null, cvs: int, postulaciones: int} motivo = por qué no se intentó nada
     */
    public function ejecutar(int $limite = self::POR_VUELTA): array
    {
        $motivo = $this->motivoParaEsperar();

        if ($motivo !== null) {
            return ['motivo' => $motivo, 'cvs' => 0, 'postulaciones' => 0];
        }

        return [
            'motivo' => null,
            'cvs' => $this->encolarCvs($limite),
            'postulaciones' => $this->recalculo->mejoraLosBasicos() ? $this->encolarPostulaciones($limite) : 0,
        ];
    }

    /** @return array{cvs: int, postulaciones: int} */
    public function pendientes(): array
    {
        return [
            'cvs' => $this->cvsSinAnalizar()->count(),
            'postulaciones' => $this->recalculo->mejoraLosBasicos() ? $this->recalculo->consultaDeBasicos()->count() : 0,
        ];
    }

    private function motivoParaEsperar(): ?string
    {
        return match (true) {
            ! $this->ia->habilitado() => 'La IA está deshabilitada (IA_HABILITADA=false).',
            Queue::size('ia') > 0 => 'La cola de IA todavía tiene trabajo.',
            Cache::has(MotorConRespaldo::CLAVE_DE_CAIDA) => 'El servicio de matching falló hace poco.',
            ! $this->ia->disponible() => 'Los microservicios de IA no responden.',
            default => null,
        };
    }

    /**
     * CV con texto y sin análisis que alguien usa: el último de cada candidato o el que se envió en una postulación.
     *
     * @return Builder<Cv>
     */
    private function cvsSinAnalizar(): Builder
    {
        return Cv::query()
            ->where('estado_procesamiento', EstadoProcesamientoCv::Procesado)
            ->whereNull('datos_estructurados')
            ->whereNotNull('texto_extraido')
            ->where(fn (Builder $q) => $q
                ->whereNotExists(fn ($otro) => $otro->selectRaw('1')->from('cvs as posterior')
                    ->whereColumn('posterior.candidato_id', 'cvs.candidato_id')
                    ->whereColumn('posterior.created_at', '>', 'cvs.created_at'))
                ->orWhereIn('id', Postulacion::sinFiltroDeEmpresa()->whereNotNull('cv_id')->select('cv_id')));
    }

    private function encolarCvs(int $limite): int
    {
        $encolados = 0;
        $desdeParaAvisar = now()->subHours(self::HORAS_PARA_AVISAR);

        foreach ($this->cvsSinAnalizar()->select(['id', 'procesado_at'])->lazyByIdDesc(200, 'id') as $cv) {
            if ($encolados >= $limite) {
                break;
            }

            if ($this->tocaIntentar("cv:{$cv->id}")) {
                AnalizarCvConIa::dispatch($cv->id, avisar: $cv->procesado_at?->greaterThan($desdeParaAvisar) ?? false);
                $encolados++;
            }
        }

        return $encolados;
    }

    private function encolarPostulaciones(int $limite): int
    {
        $encoladas = 0;

        foreach ($this->recalculo->consultaDeBasicos()->select(['id', 'empresa_id'])->lazyByIdDesc(200, 'id') as $postulacion) {
            if ($encoladas >= $limite) {
                break;
            }

            if ($this->tocaIntentar("postulacion:{$postulacion->id}")) {
                CalcularMatch::para($postulacion);
                $encoladas++;
            }
        }

        return $encoladas;
    }

    private function tocaIntentar(string $clave): bool
    {
        return Cache::add("ia:recuperacion:{$clave}", true, now()->addHours(self::HORAS_ENTRE_INTENTOS));
    }
}
