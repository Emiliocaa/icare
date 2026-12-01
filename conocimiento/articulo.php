
<?php

require_once __DIR__ . '/cargador-articulos.php';

// ==========================================
// CONFIGURACIÓN
// ==========================================

$tituloWeb = 'Articulo | Icare Coaching ';
$articulos = cargarArticulos();
$articulo = null;
$articulosRelacionados = [];
$idSolicitado = $_GET['id'] ?? '';
$urlVolver = $_GET['volver'] ?? '';

// Solo permitir volver a un ancla de tarjeta válida del índice.
if (!is_string($urlVolver) || !preg_match('/^index\.php#articulo-[a-z0-9-]+-\d+$/', $urlVolver)) {
    $urlVolver = 'index.php';
}


// ==========================================
// FUNCIÓN DE SEGURIDAD
// ==========================================
//$esc es un atajo reutilizable para mostrar los datos de tus 
//artículos como texto HTML, sin repetir htmlspecialchars() en cada línea.
$esc = function ($valor) {
    return htmlspecialchars(
        (string) $valor,
        ENT_QUOTES,
        'UTF-8'
    );
};

// ==========================================
// BUSCAR ARTÍCULO SOLICITADO
// ==========================================

foreach ($articulos as $item) {
    if (
        isset($item['id']) &&
        $item['id'] === $idSolicitado
    ) {

        $articulo = $item;
        break;
    }
}

// ==========================================
// ARTÍCULO NO ENCONTRADO
// ==========================================

if (!$articulo) {

    http_response_code(404);
}

// ==========================================
// ARTÍCULOS RELACIONADOS
// ==========================================

if ($articulo) {
    foreach ($articulos as $item) {

        if (
            isset($item['tematica']) &&
            $item['tematica'] === ($articulo['tematica'] ?? '') &&
            $item['id'] !== $articulo['id']
        ) {

            $articulosRelacionados[] = $item;

        }
    }

    $articulosRelacionados = array_slice(
        $articulosRelacionados,
        0,
        3
    );
}

// ==========================================
// PREPARAR DATOS DEL ARTÍCULO
// ==========================================

$tituloArticulo = $articulo['titulo'] ?? 'Artículo no encontrado';
$resumen = $articulo['resumen'] ?? 'El artículo solicitado no está disponible.';
$categoria = $articulo['categoria'] ?? '';
$fecha = $articulo['fecha'] ?? '';
$tiempoLectura = $articulo['tiempo_lectura'] ?? '';
$imagen = $articulo['imagen'] ?? '';
$alt = $articulo['alt'] ?? $tituloArticulo;
$bloquesContenido = $articulo['contenido'] ?? [];
$tituloWeb = $tituloArticulo . ' | Icare Coaching';

?>

<!DOCTYPE html>
<html lang="es">
<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= $esc($tituloWeb) ?></title>

    <meta
        name="description"
        content="<?= $esc($resumen) ?>"
    >
    <?php if (!$articulo): ?>
        <meta name="robots" content="noindex, nofollow">
    <?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,400,0,0&display=swap" rel="stylesheet">
    <link
        rel="stylesheet"
        href="../general/assets/css/estilos.css"
    >
    <link
        rel="stylesheet"
        href="assets/css/conocimiento.css"
    >
    <link
        rel="stylesheet"
        href="assets/css/articulo.css?v=<?= filemtime(__DIR__ . '/assets/css/articulo.css') ?>"
    >
</head>

<body>
    <a class="skip" href="#contenido">Saltar al contenido</a>
    <?php include __DIR__ . '/header.php'; ?>

    <main class="pagina-articulo" id="contenido">
        <div class="contenedor-articulo">
            <?php if ($articulo): ?>
                <div class="tarjeta-lectura">
                    <header class="cabecera-articulo">
                        <span class="categoria-destacada">

                            <?= $esc($categoria) ?>
                        </span>

                        <h1 class="titulo-articulo">

                            <?= $esc($tituloArticulo) ?>
                        </h1>

                        <p class="resumen-destacado">

                            <?= $esc($resumen) ?>
                        </p>

                        <div class="datos-articulo">
                            <?php if ($fecha !== ''): ?>
                                <time datetime="<?= $esc($fecha) ?>"><?= $esc($fecha) ?></time>
                            <?php endif; ?>

                            <?php if ($fecha !== '' && $tiempoLectura !== ''): ?>

                                <span class="separador-datos">·</span>
                            <?php endif; ?>

                            <?php if ($tiempoLectura !== ''): ?>
                                <span>

                                    <?= $esc($tiempoLectura) ?> min de lectura
                                </span>
                            <?php endif; ?>
                        </div>
                    </header>

                    <article class="contenido-articulo">
                        <!-- IMAGEN LATERAL -->

                        <?php if ($imagen !== ''): ?>
                            <figure class="imagen-lateral-articulo">

                                <img
                                    src="<?= $esc($imagen) ?>"
                                    alt="<?= $esc($alt) ?>"
                                >

                            </figure>
                        <?php endif; ?>

                        <!-- CONTENIDO DINÁMICO DESDE JSON -->

                        <?php if (!empty($bloquesContenido)): ?>
                            <?php foreach ($bloquesContenido as $bloque): ?>
                                <?php

                                $tipo = $bloque['tipo'] ?? '';
                                $texto = $bloque['texto'] ?? '';

                                ?>

                                <?php if ($tipo === 'parrafo'): ?>
                                    <p>

                                        <?= nl2br($esc($texto)) ?>
                                    </p>

                                <?php elseif ($tipo === 'titulo'): ?>
                                    <h2>

                                        <?= $esc($texto) ?>
                                    </h2>

                                <?php elseif ($tipo === 'cita'): ?>
                                    <blockquote class="cita-articulo">

                                        <?= $esc($texto) ?>
                                    </blockquote>

                                <?php elseif ($tipo === 'lista'): ?>
                                    <ul class="lista-articulo">
                                        <?php foreach (($bloque['elementos'] ?? []) as $elemento): ?>
                                            <li>

                                                <?= $esc($elemento) ?>

                                            </li>
                                        <?php endforeach; ?>
                                    </ul>

                                <?php elseif ($tipo === 'imagen'): ?>
                                    <figure class="imagen-contenido-articulo">

                                        <img
                                            src="<?= $esc($bloque['src'] ?? '') ?>"
                                            alt="<?= $esc($bloque['alt'] ?? '') ?>"
                                        >

                                        <?php if (!empty($bloque['pie'])): ?>
                                            <figcaption>

                                                <?= $esc($bloque['pie']) ?>

                                            </figcaption>
                                        <?php endif; ?>
                                    </figure>

                                <?php elseif ($tipo === 'tabla'): ?>
                                    <?php
                                    $encabezados = $bloque['encabezados'] ?? [];
                                    $filas = $bloque['filas'] ?? [];
                                    ?>
                                    <?php if (is_array($encabezados) && $encabezados): ?>
                                        <div
                                            class="tabla-articulo-contenedor"
                                            role="region"
                                            tabindex="0"
                                            aria-label="Tabla de datos del artículo: <?= $esc($tituloArticulo) ?>"
                                        >
                                            <table class="tabla-articulo">
                                                <thead>
                                                    <tr>
                                                        <?php foreach ($encabezados as $encabezado): ?>
                                                            <th scope="col"><?= $esc($encabezado) ?></th>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php if (is_array($filas)): ?>
                                                        <?php foreach ($filas as $fila): ?>
                                                            <?php if (is_array($fila)): ?>
                                                                <tr>
                                                                    <?php foreach ($encabezados as $indice => $encabezado): ?>
                                                                        <td><?= $esc($fila[$indice] ?? '') ?></td>
                                                                    <?php endforeach; ?>
                                                                </tr>
                                                            <?php endif; ?>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php else: ?>

                            <!-- CONTENIDO PROVISIONAL -->

                            <p>

                                <?= nl2br($esc($resumen)) ?>
                            </p>

                            <div class="aviso-contenido">

                                El contenido completo de este artículo estará disponible próximamente.
                            </div>
                        <?php endif; ?>

                        <!-- LIMPIAR EL FLOTADO DE LA IMAGEN -->

                        <div class="limpiar-flotado"></div>
                    </article>

                    <div class="final-articulo">
                        <p>

                            El conocimiento impulsa el cambio.
                        </p>

                        <p>

                            En Icare Coaching creemos que el desarrollo personal y empresarial comienza con nuevas ideas y decisiones conscientes.
                        </p>
                    </div>
                </div>

                <!-- ======================================
                     NAVEGACIÓN DE REGRESO
                ====================================== -->

                <nav class="navegacion-articulo">
                    <a
                        href="<?= $esc($urlVolver) ?>"
                        class="boton-volver"
                    >
                        Volver a Conocimiento
                    </a>

                    <a
                        href="../general/index.php"
                        class="enlace-inicio"
                    >
                        Página principal
                    </a>
                </nav>

                <!-- ======================================
                     ARTÍCULOS RELACIONADOS
                ====================================== -->

                <?php if (!empty($articulosRelacionados)): ?>
                    <section class="relacionados-articulo">
                        <div class="cabecera-relacionados">
                            <span class="eyebrow">

                                CONTINÚA EXPLORANDO
                            </span>

                            <h2>

                                Artículos relacionados
                            </h2>
                        </div>

                        <div class="rejilla-relacionados">
                            <?php foreach ($articulosRelacionados as $relacionado): ?>
                                <article class="tarjeta-relacionada">
                                    <a
                                        href="articulo.php?id=<?= urlencode($relacionado['id']) ?>"
                                        class="imagen-relacionada"
                                    >
                                        <img
                                            src="<?= $esc($relacionado['imagen'] ?? '') ?>"
                                            alt="<?= $esc($relacionado['alt'] ?? '') ?>"
                                        >
                                    </a>

                                    <div class="contenido-relacionado">
                                        <span>

                                            <?= $esc($relacionado['categoria'] ?? '') ?>
                                        </span>

                                        <h3>
                                            <a href="articulo.php?id=<?= urlencode($relacionado['id']) ?>">

                                                <?= $esc($relacionado['titulo'] ?? '') ?>
                                            </a>
                                        </h3>

                                        <p>

                                            <?= $esc($relacionado['resumen'] ?? '') ?>
                                        </p>

                                        <a
                                            href="articulo.php?id=<?= urlencode($relacionado['id']) ?>"
                                            class="leer-relacionado"
                                        >
                                            Leer artículo →
                                        </a>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
            <?php else: ?>

                <!-- ======================================
                     ARTÍCULO NO ENCONTRADO
                ====================================== -->

                <section class="articulo-no-encontrado">
                    <h1>

                        Artículo no encontrado
                    </h1>

                    <p>

                        El artículo que buscas no existe o ha sido trasladado.
                    </p>

                    <a
                        href="index.php"
                        class="boton-volver"
                    >
                        Volver a Conocimiento
                    </a>
                </section>
            <?php endif; ?>
        </div>
    </main>

    <?php

    if (file_exists(__DIR__ . '/footer.php')) {

        include __DIR__ . '/footer.php';
    }
    ?>
</body>
</html>
