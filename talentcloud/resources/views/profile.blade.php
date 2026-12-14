{{--
    "Mi perfil" del prototipo: datos de la cuenta, contraseña y (solo postulantes) sus datos y la eliminación de la cuenta.
    Una tarjeta de resumen arriba (foto, quién eres y dónde) y los formularios en dos columnas desde 768 px, al ancho del resto
    de pantallas: antes era una sola columna de 480 px y quedaba medio ancho vacío. En móvil se apilan.
--}}
@php
    /** @var \App\Models\User $usuario */
    $usuario = auth()->user();
    $esPostulante = $usuario->tieneRol(\App\Enums\Rol::Postulante);
@endphp

<x-app-layout>
    <x-slot:title>Mi perfil</x-slot:title>

    <div>
        <x-ui.page-header title="Mi perfil" subtitle="Configuración de tu cuenta." />

        {{-- Resumen con la foto de perfil (quién es y dónde; el rol y la empresa no se editan aquí). --}}
        <livewire:profile.foto-de-perfil />

        <div class="grid items-start gap-6 md:grid-cols-2">
            <livewire:profile.update-profile-information-form />
            <livewire:profile.update-password-form />
        </div>

        @if ($esPostulante)
            <div class="mt-6 grid items-start gap-6 md:grid-cols-2">
                <x-ui.card class="!p-6">
                    <h2 class="mb-2 text-16">Mis datos</h2>
                    <p class="mb-4 text-14 text-neutral-700">Descarga en un archivo JSON tu cuenta, tu ficha, tus CV, las competencias que la IA identificó y el estado de tus postulaciones.</p>
                    <div>
                        <x-ui.button :href="route('postulante.mis-datos')" download>Descargar mis datos</x-ui.button>
                    </div>
                </x-ui.card>

                <livewire:profile.delete-user-form />
            </div>
        @endif
    </div>
</x-app-layout>
