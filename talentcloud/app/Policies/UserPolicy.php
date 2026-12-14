<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\User;
use App\Repositories\Contracts\CandidatoRepository;

/** Gestión de usuarios internos desde "Mi empresa". */
class UserPolicy
{
    public function __construct(private readonly CandidatoRepository $candidatos) {}

    /**
     * Foto de perfil: la propia; el admin SaaS; los compañeros de la misma empresa; y la de un postulante, el personal
     * de una empresa que lo ve como candidato (postuló a sus vacantes). Nadie más.
     */
    public function verFoto(User $actor, User $dueno): bool
    {
        if ($actor->id === $dueno->id || $actor->tieneRol(Rol::Admin)) {
            return true;
        }

        if ($actor->empresa_id === null || $actor->tieneRol(Rol::Postulante)) {
            return false;
        }

        if ($dueno->empresa_id !== null) {
            return $dueno->empresa_id === $actor->empresa_id;
        }

        $candidato = $dueno->candidato;

        return $candidato !== null && $this->candidatos->esVisibleParaEmpresa($candidato, $actor->empresa_id);
    }

    /** «Usuarios» y «Registro de acciones» de la plataforma: solo el admin SaaS. */
    public function viewAny(User $user): bool
    {
        return $user->tieneRol(Rol::Admin);
    }

    /**
     * Desactivar o reactivar: la cuenta de empresa, sobre otro usuario de su
     * misma empresa (nunca sobre sí misma, para no quedarse sin administrador).
     */
    public function gestionar(User $actor, User $objetivo): bool
    {
        return $actor->tieneRol(Rol::Empresa)
            && $actor->empresa_id !== null
            && $actor->empresa_id === $objetivo->empresa_id
            && $actor->id !== $objetivo->id;
    }

    /**
     * Desde «Usuarios» de la plataforma: el admin SaaS puede desactivar o reactivar al personal de cualquier empresa
     * (soporte), nunca a otro administrador ni a sí mismo.
     */
    public function gestionarDesdeLaPlataforma(User $actor, User $objetivo): bool
    {
        return $actor->tieneRol(Rol::Admin)
            && $objetivo->empresa_id !== null
            && ! $objetivo->tieneRol(Rol::Admin)
            && $actor->id !== $objetivo->id;
    }
}
