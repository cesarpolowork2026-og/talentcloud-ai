<?php

namespace App\Repositories\Eloquent;

use App\Enums\EstadoEmpresa;
use App\Enums\EstadoVacante;
use App\Enums\EtapaPostulacion;
use App\Models\Empresa;
use App\Models\Requisito;
use App\Models\User;
use App\Models\Vacante;
use App\Repositories\Contracts\VacanteRepository;
use App\Tenancy\EmpresaScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class EloquentVacanteRepository implements VacanteRepository
{
    public function consultaListado(): Builder
    {
        return Vacante::query()
            ->select('vacantes.*')
            // Última actividad: la postulación más reciente o el último cambio de la vacante.
            ->selectRaw('GREATEST(vacantes.updated_at, (SELECT MAX(p.created_at) FROM postulaciones p WHERE p.vacante_id = vacantes.id)) AS actividad_at')
            ->with(['empresa', 'responsable:id,name'])
            ->withCount([
                'postulaciones',
                'postulaciones as por_revisar_count' => fn (Builder $q) => $q->where('etapa', EtapaPostulacion::Postulado)->whereNull('retirada_at'),
            ]);
    }

    public function buscar(int $id): ?Vacante
    {
        return Vacante::find($id);
    }

    public function publicadas(): Builder
    {
        return Vacante::sinFiltroDeEmpresa()
            ->where('vacantes.estado', EstadoVacante::Abierta)
            ->whereHas('empresa', fn (Builder $q) => $q->where('estado', EstadoEmpresa::Activa))
            ->with([
                'empresa:id,nombre,sector,ciudad,tamano,sitio_web,descripcion',
                // Requisito también lleva el filtro de empresa: el postulante no tiene contexto.
                // Solo las columnas públicas (sin el embedding).
                'requisitos' => fn ($q) => $q->withoutGlobalScope(EmpresaScope::class)
                    ->select(['id', 'vacante_id', 'competencia_id', 'tipo', 'anios_minimos', 'orden'])
                    // Los sinónimos (catálogo, no son de ninguna empresa) los usa el análisis básico del postulante.
                    ->with('competencia:id,nombre,sinonimos')
                    ->orderBy('orden'),
            ]);
    }

    public function publicadasParaListado(): Builder
    {
        // Las tarjetas muestran título, lugar, modalidad, fecha, jornada y sueldo: la descripción (texto largo) no se lee.
        return $this->publicadas()->select([
            'vacantes.id', 'vacantes.empresa_id', 'vacantes.titulo', 'vacantes.ubicacion',
            'vacantes.modalidad', 'vacantes.estado', 'vacantes.publicada_at', 'vacantes.created_at',
            'vacantes.jornada', 'vacantes.sueldo_minimo', 'vacantes.sueldo_maximo', 'vacantes.puestos', 'vacantes.experiencia_minima',
        ]);
    }

    public function publicadasParaSitemap(): Builder
    {
        return $this->publicadas()->setEagerLoads([])->select(['vacantes.id', 'vacantes.updated_at'])->orderBy('vacantes.id');
    }

    public function buscarPublicada(int $id): ?Vacante
    {
        return $this->publicadas()->find($id);
    }

    public function existePublicada(int $id): bool
    {
        return $this->publicadas()->whereKey($id)->exists();
    }

    public function conDetalle(Vacante $vacante): Vacante
    {
        return $vacante->load(['empresa', 'responsable:id,name,desactivado_at', 'requisitos.competencia'])->loadCount('postulaciones');
    }

    public function crear(Empresa $empresa, array $datos, ?User $creador): Vacante
    {
        $vacante = new Vacante($datos);
        $vacante->empresa_id = $empresa->id;
        $vacante->creada_por = $creador?->id;
        // Quien la crea la lleva, salvo el admin SaaS (no es de la empresa).
        $vacante->responsable_id = $creador?->empresa_id === $empresa->id ? $creador->id : null;
        $vacante->save();

        return $vacante;
    }

    public function actualizar(Vacante $vacante, array $datos): Vacante
    {
        $vacante->update($datos);

        return $vacante;
    }

    public function agregarRequisito(Vacante $vacante, array $datos): Requisito
    {
        $requisito = new Requisito($datos);
        $requisito->vacante_id = $vacante->id;
        $requisito->empresa_id = $vacante->empresa_id;
        $requisito->orden = (int) Requisito::where('vacante_id', $vacante->id)->max('orden') + 1;
        $requisito->save();

        return $requisito;
    }

    public function tieneCompetencia(Vacante $vacante, int $competenciaId, ?int $salvoRequisitoId = null): bool
    {
        return Requisito::where('vacante_id', $vacante->id)
            ->where('competencia_id', $competenciaId)
            ->when($salvoRequisitoId, fn (Builder $q) => $q->whereKeyNot($salvoRequisitoId))
            ->exists();
    }

    public function buscarRequisito(Vacante $vacante, int $requisitoId): ?Requisito
    {
        return Requisito::where('vacante_id', $vacante->id)->find($requisitoId);
    }

    public function empresasDisponibles(): Collection
    {
        return Empresa::where('estado', EstadoEmpresa::Activa)->orderBy('nombre')->get();
    }
}
