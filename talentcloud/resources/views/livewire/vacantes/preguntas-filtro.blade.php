{{-- Preguntas de filtro de la vacante: el postulante las responde al postular y aquí se ve quién cumple. --}}
<section aria-labelledby="preguntas-filtro-titulo">
    <h2 id="preguntas-filtro-titulo" class="mb-1 text-16">Preguntas de filtro</h2>
    <p class="mb-3 text-13 text-neutral-700">Hasta {{ $maximo }} preguntas de sí o no que la persona responde al postular (por ejemplo, «¿Tienes disponibilidad para trabajar en Lima?»). Indica la respuesta que esperas: en Selección verás quién no la cumple. Nunca descarta a nadie.</p>

    @if ($preguntas === [] && ! $editable)
        <p class="m-0 text-14 text-neutral-700">Esta vacante no tiene preguntas de filtro.</p>
    @else
        <form wire:submit="guardar" class="grid gap-3" x-data="cambiosSinGuardar('preguntas-guardadas')" x-on:input="marcar()" x-on:change="marcar()">
            @foreach ($preguntas as $i => $pregunta)
                <div class="grid items-end gap-2 sm:grid-cols-[minmax(0,1fr)_150px_auto]" wire:key="pregunta-{{ $i }}">
                    <x-ui.field :label="'Pregunta '.($i + 1)" :for="'pregunta-'.$i">
                        <x-ui.input wire:model="preguntas.{{ $i }}.texto" :id="'pregunta-'.$i" maxlength="160" :disabled="! $editable" placeholder="¿Tienes disponibilidad inmediata?" />
                    </x-ui.field>
                    <x-ui.field label="Respuesta esperada" :for="'esperada-'.$i">
                        <x-ui.select wire:model="preguntas.{{ $i }}.esperada" :id="'esperada-'.$i" :options="['si' => 'Sí', 'no' => 'No']" :disabled="! $editable" />
                    </x-ui.field>
                    @if ($editable)
                        <x-ui.button variant="ghost" size="sm" wire:click="quitar({{ $i }})" x-on:click="marcar()" aria-label="Quitar la pregunta {{ $i + 1 }}">Quitar</x-ui.button>
                    @endif
                </div>
            @endforeach

            @error('preguntas')
                <p class="field-error m-0" role="alert">{{ $message }}</p>
            @enderror

            @if ($editable)
                <div class="flex flex-wrap items-center gap-3">
                    @if (count($preguntas) < $maximo)
                        <x-ui.button size="sm" wire:click="agregar" x-on:click="marcar()">Agregar pregunta</x-ui.button>
                    @endif
                    <x-ui.button type="submit" size="sm" variant="primary">Guardar preguntas</x-ui.button>
                    <span x-show="sinGuardar" x-cloak class="text-13 text-aviso-800" role="status" data-sin-guardar>Cambios sin guardar.</span>
                    <x-ui.action-message on="preguntas-guardadas">Guardado.</x-ui.action-message>
                </div>
            @endif
        </form>
    @endif
</section>
