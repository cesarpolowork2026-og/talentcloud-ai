<?php

use App\Enums\Rol;
use App\Models\User;
use App\Services\Cuenta\FotoDePerfil;
use App\Services\Vacantes\OperacionNoPermitida;
use App\Support\Navegacion;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $foto = null;

    /** Elegir el archivo ya es la acción: se guarda sin otro botón. */
    public function updatedFoto(FotoDePerfil $fotos): void
    {
        $this->validate([
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('talentcloud.fotos.max_kb'), 'dimensions:min_width=96,min_height=96,max_width=8000,max_height=8000'],
        ], [
            'foto.image' => 'Sube una imagen en JPG, PNG o WebP.',
            'foto.mimes' => 'Sube una imagen en JPG, PNG o WebP.',
            'foto.max' => 'La foto puede pesar hasta :max KB.',
            'foto.dimensions' => 'La foto debe medir al menos 96 × 96 px (y como mucho 8000 px de lado).',
        ], ['foto' => 'foto']);

        try {
            $fotos->guardar($this->usuario(), $this->foto);
        } catch (OperacionNoPermitida $e) {
            $this->addError('foto', $e->getMessage());

            return;
        } finally {
            $this->foto?->delete();
            $this->foto = null;
        }

        $this->dispatch('foto-actualizada');
    }

    public function quitarFoto(FotoDePerfil $fotos): void
    {
        $fotos->quitar($this->usuario());
        $this->resetErrorBag('foto');
        $this->dispatch('foto-actualizada');
    }

    /** El formulario de datos guardó: el resumen muestra el nombre y el cargo nuevos. */
    #[On('profile-updated')]
    public function datosActualizados(): void {}

    private function usuario(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /** @return array<string, mixed> */
    public function with(): array
    {
        $usuario = $this->usuario()->fresh() ?? $this->usuario();

        return [
            'usuario' => $usuario,
            'inicial' => Navegacion::inicial($usuario),
            'esPostulante' => $usuario->tieneRol(Rol::Postulante),
        ];
    }
}; ?>

{{-- Resumen de «Mi perfil»: foto, quién es y dónde (el rol y la empresa no se editan aquí). --}}
<x-ui.card class="mb-6 !p-6">
    <div class="flex flex-wrap items-center gap-4">
        <x-ui.avatar :usuario="$usuario" :inicial="$inicial" :tam="72" class="text-30" wire:key="avatar-{{ $usuario->foto_path ?? 'sin-foto' }}" />
        <div class="min-w-0 flex-1">
            <p class="m-0 truncate font-heading text-20 font-semibold">{{ $usuario->name }}</p>
            <p class="m-0 truncate text-14 text-neutral-700">{{ $usuario->cargo ? $usuario->cargo.' · ' : '' }}{{ $usuario->email }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.tag tone="accent">{{ $usuario->rol()?->etiquetaPerfil() }}</x-ui.tag>
            @if ($usuario->empresa)
                <x-ui.tag tone="outline">{{ $usuario->empresa->nombre }}</x-ui.tag>
            @endif
        </div>
    </div>

    <div class="mt-4 grid gap-2 border-t border-divider pt-4" x-data>
        <div class="flex flex-wrap items-center gap-2">
            <input type="file" x-ref="archivo" wire:model="foto" id="foto" accept="image/jpeg,image/png,image/webp" class="sr-only" tabindex="-1" aria-hidden="true">
            <x-ui.button size="sm" x-on:click="$refs.archivo.click()" wire:loading.attr="disabled" wire:target="foto">
                <x-ui.icon name="camera" /> {{ $usuario->foto_path ? 'Cambiar foto' : 'Agregar foto' }}
            </x-ui.button>
            @if ($usuario->foto_path)
                <x-ui.button size="sm" variant="ghost" wire:click="quitarFoto">Quitar foto</x-ui.button>
            @endif
            <span class="text-13 text-neutral-700" wire:loading wire:target="foto">Subiendo…</span>
        </div>
        @error('foto')
            <p class="field-error m-0" role="alert">{{ $message }}</p>
        @enderror
        <p class="m-0 text-13 text-neutral-700">
            JPG, PNG o WebP. La recortamos en cuadrado y le quitamos los datos ocultos (como la ubicación).
            @if ($esPostulante)
                La ven las empresas donde postulaste, en tu ficha; nunca en la revisión a ciegas ni en la búsqueda de talento.
            @else
                La ve tu equipo.
            @endif
        </p>
    </div>
</x-ui.card>
