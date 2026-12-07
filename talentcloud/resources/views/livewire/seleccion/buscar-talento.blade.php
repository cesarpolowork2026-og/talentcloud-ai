{{-- Perfiles anónimos de postulantes que se dejaron encontrar y encajan con la vacante. --}}
<div>
    @if ($perfiles !== [])
        <section class="card card-ia mb-5 !gap-3" aria-labelledby="talento-titulo">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="talento-titulo" class="m-0 text-15">Talento en TalentCloud que encaja</h2>
                <x-ui.ia-sello>Encaje con IA</x-ui.ia-sello>
            </div>
            <p class="m-0 text-13 text-neutral-700">Postulantes que aceptaron que las empresas los encuentren. No ves su nombre: invítalos y, si postulan, verás su CV.</p>
            @error('talento')
                <p class="field-error m-0" role="alert">{{ $message }}</p>
            @enderror
            <ul class="m-0 grid list-none gap-2 p-0">
                @foreach ($perfiles as $i => $perfil)
                    <li class="flex flex-wrap items-center justify-between gap-3 border-t border-divider pt-2" wire:key="talento-{{ $perfil['candidato_id'] }}">
                        <div class="min-w-0">
                            <span class="font-semibold">{{ $perfil['titular'] ?: 'Perfil '.($i + 1) }}</span>
                            <span class="block text-13 text-neutral-700">
                                Encaje {{ $perfil['porcentaje'] }} %{{ $perfil['cumpleObligatorios'] ? ' · cumple lo obligatorio' : '' }}
                                @if ($perfil['cumple'] !== [])
                                    · {{ implode(', ', $perfil['cumple']) }}
                                @endif
                            </span>
                        </div>
                        @if ($perfil['invitado'])
                            <x-ui.tag tone="exito">Invitación enviada</x-ui.tag>
                        @else
                            <x-ui.button size="sm" variant="secondary" wire:click="invitar({{ $perfil['candidato_id'] }})" wire:loading.attr="disabled">Invitar a postular<span class="sr-only">: {{ $perfil['titular'] ?: 'perfil '.($i + 1) }}</span></x-ui.button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
