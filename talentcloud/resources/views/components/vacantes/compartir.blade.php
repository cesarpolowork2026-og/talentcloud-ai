{{-- Compartir una vacante abierta: WhatsApp (el canal con el que más se comparten ofertas en el Perú) y copiar el enlace
     público de la bolsa de empleos. Solo para vacantes abiertas: su página pública existe. --}}
@props(['vacante'])
@php
    $enlace = route('empleos.show', $vacante->id);
    $texto = 'Mira esta vacante: '.$vacante->titulo.($vacante->empresa?->nombre ? ' en '.$vacante->empresa->nombre : '').' '.$enlace;
@endphp
<div {{ $attributes->class('flex flex-wrap items-center gap-2') }} x-data="{ copiado: false }">
    <span class="text-13 text-neutral-700">Compartir:</span>
    <a href="https://wa.me/?text={{ rawurlencode($texto) }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">
        <x-ui.icon name="whatsapp-logo" /> WhatsApp<span class="sr-only"> (se abre en otra pestaña)</span>
    </a>
    <button type="button" class="btn btn-ghost btn-sm" x-on:click="navigator.clipboard?.writeText(@js($enlace)).then(() => { copiado = true; setTimeout(() => copiado = false, 2500) })">
        <x-ui.icon name="link" /> Copiar enlace
    </button>
    <span class="text-13 text-exito-700" role="status" x-text="copiado ? 'Enlace copiado' : ''"></span>
</div>
