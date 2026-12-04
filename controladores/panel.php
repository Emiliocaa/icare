<?php

session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: ../general/login.php', true, 303);
    exit;
}

try {
    require_once dirname(__DIR__) . '/general/bdd/conexion.php';

    $panelEmpresas = [];
    $panelEsAdministrador = false;
    $usuarioConsulta = $conn->prepare(
        'SELECT
            u.id,
            u.name,
            u.surnames,
            u.email,
            u.id_role,
            r.`role` AS account_role
        FROM users u
        INNER JOIN `role` r ON r.id_role = u.id_role
        WHERE u.id = :user_id
            AND u.activo = TRUE
        LIMIT 1'
    );
    $usuarioConsulta->execute(['user_id' => $_SESSION['user_id']]);
    $acceso = $usuarioConsulta->fetch();

    if ($acceso) {
        $panelEsAdministrador = $acceso['account_role'] === 'administrador';

        if (!$panelEsAdministrador) {
            $moduloAccesoConsulta = $conn->prepare(
                'SELECT 1
                FROM usuario_modulos um
                INNER JOIN modulos m ON m.id = um.modulo_id
                WHERE um.user_id = :user_id
                    AND um.activo = TRUE
                    AND m.activo = TRUE
                LIMIT 1'
            );
            $moduloAccesoConsulta->execute([
                'user_id' => $_SESSION['user_id'],
            ]);
            if (!$moduloAccesoConsulta->fetchColumn()) {
                http_response_code(403);
                exit('Tu cuenta no tiene acceso a este módulo.');
            }
        }

        if ($panelEsAdministrador) {
            $empresasConsulta = $conn->query(
                'SELECT id, nombre
                FROM empresas
                WHERE activa = TRUE
                ORDER BY nombre, id'
            );
        } else {
            $empresasConsulta = $conn->prepare(
                'SELECT e.id, e.nombre, ue.rol
                FROM usuario_empresa ue
                INNER JOIN empresas e ON e.id = ue.empresa_id
                WHERE ue.user_id = :user_id AND e.activa = TRUE
                ORDER BY e.nombre, e.id'
            );
            $empresasConsulta->execute(['user_id' => $_SESSION['user_id']]);
        }

        $panelEmpresas = $empresasConsulta->fetchAll();
    }
} catch (PDOException $error) {
    error_log('Error al validar la sesión del panel: ' . $error->getMessage());
    http_response_code(500);
    echo 'No se pudo cargar el panel. Inténtalo más tarde.';
    exit;
}

if (!$acceso) {
    $_SESSION = [];
    session_destroy();
    header('Location: ../general/login.php', true, 303);
    exit;
}

$panelUser = [
    'id' => (int) $acceso['id'],
    'nombre' => $acceso['name'],
    'apellidos' => $acceso['surnames'],
    'email' => $acceso['email'],
    'id_role' => (int) $acceso['id_role'],
    'role' => $acceso['account_role'],
];

if ($panelEsAdministrador) {
    $modulosConsulta = $conn->query(
        'SELECT id, codigo, nombre, descripcion
        FROM modulos
        WHERE activo = TRUE
        ORDER BY orden, nombre, id'
    );
} else {
    $modulosConsulta = $conn->prepare(
        'SELECT m.id, m.codigo, m.nombre, m.descripcion
        FROM usuario_modulos um
        INNER JOIN modulos m ON m.id = um.modulo_id
        WHERE um.user_id = :user_id
            AND um.activo = TRUE
            AND m.activo = TRUE
        ORDER BY m.orden, m.nombre, m.id'
    );
    $modulosConsulta->execute(['user_id' => $panelUser['id']]);
}
$panelModulos = $modulosConsulta->fetchAll();
$moduloSolicitado = $_GET['modulo'] ?? null;
if ($moduloSolicitado !== null) {
    $moduloSolicitadoId = filter_var($moduloSolicitado, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $moduloAutorizado = null;
    foreach ($panelModulos as $moduloDisponible) {
        if ($moduloSolicitadoId !== false && (int) $moduloDisponible['id'] === $moduloSolicitadoId) {
            $moduloAutorizado = $moduloDisponible;
            break;
        }
    }
    if ($moduloAutorizado === null) {
        http_response_code(403);
        exit('No tienes acceso al módulo seleccionado.');
    }
    $_SESSION['modulo_id'] = (int) $moduloAutorizado['id'];
}

$moduloSesionId = filter_var($_SESSION['modulo_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$panelModulo = null;
foreach ($panelModulos as $moduloDisponible) {
    if ($moduloSesionId !== false && (int) $moduloDisponible['id'] === $moduloSesionId) {
        $panelModulo = $moduloDisponible;
        break;
    }
}
if ($panelModulo === null && $panelModulos) {
    $panelModulo = $panelModulos[0];
    $_SESSION['modulo_id'] = (int) $panelModulo['id'];
}
$panelElementos = [];
$panelPuedeGestionarAutorizaciones = false;
if ($panelModulo) {
    $elementosConsulta = $conn->prepare(
        'SELECT ep.codigo, ep.nombre
        FROM modulo_elementos me
        INNER JOIN elementos_panel ep ON ep.id = me.elemento_id
        WHERE me.modulo_id = :modulo_id AND ep.activo = TRUE
        ORDER BY me.orden, ep.nombre'
    );
    $elementosConsulta->execute(['modulo_id' => (int) $panelModulo['id']]);
    $panelElementos = $elementosConsulta->fetchAll();
    foreach ($panelElementos as $elementoPanel) {
        if ($elementoPanel['codigo'] === 'autorizaciones') {
            $panelPuedeGestionarAutorizaciones = true;
            break;
        }
    }
}
$panelPuedeGestionarAutorizaciones = $panelEsAdministrador && $panelPuedeGestionarAutorizaciones;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $accion = $_POST['accion'] ?? '';
    $empresaRecibida = $_POST['empresa_id'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        http_response_code(403);
        exit('La solicitud ha caducado. Recarga la página e inténtalo de nuevo.');
    }

    if ($accion !== 'cambiar_empresa' || !is_string($empresaRecibida)) {
        http_response_code(400);
        exit('La solicitud no es válida.');
    }

    if ($empresaRecibida === 'todas') {
        $_SESSION['empresa_id'] = 'todas';
    } else {
        $empresaId = filter_var(
            $empresaRecibida,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $empresaAsignada = false;

        foreach ($panelEmpresas as $empresa) {
            if ($empresaId !== false && (int) $empresa['id'] === $empresaId) {
                $empresaAsignada = true;
                break;
            }
        }

        if (!$empresaAsignada) {
            http_response_code(403);
            exit('La empresa seleccionada no está asignada a esta cuenta.');
        }

        $_SESSION['empresa_id'] = $empresaId;
    }
    $_SESSION['empresa_selector_inicializado'] = true;

    header('Location: index.php', true, 303);
    exit;
}

$empresaContextoSolicitada = filter_var(
    $_GET['contexto_empresa_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
if ($empresaContextoSolicitada !== false) {
    foreach ($panelEmpresas as $empresaContexto) {
        if ((int) $empresaContexto['id'] === $empresaContextoSolicitada) {
            $_SESSION['empresa_id'] = $empresaContextoSolicitada;
            $_SESSION['empresa_selector_inicializado'] = true;
            break;
        }
    }
}

$empresaSeleccionadaId = $_SESSION['empresa_id'] ?? null;
$panelEmpresa = null;

if (empty($_SESSION['empresa_selector_inicializado'])) {
    $empresaSeleccionadaId = 'todas';
    $_SESSION['empresa_id'] = $empresaSeleccionadaId;
    $_SESSION['empresa_selector_inicializado'] = true;
} elseif ($empresaSeleccionadaId === null) {
    $empresaSeleccionadaId = 'todas';
    $_SESSION['empresa_id'] = $empresaSeleccionadaId;
}

if ($empresaSeleccionadaId !== 'todas') {
    foreach ($panelEmpresas as $empresa) {
        if ((int) $empresa['id'] === (int) $empresaSeleccionadaId) {
            $panelEmpresa = [
                'id' => (int) $empresa['id'],
                'nombre' => $empresa['nombre'],
            ];
            break;
        }
    }
}

if ($empresaSeleccionadaId !== 'todas' && $panelEmpresa === null) {
    $panelEmpresa = $panelEmpresas
        ? [
            'id' => (int) $panelEmpresas[0]['id'],
            'nombre' => $panelEmpresas[0]['nombre'],
        ]
        : null;
    $_SESSION['empresa_id'] = $panelEmpresa['id'] ?? 'todas';
}
