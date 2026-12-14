<?php

namespace App\DTO;

use App\Models\Entrevista;
use App\Models\Postulacion;
use Illuminate\Support\Collection;

/**
 * Lo que le toca hoy a un reclutador: sus entrevistas, las evaluaciones que le faltan y la cola de postulaciones por
 * revisar. Las listas son solo las primeras filas; los totales dicen cuántas hay en total.
 */
final readonly class MiDiaDelReclutador
{
    /**
     * @param  Collection<int, Entrevista>  $agenda  Sus entrevistas pendientes o confirmadas desde ahora, la más próxima primero.
     * @param  Collection<int, Entrevista>  $porCerrar  Las suyas que ya terminaron y siguen abiertas, la más antigua primero.
     * @param  Collection<int, Postulacion>  $porEvaluar  Entrevistas que hizo y aún no evaluó.
     * @param  Collection<int, Postulacion>  $porRevisar  Las que llevan más tiempo en «Postulado», con `en_espera_desde` (desde cuándo esperan).
     * @param  Collection<int, Postulacion>  $sinAvances  Detenidas en En revisión, Entrevista u Oferta (Postulado ya tiene su cola), con `ultimo_avance`; la más antigua primero.
     * @param  Collection<int, Postulacion>  $paraEntrevistar  Sugerencia con la agenda vacía: cumplen lo obligatorio y aún no tienen entrevista, mejor encaje primero.
     */
    public function __construct(
        public int $entrevistasHoy,
        public int $entrevistasProximas,
        public int $sinConfirmar,
        public Collection $agenda,
        public int $totalPorCerrar,
        public Collection $porCerrar,
        public int $totalPorEvaluar,
        public Collection $porEvaluar,
        public int $totalPorRevisar,
        public Collection $porRevisar,
        public Collection $paraEntrevistar = new Collection,
        public int $totalSinAvances = 0,
        public Collection $sinAvances = new Collection,
        // true = las colas (por revisar, sin avances) son de las vacantes que lleva; false = de toda la empresa.
        public bool $soloMisVacantes = false,
        // Por revisar que ya esperan más de lo normal (EtapaPostulacion::Postulado->diasParaDetenerse()).
        public int $porRevisarAtrasadas = 0,
    ) {}

    /** ¿No le toca nada? Para decir «todo al día» en lugar de listas vacías. */
    public function estaAlDia(): bool
    {
        return $this->agenda->isEmpty() && $this->totalPorCerrar === 0 && $this->totalPorEvaluar === 0 && $this->totalPorRevisar === 0 && $this->totalSinAvances === 0;
    }
}
