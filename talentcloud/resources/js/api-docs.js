// Página /api/docs: Swagger UI empaquetado con Vite (sin CDN). Muestra la especificación elegida en el selector.
import SwaggerUI from 'swagger-ui-dist/swagger-ui-es-bundle.js';
import 'swagger-ui-dist/swagger-ui.css';

const selector = document.getElementById('especificacion');
const nota = document.getElementById('nota-especificacion');

function mostrar() {
    const opcion = selector.selectedOptions[0];
    nota.textContent = opcion.dataset.nota;

    SwaggerUI({
        dom_id: '#swagger',
        url: opcion.value,
        // Sin validador externo: Swagger UI enviaría la especificación a validator.swagger.io.
        validatorUrl: null,
        // Solo la API pública (GET) se puede probar; los microservicios son internos y exigen su clave.
        supportedSubmitMethods: opcion.dataset.probar === '1' ? ['get'] : [],
        defaultModelsExpandDepth: 0,
        docExpansion: 'list',
    });

    const url = new URL(window.location.href);
    url.searchParams.set('api', opcion.dataset.clave);
    window.history.replaceState(null, '', url);
}

selector.addEventListener('change', mostrar);
mostrar();
