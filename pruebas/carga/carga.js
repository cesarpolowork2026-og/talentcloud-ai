// Prueba de carga de TalentCloud AI con k6 (plan de migración, sección 9.1).
//
// Solo lectura: navega como visitante, reclutador y postulante, y en Selección alterna un criterio (estado de la
// pantalla, no cambia la vacante). No crea, mueve ni borra nada.
//
// Uso (la clave de la demo nunca va escrita: se pasa por variable de entorno):
//   DEMO_PASSWORD=… k6 run pruebas/carga/carga.js                       # contra la nube, ~10 min
//   BASE=http://127.0.0.1:8010 DEMO_PASSWORD=password ENSAYO=1 k6 run …  # ensayo corto en local
import http from 'k6/http';
import { check, sleep, fail } from 'k6';
import exec from 'k6/execution';

const BASE = (__ENV.BASE || 'https://nube.talentcloudia.online').replace(/\/$/, '');
const CLAVE = __ENV.DEMO_PASSWORD;
const ENSAYO = __ENV.ENSAYO === '1';

const RECLUTADORES = ['marta@nimbus.com', 'diego@nimbus.com', 'rocio@brioretail.pe', 'jorge@rutasur.pe', 'patricia@nunasalud.pe'];
const POSTULANTES = ['marco@correo.com', 'karen.espinoza@correo.com', 'kevin.morales@correo.com', 'mariana.alarcon@correo.com'];

// Etapas (minutos acumulados): calentamiento 0–1, normal 1–4, alta 4–7, pico 7–9, bajada 9–10.
const ETAPAS = ENSAYO
  ? [{ duration: '15s', target: 1 }, { duration: '15s', target: 2 }]
  : [
      { duration: '1m', target: 5 },   // calentamiento
      { duration: '1m', target: 25 }, { duration: '2m', target: 25 },   // normal
      { duration: '1m', target: 60 }, { duration: '2m', target: 60 },   // alta
      { duration: '1m', target: 100 }, { duration: '1m', target: 100 }, // pico
      { duration: '1m', target: 0 },   // bajada
    ];

// Reparte cada etapa entre los tres perfiles (50 % visitantes, 35 % reclutadores, 15 % postulantes).
const reparto = (parte) => ETAPAS.map((e) => ({ duration: e.duration, target: Math.max(e.target > 0 ? 1 : 0, Math.round(e.target * parte)) }));
const escenario = (funcion, parte) => ({ executor: 'ramping-vus', exec: funcion, startVUs: 0, stages: reparto(parte), gracefulRampDown: '20s' });

const umbralesPorEtapa = {};
for (const etapa of ['calentamiento', 'normal', 'alta', 'pico']) {
  umbralesPorEtapa[`http_req_duration{etapa:${etapa}}`] = etapa === 'normal' ? ['p(95)<1500'] : ['p(95)<100000'];
  umbralesPorEtapa[`http_req_failed{etapa:${etapa}}`] = etapa === 'normal' ? ['rate<0.01'] : ['rate<1.01'];
}

export const options = {
  scenarios: {
    visitantes: escenario('visitante', 0.5),
    reclutadores: escenario('reclutador', 0.35),
    postulantes: escenario('postulante', 0.15),
  },
  // Los umbrales de «normal» son los de aprobación; los demás solo hacen que la etapa salga en el resumen.
  thresholds: { http_req_failed: ['rate<0.05'], checks: ['rate>0.95'], ...umbralesPorEtapa },
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
  setupTimeout: '120s',
  // Como un navegador: cada usuario virtual conserva sus cookies (y su sesión) de una vuelta a la siguiente.
  noCookiesReset: true,
};

function etapaActual() {
  if (ENSAYO) return 'normal';
  const min = exec.instance.currentTestRunDuration / 60000;
  if (min < 1) return 'calentamiento';
  if (min < 4) return 'normal';
  if (min < 7) return 'alta';
  if (min < 9) return 'pico';
  return 'bajada';
}

function desescapar(texto) {
  return texto.replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
}

/** Snapshot de Livewire del componente cuyo nombre contiene `nombre`, y el token CSRF de la página. */
function componente(html, nombre) {
  const token = (html.match(/name="csrf-token" content="([^"]+)"/) || [])[1];
  for (const m of html.matchAll(/wire:snapshot="([^"]+)"/g)) {
    const snapshot = desescapar(m[1]);
    if (JSON.parse(snapshot).memo.name.includes(nombre)) return { token, snapshot };
  }
  return null;
}

function livewire(c, updates, metodo, params, nombre) {
  return http.post(`${BASE}/livewire/update`, JSON.stringify({ _token: c.token, components: [{ snapshot: c.snapshot, updates, calls: [{ path: '', method: metodo, params }] }] }), {
    headers: { 'Content-Type': 'application/json', 'X-Livewire': 'true', Accept: 'application/json' },
    tags: { name: nombre, etapa: etapaActual() },
  });
}

function pagina(ruta, nombre) {
  const r = http.get(`${BASE}${ruta}`, { tags: { name: nombre, etapa: etapaActual() } });
  check(r, { [`${nombre}: 200`]: (x) => x.status === 200, [`${nombre}: sin volver al login`]: (x) => !x.url.includes('/login') });
  return r;
}

function iniciarSesion(correo) {
  const jar = http.cookieJar();
  jar.clear(BASE);
  const login = http.get(`${BASE}/login`, { tags: { name: 'login' } });
  const c = componente(login.body, 'login');
  if (!c) fail('sin formulario de login');
  const r = livewire(c, { 'form.email': correo, 'form.password': CLAVE }, 'login', [], 'login (envío)');
  if (r.status !== 200 || !r.body.includes('redirect')) fail(`no entró ${correo}: ${r.status}`);
  const cookies = jar.cookiesForURL(BASE);
  return Object.fromEntries(Object.entries(cookies).map(([k, v]) => [k, v[0]]));
}

// setup() no devuelve sesiones: k6 escribe lo que devuelve en el resumen (--summary-export) y serían cookies válidas.
export function setup() {
  if (!CLAVE) fail('falta DEMO_PASSWORD');
  iniciarSesion(RECLUTADORES[0]); // comprueba antes de empezar que la clave y el formulario funcionan
  http.cookieJar().clear(BASE);
  const empleos = http.get(`${BASE}/empleos`).body;
  const vacantes = [...new Set([...empleos.matchAll(/\/empleos\/(\d+)/g)].map((m) => m[1]))];
  if (vacantes.length === 0) fail('la bolsa pública no tiene vacantes');
  return { vacantes };
}

// Cada usuario virtual entra una vez (en su primera vuelta) y conserva la sesión en su propio almacén de cookies.
let conSesion = false;
function usarSesion(correo) {
  if (!conSesion) { iniciarSesion(correo); conSesion = true; }
}

const pausa = () => sleep(1 + Math.random() * 2);
const alAzar = (lista) => lista[Math.floor(Math.random() * lista.length)];

export function visitante(datos) {
  pagina('/', 'Portada'); pausa();
  pagina('/empleos', 'Empleos'); pausa();
  pagina(`/empleos/${alAzar(datos.vacantes)}`, 'Ficha de vacante'); pausa();
  pagina('/planes', 'Planes'); pausa();
}

export function reclutador(datos) {
  usarSesion(RECLUTADORES[exec.vu.idInTest % RECLUTADORES.length]);
  pagina('/dashboard', 'Inicio'); pausa();
  const ranking = pagina('/seleccion?vista=ranking', 'Selección (ranking)');
  const central = componente(ranking.body, 'seleccion.central');
  const criterio = (ranking.body.match(/alternarCriterio\((\d+)\)/) || [])[1];
  if (central && criterio) {
    pausa();
    const r = livewire(central, {}, 'alternarCriterio', [Number(criterio)], 'Selección (alternar criterio)');
    check(r, { 'alternar criterio: 200': (x) => x.status === 200 });
  }
  pausa();
  const matching = (ranking.body.match(/\/matching\/(\d+)/) || [])[1];
  if (matching) { pagina(`/matching/${matching}`, 'Explicación del matching'); pausa(); }
  pagina('/seleccion', 'Selección (tablero)'); pausa();
  pagina('/candidatos', 'Candidatos'); pausa();
}

export function postulante(datos) {
  usarSesion(POSTULANTES[exec.vu.idInTest % POSTULANTES.length]);
  pagina('/postulante/postulaciones', 'Mis postulaciones'); pausa();
  const vacantes = pagina('/postulante/vacantes', 'Vacantes del postulante');
  const id = (vacantes.body.match(/\/postulante\/vacantes\/(\d+)/) || [])[1];
  pausa();
  if (id) { pagina(`/postulante/vacantes/${id}`, 'Vacante con su encaje'); pausa(); }
}
