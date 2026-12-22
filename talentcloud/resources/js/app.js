import './presentacion';
import './carga';
import './sesion';

document.addEventListener('alpine:init', () => {
    /**
     * Columna del Kanban con arrastrar y soltar (SortableJS).
     * Al soltar, el DOM se devuelve a su estado y se pide a Livewire que
     * guarde el movimiento: el servidor es la única fuente de verdad del
     * orden y el tablero se vuelve a pintar con lo guardado.
     */
    window.Alpine.data('columnaKanban', (habilitado) => ({
        async init() {
            if (! habilitado) {
                return;
            }

            // SortableJS (~45 KB) solo se descarga en el tablero editable, no en todas las páginas.
            const { default: Sortable } = await import('sortablejs');

            Sortable.create(this.$el, {
                group: 'kanban',
                animation: 150,
                // Las tarjetas fijas (postulación retirada por el candidato) no se arrastran.
                draggable: '[data-postulacion]:not([data-fija])',
                filter: 'button',
                preventOnFilter: false,
                ghostClass: 'kanban-fantasma',
                onEnd: (evento) => {
                    const id = Number(evento.item.dataset.postulacion);
                    const destino = evento.to.dataset.etapa;
                    const posicion = evento.newDraggableIndex;
                    const mismoLugar = evento.from === evento.to && evento.oldDraggableIndex === evento.newDraggableIndex;

                    evento.from.insertBefore(evento.item, evento.from.children[evento.oldIndex] ?? null);

                    if (! mismoLugar) {
                        this.$wire.mover(id, destino, posicion);
                    }
                },
            });
        },
    }));

    /**
     * Barra de desplazamiento horizontal también arriba de un contenido ancho (el tablero de Selección).
     * La de arriba es una copia: mide el ancho del contenido ($refs.tablero) y las dos se mueven juntas.
     * Solo aparece si el contenido no cabe; se vuelve a medir cuando cambia su tamaño o sus columnas.
     */
    window.Alpine.data('desplazamientoDoble', () => ({
        ancho: 0,
        desborda: false,

        init() {
            const tablero = this.$refs.tablero;
            const medir = () => {
                this.ancho = tablero.scrollWidth;
                this.desborda = tablero.scrollWidth > tablero.clientWidth + 1;
            };
            const tamanos = new ResizeObserver(medir);
            const observar = () => {
                tamanos.disconnect();
                tamanos.observe(tablero);
                [...tablero.children].forEach((hijo) => tamanos.observe(hijo));
            };

            observar();
            new MutationObserver(observar).observe(tablero, { childList: true });
        },

        sincronizar(origen, destino) {
            if (destino.scrollLeft !== origen.scrollLeft) {
                destino.scrollLeft = origen.scrollLeft;
            }
        },
    }));

    /**
     * Formulario con cambios sin guardar: se marca al escribir (o con `marcar()`), se limpia con el
     * evento de Livewire que confirma el guardado y, mientras tanto, avisa antes de dejar la página
     * (cerrar o recargar con el aviso del navegador; un enlace con wire:navigate, con una confirmación).
     */
    window.Alpine.data('cambiosSinGuardar', (eventoGuardado) => ({
        sinGuardar: false,
        init() {
            this.$wire.on(eventoGuardado, () => { this.sinGuardar = false; });
            this.alCerrar = (e) => {
                if (! this.sinGuardar) return;
                e.preventDefault();
                e.returnValue = '';
            };
            this.alNavegar = (e) => {
                if (this.sinGuardar && ! window.confirm('Tienes cambios sin guardar. ¿Salir sin guardarlos?')) e.preventDefault();
            };
            window.addEventListener('beforeunload', this.alCerrar);
            document.addEventListener('livewire:navigate', this.alNavegar);
        },
        destroy() {
            window.removeEventListener('beforeunload', this.alCerrar);
            document.removeEventListener('livewire:navigate', this.alNavegar);
        },
        marcar() { this.sinGuardar = true; },
    }));

    /**
     * Selector de competencias: etiquetas elegidas del catálogo (por nombre o sinónimo),
     * con «¿Quisiste decir…?» ante un error de tipeo y «Crear» para una que no existe.
     * El catálogo viene del servidor; la selección es la lista de nombres de la propiedad
     * de Livewire `modelo`, que el servidor vuelve a resolver contra el catálogo.
     */
    window.Alpine.data('selectorCompetencias', ({ catalogo, modelo, maximo = 20 }) => {
        const limpiar = (texto) => texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();
        const bigramas = (texto) => {
            const t = limpiar(texto).replace(/ /g, '');
            const pares = new Map();

            for (let i = 0; i < t.length - 1; i++) {
                const par = t.slice(i, i + 2);
                pares.set(par, (pares.get(par) ?? 0) + 1);
            }

            return pares;
        };
        // Coeficiente de Dice sobre pares de letras: tolera "postgre", "kubernets", "javscript".
        const parecido = (a, b) => {
            const x = bigramas(a);
            const y = bigramas(b);
            let comunes = 0;
            let total = 0;

            x.forEach((n, par) => { comunes += Math.min(n, y.get(par) ?? 0); total += n; });
            y.forEach((n) => { total += n; });

            return total === 0 ? 0 : (2 * comunes) / total;
        };
        // Un error de tipeo cambia letras, no palabras: «Gestión de redes sociales» no es «Gestión de almacenes»
        // aunque compartan «gestión de» y los pares «-ción». Cada palabra con contenido (sin «de», «y»…) debe
        // tener su pareja parecida en el otro nombre y viceversa; si cambia el número de palabras («postgre sql»
        // por «PostgreSQL»), solo vale el nombre entero casi igual.
        const VACIAS = ['de', 'del', 'la', 'el', 'los', 'las', 'y', 'e', 'en', 'para', 'con', 'a', 'o', 'u', 'por', 'al'];
        const palabras = (texto) => limpiar(texto).split(/[^a-z0-9+#]+/).filter((p) => p !== '' && ! VACIAS.includes(p));
        const palabraParecida = (a, b) => {
            if (a === b) {
                return 1;
            }

            return Math.min(a.length, b.length) < 4 || Math.abs(a.length - b.length) > 2 ? 0 : parecido(a, b);
        };
        const correccion = (clave, consulta) => {
            const entero = parecido(clave, consulta);
            const q = palabras(consulta);
            const k = palabras(clave);

            if (q.length === 0 || q.length !== k.length) {
                return entero >= 0.8 ? entero : 0;
            }

            const cubre = (xs, ys) => Math.min(...xs.map((x) => Math.max(...ys.map((y) => palabraParecida(x, y)))));
            const porPalabra = Math.min(cubre(q, k), cubre(k, q));

            return porPalabra >= 0.55 ? Math.max(porPalabra, entero) : 0;
        };
        const indice = catalogo.map((c) => ({ ...c, claves: [c.nombre, ...(c.sinonimos ?? [])].map(limpiar) }));
        // Lo mismo que Competencia::PALABRAS_DE_NIVEL: un nivel no es otra competencia, va en el detalle del requisito.
        const NIVELES = ['basico', 'basica', 'intermedio', 'intermedia', 'avanzado', 'avanzada', 'experto', 'experta', 'junior', 'senior', 'nivel'];
        const mencionaNivel = (texto) => limpiar(texto).split(/[^a-z0-9]+/).some((p) => NIVELES.includes(p));
        const PISTA_DE_NIVEL = ' El nivel no es otra competencia: después de guardar, indícalo en el detalle del requisito.';

        return {
            seleccion: [],
            texto: '',
            aviso: '',
            abierto: false,
            activa: -1,
            maximo,

            init() {
                this.seleccion = [...(this.$wire.get(modelo) ?? [])];
                // El servidor reinicia la lista al abrir el formulario de nuevo.
                this.$watch(() => this.$wire.get(modelo), (valor) => {
                    if (JSON.stringify(valor ?? []) !== JSON.stringify(this.seleccion)) {
                        this.seleccion = [...(valor ?? [])];
                    }
                });
            },

            sincronizar() {
                this.$wire.$set(modelo, [...this.seleccion], false);
            },

            get elegidas() {
                return new Set(this.seleccion.map(limpiar));
            },

            enCatalogo(nombre) {
                const clave = limpiar(nombre);

                return indice.find((c) => c.claves.includes(clave)) ?? null;
            },

            get opciones() {
                const consulta = limpiar(this.texto);

                if (consulta === '') {
                    return [];
                }

                const lista = [];
                const yaElegida = (c) => c.claves.some((k) => this.elegidas.has(k));

                for (const c of indice) {
                    if (yaElegida(c)) {
                        continue;
                    }

                    const empieza = c.claves.some((k) => k.startsWith(consulta));
                    const contiene = c.claves.some((k) => k.includes(consulta));

                    if (empieza || contiene) {
                        const porSinonimo = ! limpiar(c.nombre).includes(consulta);

                        lista.push({
                            tipo: 'catalogo',
                            nombre: c.nombre,
                            detalle: porSinonimo ? 'también «' + (c.sinonimos.find((s) => limpiar(s).includes(consulta)) ?? '') + '»' : c.categoria,
                            orden: empieza ? 0 : 1,
                        });
                    }
                }

                lista.sort((a, b) => a.orden - b.orden || a.nombre.localeCompare(b.nombre, 'es'));

                // Sin coincidencias directas: el nombre del catálogo más parecido.
                if (lista.length === 0 && consulta.length >= 3) {
                    const cercano = indice
                        .filter((c) => ! yaElegida(c))
                        .map((c) => ({ c, puntaje: Math.max(...c.claves.map((k) => correccion(k, consulta))) }))
                        .filter((p) => p.puntaje > 0)
                        .sort((a, b) => b.puntaje - a.puntaje)[0];

                    if (cercano) {
                        lista.push({ tipo: 'sugerida', nombre: cercano.c.nombre, detalle: '¿Quisiste decir esta?', orden: 0 });
                    }
                }

                // Lo escrito tal cual (nombre o sinónimo del catálogo) va primero: «Excel» no es «Excel avanzado».
                const exacta = this.enCatalogo(this.texto);
                const posicionExacta = exacta ? lista.findIndex((o) => o.nombre === exacta.nombre) : -1;

                if (posicionExacta > 0) {
                    lista.unshift(...lista.splice(posicionExacta, 1));
                }

                const recortada = lista.slice(0, 7);

                // «Crear» siempre cabe en la lista (antes, con muchas coincidencias, quedaba fuera).
                if (exacta === null && ! this.elegidas.has(consulta)) {
                    recortada.push({ tipo: 'nueva', nombre: this.texto.trim().replace(/\s+/g, ' '), detalle: 'Crear competencia nueva', orden: 2 });
                }

                return recortada;
            },

            /**
             * La opción que agregan Enter y la coma si no se eligió otra con las flechas (y la que se ve resaltada):
             * la coincidencia exacta; si no, la corrección de un error de tipeo; si no, crear lo escrito.
             * Nunca otra competencia que solo empieza igual: escribir «Ventas» no agrega «Ventas consultivas».
             */
            get resaltada() {
                const lista = this.opciones;

                if (this.activa >= 0 && this.activa < lista.length) {
                    return this.activa;
                }

                if (lista.length === 0) {
                    return -1;
                }

                const exacta = this.enCatalogo(this.texto);

                if (exacta !== null) {
                    return Math.max(0, lista.findIndex((o) => o.nombre === exacta.nombre));
                }

                const sugerida = lista.findIndex((o) => o.tipo === 'sugerida');

                if (sugerida >= 0) {
                    return sugerida;
                }

                const nueva = lista.findIndex((o) => o.tipo === 'nueva');

                return nueva >= 0 ? nueva : 0;
            },

            // Pegar «Excel, Inglés; Word» agrega tres: lo que está en el catálogo con su nombre, lo demás como nuevo.
            pegar(evento) {
                const texto = evento.clipboardData?.getData('text') ?? '';

                if (! /[,;\n]/.test(texto)) {
                    return;
                }

                evento.preventDefault();
                const cambiados = [];

                for (const parte of texto.split(/[,;\n]+/)) {
                    const nombre = parte.trim().replace(/\s+/g, ' ');

                    if (nombre === '' || this.lleno || this.elegidas.has(limpiar(nombre))) {
                        continue;
                    }

                    const delCatalogo = this.enCatalogo(nombre);

                    if (delCatalogo !== null && this.elegidas.has(limpiar(delCatalogo.nombre))) {
                        continue;
                    }

                    this.seleccion.push(delCatalogo?.nombre ?? nombre.slice(0, 120));

                    if (delCatalogo !== null && limpiar(nombre) !== limpiar(delCatalogo.nombre)) {
                        cambiados.push({ escrito: nombre, nombre: delCatalogo.nombre });
                    }
                }

                this.aviso = cambiados.length === 0 ? ''
                    : 'Con su nombre del catálogo: ' + cambiados.map((c) => '«' + c.escrito + '» como «' + c.nombre + '»').join(', ') + '.'
                        + (cambiados.some((c) => mencionaNivel(c.escrito)) ? PISTA_DE_NIVEL : '');
                this.sincronizar();
                this.texto = '';
                this.activa = -1;
                this.abierto = false;
            },

            get lleno() {
                return this.seleccion.length >= this.maximo;
            },

            esNueva(nombre) {
                return this.enCatalogo(nombre) === null;
            },

            // «Excel avanzado» → «Excel»: con qué nombre quedó lo escrito (vacío si se escribió el nombre o se creó).
            avisoDeNombre(escrito, opcion) {
                escrito = escrito.trim().replace(/\s+/g, ' ');

                if (opcion.tipo === 'nueva' || escrito === '' || limpiar(escrito) === limpiar(opcion.nombre)) {
                    return '';
                }

                const porSinonimo = this.enCatalogo(escrito)?.nombre === opcion.nombre;

                if (! porSinonimo && opcion.tipo !== 'sugerida') {
                    return '';
                }

                return '«' + escrito + '» se agregó como «' + opcion.nombre + '»'
                    + (porSinonimo ? ', su nombre en el catálogo.' : ' (parecía un error de tipeo; quítala con × si no era esa).')
                    + (mencionaNivel(escrito) ? PISTA_DE_NIVEL : '');
            },

            // Mientras se escribe: lo escrito ya está en la lista, quizá con otro nombre (Enter no haría nada).
            get yaIncluida() {
                const escrito = this.texto.trim().replace(/\s+/g, ' ');
                const delCatalogo = escrito === '' ? null : this.enCatalogo(escrito);
                const nombre = delCatalogo?.nombre ?? escrito;

                if (escrito === '' || ! this.elegidas.has(limpiar(nombre))) {
                    return '';
                }

                return limpiar(escrito) === limpiar(nombre)
                    ? '«' + nombre + '» ya está en la lista.'
                    : '«' + escrito + '» es «' + nombre + '» en el catálogo, y ya está en la lista.' + (mencionaNivel(escrito) ? PISTA_DE_NIVEL : '');
            },

            agregar(opcion) {
                if (! opcion || this.lleno || this.elegidas.has(limpiar(opcion.nombre))) {
                    this.texto = '';
                    return;
                }

                this.aviso = this.avisoDeNombre(this.texto, opcion);

                this.seleccion.push(opcion.nombre);
                this.sincronizar();
                this.texto = '';
                this.activa = -1;
                this.abierto = false;
            },

            quitar(indiceDeLaEtiqueta) {
                this.seleccion.splice(indiceDeLaEtiqueta, 1);
                this.sincronizar();
                this.$refs.campo.focus();
            },

            // Enter o coma: la opción resaltada o, si no hay, la mejor coincidencia.
            confirmar() {
                const lista = this.opciones;

                if (lista.length === 0) {
                    return;
                }

                this.agregar(lista[this.resaltada]);
            },

            mover(paso) {
                const total = this.opciones.length;

                if (total === 0) {
                    return;
                }

                this.abierto = true;
                this.activa = (this.resaltada + paso + total) % total;
            },

            retroceso() {
                if (this.texto === '' && this.seleccion.length > 0) {
                    this.seleccion.pop();
                    this.sincronizar();
                }
            },
        };
    });

    /**
     * Buscador con resultados del servidor: para elegir una vacante o una postulación entre miles sin
     * enviar todas al navegador. Cada vez que se escribe (con una pausa) llama a un método del
     * componente de Livewire que devuelve hasta 20 coincidencias [{ id, etiqueta, detalle }].
     * `modelo`: propiedad de Livewire que guarda el id elegido (opcional). Al elegir lanza el
     * evento `elegido` con { id, etiqueta }; con `vacio` se puede volver a «ninguna».
     */
    window.Alpine.data('buscadorRemoto', ({ metodo, modelo = null, vacio = null }) => ({
        texto: '',
        elegida: '',
        opciones: [],
        abierto: false,
        activa: -1,
        cargando: false,
        pedido: 0,
        pausa: null,

        init() {
            // Elección inicial: la etiqueta que el servidor pintó al cargar.
            this.texto = this.elegida = this.$el.dataset.etiqueta ?? '';

            // El servidor puede vaciar la elección (por ejemplo, al reiniciar un formulario).
            if (modelo) {
                this.$watch(() => this.$wire.get(modelo), (valor) => {
                    if ((valor === '' || valor === null) && this.elegida !== '') {
                        this.elegida = '';
                        this.texto = '';
                    }
                });
            }
        },

        escribir() {
            this.abierto = true;
            this.activa = -1;
            clearTimeout(this.pausa);
            this.pausa = setTimeout(() => this.buscar(), 250);
        },

        abrir() {
            // Foco y clic llegan juntos al entrar con el puntero: una sola petición.
            if (this.abierto && this.cargando) {
                return;
            }

            this.abierto = true;
            // Siempre se vuelve a pedir la lista: una anterior, filtrada por un texto que no se llegó a elegir,
            // ya no traería la opción «ninguna» (p. ej. «Todas las vacantes»).
            this.buscar();
        },

        cerrar() {
            if (! this.abierto) {
                return;
            }

            this.abierto = false;
            // Lo escrito y no elegido se descarta: el campo vuelve a mostrar la elección vigente.
            this.texto = this.elegida;
        },

        async buscar() {
            const numero = ++this.pedido;
            this.cargando = true;

            // Con la etiqueta ya elegida en el campo se muestran las sugerencias iniciales, no un filtro por ella.
            const consulta = this.texto === this.elegida ? '' : this.texto;
            let resultado = [];

            try {
                resultado = await this.$wire.call(metodo, consulta);
            } catch (error) {
                // Una petición fallida (red, sesión caducada) no debe dejar el buscador en «Buscando…» para siempre.
                resultado = [];
            }

            if (numero === this.pedido) {
                this.opciones = vacio !== null && consulta === '' ? [{ id: '', etiqueta: vacio, detalle: null }, ...resultado] : resultado;
                this.cargando = false;
            }
        },

        elegir(opcion) {
            if (! opcion) {
                return;
            }

            this.elegida = opcion.id === '' ? '' : opcion.etiqueta;
            this.texto = this.elegida;
            this.abierto = false;

            if (modelo) {
                this.$wire.$set(modelo, String(opcion.id));
            }

            this.$dispatch('elegido', { id: opcion.id, etiqueta: opcion.etiqueta });
        },

        mover(paso) {
            const total = this.opciones.length;

            if (total === 0) {
                return;
            }

            this.abierto = true;
            this.activa = (this.activa + paso + total) % total;
        },

        confirmar() {
            this.elegir(this.opciones[this.activa >= 0 ? this.activa : 0]);
        },
    }));
});
