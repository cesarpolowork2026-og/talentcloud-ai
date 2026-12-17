{{--
    «Tu CV frente a esta vacante»: el encaje explicado requisito por requisito, con la frase del CV que lo respalda.
    encaje: App\Models\Encaje calculado (o null mientras la IA trabaja). requisitos: los de la vacante, con competencia.
    Orienta, en positivo: lo que cumples primero, luego lo que conviene destacar. Nunca impide postular.
    postulo: ya postuló a esta vacante; el análisis se muestra igual (con su CV actual) y el texto ya no invita a postular.
--}}
@use('App\Enums\NivelCoincidencia')
@use('App\Enums\TipoRequisito')
@props(['encaje' => null, 'requisitos', 'calculando' => false, 'postulo' => false, 'experiencia' => null])

<section {{ $attributes->class(['ia-bloque']) }} aria-labelledby="encaje-titulo">
    <div class="flex items-start justify-between gap-3">
        <h2 id="encaje-titulo" class="ia-bloque-titulo m-0 text-16">Tu CV frente a esta vacante</h2>
        @if ($encaje?->calculado() && ! $encaje->conIa())
            <span class="text-12 text-neutral-700" title="El servicio de IA no respondió: este análisis cuenta lo que tu CV nombra">Análisis básico</span>
        @else
            <x-ui.ia-sello />
        @endif
    </div>

    @if ($encaje?->calculado() && (int) $encaje->requisitos_total > 0)
        @php
            $porRequisito = collect($encaje->resultado()?->requisitos ?? [])->keyBy('requisitoId');
            $filas = $requisitos->map(fn ($r) => ['requisito' => $r, 'resultado' => $porRequisito->get($r->id)])
                ->sortBy(fn ($f) => match ($f['resultado']?->nivel) {
                    NivelCoincidencia::Coincide => 0,
                    NivelCoincidencia::Revisar => 1,
                    default => 2,
                })->values();
        @endphp
        <x-postulante.encaje-resumen :encaje="$encaje" :requisitos="$requisitos" :sello="false" :faltantes="false" />
        @if ($postulo)
            <p class="m-0 text-13 text-neutral-700">Así ve la IA tu CV actual frente a esta vacante. Es una orientación: una persona de la empresa revisa tu postulación y decide.</p>
        @else
            <p class="m-0 text-13 text-neutral-700">La empresa verá este mismo análisis y decide; tú puedes postular igual.</p>
        @endif

        <ul class="m-0 grid list-none gap-2 p-0" role="list">
            @foreach ($filas as $f)
                @php($nivel = $f['resultado']?->nivel)
                <li class="grid grid-cols-[20px_minmax(0,1fr)] gap-2 border-t border-ia-200 pt-2 text-14">
                    <span aria-hidden="true" class="font-semibold {{ match ($nivel) { NivelCoincidencia::Coincide => 'text-exito-700', NivelCoincidencia::Revisar => 'text-aviso-800', default => 'text-neutral-600' } }}">{{ match ($nivel) { NivelCoincidencia::Coincide => '✓', NivelCoincidencia::Revisar => '?', default => '✗' } }}</span>
                    <div class="grid gap-0.5">
                        <p class="m-0">
                            <span class="font-semibold text-neutral-900">{{ $f['requisito']->competencia?->nombre }}</span>
                            <span class="text-12 text-neutral-700">· {{ $f['requisito']->tipo === TipoRequisito::Obligatorio ? 'Obligatorio' : 'Deseable' }}</span>
                            <span class="sr-only">: {{ match ($nivel) { NivelCoincidencia::Coincide => 'lo cumples', NivelCoincidencia::Revisar => 'tu CV lo sugiere', default => 'tu CV no lo menciona' } }}</span>
                        </p>
                        @if ($nivel === NivelCoincidencia::NoEncontrado || $nivel === null)
                            <p class="m-0 text-13 text-neutral-700">Si lo tienes, cuéntalo en tu CV: la empresa lo valorará.</p>
                        @elseif ($nivel === NivelCoincidencia::Revisar)
                            {{-- «Lo tienes, pero…»: el motivo (p. ej. los años) es lo que ayuda a decidir. --}}
                            <p class="m-0 text-13 text-neutral-800">{{ $f['resultado']->motivo }}</p>
                        @elseif ($f['resultado']->evidencia)
                            <p class="m-0 text-13 italic text-neutral-700">«{{ \Illuminate\Support\Str::limit($f['resultado']->evidencia, 140) }}»</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($experiencia)
            {{-- La experiencia total no es un requisito del matching: se dice aparte y en positivo. --}}
            <p class="m-0 text-14 text-neutral-800" data-experiencia="{{ $experiencia->estado }}">
                <span class="font-semibold">Experiencia:</span> {{ $experiencia->textoParaPostulante() }}
            </p>
        @endif
    @elseif ($calculando)
        <div class="grid gap-2" role="status">
            <p class="m-0 flex items-center gap-2 text-14 text-neutral-800">
                <x-ui.icon name="sparkle" :size="16" class="text-ia-700" />
                La IA está leyendo tu CV para compararlo con cada requisito. Tarda unos segundos; la página se actualiza sola.
            </p>
            <div class="barra-encaje barra-calculando" aria-hidden="true"></div>
        </div>
    @else
        <p class="m-0 text-14 text-neutral-800">Con tu CV, la IA te dirá qué requisitos cumples (con la frase de tu CV que lo respalda) y qué conviene destacar{{ $postulo ? '' : ' antes de postular' }}.</p>
    @endif
</section>
