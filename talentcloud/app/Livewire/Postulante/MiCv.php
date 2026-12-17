<?php

namespace App\Livewire\Postulante;

use App\Enums\EstadoProcesamientoCv;
use App\Enums\FuenteCompetencia;
use App\Livewire\Concerns\EsperaElAnalisisDelCv;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Encaje;
use App\Models\User;
use App\Repositories\Contracts\VacanteRepository;
use App\Services\Postulaciones\EncajesDelPostulante;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * «Mi CV» del postulante: el currículo que envía al postular (subir, descargar), lo que la IA encontró en él, qué
 * le abriría más puertas, dónde encaja hoy y sus datos. Solo lee lo suyo (su candidato y su CV actual).
 */
#[Title('Mi CV')]
class MiCv extends Component
{
    use EsperaElAnalisisDelCv;

    /** Al subir otro CV (tarjeta «Mi currículo»), la página vuelve a leerse. */
    #[On('cv-subido')]
    public function alSubirCv(): void {}

    public function render(EncajesDelPostulante $encajes, VacanteRepository $vacantes): View
    {
        /** @var User $user */
        $user = auth()->user();
        $candidato = $user->candidato;
        $cv = $candidato?->load(['cvActual' => Cv::ligero()])->cvActual;
        $listo = $cv?->estado_procesamiento === EstadoProcesamientoCv::Procesado;

        $competencias = $listo
            ? $candidato->todasLasCompetencias()
                ->wherePivot('fuente', FuenteCompetencia::Extraccion->value)
                ->orderByRaw('candidato_competencia.anios DESC NULLS LAST')
                ->orderBy('competencias.nombre')
                ->get()
                ->unique('id')
                ->values()
            : collect();

        // Dónde encaja hoy, solo entre las vacantes abiertas (los encajes de una vacante cerrada no cuentan).
        $niveles = ['alto' => 0, 'medio' => 0];
        if ($listo) {
            $resumenes = $encajes->resumenes($cv->id);
            $abiertas = $resumenes->isEmpty() ? [] : $vacantes->publicadasParaListado()
                ->whereIn('vacantes.id', $resumenes->keys()->all())->pluck('vacantes.id')->all();
            foreach ($abiertas as $id) {
                $nivel = Encaje::nivelDe($resumenes->get($id)?->porcentaje());
                if (isset($niveles[$nivel])) {
                    $niveles[$nivel]++;
                }
            }
        }

        return view('livewire.postulante.mi-cv', [
            'cv' => $cv,
            'listo' => $listo,
            'esperando' => $cv !== null && ($cv->esperaAnalisisDeIa() === true || in_array($cv->estado_procesamiento, [EstadoProcesamientoCv::Pendiente, EstadoProcesamientoCv::Procesando], true)),
            'competencias' => $competencias,
            'brechas' => $listo ? $encajes->brechas($cv->id, 5) : [],
            'niveles' => $niveles,
            'buscable' => $candidato?->buscable_desde !== null,
        ]);
    }

    protected function candidatoDelCv(): ?int
    {
        return Candidato::where('user_id', auth()->id())->value('id');
    }
}
