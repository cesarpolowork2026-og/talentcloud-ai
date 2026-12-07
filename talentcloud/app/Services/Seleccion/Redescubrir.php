<?php

namespace App\Services\Seleccion;

use App\DTO\CoberturaDeRequisitos;
use App\Enums\EstadoProcesamientoCv;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\Vacante;
use App\Repositories\Contracts\CandidatoRepository;
use App\Services\Postulaciones\AnalisisBasicoDeRequisitos;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * «Redescubrir»: personas que la empresa ya conoce (postularon a otras de sus vacantes o las registró) y cuyo CV cubre
 * lo que pide esta vacante, aunque no postularon a ella. Usa el análisis básico (sin IA ni cupo) sobre los CV más
 * recientes, hasta MAXIMO_REVISADOS, y guarda el orden 5 minutos. Sugiere: la empresa decide si las agrega.
 */
class Redescubrir
{
    public const MAXIMO_REVISADOS = 300;

    public function __construct(
        private readonly CandidatoRepository $candidatos,
        private readonly AnalisisBasicoDeRequisitos $analisis,
    ) {}

    /**
     * @return list<array{candidato: Candidato, cobertura: CoberturaDeRequisitos, ultimo: ?Postulacion}>
     */
    public function para(Vacante $vacante, int $limite = 5): array
    {
        $requisitos = $vacante->requisitos()->with('competencia')->orderBy('orden')->get();

        if ($requisitos->isEmpty()) {
            return [];
        }

        $clave = 'redescubrir:'.$vacante->id.':'.md5($requisitos->map(fn ($r) => $r->id.'-'.$r->updated_at)->join(','));
        /** @var list<int> $orden */
        $orden = Cache::remember($clave, 300, fn () => $this->ordenar($vacante, $requisitos));

        // Quien entró a la vacante mientras tanto ya no se sugiere.
        $yaEstan = Postulacion::query()->where('vacante_id', $vacante->id)->whereIn('candidato_id', $orden)->pluck('candidato_id')->all();
        $ids = array_slice(array_values(array_diff($orden, $yaEstan)), 0, $limite);

        if ($ids === []) {
            return [];
        }

        $candidatos = $this->candidatos->visibles()->whereKey($ids)->get(['candidatos.id', 'candidatos.nombre', 'candidatos.titular'])->keyBy('id');
        $textos = Cv::query()->whereIn('cvs.id', Cv::query()->selectRaw('MAX(cvs.id)')->whereIn('candidato_id', $ids)->groupBy('candidato_id'))->pluck('texto_extraido', 'candidato_id');
        $ultimos = Postulacion::query()->whereIn('candidato_id', $ids)->with('vacante:id,titulo')->latest('id')->get()->unique('candidato_id')->keyBy('candidato_id');

        $resultado = [];
        foreach ($ids as $id) {
            $candidato = $candidatos->get($id);
            if ($candidato !== null) {
                $resultado[] = [
                    'candidato' => $candidato,
                    'cobertura' => $this->analisis->paraRequisitos($requisitos, $textos->get($id)),
                    'ultimo' => $ultimos->get($id),
                ];
            }
        }

        return $resultado;
    }

    /**
     * @param  Collection<int, Requisito>  $requisitos
     * @return list<int> ids de candidatos, mejor cobertura primero
     */
    private function ordenar(Vacante $vacante, Collection $requisitos): array
    {
        $cvs = Cv::query()
            ->whereIn('cvs.id', Cv::query()->selectRaw('MAX(cvs.id)')->whereIn('candidato_id', $this->candidatos->visibles()->select('candidatos.id'))->groupBy('candidato_id'))
            ->where('estado_procesamiento', EstadoProcesamientoCv::Procesado)
            ->whereNotNull('texto_extraido')
            ->whereNotIn('candidato_id', Postulacion::query()->where('vacante_id', $vacante->id)->select('candidato_id'))
            ->latest('cvs.id')
            ->limit(self::MAXIMO_REVISADOS)
            ->get(['cvs.id', 'cvs.candidato_id', 'cvs.texto_extraido']);

        $total = $requisitos->count();

        return $cvs
            ->map(function (Cv $cv) use ($requisitos) {
                $cobertura = $this->analisis->paraRequisitos($requisitos, $cv->texto_extraido);

                return ['id' => $cv->candidato_id, 'faltan' => count($cobertura->obligatoriosFaltantes()), 'cubiertos' => $cobertura->cubiertos()];
            })
            // Cumple lo obligatorio, o cubre al menos la mitad de lo que pide la vacante.
            ->filter(fn (array $c) => $c['cubiertos'] > 0 && ($c['faltan'] === 0 || $total <= $c['cubiertos'] * 2))
            ->sortBy([['faltan', 'asc'], ['cubiertos', 'desc']])
            ->pluck('id')
            ->take(20)
            ->values()
            ->all();
    }
}
