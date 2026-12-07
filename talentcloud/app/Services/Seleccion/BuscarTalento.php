<?php

namespace App\Services\Seleccion;

use App\Enums\EstadoVacante;
use App\Enums\NivelCoincidencia;
use App\Models\Candidato;
use App\Models\Cv;
use App\Models\Encaje;
use App\Models\InvitacionAPostular;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use App\Notifications\AvisoInvitacionAPostular;
use App\Services\Vacantes\OperacionNoPermitida;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * «Buscar talento»: postulantes que se dejaron encontrar y cuyo CV actual encaja con una vacante abierta, sin que la
 * empresa vea quiénes son (solo titular, encaje y lo que cumple). La empresa los invita a postular; la persona decide.
 * Reutiliza los encajes ya calculados para el postulante: no llama a la IA ni consume cupo.
 */
class BuscarTalento
{
    /** Encaje mínimo (%) para mostrar un perfil. */
    public const ENCAJE_MINIMO = 50;

    public const INVITACIONES_POR_DIA = 30;

    /**
     * @return list<array{candidato_id: int, titular: string|null, porcentaje: int, cumpleObligatorios: bool, cumple: list<string>, invitado: bool}>
     */
    public function perfiles(Vacante $vacante, int $limite = 3): array
    {
        $encajes = $this->candidatos($vacante)
            ->orderByDesc('encajes.puntaje')
            ->limit($limite)
            ->get(['encajes.*', 'cvs.candidato_id']);

        if ($encajes->isEmpty()) {
            return [];
        }

        $ids = $encajes->pluck('candidato_id')->all();
        $titulares = Candidato::whereKey($ids)->pluck('titular', 'id');
        $invitados = InvitacionAPostular::where('vacante_id', $vacante->id)->whereIn('candidato_id', $ids)->pluck('candidato_id')->all();

        return $encajes->map(fn (Encaje $e) => [
            'candidato_id' => (int) $e->getAttribute('candidato_id'),
            'titular' => $titulares->get($e->getAttribute('candidato_id')),
            'porcentaje' => (int) $e->porcentaje(),
            'cumpleObligatorios' => $e->cumpleObligatorios(),
            'cumple' => collect($e->resultado()->requisitos)
                ->filter(fn ($r) => $r->nivel === NivelCoincidencia::Coincide)
                ->pluck('competencia')->take(4)->values()->all(),
            'invitado' => in_array($e->getAttribute('candidato_id'), $invitados, true),
        ])->values()->all();
    }

    public function invitar(Vacante $vacante, int $candidatoId, User $actor): void
    {
        if ($vacante->estado !== EstadoVacante::Abierta) {
            throw new OperacionNoPermitida('Solo se invita a postular a una vacante abierta.');
        }

        // Solo se puede invitar a quien aparece en la búsqueda: se dejó encontrar, encaja y no postuló.
        if (! $this->candidatos($vacante)->where('cvs.candidato_id', $candidatoId)->exists()) {
            throw new OperacionNoPermitida('Este perfil ya no está disponible para invitar.');
        }

        $candidato = Candidato::with('user')->find($candidatoId);
        $usuario = $candidato?->user;

        if ($usuario === null) {
            throw new OperacionNoPermitida('Este perfil ya no está disponible para invitar.');
        }

        try {
            DB::transaction(function () use ($vacante, $candidatoId, $actor) {
                // Bloquea la empresa: el límite diario se cuenta de a uno.
                DB::table('empresas')->where('id', $vacante->empresa_id)->lockForUpdate()->first();

                if (InvitacionAPostular::where('created_at', '>=', now()->startOfDay())->count() >= self::INVITACIONES_POR_DIA) {
                    throw new OperacionNoPermitida('Alcanzaste el máximo de '.self::INVITACIONES_POR_DIA.' invitaciones por día. Inténtalo mañana.');
                }

                InvitacionAPostular::create(['vacante_id' => $vacante->id, 'candidato_id' => $candidatoId, 'invitada_por' => $actor->id]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new OperacionNoPermitida('Ya invitaste a esta persona a esta vacante.');
        }

        $usuario->notify(new AvisoInvitacionAPostular(
            vacante: $vacante->titulo,
            empresa: (string) $vacante->empresa?->nombre,
            url: route('postulante.vacantes.show', $vacante->id),
        ));
    }

    /**
     * Encajes calculados del CV actual de quienes se dejaron encontrar, que encajan y aún no tienen un proceso con
     * esta empresa (a esos ya los muestra «Redescubrir», con su nombre).
     *
     * @return Builder<Encaje>
     */
    private function candidatos(Vacante $vacante)
    {
        return Encaje::query()
            ->join('cvs', 'cvs.id', '=', 'encajes.cv_id')
            ->where('encajes.vacante_id', $vacante->id)
            ->whereNotNull('encajes.calculado_at')
            ->where('encajes.puntaje', '>=', self::ENCAJE_MINIMO)
            ->whereIn('cvs.id', Cv::query()->selectRaw('MAX(cvs.id)')->groupBy('candidato_id'))
            ->whereIn('cvs.candidato_id', Candidato::query()->whereNotNull('buscable_desde')->whereNotNull('user_id')->select('id'))
            ->whereNotIn('cvs.candidato_id', Postulacion::sinFiltroDeEmpresa()->where('empresa_id', $vacante->empresa_id)->select('candidato_id'));
    }
}
