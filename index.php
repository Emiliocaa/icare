<?php
session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$nombreApp = 'icare coaching, s.l.';
$anioActual = date('Y');
$basePath = 'general/';
$conocimientoPath = 'conocimiento/index.php';
$homePath = 'index.php';
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Coaching ejecutivo, liderazgo y motivación de equipos, consultoría de datos e inteligencia artificial para empresas y profesionales en Valencia y online.">
    <title>Coaching ejecutivo y consultoría en Valencia | Icare Coaching</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,400,0,0&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="general/assets/css/estilos.css?v=<?= filemtime(__DIR__ . '/general/assets/css/estilos.css') ?>">
    <meta name="keywords" content="rendimiento, liderazgo, personas, mejora continua, finanzas, estrategia, ia, productividad">
</head>

<body>
     <!--Este enlace es un enlace de salto (skip link), una práctica estándar de accesibilidad web diseñada para que las personas que navegan con teclado o con lectores de pantalla puedan saltarse directamente bloques repetitivos (como el logotipo, el menú de navegación o los botones de cabecera) e ir directo al contenido principal de la página.-->
    <a class="skip" href="#contenido">Saltar al contenido</a>
    <!-- insertamos el menú de navegación -->
    <?php require __DIR__ . '/general/header.php'; ?>

    <main id="contenido">
        <section class="hero" id="inicio">
            <div class="container">
                <p class="eyebrow">Personas · Tecnología · Datos · Rentabilidad </p>
                <h1>Transformamos la complejidad operativa en rentabilidad alineando personas, tecnología y datos.</h1>
                <p class="lead">Consultoría estratégica 360º para PYMES y grandes organizaciones. Unimos el rigor del análisis financiero con la psicología del alto rendimiento aplicado.</p>
                <div class="actions"><a class="button" href="#contacto">Agendar una Sesión Diagnóstica Estratégica</a><a class="button secondary" href="#servicios">Conocer el método</a></div>
                <div class="tags"><span>Más de 25 años de trayectoria</span><span>Valencia y online</span><span>Empresas y Profesionales</span></div>
            </div>
        </section>
        <section class="section" id="enfoque">
            <div class="container">
                <p class="eyebrow">Nuestro enfoque</p>
                <h2>Liderazgo directivo, visión financiera, gestión humana y vanguardia tecnológica.</h2>
                <div class="intro">
                    <p>En <strong>icare coaching</strong> contamos con profesionales con más de 25 años de trayectoria profesional, hemos liderado la dirección ejecutiva, financiera, operativa y personas en entornos industriales competitivos. Nuestra metodología une el rigor del análisis financiero con la psicología del alto rendimiento: un dato sin motivación es una cifra muerta, y una motivación sin datos es un esfuerzo sin rumbo.</p>
                    <p>Los retos reales de las organizaciones no se limitan a las finanzas o a la tecnología; abarcan de manera fundamental <strong>el compromiso del equipo y la eficiencia-eficacia de los sistemas</strong>. Ninguna tecnología o sistema ERP triunfa si el factor humano no está alineado y los procesos no están optimizados.</p>
                    <p>Por eso, desde <strong>icare coaching</strong> combinamos visión estratégica C-Level con asesoramiento en control de gestión contrastado: cuadros de mando, modelos de costes, planificación de producción y compras, y analítica aplicada. Desarrollamos herramientas concretas para medir, analizar y escalar su negocio con criterio y resultados verificables.</p>
                </div>
                <div class="grid one section-heading">
                    <article class="card"><span class="number">01 / PERSONAS</span>
                        <h3>Cohesión y Motivación del Factor Humano</h3>
                        <p>Desarrollar el potencial de los equipos reduciendo la resistencia al cambio y fomentando el compromiso.</p>
                    </article>
                    <article class="card"><span class="number">02 / TECNOLOGÍA</span>
                        <h3>Tecnología Útil y Aplicada</h3>
                        <p>Integrar IA, automatizaciones y sistemas ERP/IT alineados con los objetivos de negocio y la productividad personal.</p>
                    </article>
                    <article class="card"><span class="number">03 / DATOS</span>
                        <h3>Cultura Data-Driven eficiente</h3>
                        <p>Transformar datos dispersos en KPIs e información estratégica útil para decidir con criterio.</p>
                    </article>
                    <article class="card"><span class="number">04 / RENTABILIDAD</span>
                        <h3>Rentabilidad Sostenible</h3>
                        <p>La rentabilidad es el resultado natural de personas comprometidas, tecnología adecuada y datos optimizados para decidir con criterio. No es el punto de partida: es la consecuencia de alinear los tres pilares anteriores.</p>
                    </article>
                </div>
            </div>
        </section>
        <section class="section tinted" id="servicios">
            <div class="container">
                <p class="eyebrow">Servicios</p>
                <h2>Soluciones para avanzar con claridad.</h2>
                <p class="intro">Ofrecemos soluciones integrales tanto para <strong>empresas y organizaciones</strong> como para <strong>directivos y personas</strong> que buscan dar un salto cualitativo en su desarrollo profesional y personal.</p>
                <h3 class="section-heading">A) Servicios para empresas y organizaciones</h3>
                <div class="grid two">
                    <article class="card"><span class="number">01 / LIDERAZGO</span>
                        <h4>Coaching Gerencial, Acompañamiento a la Dirección y Mandos Intermedios</h4>
                        <p><strong>Para quién:</strong> Gerentes, CEOs, comités de dirección y responsables de área.</p>
                        <p><strong>Objetivo:</strong> Fortalecer las competencias directivas, la toma de decisiones estratégicas y la gestión del liderazgo ante entornos de incertidumbre y digitalización.</p>
                        <p><strong>Qué trabajamos:</strong></p>
                        <ul>
                            <li>Liderazgo directivo, comunicación estratégica y alineación de departamentos (Finanzas, Operaciones, Comercial, I+D).</li>
                            <li>Gestión del cambio y superación de la resistencia a la transformación digital.</li>
                            <li>Planificación estratégica, gestión del tiempo gerencial y delegación efectiva.</li>
                        </ul>
                    </article>
                    <article class="card"><span class="number">02 / EQUIPOS</span>
                        <h4>Formación Motivacional, Talleres e Impulso de Equipos (Team Empowerment)</h4>
                        <p><strong>Para quién:</strong> Equipos de trabajo, departamentos operativos, comerciales o multidisciplinares que requieren dinamización y renovar su compromiso.</p>
                        <p><strong>Objetivo:</strong> Elevar el clima laboral, la motivación intrínseca, la cohesión del equipo y la orientación colectiva a objetivos.</p>
                        <p><strong>Formatos y Talleres:</strong></p>
                        <ul>
                            <li><strong>Talleres de Motivación y Trabajo en Equipo:</strong> Dinámicas participativas para potenciar el sentido de pertenencia, la resiliencia ante retos corporativos y la actitud positiva.</li>
                            <li><strong>Gestión del Estrés y Productividad Consciente:</strong> Metodologías para trabajar con enfoque, reducir la fricción diaria y mejorar el bienestar del equipo.</li>
                            <li><strong>Comunicación Eficiente y Gestión de Conflictos:</strong> Estrategias para mejorar el flujo de información y la colaboración interdepartamental.</li>
                            <li><strong>Cultura Digital e IA sin Miedo:</strong> Capacitación amigable para sensibilizar a las plantillas sobre el uso positivo de nuevas tecnologías e IA en su trabajo diario.</li>
                        </ul>
                    </article>
                    <article class="card"><span class="number">03 / INNOVACIÓN</span>
                        <h4>Transformación Tecnológica e Inteligencia Artificial Aplicada</h4>
                        <p><strong>Para quién:</strong> Pymes y organizaciones que buscan optimizar procesos sin incurrir en estructuras de costes sobredimensionadas.</p>
                        <p><strong>Objetivo:</strong> Diagnosticar, simplificar e implantar herramientas tecnológicas de alto impacto.</p>
                        <p><strong>Qué trabajamos:</strong></p>
                        <ul>
                            <li>Diagnóstico de cuellos de botella y diseño de automatizaciones de procesos operativos y administrativos.</li>
                            <li>Implementación práctica de Inteligencia Artificial (IA) para el análisis documental, aceleración de tareas recurrentes y generación de insights.</li>
                            <li>Asesoramiento directivo en la elección e implantación de software corporativo y conectividad de sistemas.</li>
                        </ul>
                    </article>
                    <article class="card"><span class="number">04 / DATOS</span>
                        <h4>Consultoría de Datos, Reporting y Business Intelligence</h4>
                        <p><strong>Para quién:</strong> Empresas que necesitan visibilidad clara y en tiempo real de su rendimiento operativo y financiero.</p>
                        <p><strong>Objetivo:</strong> Convertir el dato operativo disperso en una ventaja competitiva para decisiones ágiles y rentables.</p>
                        <p><strong>Qué trabajamos:</strong></p>
                        <ul>
                            <li>Diseño de cuadros de mando (Dashboards) ejecutivos y definición de KPIs clave por departamento.</li>
                            <li>Análisis de rentabilidad avanzada por cliente, línea de producto, canal o mercado.</li>
                            <li>Integración de datos de ERPs (como sistemas ABAS), CRMs y control de costes industriales/operativos.</li>
                        </ul>
                    </article>
                </div>
                <h3 class="section-heading">B) Servicios para personas y directivos (Coaching Individual)</h3>
                <div class="grid two">
                    <article class="card">
                        <h4>Executive &amp; Career Coaching (Coaching de Carrera Ejecutiva)</h4>
                        <p><strong>Para quién:</strong> Directivos, profesionales Senior o perfiles técnicos que buscan un salto profesional o asumir puestos de responsabilidad directiva.</p>
                        <p><strong>Qué trabajamos:</strong> Transición de carrera, desarrollo de marca personal directiva, habilidades de negociación, liderazgo reflexivo y equilibrio personal-profesional.</p>
                    </article>
                    <article class="card">
                        <h4>Coaching de Rendimiento y Desarrollo Personal</h4>
                        <p><strong>Para quién:</strong> Profesionales que desean mejorar su claridad mental, foco, organización personal y autoliderazgo.</p>
                        <p><strong>Qué trabajamos:</strong> Identificación de fortalezas, superación de bloqueos, gestión de hábitos de alto rendimiento y uso de la tecnología a favor del desarrollo individual.</p>
                    </article>
                </div>
            </div>
        </section>
        <section class="section" id="fortalezas">
            <div class="container">
                <p class="eyebrow">Fortalezas y diferenciación</p>
                <h2>Una propuesta de valor, una visión integral, un impacto real.</h2>
                <ol class="benefits">
                    <li class="accordion">
                        <details name="fortalezas">
                            <summary>
                                <p><strong>Visión Holística (Personas + Tecnología + Datos): </strong> Entendemos la importancia del equilibrio...</p>
                                <span class="accordion_icon" aria-hidden="true"></span>
                            </summary>
                            <div class="accordion_body">
                                <div class="accordion_inner">
                                    Entendemos que la consecución de los objetivos estratégicos de la Dirección y de los propósitos existenciales de la organización —y, por extensión, los resultados— solo pueden alcanzarse y superarse cuando convergen tres palancas fundamentales: personas involucradas y motivadas, una mentalidad grupal orientada a la mejora continua, una tecnología adecuada y una analítica avanzada de datos que permita validar y confirmar los avances realizados. Este enfoque sistémico evita intervenciones parciales y garantiza que la transformación sea sostenible en el tiempo.
                                </div>
                            </div>
                        </details>
                    </li>
                    <li class="accordion">
                        <details name="fortalezas">
                            <summary>
                                <p><strong>Experiencia Directiva Real:</strong> Más de 25 años en la alta dirección, convertidos en criterio práctico.</p>
                                <span class="accordion_icon" aria-hidden="true"></span>
                            </summary>
                            <div class="accordion_body">
                                <div class="accordion_inner">
                                   Hemos atravesado pandemias, guerras, crisis financieras, inflación, escasez de materias primas, competencia desleal, relevos generacionales y obsolescencia tecnológica. También hemos gestionado los retos internos: datos dispersos y poco fiables, descontrol financiero, ausencia de control de costes, mermas y stocks. Esa experiencia nos ha entrenado para <strong>anticipar escenarios, priorizar con criterio y actuar antes de que el problema explote</strong>. Aportamos una visión independiente que permite tomar conciencia de la situación actual y actuar en tiempo oportuno, sin sustituir al equipo interno: complementándolo.
                                </div>
                            </div>
                        </details>
                    </li>
                    <li class="accordion">
                        <details name="fortalezas">
                            <summary>
                                <p><strong>Cultura Data-Driven Accesible:</strong> Traducimos conceptos técnicos y métricas analíticas a un lenguaje directivo y claro.</p>
                                <span class="accordion_icon" aria-hidden="true"></span>
                            </summary>
                            <div class="accordion_body">
                                <div class="accordion_inner">
                                   Traducimos conceptos técnicos y métricas analíticas a un lenguaje directivo y claro, eliminando la brecha entre los equipos técnicos y la alta dirección. Facilitamos que las decisiones estratégicas se fundamenten en datos comprensibles y accionables, sin requerir conocimientos especializados en estadística o programación, y promovemos una cultura en la que el dato se convierte en un activo transversal para toda la organización.
                                </div>
                            </div>
                        </details>
                    </li>
                    <li class="accordion">
                        <details name="fortalezas">
                            <summary>
                                <p><strong>Dato Único y Trazabilidad End-to-End:</strong> Un solo dato, una sola verdad, desde el pedido de venta hasta el cliente.</p>
                                <span class="accordion_icon" aria-hidden="true"></span>
                            </summary>
                            <div class="accordion_body">
                                <div class="accordion_inner">
                                    <p>La dispersión del dato —entre ERP, MES, hojas de cálculo, laboratorio, compras y planificación— es una de las principales fuentes de ineficiencia, sobrecoste y pérdida de trazabilidad en las organizaciones. Por eso trabajamos para que exista una <strong>fuente única de verdad</strong> que acompañe a todo el ciclo operativo: desde que se registra un pedido de venta hasta la entrega final, pasando por cada eslabón intermedio.</p>

                                    <p>Un dato único y gobernado permite, entre otras cosas:</p>

                                    <p>— <strong>Planificación de producción y compras</strong> alineada con la demanda real y con la capacidad disponible.</p>
                                    <p>— <strong>Control de calidad en laboratorio</strong> con trazabilidad completa de lotes y resultados.</p>
                                    <p>— <strong>Control de obsolescencia de componentes del escandallo</strong>, anticipando sustituciones y evitando paradas.</p>
                                    <p>— <strong>Gestión de cambios regulatorios y de informes</strong> con datos consistentes y auditables.</p>
                                    <p>— <strong>Control de caducados</strong> y de mermas, reduciendo pérdidas y riesgos.</p>

                                    <p>No se trata de sustituir necesariamente los sistemas existentes, sino de <strong>integrarlos, gobernarlos y garantizar que el dato fluya íntegro, consistente y trazable</strong> a lo largo de toda la cadena de valor. Es la base sobre la que se sostienen la analítica avanzada, la IA aplicada y cualquier decisión directiva informada.</p>
                                </div>
                            </div>
                        </details>
                    </li>
                    <li class="accordion">
                        <details name="fortalezas">
                            <summary>
                                <p><strong>Capacitación e Inspiración Práctica:</strong> Dinámicas participativas que generan cambios de actitud tangibles desde el primer día.</p>
                                <span class="accordion_icon" aria-hidden="true"></span>
                            </summary>
                            <div class="accordion_body">
                                <div class="accordion_inner">
                                  Diseñamos formaciones y talleres con dinámicas participativas orientadas al aprendizaje experiencial, generando cambios de actitud tangibles desde el primer día. Superamos el modelo formativo tradicional para impulsar una verdadera movilización cultural hacia nuevas formas de trabajo —ágiles, data-driven y centradas en la mejora continua—, con impacto visible en el comportamiento de los equipos y no solo en el conocimiento teórico.
                                </div>
                            </div>
                        </details>
                    </li>
                    <li class="accordion">
                        <details name="fortalezas">
                            <summary>
                                <p><strong>Inteligencia Artificial aplicada:</strong> Integración de herramientas de vanguardia...</p>
                                <span class="accordion_icon" aria-hidden="true"></span>
                            </summary>
                            <div class="accordion_body">
                                <div class="accordion_inner">
                                   Integramos herramientas de vanguardia para ahorrar tiempo gerencial y liberar a las personas de tareas de bajo valor, permitiéndoles concentrarse en actividades de alto impacto. Adoptamos la IA de forma pragmática, como medio y no como fin, priorizando la productividad, la eficiencia operativa y la reasignación del talento humano hacia tareas estratégicas, sin deshumanizar la organización.
                                </div>
                            </div>
                        </details>
                    </li>

                </ol>
            </div>
        </section>
        <section class="section tinted" id="experiencia">
            <div class="container">
                <p class="eyebrow">Trayectoria</p>
                <h2>Experiencia que conecta estrategia y ejecución.</h2>
                <div class="grid two">
                    <article class="card">
                        <h3>Liderazgo y Dirección de Equipos</h3>
                        <p>Acompañamiento, reorganización de layout y dirección de equipos multidisciplinares en sectores industriales competitivos.</p>
                    </article>
                    <article class="card">
                        <h3>Capacitación y Cambio Cultural</h3>
                        <p>Coordinación de procesos de cambio e implantación de nuevas metodologías operativas basadas en la Mejora Continua, incentivando la participación activa del personal.</p>
                    </article>
                    <article class="card">
                        <h3>Transformación Digital y ERP</h3>
                        <p>Liderazgo y acompañamiento en la implantación integral de sistemas ERP, unificando y automatizando procesos y mejorando el clima de colaboración interna.</p>
                    </article>
                    <article class="card">
                        <h3>Control de Gestión y Analítica</h3>
                        <p>Creación de modelos de reporting estratégico para Consejos de Administración orientados a decisiones basadas en datos e indicadores fiables: planificación de la producción, planificación de compras, gestión de personas, control y optimización de existencias, control de calidad en procesos y un largo etcétera.</p>
                    </article>
                </div>
            </div>
        </section>
        <section class="section tinted" id="casos">
            <div class="container">
                <p class="eyebrow">Casos y Resultados</p>
                <h2>Experiencia aplicada, resultados medibles.</h2>
                <p class="intro">Algunos ejemplos representativos del tipo de trabajo que realizamos. Por confidencialidad, omitimos nombres y datos identificativos; los escenarios son representativos de nuestro ámbito de actuación.</p>
                <div class="grid two">
                    <article class="card">
                        <span class="number">01 / INDUSTRIA</span>
                        <h3>Reorganización de planificación y compras</h3>
                        <p><strong>Contexto:</strong> empresa industrial de 120 empleados con descoordinación entre producción, compras y almacén.</p>
                        <p><strong>Intervención:</strong> rediseño del flujo de planificación, unificación del dato de existencias y criterios FIFO, y cuadro de mando de cumplimiento de plazos.</p>
                        <p><strong>Resultado:</strong> reducción del 16% en stock inmovilizado y mejora del cumplimiento de entregas a tiempo en un 99%.</p>
                    </article>
                    <article class="card">
                        <span class="number">02 / INDUSTRIA</span>
                        <h3>Control de mermas y caducados</h3>
                        <p><strong>Contexto:</strong> empresa industrial con pérdidas recurrentes por caducidad y falta de trazabilidad de lotes.</p>
                        <p><strong>Intervención:</strong> implantación de control de caducados, trazabilidad de lote en laboratorio y reporting semanal de mermas por línea.</p>
                        <p><strong>Resultado:</strong> reducción del 95% en mermas por caducidad de lotes.</p>
                    </article>
                    <article class="card">
                        <span class="number">03 / INDUSTRIA</span>
                        <h3>Implantación de ERP y cambio cultural</h3>
                        <p><strong>Contexto:</strong> empresa industrial con datos dispersos en hojas de cálculo y resistencia interna al cambio.</p>
                        <p><strong>Intervención:</strong> acompañamiento en la implantación de ERP, formación por roles y talleres de adopción con dinámicas participativas.</p>
                        <p><strong>Resultado:</strong> unificación del dato en un único sistema y adopción efectiva por el 100% de la plantilla en 9 meses.</p>
                    </article>
                    <article class="card">
                        <span class="number">04 / DIRECCIÓN</span>
                        <h3>Reporting estratégico para Consejo</h3>
                        <p><strong>Contexto:</strong> dirección general sin visibilidad consolidada de rentabilidad por línea de producto y canal.</p>
                        <p><strong>Intervención:</strong> diseño de modelo de costes y cuadro de mando ejecutivo con KPIs por cliente, producto y canal.</p>
                        <p><strong>Resultado:</strong> decisiones de precios y mix de producto basadas en datos, con mejora del margen bruto en dos líneas clave.</p>
                    </article>
                </div>
            </div>
        </section>
        <section class="section" id="contacto">
            <div class="container contact-grid">
                <div>
                    <p class="eyebrow">Contacto</p>
                    <h2>¿Hablamos de impulsar tus equipos y digitalizar tu negocio?</h2>
                    <p>Cuéntanos qué necesitas y preparemos una sesión diagnóstica estratégica.</p>
                    <div class="contact-links">
                        <div class="contact-item">
                            <svg class="contact-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                <rect x="3" y="5" width="18" height="14" rx="2"></rect>
                                <path d="m3 7 9 6 9-6"></path>
                            </svg>
                            <div><strong>Email</strong><br><a href="https://mail.google.com/mail/?view=cm&amp;fs=1&amp;to=ecarolas%40gmail.com" target="_blank" rel="noopener noreferrer" aria-label="Escribir a ecarolas@gmail.com en Gmail (se abre en una pestaña nueva)">ecarolas@gmail.com</a></div>
                        </div>
                        <div class="contact-item">
                            <svg class="contact-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"></path>
                                <circle cx="12" cy="10" r="2.5"></circle>
                            </svg>
                            <div><strong>Ubicación</strong><br>Valencia, España<br>Modalidad presencial y online</div>
                        </div>
                        <div class="contact-item">
                            <svg class="contact-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                <text x="2" y="20" fill="currentColor" font-family="Arial, sans-serif" font-size="21" font-weight="700">in</text>
                            </svg>
                            <div><strong>LinkedIn</strong><br><a href="https://www.linkedin.com/in/emilio-casa%C3%B1-arolas-81502ab7" target="_blank" rel="noopener noreferrer" aria-label="Emilio Casañ Arolas en LinkedIn (se abre en una pestaña nueva)">Emilio Casañ Arolas ↗</a></div>
                        </div>
                    </div>
                </div>
                <form id="contact-form" action="controladores/contacto.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <p class="note">Los campos marcados con * son obligatorios.</p>
                    <div class="fields">
                        <div class="field full"><label for="nombre">Nombre y Apellidos *</label><input id="nombre" name="nombre" autocomplete="name" required maxlength="150"></div>
                        <div class="field full"><label for="email">Correo electrónico *</label><input id="email" name="email" type="email" autocomplete="email" required maxlength="200"></div>
                        <div class="field"><label for="perfil">Empresa / Particular *</label><select id="perfil" name="perfil" required>
                                <option value="">Selecciona una opción</option>
                                <option>Empresa</option>
                                <option>Particular</option>
                            </select></div>
                        <div class="field"><label for="empresa">Nombre de la empresa</label><input id="empresa" name="empresa" autocomplete="organization" maxlength="200"></div>
                        <div class="field"><label for="cargo">Cargo</label><input id="cargo" name="cargo" autocomplete="organization-title" maxlength="150"></div>
                        <div class="field"><label for="servicio">Servicio de Interés *</label><select id="servicio" name="servicio" required>
                                <option value="">Selecciona un servicio</option>
                                <option>Coaching gerencial y dirección</option>
                                <option>Formación y equipos</option>
                                <option>Datos, reporting y BI</option>
                                <option>IA</option>
                                <option>Coaching individual</option>
                            </select></div>
                        <div class="field full"><label for="telefono">Teléfono de contacto</label><input id="telefono" name="telefono" type="tel" autocomplete="tel" maxlength="40"></div>
                        <div class="field full"><label for="mensaje">Mensaje *</label><textarea id="mensaje" name="mensaje" rows="5" required maxlength="4000"></textarea></div>
                    </div>
                    <p class="note">Este formulario abrirá Gmail con un borrador del mensaje. Inicia sesión si te lo solicita, revísalo y envíalo desde allí. No se envía automáticamente.</p>
                    <button class="button" type="submit">Preparar correo de contacto</button>
                    <p class="note success" id="form-status" role="status" aria-live="polite" hidden>La información del formulario se ha enviado y guardado correctamente. Para completar el contacto, abre el borrador de Gmail, revísalo y envíalo.</p>
                    <p id="correo-alternativo" hidden>
                        <a id="abrir-correo" href="https://mail.google.com/mail/?view=cm&amp;fs=1&amp;to=ecarolas%40gmail.com" target="_blank" rel="noopener noreferrer" aria-label="Abrir el correo preparado en Gmail (se abre en una pestaña nueva)">Abrir el correo preparado en Gmail</a>
                    </p>
                    <p class="note">
                        También puedes escribir directamente a
                        <a href="https://mail.google.com/mail/?view=cm&amp;fs=1&amp;to=ecarolas%40gmail.com" target="_blank" rel="noopener noreferrer" aria-label="Escribir a ecarolas@gmail.com en Gmail (se abre en una pestaña nueva)">ecarolas@gmail.com</a>.
                    </p>
                    <noscript>
                        <p>Si tu navegador no admite JavaScript, el formulario se enviará directamente y te contactaremos por email.</p>
                    </noscript>
                </form>
            </div>
        </section>
    </main>
    <footer>
        <div class="container footer-inner"><small>&copy; <?= htmlspecialchars($anioActual, ENT_QUOTES, 'UTF-8') ?> <?= htmlspecialchars($nombreApp, ENT_QUOTES, 'UTF-8') ?>.</small>
            <div><a href="#inicio">Volver al inicio</a><a href="general/login.php">Área privada</a></div>
        </div>
    </footer>
    <script>
            const formulario = document.getElementById('contact-form');
            const estado = document.getElementById('form-status');
            const mensajeExito = estado.textContent;
            const alternativa = document.getElementById('correo-alternativo');
            const enlaceCorreo = document.getElementById('abrir-correo');

            if (formulario && estado && alternativa && enlaceCorreo) {
                formulario.addEventListener('submit', async function(event) {
                    // Impide el envío normal del formulario.
                    event.preventDefault();

                    // Comprueba los campos y muestra los errores de validación.
                    if (!this.reportValidity()) return;

                    // Recoge los datos mediante los atributos name del formulario.
                    const data = new FormData(this);
                    const botonEnviar = this.querySelector('button[type="submit"]');
                    botonEnviar.disabled = true;
                    estado.classList.remove('success');
                    estado.hidden = false;
                    estado.textContent = 'Guardando los datos del contacto...';
                    alternativa.hidden = true;

                    try {
                        const respuesta = await fetch(this.action, {
                            method: this.method,
                            headers: { 'Accept': 'application/json' },
                            body: data
                        });
                        const resultado = await respuesta.json();

                        if (!respuesta.ok || !resultado.success) {
                            throw new Error(resultado.message || 'No se pudieron guardar los datos del contacto.');
                        }
                    } catch (error) {
                        estado.textContent =
                            error instanceof Error
                                ? error.message
                                : 'No se pudieron guardar los datos del contacto. Inténtalo de nuevo.';
                        botonEnviar.disabled = false;
                        return;
                    }

                    // Define las etiquetas y el orden de los datos del mensaje.
                    const fields = [
                        ['nombre', 'Nombre y Apellidos'],
                        ['email', 'Correo electrónico'],
                        ['perfil', 'Empresa / Particular'],
                        ['empresa', 'Empresa'],
                        ['cargo', 'Cargo'],
                        ['servicio', 'Servicio de Interés'],
                        ['telefono', 'Teléfono de contacto'],
                        ['mensaje', 'Mensaje']
                    ];

                    // Construye el cuerpo del correo.
                    const body = fields
                        .map(([key, label]) =>
                            label + ': ' + String(data.get(key) ?? '').trim()
                        )
                        .join('\r\n');

                    // Prepara el asunto con un valor alternativo.
                    const servicio =
                        String(data.get('servicio') ?? '').trim() || 'Consulta general';

                    const subject = 'Sesión Diagnóstica Estratégica - ' + servicio;

                    // Codifica el asunto y el mensaje para incluirlos en la dirección.
                    const gmailUrl =
                        'https://mail.google.com/mail/?view=cm&fs=1&to=ecarolas%40gmail.com&su=' +
                        encodeURIComponent(subject) +
                        '&body=' +
                        encodeURIComponent(body);

                    // Habilita una alternativa para abrir manualmente el borrador en Gmail.
                    enlaceCorreo.href = gmailUrl;
                    alternativa.hidden = false;

                    formulario.reset();
                    estado.classList.add('success');
                    estado.textContent = mensajeExito;
                    botonEnviar.disabled = false;

                    // Abre Gmail directamente, sin depender de un gestor mailto del sistema.
                    //window.location.assign(gmailUrl);
                });
            }
     </script>
</body>
</html>
