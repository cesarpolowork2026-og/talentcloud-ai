# Prueba de carga (k6)

Mide la latencia, los errores y las peticiones por segundo de la aplicación desplegada y comprueba que la web escala
de 1 a 3 instancias y vuelve a bajar (plan de migración, sección 9.1, verificación 8).

## Qué hace `carga.js`

Navega como lo haría una persona, con pausas de 1 a 3 s entre páginas, y **solo lee**: no crea, mueve ni borra nada.

| Perfil | Parte | Recorrido |
| --- | --- | --- |
| Visitante | 50 % | Portada → Empleos → ficha de una vacante → Planes |
| Reclutador (5 cuentas de la demo) | 35 % | Inicio → Selección (ranking) → alterna un criterio → explicación del matching → tablero → Candidatos |
| Postulante (4 cuentas de la demo) | 15 % | Mis postulaciones → Vacantes → vacante con su encaje |

Cada usuario virtual inicia sesión como un navegador (la misma petición de Livewire del formulario) en su primera vuelta.
`setup()` no devuelve sesiones: k6 escribe lo que devuelve en el resumen JSON y serían cookies válidas en un archivo versionado.
«Alternar un criterio» es estado de la pantalla: no modifica la vacante.

Etapas: calentamiento (5 usuarios, 1 min) → normal (25, 3 min) → alta (60, 3 min) → pico (100, 2 min) → bajada (1 min).
Umbral de aprobación en la etapa normal: p95 < 1,5 s y menos de 1 % de errores. Las demás etapas se registran para
ver dónde se degrada (la web admite 3 instancias × 20 peticiones simultáneas).

## Cómo se ejecuta

La clave de la demo no se escribe nunca: se lee del secreto `demo-password` y se pasa como variable de entorno.

```bash
# Ensayo corto y gratis contra la app local (php artisan serve --port=8010)
BASE=http://127.0.0.1:8010 DEMO_PASSWORD=password ENSAYO=1 k6 run pruebas/carga/carga.js

# Contra la nube (~10 min), con informe HTML
DEMO_PASSWORD="$(gcloud secrets versions access latest --secret=demo-password --project=talentcloud-prod-2026)" \
K6_WEB_DASHBOARD=true K6_WEB_DASHBOARD_EXPORT=pruebas/carga/resultados/informe-AAAA-MM-DD.html \
k6 run --summary-export=pruebas/carga/resultados/resumen-AAAA-MM-DD.json pruebas/carga/carga.js
```

Costo: menos de PEN 1 por ejecución (CPU de Cloud Run solo mientras atiende, como mucho 3 instancias por 10 min).

## Resultados

En `resultados/`: la salida de k6 (`salida-*.txt`), el resumen en JSON, el informe HTML (ábrelo en el navegador) y
`horario.txt` (inicio y fin en UTC, para ubicar la prueba en los gráficos de monitoreo). El análisis va en
`resultados/ANALISIS.md`.
