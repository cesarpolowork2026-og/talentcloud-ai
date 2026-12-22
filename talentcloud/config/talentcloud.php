<?php

return [

    /*
    | CVs de los candidatos (datos personales): disco privado y límites.
    */
    'cvs' => [
        'disco' => env('CV_DISK', 'cvs'),
        'max_kb' => (int) env('CV_MAX_KB', 5120),
        'mimes' => ['pdf', 'docx'],
    ],

    /*
    | Fotos de perfil (datos personales): el mismo disco privado de los CV salvo que se indique otro. Se guardan
    | recortadas a un cuadrado de `lado` px y vueltas a codificar (sin metadatos como la ubicación GPS).
    */
    'fotos' => [
        'disco' => env('FOTOS_DISK', env('CV_DISK', 'cvs')),
        'max_kb' => (int) env('FOTOS_MAX_KB', 4096),
        'lado' => 256,
    ],

    /*
    | Servicio de IA (talentcloud-ai, FastAPI). Deshabilitado, los CV se
    | procesan igual (texto extraído) y el matching usa el motor "fake".
    */
    'ia' => [
        'habilitada' => (bool) env('IA_HABILITADA', false),
        // Microservicio de análisis (talentcloud-ai): lee el CV y genera embeddings.
        'url' => env('IA_URL', 'http://127.0.0.1:8001'),
        'api_key' => env('IA_API_KEY'),
        // Microservicio de matching (talentcloud-matching): califica cada requisito; llama al de análisis.
        'matching_url' => env('IA_MATCHING_URL', 'http://127.0.0.1:8002'),
        'matching_api_key' => env('IA_MATCHING_API_KEY'),
        'timeout' => (int) env('IA_TIMEOUT', 30),
        'reintentos' => (int) env('IA_REINTENTOS', 2),
    ],

    /*
    | Motor de matching: "fake" (reglas y palabras clave, sin IA) o "http"
    | (servicio de IA, a partir del día 15 del plan).
    */
    'matching' => [
        'motor' => env('MATCHING_ENGINE', 'fake'),
        // Tras una caída del servicio, cuántos segundos se va directo al análisis básico sin volver a llamarlo
        // (MotorConRespaldo): una tanda de encajes o un recálculo no espera la conexión fallida una vez por elemento.
        'pausa_tras_caida' => (int) env('MATCHING_PAUSA_TRAS_CAIDA', 60),
    ],

    /*
    | Microservicio de documentos (talentcloud-documentos): PDF o DOCX → texto.
    | Si está apagado o no responde, el CV se lee con el lector local
    | (App\Services\Cvs\Extraccion), que da el mismo texto.
    */
    'documentos' => [
        'habilitado' => (bool) env('DOCUMENTOS_HABILITADO', false),
        'url' => env('DOCUMENTOS_URL', 'http://127.0.0.1:8003'),
        'api_key' => env('DOCUMENTOS_API_KEY'),
        // Respaldo del mismo servicio en otra plataforma (en la nube: el principal en AWS Lambda y el respaldo en
        // Cloud Run). Si el principal no responde se prueba este, y si tampoco, el lector local.
        'url_respaldo' => env('DOCUMENTOS_URL_RESPALDO'),
        'api_key_respaldo' => env('DOCUMENTOS_RESPALDO_API_KEY'),
        'timeout' => (int) env('DOCUMENTOS_TIMEOUT', 30),
    ],

    /*
    | Dashboard: el ahorro de tiempo que se muestra es un cálculo con este supuesto
    | (minutos que lleva leer y comparar un CV con los requisitos), visible en la
    | pantalla y ajustable por despliegue.
    */
    'dashboard' => [
        // Segundos que se guardan las cifras agregadas (postulantes, embudo) por empresa; 0 = sin caché.
        'cache_segundos' => (int) env('DASHBOARD_CACHE_SEGUNDOS', 60),
    ],

    'demo' => [
        // Multiplica el volumen de postulaciones de VolumenDeDemostracionSeeder (1 = completo; 0.05 = prueba rápida).
        'escala_de_volumen' => (float) env('DEMO_ESCALA_DE_VOLUMEN', 1),
        // Contraseña de todas las cuentas de DemoSeeder. En local, «password» (README); en la nube sale del secreto
        // demo-password: el repositorio y la URL son públicos.
        'contrasena' => (string) env('DEMO_PASSWORD', 'password'),
    ],

    'ahorro' => [
        'minutos_por_cv' => (int) env('AHORRO_MINUTOS_POR_CV', 6),
    ],

    /*
    | Avisos al postulante sobre el estado de su postulación: se envían con
    | esta demora y solo si el estado sigue igual al enviarse (un arrastre
    | accidental en el Kanban, deshecho a tiempo, no llega a avisarse).
    */
    'avisos' => [
        'demora_minutos' => (int) env('AVISOS_DEMORA_MINUTOS', 10),
    ],

    /*
    | Conservación de candidatos que una empresa registró sin cuenta (Ley 29733:
    | el plazo se informa en la política de privacidad). Pasados estos meses sin
    | actividad (ni postulaciones ni cambios en sus procesos) se eliminan con sus
    | CV, postulaciones, entrevistas y evaluaciones (talentcloud:depurar-candidatos-sin-cuenta).
    */
    'retencion' => [
        'meses_sin_cuenta' => (int) env('RETENCION_MESES_SIN_CUENTA', 12),
    ],

    /*
    | Responsable del tratamiento de datos (Ley 29733), para la política de
    | privacidad y los términos de uso. RUC y domicilio se muestran solo si
    | están definidos: completarlos antes de abrir el servicio al público.
    */
    'legal' => [
        'responsable' => env('LEGAL_RESPONSABLE', env('APP_NAME', 'TalentCloud AI')),
        // Vacío en el .env = el correo de soporte (env() devolvería '' y no el valor por defecto).
        'contacto' => env('LEGAL_CONTACTO') ?: (env('SOPORTE_CORREO') ?: 'talentcloudia@gmail.com'),
        'ruc' => env('LEGAL_RUC'),
        'domicilio' => env('LEGAL_DOMICILIO'),
        // Fecha de la última versión de los textos (cambiarla al editarlos).
        'actualizado' => '2026-12-22',
    ],

    /*
    | Proxies de confianza (balanceador o proxy de GCP, con HTTPS terminado
    | antes de llegar a la aplicación): IP o rangos separados por comas, o "*"
    | si solo el proxy alcanza la app. Se lee aquí, y no con env() al arrancar,
    | porque en producción la configuración va en caché (config:cache) y desde
    | entonces env() devuelve null fuera de config/.
    */
    'proxies' => env('TRUSTED_PROXIES'),

    /*
    | Cobro en línea de los planes Starter y Pro (App\Pagos). Sin pasarela
    | (PAGOS_PASARELA vacío), «Mi empresa» solo permite solicitar el plan y lo
    | aplica el admin SaaS. Con "stripe", la empresa paga en Stripe Checkout y el
    | plan cambia solo cuando Stripe lo confirma por webhook. Precios e IGV:
    | identificadores creados en el panel de Stripe (en soles, sin IGV).
    */
    'pagos' => [
        'pasarela' => env('PAGOS_PASARELA') ?: null,
        'stripe' => [
            'clave_secreta' => env('STRIPE_SECRET'),
            'secreto_webhook' => env('STRIPE_WEBHOOK_SECRET'),
            'igv' => env('STRIPE_IGV') ?: null,
            'precios' => [
                'starter' => ['mensual' => env('STRIPE_PRECIO_STARTER_MENSUAL'), 'anual' => env('STRIPE_PRECIO_STARTER_ANUAL')],
                'pro' => ['mensual' => env('STRIPE_PRECIO_PRO_MENSUAL'), 'anual' => env('STRIPE_PRECIO_PRO_ANUAL')],
            ],
        ],
    ],

    /*
    | Correo de soporte: lo muestra el pie. Un solo valor para no tener correos
    | distintos por ahí.
    */
    'soporte' => [
        'correo' => env('SOPORTE_CORREO') ?: 'talentcloudia@gmail.com',
    ],

    /*
    | Dominios a los que nunca se envía correo: los de las cuentas ficticias de la
    | demostración. Algunos existen de verdad y el correo rebotaría o le llegaría a
    | un desconocido (y los rebotes dañan la reputación del dominio que envía).
    | Los avisos siguen apareciendo en la campana.
    */
    'correo' => [
        'dominios_sin_envio' => array_values(array_filter(array_map('trim', explode(',', (string) (env('CORREO_DOMINIOS_SIN_ENVIO')
            ?: 'correo.com,nimbus.com,vela.studio,rutasur.pe,nunasalud.pe,brioretail.pe,orbita.dev,alturacafe.pe,talentcloud.ai,example.com,example.org,example.net'))))),

        // El logo de la cabecera de los correos. Gmail y Outlook descargan las imágenes desde sus servidores:
        // con APP_URL=http://localhost no lo alcanzan y el logo sale roto. En local se apunta a la copia pública.
        'logo_url' => env('CORREO_LOGO_URL'),
    ],

    /*
    | Nube (Google Cloud). `proyecto` arma el enlace de cada línea del registro con su traza (Cloud Logging y Cloud
    | Trace). Con `autenticacion_iam`, las llamadas a servicios de Cloud Run (*.run.app) llevan un token de identidad
    | de la cuenta de servicio (lo exige su IAM, `run.invoker`), además de su clave de API. Nunca se envía a otro host.
    */
    'nube' => [
        'proyecto' => env('GOOGLE_CLOUD_PROJECT'),
        'autenticacion_iam' => (bool) env('NUBE_AUTENTICACION_IAM', false),
        // Solo para talentcloud:preparar-usuario-app (Job de migraciones): contraseña del usuario de la aplicación.
        'db_password_app' => env('DB_PASSWORD_APP'),
    ],

];
