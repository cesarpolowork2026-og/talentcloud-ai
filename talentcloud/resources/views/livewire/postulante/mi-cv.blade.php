{{-- «Mi CV» del postulante: su currículo, lo que la IA encontró, qué le abriría más puertas y sus datos. --}}
<div @if ($esperando) wire:poll.4s="esperarCv" @endif>
    <x-ui.page-header title="Mi CV" subtitle="El currículo que envías al postular y lo que la IA encuentra en él." compact />

    @php($conAnios = $competencias->filter(fn ($c) => (float) $c->pivot->anios > 0)->values())
    @php($sinAnios = $competencias->reject(fn ($c) => (float) $c->pivot->anios > 0)->values())
    @php($maxAnios = max(1, (float) $conAnios->max(fn ($c) => (float) $c->pivot->anios)))
    @php($maxBrecha = max(1, collect($brechas)->max('vacantes') ?? 1))

    {{-- Resumen en cifras: lo primero que se lee (lo calcula la IA con su CV actual). --}}
    @if ($listo)
        <section class="mi-cv-resumen mb-6" aria-label="Tu CV en cifras">
            <div class="mi-cv-cifra">
                <span class="mi-cv-cifra-valor tabular">{{ $competencias->count() }}</span>
                <span class="mi-cv-cifra-texto">{{ $competencias->count() === 1 ? 'competencia detectada' : 'competencias detectadas' }}</span>
            </div>
            <div class="mi-cv-cifra">
                <span class="mi-cv-cifra-valor tabular">{{ $niveles['alto'] }}</span>
                <span class="mi-cv-cifra-texto">{{ $niveles['alto'] === 1 ? 'vacante con encaje alto' : 'vacantes con encaje alto' }}</span>
            </div>
            <div class="mi-cv-cifra">
                <span class="mi-cv-cifra-valor tabular">{{ $niveles['medio'] }}</span>
                <span class="mi-cv-cifra-texto">{{ $niveles['medio'] === 1 ? 'vacante con encaje medio' : 'vacantes con encaje medio' }}</span>
            </div>
            <div class="mi-cv-resumen-accion">
                <x-ui.button size="sm" variant="ia" :href="route('postulante.vacantes').'?ordenar=compatibles'" wire:navigate>Ver vacantes por encaje</x-ui.button>
            </div>
            {{-- Los mismos umbrales que Encaje::nivelDe(). --}}
            <p class="mi-cv-resumen-nota">Encaje alto: 70 % o más de lo que pide la vacante · medio: de 40 % a 69 % · por debajo, te decimos qué requisitos sí cumples. Solo cuentan las vacantes abiertas.</p>
        </section>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="grid gap-6">
            {{-- Lo que la IA encontró: primero lo que tiene años acreditados (barra relativa a la mayor), luego lo que solo menciona. --}}
            <x-ui.card elev="sm" class="!bg-white">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="m-0 text-16">Lo que la IA encontró en tu CV</h2>
                    @if ($competencias->isNotEmpty())
                        <x-ui.ia-sello />
                    @endif
                </div>
                @if (! $cv)
                    <p class="m-0 text-14 text-neutral-800">Sube tu CV y la IA identificará tus competencias y tu experiencia. Con él verás dónde encajas y postularás en un clic.</p>
                @elseif ($esperando)
                    <p class="m-0 text-14 text-neutral-800" role="status">La IA está leyendo tu CV… En unos segundos verás aquí tus competencias.</p>
                @elseif ($competencias->isEmpty())
                    <p class="m-0 text-14 text-neutral-800">La IA no identificó competencias en tu CV. Prueba con un archivo que mencione tus herramientas y tecnologías con un ejemplo de cómo las usaste.</p>
                @else
                    <p class="m-0 text-13 text-neutral-700">Es lo que las empresas ven y con lo que se calcula tu encaje. Pulsa una competencia para ver en qué parte de tu CV la encontró.</p>

                    @if ($conAnios->isNotEmpty())
                        <h3 class="mi-cv-subtitulo">Con experiencia acreditada</h3>
                        <p class="m-0 text-13 text-neutral-700">Los años salen de tu CV: lo que dura cada puesto donde usaste la competencia (sumando los puestos) o lo que escribes junto a ella, como «2 años y medio»; se toma lo mayor.</p>
                        <ul class="m-0 grid list-none gap-1 p-0">
                            @foreach ($conAnios as $competencia)
                                @php($anios = (float) $competencia->pivot->anios)
                                <li wire:key="comp-{{ $competencia->id }}">
                                    <details class="mi-cv-competencia">
                                        <summary>
                                            <span class="mi-cv-competencia-nombre">{{ $competencia->nombre }}</span>
                                            <span class="barra-encaje mi-cv-barra" aria-hidden="true"><span style="background: var(--color-ia-500); width: {{ round($anios / $maxAnios * 100) }}%"></span></span>
                                            <span class="mi-cv-competencia-anios tabular">{{ \Illuminate\Support\Number::format($anios, maxPrecision: 1, locale: 'es') }} {{ $anios === 1.0 ? 'año' : 'años' }}</span>
                                            <x-ui.icon name="caret-down" :size="14" class="mi-cv-caret" />
                                        </summary>
                                        @if ($competencia->pivot->evidencia)
                                            <p class="mi-cv-evidencia">«{{ $competencia->pivot->evidencia }}»</p>
                                        @endif
                                    </details>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($sinAnios->isNotEmpty())
                        <h3 class="mi-cv-subtitulo">También aparece en tu CV</h3>
                        <ul class="m-0 grid list-none gap-1 p-0 sm:grid-cols-2">
                            @foreach ($sinAnios as $competencia)
                                <li wire:key="comp-{{ $competencia->id }}">
                                    <details class="mi-cv-competencia">
                                        <summary>
                                            <span class="mi-cv-competencia-nombre">{{ $competencia->nombre }}</span>
                                            <x-ui.icon name="caret-down" :size="14" class="mi-cv-caret" />
                                        </summary>
                                        @if ($competencia->pivot->evidencia)
                                            <p class="mi-cv-evidencia">«{{ $competencia->pivot->evidencia }}»</p>
                                        @endif
                                    </details>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </x-ui.card>

            @if ($listo)
                {{-- Qué le abriría más puertas: lo que más se repite entre lo que le falta en las vacantes donde ya encaja en parte. --}}
                <x-ui.card elev="sm" class="!bg-white">
                    <h2 class="m-0 text-16">Para abrir más puertas</h2>
                    @if ($brechas !== [])
                        <p class="m-0 text-13 text-neutral-700">Se piden en varias vacantes donde ya encajas en parte y no aparecen en tu CV. Si las tienes, menciónalas con un ejemplo concreto y vuelve a subirlo; si no, son buenas candidatas para aprender.</p>
                        <ol class="m-0 grid list-none gap-2 p-0">
                            @foreach ($brechas as $brecha)
                                <li class="mi-cv-brecha">
                                    <span class="mi-cv-brecha-num tabular" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <span class="mi-cv-competencia-nombre">{{ $brecha['competencia'] }}</span>
                                    <span class="barra-encaje mi-cv-barra" aria-hidden="true"><span style="width: {{ round($brecha['vacantes'] / $maxBrecha * 100) }}%"></span></span>
                                    <span class="mi-cv-competencia-anios tabular">{{ $brecha['vacantes'] }} vacantes</span>
                                </li>
                            @endforeach
                        </ol>
                    @else
                        <p class="m-0 text-14 text-neutral-800">Por ahora no hay una competencia que se repita entre las vacantes donde encajas en parte. Cuando haya más vacantes abiertas, aquí verás qué te conviene destacar.</p>
                    @endif
                </x-ui.card>
            @endif
        </div>

        {{-- En el celular, el currículo (subir o descargar) va primero: si no, quedaría tras la lista de competencias. --}}
        <div class="order-first grid gap-6 lg:order-none">
            <livewire:postulante.mi-curriculo />

            <x-ui.card elev="sm">
                <h2 class="m-0 text-16">Que te encuentren</h2>
                <p class="m-0 text-14 text-neutral-800">
                    @if ($buscable)
                        Las empresas pueden encontrar tu perfil, sin tu nombre, e invitarte a postular.
                    @else
                        Hoy las empresas no pueden encontrarte. Si lo activas, verán tu perfil sin tu nombre y podrán invitarte a postular.
                    @endif
                </p>
                <a href="{{ route('profile') }}" wire:navigate class="self-start text-13 underline">Cambiarlo en Mi perfil</a>
            </x-ui.card>

            <x-ui.card elev="sm">
                <h2 class="m-0 text-16">Tus datos</h2>
                <p class="m-0 text-14 text-neutral-800">Puedes descargar todo lo que guardamos de ti o eliminar tu cuenta con tus datos y tus CV.</p>
                <p class="m-0 flex flex-wrap gap-x-4 gap-y-1 text-13">
                    <a href="{{ route('postulante.mis-datos') }}" download class="underline">Descargar mis datos</a>
                    <a href="{{ route('profile') }}" wire:navigate class="text-neutral-700 underline hover:text-accent-700">Eliminar mi cuenta y mis datos</a>
                </p>
            </x-ui.card>
        </div>
    </div>
</div>
