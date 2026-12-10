{{--
    Resumen del encaje del CV del postulante con una vacante, en positivo y en pocas palabras.
    encaje: App\Models\Encaje calculado (o null). cobertura: análisis básico (mientras la IA no termina).
    Violeta y sello «IA» solo si lo calculó el servicio de IA; si respondió el análisis básico de respaldo, se dice así.
    Mientras se calcula, una barra con brillo ocupa el lugar del porcentaje, que entra con un fundido al terminar.
    requisitos: los de la vacante (para nombrar lo que falta). Nunca impide postular: orienta.
--}}
@props(['encaje' => null, 'cobertura' => null, 'requisitos', 'sello' => true, 'faltantes' => true])

@if ($encaje?->calculado() && (int) $encaje->requisitos_total > 0)
    @php
        $pct = $encaje->porcentaje();
        $faltan = $encaje->noEncontradas($requisitos, soloObligatorias: true);
        $enParte = $encaje->obligatoriosEnParte($requisitos);
        $conIa = $encaje->conIa();
        // Color en línea: la regla .barra-encaje > span fija un fondo que una clase utilitaria no alcanza a cambiar.
        $relleno = match (true) {
            $encaje->nivel() === 'alto' => $conIa ? 'var(--color-ia-700)' : 'var(--color-accent-700)',
            $encaje->nivel() === 'medio' => $conIa ? 'var(--color-ia-500)' : 'var(--color-accent-500)',
            default => 'var(--color-neutral-500)',
        };
    @endphp
    <div {{ $attributes->class(['encaje-aparece grid gap-2']) }}>
        <div class="flex items-center gap-3">
            <div class="barra-encaje flex-1" role="img" aria-label="Encaje con tu CV: {{ $pct }} %">
                <span style="background: {{ $relleno }}; width: {{ $pct }}%"></span>
            </div>
            <span @class(['tabular text-15 font-semibold', 'text-ia-800' => $conIa, 'text-neutral-900' => ! $conIa])>{{ $pct }} %</span>
            @if ($sello && $conIa)
                <x-ui.ia-sello />
            @elseif ($sello)
                <span class="text-12 text-neutral-700" title="El servicio de IA no respondió: este encaje cuenta lo que tu CV nombra">Análisis básico</span>
            @endif
        </div>
        <p class="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-13">
            <span class="font-semibold text-neutral-900">{{ $encaje->etiquetaDelNivel() }}</span>
            @if ($faltan === [] && $enParte === 0)
                <x-ui.tag tone="exito">Cumples lo obligatorio</x-ui.tag>
            @elseif ($faltan === [])
                <x-ui.tag tone="aviso">Lo obligatorio, en parte</x-ui.tag>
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
        <div class="mt-1 flex items-center gap-2">
            <div class="barra-encaje barra-calculando flex-1" aria-hidden="true"></div>
            <span class="flex shrink-0 items-center gap-1 text-12 text-ia-800"><x-ui.icon name="sparkle" :size="14" /> Calculando encaje…</span>
        </div>
    </div>
@endif
