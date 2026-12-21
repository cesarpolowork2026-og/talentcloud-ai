# Prueba de carga del 21-12-2026

Contra https://nube.talentcloudia.online, lanzada desde Lima (k6 v2.4.0), de 05:02:38 a 05:12:56 UTC. Script y
procedimiento en `../README.md`; archivos de esta ejecución: `salida-2026-12-21.txt`, `resumen-2026-12-21.json`
(sin las cookies de sesión que k6 guarda por defecto) e `informe-2026-12-21.html`.

## Resultado

| Etapa | Usuarios simultáneos | Peticiones | Errores | Mediana | p95 | p99 |
| --- | --- | --- | --- | --- | --- | --- |
| Calentamiento | 5 | 45 | 0 % | 160 ms | 337 ms | 343 ms |
| Normal | 25 | 1 821 | 0 % | 149 ms | **192 ms** | 266 ms |
| Alta | 60 | 4 354 | 0 % | 167 ms | 290 ms | 494 ms |
| Pico | 100 | 4 763 | 0 % | 180 ms | 407 ms | 816 ms |
| **Total** | — | **12 801** | **0 %** | 168 ms | 310 ms | 589 ms |

- **Aprobada:** en la etapa normal el p95 fue de 192 ms (umbral: 1,5 s) y no hubo errores (umbral: < 1 %).
- Las 24 824 comprobaciones pasaron (cada página respondió 200 y ninguna sesión volvió al login).
- La latencia medida incluye la red Lima–Santiago (~50 ms de ida y vuelta). La máxima (6,3 s) fue una sola petición
  mientras arrancaba una instancia nueva.

## Lo que mostró el monitoreo (Cloud Monitoring, por minuto)

![Carga aplicada y respuesta de la nube](monitoreo-2026-12-21.png)

`monitoreo-2026-12-21.png`: usuarios simultáneos de k6, instancias de la web, CPU de Cloud SQL y latencia p95 en el
servidor, con el mismo eje de tiempo (datos de la API de Cloud Monitoring, agregados por minuto). El máximo de
latencia (296 ms a las 05:03) corresponde a los inicios de sesión del arranque de la prueba, no al pico.

| Hora (UTC) | Etapa | Instancias de la web | CPU de Cloud SQL | Latencia p95 en el servidor |
| --- | --- | --- | --- | --- |
| 05:00 | antes | 1 | 8 % | 88 ms |
| 05:05 | normal | 1 | 20 % | 105 ms |
| 05:08 | alta | 1 | 52 % | 130 ms |
| 05:10 | alta | 1 | 76 % | 186 ms |
| 05:11–05:12 | pico | **3** | **92–100 %** | 187 ms |
| 05:14 | después | 3 (ociosas) | 27 % | 96 ms |
| 05:15–05:27 | después | 3 (ociosas) | 8 % | ~90 ms |
| 05:28–05:29 | después | **3 → 2 → 1** | 8 % | ~90 ms |

## Conclusiones

1. **La web escala sola y sobra capacidad:** una instancia (1 vCPU, hasta 20 peticiones simultáneas) atendió hasta
   60 usuarios; con 100 usuarios Cloud Run levantó la 2.ª y la 3.ª. Las instancias ociosas se quedaron ~15 minutos
   y Cloud Run las retiró solo (05:28–05:29) y no cobran CPU mientras no atienden (`cpu-throttling`).
2. **El cuello de botella es la base de datos:** con 100 usuarios la CPU de Cloud SQL (1 vCPU) llegó al 100 % y
   volvió al 8 % dos minutos después de terminar. Aun así, no hubo errores y el p95 se mantuvo por debajo de 0,5 s.
3. **Qué cambiar si la carga real crece** (no hace falta para la demo):
   - sacar las sesiones y la caché de PostgreSQL (hoy `SESSION_DRIVER` y `CACHE_STORE` son `database`: cada página
     escribe la sesión en la base) a Memorystore (Redis), o a cookies cifradas para las sesiones;
   - subir Cloud SQL a 2 vCPU (`SQL_TIPO=db-custom-2-7680`), con el doble de costo fijo;
   - réplica de lectura solo si las consultas de lectura dominan después de lo anterior.
4. **Capacidad estimada con la configuración actual:** unas 60 personas navegando a la vez sin degradación, y 100
   con la base al límite. Para el uso previsto (empresas pequeñas, demostración) es suficiente.
