{{--
    Mapa de calor de cobertura: candidatos en filas, requisitos de la vacante en columnas y, en cada celda, qué tan
    respaldado está ese requisito por el CV. Sirve para comparar perfiles de un vistazo y ver dónde falla cada uno.

    El nivel es ordinal (más oscuro = mejor respaldado) y además lleva su símbolo (✓ ? ✗), así que el color no va solo.
    Es una tabla real: los lectores de pantalla la recorren por filas y columnas. Cada casilla es un botón que abre el
    motivo y la frase del CV en que se basó (para revisar un «?» sin salir del ranking). Resume lo que ya explica el
    matching; no decide nada.

    columnas: lista de ['competencia', 'obligatorio'].
    filas: lista de ['clave', 'titulo', 'subtitulo', 'url', 'porcentaje' (int|null), 'celdas' (lista de
           ['nivel' => NivelCoincidencia|null, 'motivo' => ?string, 'evidencia' => ?string], una por columna, en el mismo orden)].
--}}
@use('App\Enums\NivelCoincidencia')
@props(['columnas', 'filas', 'rotulo' => 'Cobertura de los requisitos de la vacante por candidato'])

<div {{ $attributes->class('viz') }}
    x-data="{
        celda: null, origen: null, x: 0, y: 0, enCelular: false,
        abrir(e, datos) {
            const r = e.currentTarget.getBoundingClientRect();
            this.enCelular = window.innerWidth < 640;
            this.x = Math.max(12, Math.min(r.left + r.width / 2 - 170, window.innerWidth - 352));
            this.y = r.bottom + 8 + 260 > window.innerHeight ? Math.max(12, r.top - 8 - 260) : r.bottom + 8;
            this.celda = datos;
            this.origen = e.currentTarget;
            this.$nextTick(() => this.$refs.panel?.focus());
        },
        cerrar() { if (this.celda) { this.celda = null; this.origen?.focus(); } },
    }"
    x-on:keydown.escape.window="cerrar()"
    x-on:scroll.window.passive="celda && ! enCelular && (celda = null)"
    x-on:resize.window="celda = null"
>
    <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
        <ul class="mapa-leyenda" aria-label="Cómo leer el mapa">
            <li><span class="mapa-celda mapa-coincide" aria-hidden="true">✓</span> Respaldado por el CV</li>
            <li><span class="mapa-celda mapa-revisar" aria-hidden="true">?</span> Conviene revisarlo</li>
            <li><span class="mapa-celda mapa-no" aria-hidden="true">✗</span> No aparece</li>
            <li><span class="mapa-celda mapa-sin" aria-hidden="true">·</span> Sin calcular</li>
        </ul>
        <p class="m-0 text-12 text-neutral-700">Pulsa una casilla para ver el motivo y la frase del CV.</p>
    </div>

    <div class="mapa mt-3">
        <table aria-label="{{ $rotulo }}">
            <thead>
                <tr>
                    <th scope="col" class="mapa-fila-titulo text-12 text-neutral-700">Candidato</th>
                    @foreach ($columnas as $columna)
                        <th scope="col" class="mapa-columna" @if ($columna['obligatorio']) data-obligatorio @endif title="{{ $columna['competencia'] }}{{ $columna['obligatorio'] ? ' (obligatorio)' : '' }}">
                            <span>{{ $columna['competencia'] }}{{ $columna['obligatorio'] ? '*' : '' }}</span>
                            @if ($columna['obligatorio'])<span class="sr-only"> (obligatorio)</span>@endif
                        </th>
                    @endforeach
                    <th scope="col" class="mapa-porcentaje text-12 text-neutral-700">Coincidencia</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($filas as $fila)
                    <tr wire:key="mapa-{{ $fila['clave'] }}">
                        <th scope="row" class="mapa-fila-titulo">
                            <a href="{{ $fila['url'] }}" wire:navigate>{{ $fila['titulo'] }}</a>
                            @if ($fila['subtitulo'])<small>{{ $fila['subtitulo'] }}</small>@endif
                        </th>
                        @foreach ($columnas as $j => $columna)
                            @php
                                $dato = $fila['celdas'][$j] ?? [];
                                $nivel = $dato['nivel'] ?? null;
                                $clase = match ($nivel) {
                                    NivelCoincidencia::Coincide => 'mapa-coincide',
                                    NivelCoincidencia::Revisar => 'mapa-revisar',
                                    NivelCoincidencia::NoEncontrado => 'mapa-no',
                                    default => 'mapa-sin',
                                };
                                $simbolo = match ($nivel) {
                                    NivelCoincidencia::Coincide => '✓',
                                    NivelCoincidencia::Revisar => '?',
                                    NivelCoincidencia::NoEncontrado => '✗',
                                    default => '·',
                                };
                                $texto = $nivel?->etiqueta() ?? 'Sin calcular';
                                $explicacion = match ($nivel) {
                                    NivelCoincidencia::Coincide => 'Respaldado por el CV',
                                    NivelCoincidencia::Revisar => 'Conviene revisarlo',
                                    NivelCoincidencia::NoEncontrado => 'No aparece en el CV',
                                    default => 'Sin calcular',
                                };
                            @endphp
                            <td class="mapa-casilla">
                                <button
                                    type="button"
                                    class="mapa-celda {{ $clase }}"
                                    aria-haspopup="dialog"
                                    x-on:click="abrir($event, @js([
                                        'persona' => $fila['titulo'],
                                        'competencia' => $columna['competencia'],
                                        'obligatorio' => $columna['obligatorio'],
                                        'simbolo' => $simbolo,
                                        'clase' => $clase,
                                        'estado' => $explicacion,
                                        'motivo' => $dato['motivo'] ?? null,
                                        'evidencia' => $dato['evidencia'] ?? null,
                                        'url' => $fila['url'],
                                    ]))"
                                >
                                    <span aria-hidden="true">{{ $simbolo }}</span>
                                    <span class="sr-only">{{ $columna['competencia'] }}: {{ $texto }}</span>
                                </button>
                            </td>
                        @endforeach
                        <td class="mapa-porcentaje">{{ $fila['porcentaje'] === null ? '—' : $fila['porcentaje'].' %' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Detalle de una casilla: junto a ella en pantallas grandes; como hoja inferior en el celular. --}}
    <template x-teleport="body">
        <div x-show="celda" x-cloak class="mapa-detalle-fondo" x-bind:class="enCelular && 'mapa-detalle-fondo-celular'" x-on:click.self="cerrar()" style="display: none">
            <div
                x-ref="panel"
                tabindex="-1"
                role="dialog"
                aria-modal="false"
                x-bind:aria-label="celda && (celda.persona + ' · ' + celda.competencia)"
                class="viz mapa-detalle"
                x-bind:class="enCelular && 'mapa-detalle-celular'"
                x-bind:style="enCelular ? '' : `left: ${x}px; top: ${y}px`"
            >
                <template x-if="celda">
                    <div class="grid gap-2">
                        <div class="flex items-start justify-between gap-3">
                            <div class="grid min-w-0 gap-1">
                                <strong class="text-15 text-neutral-900"><span x-text="celda.competencia"></span><span x-show="celda.obligatorio" class="text-13 font-normal text-neutral-700"> · obligatorio</span></strong>
                                <span class="text-13 text-neutral-700" x-text="celda.persona"></span>
                            </div>
                            <button type="button" class="mapa-detalle-cerrar" x-on:click="cerrar()" aria-label="Cerrar"><x-ui.icon name="x" :size="16" /></button>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="mapa-celda mapa-celda-chica" x-bind:class="celda.clase" aria-hidden="true" x-text="celda.simbolo"></span>
                            <span class="text-14 font-semibold text-neutral-900" x-text="celda.estado"></span>
                        </div>
                        <p class="m-0 text-14 text-neutral-800" x-show="celda.motivo" x-text="celda.motivo"></p>
                        <figure class="m-0 grid gap-1" x-show="celda.evidencia">
                            <figcaption class="text-12 font-semibold uppercase tracking-[0.06em] text-neutral-700">En el CV</figcaption>
                            <blockquote class="mapa-detalle-cita" x-text="'«' + celda.evidencia + '»'"></blockquote>
                        </figure>
                        <p class="m-0 text-13 text-neutral-700" x-show="celda.clase === 'mapa-revisar'">La IA no está segura: confírmalo leyendo el CV o pregúntalo en la entrevista.</p>
                        <a class="text-13 underline" x-bind:href="celda.url" wire:navigate>Ver el análisis completo</a>
                    </div>
                </template>
            </div>
        </div>
    </template>
</div>
