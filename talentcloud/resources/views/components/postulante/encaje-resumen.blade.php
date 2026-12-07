{{--
    Resumen del encaje del CV del postulante con una vacante, en positivo y en pocas palabras.
    encaje: App\Models\Encaje calculado por la IA (o null). cobertura: análisis básico (mientras la IA no termina).
    requisitos: los de la vacante (para nombrar lo que falta). Nunca impide postular: orienta.
--}}
@props(['encaje' => null, 'cobertura' => null, 'requisitos', 'sello' => true, 'faltantes' => true])

@if ($encaje?->calculado() && (int) $encaje->requisitos_total > 0)
    @php
        $pct = $encaje->porcentaje();
        $faltan = $encaje->noEncontradas($requisitos, soloObligatorias: true);
        $relleno = match ($encaje->nivel()) {
            'alto' => 'bg-ia-700',
            'medio' => 'bg-ia-500',
            default => 'bg-neutral-500',
        };
    @endphp
    <div {{ $attributes->class(['grid gap-2']) }}>
        <div class="flex items-center gap-3">
            <div class="barra-encaje flex-1" role="img" aria-label="Encaje con tu CV: {{ $pct }} %">
                <span class="{{ $relleno }}" style="width: {{ $pct }}%"></span>
            </div>
            <span class="tabular text-15 font-semibold text-ia-800">{{ $pct }} %</span>
            @if ($sello)
                <x-ui.ia-sello />
            @endif
        </div>
        <p class="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-13">
            <span class="font-semibold text-neutral-900">{{ $encaje->etiquetaDelNivel() }}</span>
            @if ($faltan === [])
                <x-ui.tag tone="exito">Cumples lo obligatorio</x-ui.tag>
            @endif
        </p>
        @if ($faltantes && $faltan !== [])
            <p class="m-0 text-13 text-neutral-700">Para encajar mejor: {{ implode(', ', array_slice($faltan, 0, 2)) }}@if (count($faltan) > 2) y {{ count($faltan) - 2 }} más @endif</p>
        @endif
    </div>
@elseif ($cobertura && $cobertura->total() > 0)
    <div {{ $attributes->class(['grid gap-1 text-13']) }}>
        <p class="m-0 flex flex-wrap items-center gap-2">
            @if ($cobertura->obligatoriosFaltantes() === [])
                <x-ui.tag tone="exito">Tu CV nombra lo obligatorio</x-ui.tag>
            @endif
            <span class="text-neutral-800">Tu CV nombra {{ $cobertura->cubiertos() }} de {{ $cobertura->total() }} {{ $cobertura->total() === 1 ? 'requisito' : 'requisitos' }}</span>
        </p>
        <p class="m-0 flex items-center gap-1 text-12 text-ia-800">
            <x-ui.icon name="sparkle" :size="14" /> La IA está calculando tu encaje…
        </p>
    </div>
@endif
