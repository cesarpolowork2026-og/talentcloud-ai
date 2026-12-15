/*
 * Página de presentación (/): carrusel de pantallas y maquetas escaladas.
 */
document.addEventListener('alpine:init', () => {
    /**
     * Barra superior de las páginas públicas al desplazarse:
     * - en cuanto la página baja, la barra lleva sombra (su alto no cambia: el contenido no salta);
     * - al bajar se esconde para dejar lugar al contenido y al subir reaparece;
     * - una línea fina en su borde inferior muestra cuánto se ha leído de la página.
     * Nunca se esconde arriba de todo, con el menú abierto ni con el foco dentro (teclado).
     */
    window.Alpine.data('barraPublica', () => ({
        menu: false,
        desplazada: false,
        oculta: false,
        progreso: 0,
        ultimoY: 0,
        pendiente: false,

        init() {
            this.ultimoY = window.scrollY;
            this.medir();
            window.addEventListener('scroll', () => {
                if (this.pendiente) {
                    return;
                }
                this.pendiente = true;
                requestAnimationFrame(() => {
                    this.pendiente = false;
                    this.medir();
                });
            }, { passive: true });
        },

        medir() {
            const y = Math.max(window.scrollY, 0);
            const recorrido = document.documentElement.scrollHeight - window.innerHeight;

            this.desplazada = y > 8;
            this.progreso = recorrido > 0 ? Math.min(y / recorrido, 1) : 0;

            // La dirección se decide con el recorrido acumulado, no con cada evento: así un
            // pequeño rebote del trackpad no la hace aparecer y desaparecer.
            const delta = y - this.ultimoY;
            if (this.menu || this.$el.contains(document.activeElement) || y < 160) {
                this.oculta = false;
                this.ultimoY = y;
            } else if (delta > 40) {
                this.oculta = true;
                this.ultimoY = y;
            } else if (delta < -24) {
                this.oculta = false;
                this.ultimoY = y;
            } else if ((delta > 0 && ! this.oculta) || (delta < 0 && this.oculta)) {
                // Sigue en la misma dirección: acumula.
            } else {
                this.ultimoY = y;
            }
        },
    }));

    const reducirMovimiento = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /**
     * Carrusel accesible: avanza solo cada `intervalo` ms salvo con "reducir
     * movimiento"; se detiene mientras el puntero o el foco están dentro y
     * tiene botón de pausa (WCAG 2.2.2).
     */
    window.Alpine.data('carruselPresentacion', (total, intervalo = 7000) => ({
        actual: 0,
        total,
        reproduciendo: ! reducirMovimiento(),
        temporizador: null,

        init() {
            this.programar();
            document.addEventListener('visibilitychange', () => (document.hidden ? this.detener() : this.programar()));
        },

        // Solo lo llaman las flechas y los puntos: quien navega a mano detiene el avance automático para siempre.
        ir(indice) {
            this.actual = (indice + this.total) % this.total;
            this.reproduciendo = false;
            this.programar();
        },

        siguiente() {
            this.ir(this.actual + 1);
        },

        anterior() {
            this.ir(this.actual - 1);
        },

        programar() {
            this.detener();

            if (this.reproduciendo) {
                this.temporizador = setInterval(() => {
                    this.actual = (this.actual + 1) % this.total;
                }, intervalo);
            }
        },

        detener() {
            clearInterval(this.temporizador);
        },

        destroy() {
            this.detener();
        },
    }));

    /**
     * Maqueta dibujada a un tamaño fijo y escalada al ancho disponible, para
     * que se vea igual en cualquier pantalla. El contenedor reserva el alto con
     * aspect-ratio, así la página no salta antes de que cargue el script.
     */
    window.Alpine.data('maquetaEscalada', (ancho, alto) => ({
        escala: 1,

        init() {
            const medir = () => {
                this.escala = Math.min(1, this.$el.clientWidth / ancho);
            };

            medir();
            this.observador = new ResizeObserver(medir);
            this.observador.observe(this.$el);
        },

        get estiloMaqueta() {
            return `width: ${ancho}px; height: ${alto}px; transform: scale(${this.escala}); transform-origin: top left`;
        },

        destroy() {
            this.observador?.disconnect();
        },
    }));
});
