{{--
    Política de privacidad (Ley 29733). Cada afirmación corresponde a lo que hace la aplicación:
    si cambia el tratamiento de datos, se cambia este texto y config('talentcloud.legal.actualizado').
--}}
<div>
    <x-legal.documento titulo="Política de privacidad">
        <p>TalentCloud AI es una plataforma de reclutamiento: las empresas publican vacantes y gestionan sus procesos de selección, y los postulantes suben su CV y postulan. Esta política explica qué datos personales tratamos, para qué, quién los ve, cuánto tiempo los conservamos y cómo puedes ejercer tus derechos, conforme a la Ley N.º 29733, Ley de Protección de Datos Personales del Perú.</p>

        <h2 id="datos">1. Qué datos tratamos</h2>
        <p><strong>Si eres postulante:</strong></p>
        <ul>
            <li>Datos de tu cuenta: nombre, correo electrónico y contraseña (guardada cifrada, nadie puede leerla).</li>
            <li>Datos de tu perfil, si los indicas: teléfono, titular profesional, ciudad, unas líneas «Sobre mí», un enlace profesional (LinkedIn o portafolio) y tu foto de perfil. Ninguno es obligatorio ni influye en el análisis de tu CV.</li>
            <li>Tu CV en PDF o Word, su texto y lo que se obtiene de él: competencias, años de experiencia y certificaciones.</li>
            <li>Tus postulaciones: a qué vacante, en qué etapa está cada una y sus entrevistas (fecha, modalidad y lugar o enlace).</li>
        </ul>
        <p><strong>Si trabajas en una empresa cliente</strong> (cuenta de empresa o reclutador): tu nombre, correo, rol, tu cargo y tu foto de perfil si los indicas, y las acciones que realizas en la plataforma (por ejemplo, «programó una entrevista»).</p>
        @if (\App\Pagos\CobroEnLinea::habilitado())
            <p><strong>Si tu empresa paga un plan en línea:</strong> el pago se hace en la página de Stripe, que recibe y guarda los datos de la tarjeta; TalentCloud AI nunca los ve. A Stripe le enviamos el nombre de la empresa y el correo de quien paga, y de Stripe guardamos solo los identificadores del cliente y de la suscripción, el plan, si es mensual o anual, su estado y su fecha de renovación o de término.</p>
        @endif
        <p><strong>Datos técnicos:</strong> la dirección IP de cada intento de inicio de sesión o de recuperación de contraseña, solo para limitar intentos y proteger las cuentas, y las cookies necesarias para mantener tu sesión (ver el punto 8).</p>

        <h2 id="finalidad">2. Para qué los usamos</h2>
        <ul>
            <li>Gestionar tus postulaciones y los procesos de selección de las empresas.</li>
            <li>Analizar tu CV con inteligencia artificial para extraer competencias y compararlas con los requisitos de cada vacante. El resultado es un porcentaje de coincidencia que <strong>siempre cita el fragmento de tu CV que lo respalda</strong>.</li>
            <li>Comparar tu CV con las vacantes abiertas para mostrarte cuánto encajas con cada una, recomendarte vacantes y avisarte cuando se publica una donde encajas. Ese resultado es tuyo: las empresas no lo ven, salvo que actives la opción del punto 4 o postules.</li>
            <li>Avisarte por correo y en la aplicación de los cambios en tus postulaciones y entrevistas.</li>
            <li>Mantener la seguridad de la plataforma y de las cuentas.</li>
        </ul>
        <p>No usamos tus datos con fines publicitarios ni los vendemos.</p>

        <h2 id="ia">3. Inteligencia artificial y decisiones</h2>
        <p>Usamos inteligencia artificial para leer tu CV (cargos, competencias, años de experiencia y certificaciones), compararlo con los requisitos de cada vacante y sugerir a la empresa preguntas para la entrevista. El Reglamento de la Ley N.º 31814 (Decreto Supremo N.º 115-2025-PCM) considera de alto riesgo el uso de IA en la selección de personal; por eso:</p>
        <ul>
            <li><strong>La IA orienta; no decide.</strong> No descarta, no cambia de etapa ni contrata a nadie. Eso lo hace siempre una persona de la empresa, que puede corregir o no tener en cuenta el resultado.</li>
            <li><strong>Cada resultado se explica:</strong> dice qué requisitos cumple el CV y cita el fragmento que lo respalda. Si algo no aparece en el CV, lo indica así, sin juzgar a la persona.</li>
            <li>La comparación usa solo los requisitos de la vacante y lo que el CV dice sobre experiencia, formación y competencias. El encabezado y tus datos de contacto no se usan para comparar.</li>
            <li>El análisis lo hace nuestro propio servicio de IA: el texto de tu CV no se envía a proveedores externos de inteligencia artificial.</li>
            <li>Los reclutadores pueden marcar un resultado como incorrecto o pedir que se recalcule. Esas marcas quedan registradas y se usan para revisar y mejorar el análisis.</li>
            <li>Si el servicio de IA no está disponible, o la empresa agotó el cupo de su plan, se usa un análisis básico que busca cada competencia en el texto del CV, y la pantalla lo indica.</li>
            <li>Puedes pedir que una persona revise tu caso o que te expliquemos un resultado escribiéndonos al contacto indicado arriba (ver el punto 7).</li>
        </ul>

        <h2 id="acceso">4. Quién ve tus datos</h2>
        <ul>
            <li><strong>Las empresas a cuyas vacantes postulas</strong>, o que te registraron en un proceso, y solo su personal de selección. Una empresa no ve tus postulaciones a otras empresas.</li>
            <li><strong>Solo si lo activas</strong> en «Mi perfil» («Permitir que las empresas me encuentren»): las empresas con una vacante abierta donde tu CV encaja ven tu titular, el porcentaje de encaje y las competencias que cumples, <strong>sin tu nombre ni tus datos de contacto</strong>, y pueden invitarte a postular. Viene desactivado y lo apagas cuando quieras; verán tu CV solo si decides postular.</li>
            <li>Tu foto de perfil la ven esas mismas empresas en tu ficha de candidato; nunca en la revisión a ciegas ni en la búsqueda de talento. La del personal de una empresa, solo su equipo.</li>
            <li>Cada empresa escribe sus propias notas internas y evaluaciones de tu proceso; las demás empresas no las ven.</li>
            <li>El equipo de administración de TalentCloud AI, para dar soporte y supervisar la calidad del análisis.</li>
            <li>Nuestros proveedores de infraestructura, que tratan los datos por nuestro encargo y con sus propias garantías de seguridad: <strong>Google Cloud</strong> (alojamiento de la plataforma, la base de datos, los CV y el análisis con IA, en Chile), <strong>Amazon Web Services</strong> (lectura del texto de los CV, sin guardarlos, en Estados Unidos) y el servicio de envío de correos. Esto implica una transferencia internacional de datos fuera del Perú.</li>
            @if (\App\Pagos\CobroEnLinea::habilitado())
                <li>Stripe, procesador de los pagos de los planes, solo con los datos de pago de las empresas descritos en el punto 1. Stripe los trata en Estados Unidos y en otros países (transferencia internacional de datos) con sus propias garantías de seguridad.</li>
            @endif
        </ul>
        <p>Tus datos de postulante nunca son públicos. Lo único público son las vacantes abiertas que las empresas publican en la bolsa de empleos.</p>

        <h2 id="registrados">5. Si una empresa te registró</h2>
        <p>Una empresa puede registrar a un candidato con su CV aunque este no tenga cuenta. En ese caso, la empresa es responsable de haber obtenido su consentimiento, y TalentCloud AI trata esos datos por encargo de ella. La empresa puede eliminar esos datos en cualquier momento desde la ficha del candidato; si nadie lo hace, se eliminan solos según el punto 6. Si fue tu caso y quieres acceder a tus datos o pedir que se eliminen, escríbenos al contacto indicado arriba.</p>

        <h2 id="conservacion">6. Cuánto tiempo los conservamos</h2>
        <p>Mientras tu cuenta exista. Cuando la eliminas, borramos tu cuenta, tu perfil de candidato, tus CV (también los archivos), tus postulaciones con sus entrevistas y evaluaciones, y los avisos y la actividad que te nombran. Si tenías entrevistas pendientes, la empresa recibe un aviso de que se cancelaron, sin tu nombre.</p>
        <p><strong>Copias de seguridad:</strong> la base de datos tiene copias cifradas en Google Cloud (Chile) que se conservan 7 días; lo que borras desaparece también de ellas cuando vencen. Los archivos borrados se pueden recuperar durante 7 días por si fue un error, y después se eliminan.</p>
        <p><strong>Si una empresa te registró sin cuenta:</strong> hasta {{ config('talentcloud.retencion.meses_sin_cuenta') }} meses desde la última actividad en tus procesos (una postulación nueva o un cambio en alguna). Pasado ese plazo se borran tu perfil, tus CV, tus postulaciones con sus entrevistas, evaluaciones y notas, y los avisos que te nombran, igual que al eliminar una cuenta. La empresa puede borrarlos antes.</p>

        <h2 id="derechos">7. Tus derechos</h2>
        <p>Puedes ejercer tus derechos de acceso, rectificación, cancelación y oposición:</p>
        <ul>
            <li><strong>Acceso:</strong> en «Mi perfil», «Descargar mis datos» te entrega tu cuenta, tu CV, las competencias extraídas y tus postulaciones. Las notas internas y evaluaciones las redacta cada empresa como parte de su proceso; para acceder a ellas, escríbenos y lo gestionamos con la empresa.</li>
            <li><strong>Rectificación:</strong> corrige tu nombre y los datos de tu perfil (o quita tu foto) en «Mi perfil», y sube un CV nuevo en «Mis postulaciones».</li>
            <li><strong>Cancelación:</strong> «Eliminar mi cuenta» en «Mi perfil» borra tus datos como se describe en el punto 6.</li>
            <li><strong>Oposición y revocación del consentimiento:</strong> puedes retirar cualquier postulación o eliminar tu cuenta cuando quieras.</li>
            <li><strong>Revisión humana y explicación:</strong> en «Mis postulaciones» ves qué cumplió tu CV frente a cada vacante. Si quieres que una persona revise un resultado de la IA o que te lo expliquemos, escríbenos y lo gestionamos con la empresa.</li>
        </ul>
        <p>También puedes escribirnos al contacto indicado arriba. Si consideras que no atendimos tu solicitud, puedes presentar un reclamo ante la Autoridad Nacional de Protección de Datos Personales del Ministerio de Justicia y Derechos Humanos.</p>

        <h2 id="seguridad">8. Seguridad y cookies</h2>
        <ul>
            <li>Los datos de cada empresa están aislados: ninguna ve los de otra.</li>
            <li>Los CV y las fotos de perfil se guardan en un almacenamiento privado, sin dirección pública, y solo se ven o descargan con permiso. Las fotos se guardan sin sus metadatos (como la ubicación donde se tomaron).</li>
            <li>Las contraseñas se guardan cifradas; limitamos los intentos de inicio de sesión y te avisamos por correo si tu contraseña cambia.</li>
            <li>Solo usamos cookies necesarias: la de tu sesión, la de protección de formularios y, si eliges «Recordarme», la que mantiene tu sesión abierta. No usamos cookies de publicidad ni de analítica.</li>
        </ul>

        <h2 id="otros">9. Menores de edad y cambios</h2>
        <p>TalentCloud AI está dirigido a personas mayores de edad. Si cambiamos esta política, actualizaremos la fecha de arriba y, si el cambio es importante, te avisaremos por correo.</p>
    </x-legal.documento>
</div>
