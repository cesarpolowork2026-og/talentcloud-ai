<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Cuenta\FotoDePerfil;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/** Foto de perfil de una cuenta, solo para quien puede verla (UserPolicy::verFoto). Nunca hay URL pública del archivo. */
class FotoDePerfilController extends Controller
{
    public function __invoke(User $user): Response
    {
        Gate::authorize('verFoto', $user);

        $disco = FotoDePerfil::disco();

        abort_if($user->foto_path === null || ! $disco->exists($user->foto_path), 404);

        // La URL cambia con cada foto (?v=), así que el navegador puede guardarla; solo en su caché, no en las compartidas.
        return $disco->response($user->foto_path, 'foto.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
        ], 'inline');
    }
}
