<?php

namespace App\Services\Empresas;

use App\Models\Empresa;
use App\Repositories\Contracts\EmpresaRepository;

/**
 * Checklist de bienvenida del prototipo: perfil, primera vacante, invitar al
 * equipo. Cada paso se marca solo cuando la acción ocurre de verdad.
 */
class ProgresoOnboarding
{
    public function __construct(private readonly EmpresaRepository $empresas) {}

    public function marcar(Empresa $empresa, string $paso): void
    {
        if (! in_array($paso, Empresa::PASOS_ONBOARDING, true)) {
            return;
        }

        $this->empresas->marcarPasoOnboarding($empresa, $paso);
    }

    public function estaCompletado(Empresa $empresa, string $paso): bool
    {
        return $this->estado($empresa)[$paso] ?? false;
    }

    public function completados(Empresa $empresa): int
    {
        return count(array_filter($this->estado($empresa)));
    }

    public function terminado(Empresa $empresa): bool
    {
        return $this->completados($empresa) === count(Empresa::PASOS_ONBOARDING);
    }

    /**
     * Los pasos del checklist con su acción y si ya se hicieron (la bienvenida y el dashboard muestran los mismos).
     *
     * @return list<array{clave: string, titulo: string, descripcion: string, accion: string, url: string, urlHecho: string, hecho: bool}>
     */
    public function pasos(Empresa $empresa): array
    {
        $estado = $this->estado($empresa);

        $pasos = [
            [
                'clave' => 'perfil',
                'titulo' => 'Completa el perfil de tu empresa',
                'descripcion' => 'Datos básicos y usuarios internos.',
                'accion' => 'Completar',
                'url' => route('mi-empresa', ['abrir' => 'datos']),
                'urlHecho' => route('mi-empresa'),
            ],
            [
                'clave' => 'vacante',
                'titulo' => 'Publica tu primera vacante',
                'descripcion' => 'Define el puesto y las competencias requeridas.',
                'accion' => 'Crear vacante',
                'url' => route('vacantes.index', ['nueva' => 1]),
                'urlHecho' => route('vacantes.index'),
            ],
            [
                'clave' => 'invitar',
                'titulo' => 'Invita a tu equipo de reclutamiento',
                'descripcion' => 'Los reclutadores gestionan vacantes y candidatos.',
                'accion' => 'Invitar',
                'url' => route('mi-empresa', ['abrir' => 'invitar']),
                'urlHecho' => route('mi-empresa'),
            ],
        ];

        return array_map(fn (array $paso) => [...$paso, 'hecho' => $estado[$paso['clave']]], $pasos);
    }

    /**
     * @return array<string, bool> paso => completado, en el orden del checklist
     */
    public function estado(Empresa $empresa): array
    {
        $guardado = $empresa->onboarding ?? [];

        $estado = [];
        foreach (Empresa::PASOS_ONBOARDING as $paso) {
            $estado[$paso] = (bool) ($guardado[$paso] ?? false);
        }

        return $estado;
    }
}
