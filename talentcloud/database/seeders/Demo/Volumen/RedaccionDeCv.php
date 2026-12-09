<?php

namespace Database\Seeders\Demo\Volumen;

/**
 * Lo que hace que un CV generado se lea como uno real: logros concretos por competencia (qué hizo, con qué y con qué
 * resultado), funciones propias de cada puesto, empleadores ficticios de su rubro, cursos del área y formación técnica o
 * universitaria. Cada logro nombra la competencia del catálogo tal cual, para que el análisis la encuentre.
 * Empresas, personas y cifras son ficticias.
 */
final class RedaccionDeCv
{
    /** Logros por competencia del catálogo. {n} = porcentaje, {m} = cantidad, {e} = personas de un equipo, {t} = cientos. */
    public const LOGROS = [
        'Java' => [
            'Desarrollé servicios en Java 17 para el módulo de facturación electrónica, que emite {m} mil comprobantes al mes.',
            'Migré una aplicación monolítica en Java a servicios independientes, reduciendo en {n}% el tiempo de despliegue.',
            'Corregí cuellos de botella en procesos batch escritos en Java; el cierre diario pasó de 3 horas a 50 minutos.',
        ],
        'Spring Boot' => [
            'Construí APIs REST con Spring Boot para la app móvil de clientes, con autenticación JWT y documentación OpenAPI.',
            'Implementé con Spring Boot la integración con la pasarela de pagos y la conciliación automática de cobros.',
        ],
        'Python' => [
            'Automaticé con Python la consolidación de reportes de ventas que antes tomaba dos días de trabajo manual.',
            'Escribí scripts en Python para limpiar y cruzar bases de {m} mil registros de clientes.',
            'Desarrollé en Python un proceso de carga diaria de datos desde el ERP hacia el data warehouse.',
        ],
        'PHP' => [
            'Mantuve y mejoré un sistema de gestión comercial en PHP usado por {m} sucursales.',
            'Reescribí módulos heredados en PHP 8 aplicando pruebas y estándares PSR.',
        ],
        'Laravel' => [
            'Desarrollé con Laravel el portal de proveedores (órdenes de compra, conformidades y pagos).',
            'Implementé colas y tareas programadas en Laravel para el envío masivo de comprobantes.',
        ],
        'JavaScript' => [
            'Desarrollé con JavaScript formularios dinámicos con validación en tiempo real para el registro de clientes.',
            'Optimicé el JavaScript de la tienda online; la página de producto carga {n}% más rápido.',
        ],
        'TypeScript' => [
            'Migré el frontend de JavaScript a TypeScript, lo que redujo los errores en producción en {n}%.',
            'Tipé con TypeScript los contratos entre el frontend y las APIs del equipo de backend.',
        ],
        'React' => [
            'Construí en React el panel de seguimiento de pedidos que usan {m} operadores a diario.',
            'Creé una librería de componentes en React reutilizada por tres productos de la empresa.',
        ],
        'Node.js' => [
            'Desarrollé microservicios en Node.js para notificaciones por correo y WhatsApp.',
            'Implementé en Node.js un servicio de integración con el sistema de inventarios de los almacenes.',
        ],
        'Go' => [
            'Escribí en Go un servicio de alta concurrencia para el rastreo de unidades en tiempo real.',
        ],
        'Django' => [
            'Desarrollé con Django el sistema interno de solicitudes y aprobaciones del área administrativa.',
        ],
        'SQL' => [
            'Escribí consultas SQL para los reportes de gestión y los indicadores mensuales de la gerencia.',
            'Optimicé consultas SQL críticas; el reporte de cierre bajó de 12 minutos a menos de uno.',
            'Elaboré con SQL cruces de información entre ventas, inventarios y cobranzas.',
        ],
        'PostgreSQL' => [
            'Diseñé el modelo de datos en PostgreSQL de la plataforma de reservas, con índices y particiones por mes.',
            'Administré bases PostgreSQL de producción: respaldos, réplicas y monitoreo de rendimiento.',
        ],
        'MySQL' => [
            'Administré la base MySQL del sistema comercial y automaticé sus respaldos diarios.',
            'Normalicé tablas en MySQL y eliminé duplicados en el maestro de clientes.',
        ],
        'MongoDB' => [
            'Modelé en MongoDB el catálogo de productos con atributos variables por categoría.',
        ],
        'Git' => [
            'Ordené el flujo de trabajo del equipo en Git con ramas por funcionalidad y revisiones de código.',
            'Mantuve el versionado en Git y los tags de cada liberación a producción.',
        ],
        'Docker' => [
            'Contenedoricé las aplicaciones con Docker para que desarrollo, pruebas y producción fueran idénticos.',
            'Preparé imágenes Docker livianas y seguras para los servicios del equipo.',
        ],
        'Kubernetes' => [
            'Administré clústeres de Kubernetes con escalamiento automático en las campañas de alto tráfico.',
            'Migré {m} servicios a Kubernetes con despliegues sin tiempo de caída.',
        ],
        'Terraform' => [
            'Describí la infraestructura con Terraform; crear un ambiente nuevo pasó de días a 40 minutos.',
        ],
        'AWS' => [
            'Desplegué y operé servicios en AWS (EC2, RDS y S3), reduciendo el costo mensual en {n}%.',
            'Configuré en AWS alarmas y respaldos automáticos de las bases de producción.',
        ],
        'Google Cloud' => [
            'Implementé en Google Cloud el procesamiento de archivos con Cloud Run y Cloud Storage.',
        ],
        'Certificación AWS' => [
            'Obtuve la Certificación AWS Solutions Architect – Associate.',
        ],
        'CI/CD' => [
            'Implementé pipelines de CI/CD que ejecutan pruebas y despliegan en cada cambio aprobado.',
            'Reduje de 2 horas a 15 minutos el tiempo de liberación con un pipeline de CI/CD.',
        ],
        'Machine Learning' => [
            'Entrené un modelo de Machine Learning para predecir la demanda semanal por tienda, con {n}% menos error que el método anterior.',
            'Desarrollé un modelo de Machine Learning de clasificación de reclamos que prioriza los urgentes.',
        ],
        'Power BI' => [
            'Construí tableros en Power BI de ventas, márgenes e inventarios que revisa la gerencia cada lunes.',
            'Reemplacé reportes manuales por un tablero en Power BI con actualización diaria.',
        ],
        'Excel avanzado' => [
            'Elaboré reportes con tablas dinámicas y macros en Excel avanzado para el cierre mensual.',
            'Diseñé en Excel avanzado plantillas de control con validaciones que redujeron errores de digitación.',
            'Consolidé información de varias áreas con Excel avanzado (Power Query, BUSCARX y tablas dinámicas).',
        ],
        'Testing de APIs' => [
            'Diseñé colecciones de Testing de APIs en Postman que se ejecutan en cada despliegue.',
            'Detecté con Testing de APIs errores de contrato antes de que llegaran a los clientes.',
        ],
        'Pruebas automatizadas' => [
            'Implementé Pruebas automatizadas de regresión que cubren los {m} flujos críticos del negocio.',
            'Las Pruebas automatizadas que construí redujeron la regresión manual de 4 días a medio día.',
        ],
        'Selenium' => [
            'Automaticé con Selenium las pruebas del proceso de compra en tres navegadores.',
        ],
        'Cypress' => [
            'Escribí pruebas end-to-end con Cypress para el portal de clientes, ejecutadas en cada pull request.',
        ],
        'Scrum' => [
            'Participé en un equipo Scrum con sprints de dos semanas, planificación y retrospectivas.',
            'Facilité ceremonias Scrum para dos equipos y mejoré la previsibilidad de las entregas.',
        ],
        'Figma' => [
            'Diseñé en Figma los flujos y prototipos de la app de clientes, validados con usuarios reales.',
            'Mantuve en Figma la biblioteca de componentes compartida con el equipo de desarrollo.',
        ],
        'Design systems' => [
            'Construí el design systems de la marca: tipografías, colores, componentes y guías de uso.',
        ],
        'Prototipado' => [
            'Hice Prototipado de alta fidelidad para validar el nuevo proceso de compra antes de desarrollarlo.',
        ],
        'Research' => [
            'Realicé Research con {m} entrevistas a usuarios y pruebas de usabilidad que reorientaron el producto.',
        ],
        'Marketing digital' => [
            'Planifiqué campañas de Marketing digital que aumentaron en {n}% las ventas online del trimestre.',
            'Gestioné el calendario de contenidos y la estrategia de Marketing digital de tres marcas.',
        ],
        'Meta Ads' => [
            'Administré campañas en Meta Ads con un presupuesto mensual de S/ {m} mil, bajando el costo por lead en {n}%.',
        ],
        'Google Ads' => [
            'Optimicé campañas de búsqueda en Google Ads y mejoré el retorno de la inversión publicitaria.',
        ],
        'Analítica web' => [
            'Configuré la Analítica web del sitio (eventos, embudos y conversiones) para medir cada campaña.',
        ],
        'SEO' => [
            'Mejoré el SEO del blog y las fichas de producto; el tráfico orgánico creció {n}% en seis meses.',
        ],
        'Atención al cliente' => [
            'Brindé Atención al cliente presencial y telefónica, con una satisfacción promedio de 4,7 sobre 5.',
            'Resolví consultas y reclamos de Atención al cliente dentro del plazo establecido.',
            'Recibí el reconocimiento al mejor colaborador del mes por la Atención al cliente.',
        ],
        'Ventas consultivas' => [
            'Superé la meta mensual en {n}% aplicando Ventas consultivas con clientes recurrentes.',
            'Identifiqué necesidades del cliente con Ventas consultivas y aumenté el ticket promedio.',
        ],
        'Negociación' => [
            'Llevé la Negociación con proveedores y obtuve mejores precios y plazos de pago.',
            'Cerré acuerdos comerciales gracias a la Negociación de condiciones con clientes corporativos.',
        ],
        'CRM' => [
            'Registré y di seguimiento a oportunidades en el CRM, manteniendo la cartera al día.',
            'Implementé el uso del CRM en el equipo comercial para no perder ningún seguimiento.',
        ],
        'Visual merchandising' => [
            'Implementé el Visual merchandising de las campañas de temporada en {e} tiendas.',
            'Reorganicé la exhibición con criterios de Visual merchandising y subieron las ventas de la sección.',
        ],
        'Gestión de inventarios' => [
            'Realicé la Gestión de inventarios con conteos cíclicos, logrando una exactitud de {n}%.',
            'Mejoré la Gestión de inventarios y reduje los quiebres de stock en las tiendas.',
            'Controlé mermas y vencimientos como parte de la Gestión de inventarios del almacén.',
        ],
        'Gestión de almacenes' => [
            'Coordiné la Gestión de almacenes: recepción, ubicación, picking y despacho de {t} pedidos diarios.',
            'Reorganicé el layout con criterios de Gestión de almacenes y reduje los tiempos de picking.',
        ],
        'Distribución' => [
            'Planifiqué rutas de Distribución a Lima y provincias, cumpliendo los plazos de entrega.',
            'Coordiné la Distribución con transportistas y el seguimiento de guías de remisión.',
        ],
        'Comercio exterior' => [
            'Gestioné operaciones de Comercio exterior: importaciones, documentos y coordinación con agentes de aduana.',
            'Llevé el control de costos de importación y los plazos de Comercio exterior de cada embarque.',
        ],
        'SAP' => [
            'Registré órdenes de compra, entradas de mercadería y movimientos en SAP.',
            'Elaboré reportes de SAP para el control mensual del área.',
        ],
        'Contabilidad' => [
            'Llevé la Contabilidad de tres empresas del grupo: registros, conciliaciones y estados financieros.',
            'Realicé el cierre mensual de Contabilidad y el análisis de cuentas.',
        ],
        'NIIF' => [
            'Preparé estados financieros bajo NIIF para la auditoría externa anual.',
        ],
        'Tributación' => [
            'Preparé declaraciones mensuales y anuales ante SUNAT y atendí requerimientos de Tributación.',
        ],
        'Planillas' => [
            'Procesé las Planillas de {t} trabajadores: remuneraciones, beneficios sociales, PLAME y T-Registro.',
        ],
        'Legislación laboral' => [
            'Absolví consultas de Legislación laboral y actualicé el reglamento interno de trabajo.',
        ],
        'Reclutamiento y selección' => [
            'Gestioné procesos de Reclutamiento y selección para puestos operativos y administrativos.',
            'Reduje en {n}% el tiempo de cobertura de vacantes mejorando el Reclutamiento y selección.',
        ],
        'Enfermería hospitalaria' => [
            'Brindé cuidados de Enfermería hospitalaria a pacientes de medicina y cirugía, en turnos rotativos.',
            'Administré tratamientos y registré la evolución de los pacientes según protocolos de Enfermería hospitalaria.',
        ],
        'Atención de pacientes' => [
            'Realicé la Atención de pacientes en triaje: control de funciones vitales y orientación.',
            'Acompañé la Atención de pacientes en hospitalización y su educación al alta.',
        ],
        'BLS' => [
            'Certificación BLS vigente; participé en códigos azules y simulacros del servicio.',
        ],
        'Colegiatura CEP' => [
            'Colegiatura CEP vigente y habilitada.',
        ],
        'Barismo' => [
            'Preparé bebidas de espresso y métodos filtrados aplicando técnicas de Barismo y latte art.',
            'Calibré la molienda y la extracción cada mañana como responsable de Barismo del turno.',
        ],
        'Manipulación de alimentos' => [
            'Apliqué las normas de Manipulación de alimentos y BPM en recepción, almacenamiento y preparación.',
            'Carné de sanidad vigente y capacitación en Manipulación de alimentos.',
        ],
        'Liderazgo de equipos' => [
            'Ejercí el Liderazgo de equipos de {e} personas, con metas semanales y retroalimentación individual.',
            'Mi Liderazgo de equipos redujo la rotación del personal en el último año.',
        ],
        'Comunicación' => [
            'Mantuve una Comunicación clara con el equipo y la jefatura, con reportes al cierre de cada turno o semana.',
            'Coordiné con proveedores y áreas internas con Comunicación clara y oportuna.',
        ],
        'Inglés' => [
            'Atendí a clientes y proveedores en Inglés por correo y videollamada.',
        ],
    ];

    /** Funciones del puesto que no dependen de una competencia (dan contexto al cargo). */
    public const FUNCIONES = [
        'Desarrollador Backend' => ['Participé en el análisis de requerimientos con el área usuaria y en la estimación de tareas.', 'Atendí incidencias de producción en el turno de soporte rotativo.'],
        'Ingeniero de Datos' => ['Documenté el diccionario de datos y las reglas de negocio de cada indicador.', 'Validé la calidad de los datos con el área de finanzas antes de cada cierre.'],
        'Desarrollador Frontend' => ['Trabajé de la mano con diseño para respetar la accesibilidad y el diseño responsive.', 'Revisé el código de otros miembros del equipo y propuse mejoras.'],
        'Ingeniero DevOps' => ['Atendí guardias de disponibilidad y elaboré los informes posteriores a cada incidente.', 'Definí con seguridad de la información las políticas de acceso a los servidores.'],
        'QA Automation Engineer' => ['Elaboré planes y casos de prueba a partir de las historias de usuario.', 'Reporté y di seguimiento a defectos hasta su cierre.'],
        'Desarrollador PHP Laravel' => ['Atendí requerimientos de las áreas usuarias y capacitaciones sobre el sistema.', 'Documenté los procesos de despliegue y respaldo.'],
        'Líder de Proyectos de TI' => ['Gestioné cronogramas, riesgos y presupuesto de proyectos de hasta S/ 400 mil.', 'Coordiné con proveedores externos y con las áreas usuarias.'],
        'Diseñador UX/UI' => ['Presenté propuestas de diseño a clientes y stakeholders.', 'Apoyé al equipo de desarrollo durante la implementación de cada pantalla.'],
        'Especialista en Marketing Digital' => ['Elaboré reportes mensuales de resultados para la gerencia comercial.', 'Coordiné con agencias y creadores de contenido.'],
        'Gestor de Proyectos Creativos' => ['Coordiné a diseñadores, redactores y proveedores de producción.', 'Controlé los plazos y el presupuesto de cada campaña.'],
        'Asesor Comercial' => ['Atendí a clientes en tienda y por WhatsApp, desde la consulta hasta el cierre de la venta.', 'Apoyé en la reposición y el orden de la tienda.'],
        'Supervisor de Tienda' => ['Elaboré los horarios del personal y cubrí los turnos de mayor afluencia.', 'Realicé arqueos de caja y controlé los indicadores de la tienda.'],
        'Ejecutivo de Atención al Cliente' => ['Registré cada atención en el sistema y escalé los casos complejos.', 'Realicé el arqueo y cuadre de caja al cierre del turno.'],
        'Merchandiser' => ['Visité puntos de venta y verifiqué la exhibición y los precios.', 'Coordiné el material POP con el área de marketing.'],
        'Analista de Logística' => ['Elaboré los indicadores de nivel de servicio y de exactitud de inventario.', 'Coordiné con compras la reposición de los productos de mayor rotación.'],
        'Supervisor de Operaciones' => ['Supervisé el cumplimiento de las normas de seguridad y salud en el trabajo.', 'Elaboré los turnos del personal operativo y controlé la asistencia.'],
        'Especialista en Comercio Exterior' => ['Revisé facturas comerciales, packing lists y conocimientos de embarque.', 'Coordiné con el área de finanzas el pago de derechos y cartas de crédito.'],
        'Operario de Almacén' => ['Realicé carga y descarga de mercadería y el embalaje de pedidos.', 'Mantuve el orden y la limpieza del almacén con la metodología 5S.'],
        'Licenciada en Enfermería' => ['Participé en la entrega y recepción de turno y en las rondas con el equipo médico.', 'Supervisé al personal técnico de enfermería a mi cargo.'],
        'Técnico(a) de Enfermería' => ['Apoyé a la licenciada de enfermería en procedimientos y curaciones.', 'Preparé el material y repuse los insumos del servicio.'],
        'Asistente de Admisión' => ['Registré la admisión de pacientes y la programación de citas.', 'Atendí la central telefónica y orienté a los familiares.'],
        'Contador' => ['Atendí a los auditores externos y preparé la información solicitada.', 'Elaboré flujos de caja y presupuestos para la gerencia.'],
        'Analista de Recursos Humanos' => ['Gestioné altas, bajas, vacaciones y certificados de trabajo.', 'Organicé la inducción del personal nuevo.'],
        'Analista de Tesorería' => ['Programé los pagos a proveedores y conciliaciones bancarias diarias.', 'Elaboré el flujo de caja semanal.'],
        'Barista' => ['Abrí y cerré el local siguiendo el checklist del turno.', 'Recomendé cafés de origen y métodos de preparación a los clientes.'],
        'Cocinero(a)' => ['Preparé la mise en place de la estación y cumplí los tiempos de salida de los platos.', 'Controlé las temperaturas y el rotulado de los insumos.'],
        'Atención en Salón' => ['Tomé pedidos, sugerí platos y bebidas y cobré con POS.', 'Mantuve el salón ordenado y preparado para cada turno.'],
    ];

    /** Empleadores ficticios del rubro de cada familia, con una frase que los describe. */
    public const EMPLEADORES = [
        'tech' => ['Fintech Andina S.A.C. (pagos digitales)', 'Kallpa Software (fábrica de software)', 'Banco del Pacífico Sur (área de TI)', 'Ruta Digital S.A.C. (comercio electrónico)', 'Consultora Inti TI', 'Andes Cloud Partners', 'Seguros La Previsora (TI)', 'Telecom Altiplano'],
        'diseno' => ['Agencia Nazca (publicidad)', 'Estudio Lúcuma (diseño de marca)', 'Ruta Digital S.A.C. (e-commerce)', 'Editorial Amauta', 'Agencia Pixel Andino', 'Marca Propia Perú (retail de moda)'],
        'comercial' => ['Tiendas Mirador (retail de moda, 30 tiendas)', 'Supermercados La Canasta', 'Electro Hogar del Norte', 'Farmacias Salud Total', 'Calzados Paso Firme', 'Centro Comercial Plaza Sol', 'Telefonía Conecta (centro de atención)'],
        'logistica' => ['Logística Rápida del Perú (operador logístico)', 'Distribuidora Sol (consumo masivo)', 'Repuestos del Centro S.A.C.', 'Agroexportadora Valle Verde', 'Transportes Kallpa', 'Almacenes del Callao S.A.', 'Importadora Oriente'],
        'salud' => ['Clínica San Gabriel', 'Clínica Santa Rosa del Norte', 'Hospital Regional de Chimbote', 'Policlínico Vida Sana', 'Centro Médico Los Olivos', 'Laboratorio Bioanálisis'],
        'administracion' => ['Grupo Pacífico (holding)', 'Estudio Contable Ramírez & Asociados', 'Industrias Tambo', 'Constructora Los Andes', 'Textiles Chavín', 'Corporación Altiplano'],
        'gastronomia' => ['Café Montaña', 'Restaurante La Tradición', 'Hotel Costa Verde', 'Panadería El Molino', 'Cevichería El Muelle', 'Pastelería Dulce Lima'],
    ];

    /** Cursos y certificaciones por familia: [curso, institución]. */
    public const CURSOS = [
        'tech' => [['Arquitectura de microservicios', 'Platzi'], ['Clean Code y buenas prácticas', 'Udemy'], ['Fundamentos de computación en la nube', 'Coursera'], ['Bases de datos relacionales', 'Cibertec'], ['Seguridad en aplicaciones web (OWASP)', 'Udemy']],
        'diseno' => [['Diseño de experiencia de usuario', 'Google · Coursera'], ['Branding y dirección de arte', 'Toulouse Lautrec'], ['Marketing de contenidos', 'HubSpot Academy'], ['Fotografía de producto', 'Domestika']],
        'comercial' => [['Técnicas de venta y servicio al cliente', 'SENATI'], ['Manejo de objeciones', 'Cámara de Comercio de Lima'], ['Excel para negocios', 'Cibertec'], ['Prevención de fraudes en caja', 'Capacitación interna']],
        'logistica' => [['Gestión de almacenes e inventarios', 'SENATI'], ['Operación segura de montacargas', 'SENATI'], ['Incoterms 2020', 'ADEX'], ['Seguridad y salud en el trabajo', 'Capacitación interna'], ['Metodología 5S', 'SENATI']],
        'salud' => [['Soporte vital básico', 'American Heart Association'], ['Bioseguridad hospitalaria', 'Colegio de Enfermeros del Perú'], ['Atención al paciente crítico', 'Universidad Peruana Cayetano Heredia'], ['Humanización del cuidado', 'Clínica San Gabriel']],
        'administracion' => [['Actualización tributaria 2026', 'Colegio de Contadores Públicos de Lima'], ['Gestión de planillas y PLAME', 'Instituto Pacífico'], ['Finanzas para no financieros', 'ESAN'], ['Excel financiero', 'Cibertec']],
        'gastronomia' => [['Barismo profesional', 'Escuela de Café Perú'], ['Buenas prácticas de manufactura (BPM)', 'DIGESA'], ['Cocina peruana', 'Cenfotur'], ['Atención en salón y coctelería', 'Cenfotur']],
    ];

    /** Formación técnica (institutos) por familia, cuando la carrera es técnica. */
    public const INSTITUTOS = [
        'tech' => ['Cibertec', 'IDAT', 'SENATI'],
        'diseno' => ['Toulouse Lautrec', 'ISIL'],
        'comercial' => ['IDAT', 'SENATI', 'Instituto Cibertec'],
        'logistica' => ['SENATI', 'IDAT', 'TECSUP'],
        'salud' => ['Instituto Daniel Alcides Carrión', 'Instituto Arzobispo Loayza'],
        'administracion' => ['IDAT', 'Instituto San Ignacio de Loyola'],
        'gastronomia' => ['Cenfotur', "D'Gallia", 'Le Cordon Bleu Perú'],
    ];

    /** Competencias que son sustantivos comunes: dentro de una frase van en minúscula, como las escribiría una persona. */
    public const COMUNES = ['Atención al cliente', 'Atención de pacientes', 'Barismo', 'Comercio exterior', 'Comunicación', 'Contabilidad', 'Distribución',
        'Enfermería hospitalaria', 'Gestión de almacenes', 'Gestión de inventarios', 'Legislación laboral', 'Liderazgo de equipos', 'Manipulación de alimentos',
        'Marketing digital', 'Negociación', 'Planillas', 'Prototipado', 'Pruebas automatizadas', 'Reclutamiento y selección', 'Tributación', 'Ventas consultivas',
        'Visual merchandising', 'Design systems', 'Testing de APIs', 'Analítica web'];

    public const BLANDAS = ['Trabajo en equipo', 'Responsabilidad', 'Puntualidad', 'Orientación al cliente', 'Resolución de problemas', 'Organización', 'Proactividad', 'Adaptabilidad', 'Trabajo bajo presión', 'Empatía'];

    /** Frase final del perfil profesional, según la familia. */
    public const OBJETIVOS = [
        'tech' => ['Me interesan los equipos que cuidan la calidad del código y aprenden de cada entrega.', 'Busco un reto donde la tecnología tenga impacto directo en el negocio.'],
        'diseno' => ['Me motiva diseñar a partir de lo que las personas necesitan, con datos y pruebas reales.', 'Busco un equipo creativo donde las ideas se midan por resultados.'],
        'comercial' => ['Disfruto el trato con el cliente y trabajar con metas claras.', 'Busco crecer en una empresa comercial con línea de carrera.'],
        'logistica' => ['Me enfoco en el orden, la seguridad y el cumplimiento de los plazos.', 'Busco aportar a una operación logística eficiente y segura.'],
        'salud' => ['Brindo un cuidado humano y seguro, centrado en el paciente y su familia.', 'Busco seguir creciendo en un servicio con buenas prácticas clínicas.'],
        'administracion' => ['Trabajo con orden, confidencialidad y cumplimiento de plazos.', 'Busco aportar información confiable para la toma de decisiones.'],
        'gastronomia' => ['Me apasiona el servicio y la calidad en cada preparación.', 'Busco un local donde aprender y crecer junto al equipo.'],
    ];
}
