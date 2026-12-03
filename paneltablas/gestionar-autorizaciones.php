<?php

session_start();

$volver = static function (string $tipo, string $mensaje): void {
    $_SESSION['flash_autorizaciones'] = [
        'tipo' => $tipo,
        'mensaje' => $mensaje,
    ];
    header('Location: index.php?seccion=autorizaciones', true, 303);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método no permitido.');
}

$token = $_POST['csrf_token'] ?? '';
if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    $volver('error', 'La sesión ha caducado. Recarga la página e inténtalo de nuevo.');
}

$userIdSesion = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($userIdSesion === false) {
    http_response_code(401);
    exit('Inicia sesión para administrar los permisos.');
}

try {
    require_once dirname(__DIR__) . '/general/bdd/conexion.php';

    $cuentaConsulta = $conn->prepare(
        'SELECT r.`role` AS account_role
        FROM users u
        INNER JOIN `role` r ON r.id_role = u.id_role
        WHERE u.id = :user_id AND u.activo = TRUE
        LIMIT 1'
    );
    $cuentaConsulta->execute(['user_id' => $userIdSesion]);
    if ($cuentaConsulta->fetchColumn() !== 'administrador') {
        http_response_code(403);
        exit('Solo el administrador puede gestionar módulos y permisos.');
    }

    $moduloSesionId = filter_var($_SESSION['modulo_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($moduloSesionId === false) {
        http_response_code(403);
        exit('Selecciona el módulo que contiene esta herramienta.');
    }
    $herramientaAutorizada = $conn->prepare(
        'SELECT 1
        FROM modulo_elementos me
        INNER JOIN elementos_panel ep ON ep.id = me.elemento_id
        INNER JOIN modulos m ON m.id = me.modulo_id
        WHERE me.modulo_id = :modulo_id
            AND ep.codigo = :codigo
            AND ep.activo = TRUE
            AND m.activo = TRUE
        LIMIT 1'
    );
    $herramientaAutorizada->execute([
        'modulo_id' => $moduloSesionId,
        'codigo' => 'autorizaciones',
    ]);
    if (!$herramientaAutorizada->fetchColumn()) {
        http_response_code(403);
        exit('Esta herramienta no está asignada al módulo seleccionado.');
    }

    $accion = $_POST['accion'] ?? '';
    if (!is_string($accion)) {
        $volver('error', 'La acción solicitada no es válida.');
    }

    if ($accion === 'crear_modulo') {
        $codigo = $_POST['codigo'] ?? '';
        $nombre = $_POST['nombre'] ?? '';
        $descripcion = $_POST['descripcion'] ?? '';
        if (!is_string($codigo)) {
            $volver('error', 'El código del módulo no es válido.');
        }
        $codigo = strtolower(trim($codigo));
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,79}$/', $codigo)) {
            $volver('error', 'El código debe tener entre 2 y 80 caracteres: letras minúsculas, números, guion o guion bajo, sin espacios.');
        }
        if (!is_string($nombre) || trim($nombre) === '' || mb_strlen(trim($nombre), 'UTF-8') > 120) {
            $volver('error', 'El nombre es obligatorio y no puede superar los 120 caracteres.');
        }
        if (!is_string($descripcion) || mb_strlen(trim($descripcion), 'UTF-8') > 500) {
            $volver('error', 'La descripción no puede superar los 500 caracteres.');
        }

        $crear = $conn->prepare(
            'INSERT INTO modulos (codigo, nombre, descripcion, activo, orden)
            VALUES (:codigo, :nombre, :descripcion, TRUE, 0)'
        );
        $crear->execute([
            'codigo' => $codigo,
            'nombre' => trim($nombre),
            'descripcion' => trim($descripcion) !== '' ? trim($descripcion) : null,
        ]);
        $volver('ok', 'Módulo creado. Ahora puedes asociarle tablas y asignar usuarios.');
    }

    if ($accion === 'guardar_modulo') {
        $moduloId = filter_var($_POST['modulo_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $nombre = $_POST['nombre'] ?? '';
        $descripcion = $_POST['descripcion'] ?? '';
        $tablasRecibidas = $_POST['tablas'] ?? [];
        $elementosRecibidos = $_POST['elementos'] ?? [];
        if (
            $moduloId === false
            || !is_string($nombre)
            || trim($nombre) === ''
            || mb_strlen(trim($nombre), 'UTF-8') > 120
            || !is_string($descripcion)
            || mb_strlen(trim($descripcion), 'UTF-8') > 500
            || !is_array($tablasRecibidas)
            || !is_array($elementosRecibidos)
        ) {
            $volver('error', 'Los datos del módulo no son válidos.');
        }

        $moduloExiste = $conn->prepare('SELECT 1 FROM modulos WHERE id = :id LIMIT 1');
        $moduloExiste->execute(['id' => $moduloId]);
        if (!$moduloExiste->fetchColumn()) {
            $volver('error', 'El módulo seleccionado ya no existe.');
        }

        $tablaIds = [];
        foreach ($tablasRecibidas as $tablaIdRecibida) {
            $tablaId = filter_var($tablaIdRecibida, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($tablaId === false) {
                $volver('error', 'La selección de tablas no es válida.');
            }
            $tablaIds[] = (int) $tablaId;
        }
        $tablaIds = array_values(array_unique($tablaIds));
        if ($tablaIds) {
            $tablasActivas = $conn->query('SELECT id FROM tablas_panel WHERE activa = TRUE')->fetchAll(PDO::FETCH_COLUMN);
            if (array_diff($tablaIds, array_map('intval', $tablasActivas))) {
                $volver('error', 'Una de las tablas seleccionadas no está activa en el catálogo.');
            }
        }

        $elementoIds = [];
        foreach ($elementosRecibidos as $elementoIdRecibido) {
            $elementoId = filter_var($elementoIdRecibido, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($elementoId === false) {
                $volver('error', 'La selección de herramientas no es válida.');
            }
            $elementoIds[] = (int) $elementoId;
        }
        $elementoIds = array_values(array_unique($elementoIds));
        if ($elementoIds) {
            $elementosActivos = $conn->query('SELECT id FROM elementos_panel WHERE activo = TRUE')->fetchAll(PDO::FETCH_COLUMN);
            if (array_diff($elementoIds, array_map('intval', $elementosActivos))) {
                $volver('error', 'Una de las herramientas seleccionadas no está activa.');
            }
        }

        $conn->beginTransaction();
        $actualizarModulo = $conn->prepare(
            'UPDATE modulos
            SET nombre = :nombre, descripcion = :descripcion, activo = :activo
            WHERE id = :id'
        );
        $actualizarModulo->execute([
            'nombre' => trim($nombre),
            'descripcion' => trim($descripcion) !== '' ? trim($descripcion) : null,
            'activo' => isset($_POST['activo']) ? 1 : 0,
            'id' => $moduloId,
        ]);
        $eliminarTablas = $conn->prepare('DELETE FROM modulo_tablas WHERE modulo_id = :modulo_id');
        $eliminarTablas->execute(['modulo_id' => $moduloId]);
        $insertarTabla = $conn->prepare(
            'INSERT INTO modulo_tablas (modulo_id, tabla_id, orden)
            VALUES (:modulo_id, :tabla_id, :orden)'
        );
        foreach ($tablaIds as $orden => $tablaId) {
            $insertarTabla->execute([
                'modulo_id' => $moduloId,
                'tabla_id' => $tablaId,
                'orden' => $orden,
            ]);
        }

        $eliminarElementos = $conn->prepare('DELETE FROM modulo_elementos WHERE modulo_id = :modulo_id');
        $eliminarElementos->execute(['modulo_id' => $moduloId]);
        $insertarElemento = $conn->prepare(
            'INSERT INTO modulo_elementos (modulo_id, elemento_id, orden)
            VALUES (:modulo_id, :elemento_id, :orden)'
        );
        foreach ($elementoIds as $orden => $elementoId) {
            $insertarElemento->execute([
                'modulo_id' => $moduloId,
                'elemento_id' => $elementoId,
                'orden' => $orden,
            ]);
        }

        $herramientasDisponibles = (int) $conn->query(
            "SELECT COUNT(*)
            FROM modulo_elementos me
            INNER JOIN elementos_panel ep ON ep.id = me.elemento_id
            INNER JOIN modulos m ON m.id = me.modulo_id
            WHERE ep.codigo = 'autorizaciones' AND ep.activo = TRUE AND m.activo = TRUE"
        )->fetchColumn();
        if ($herramientasDisponibles === 0) {
            $conn->rollBack();
            $volver('error', 'La herramienta de permisos debe permanecer asignada al menos a un módulo activo.');
        }
        $conn->commit();
        $volver('ok', 'Módulo, tablas y herramientas asociadas guardados.');
    }

    if ($accion === 'guardar_modulos_usuario') {
        $usuarioId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $modulosRecibidos = $_POST['modulos'] ?? [];
        if ($usuarioId === false || !is_array($modulosRecibidos)) {
            $volver('error', 'La selección de módulos del usuario no es válida.');
        }
        $usuarioExiste = $conn->prepare('SELECT 1 FROM users WHERE id = :id LIMIT 1');
        $usuarioExiste->execute(['id' => $usuarioId]);
        if (!$usuarioExiste->fetchColumn()) {
            $volver('error', 'El usuario seleccionado ya no existe.');
        }

        $modulosDisponibles = $conn->query('SELECT id FROM modulos')->fetchAll(PDO::FETCH_COLUMN);
        $modulosDisponibles = array_fill_keys(array_map('intval', $modulosDisponibles), true);
        $conn->beginTransaction();
        $borrarAsignaciones = $conn->prepare('DELETE FROM usuario_modulos WHERE user_id = :user_id');
        $borrarAsignaciones->execute(['user_id' => $usuarioId]);
        $insertarAsignacion = $conn->prepare(
            'INSERT INTO usuario_modulos (user_id, modulo_id, rol, activo)
            VALUES (:user_id, :modulo_id, :rol, TRUE)'
        );
        foreach ($modulosRecibidos as $moduloIdRecibido => $datosAsignacion) {
            if (!is_array($datosAsignacion) || !isset($datosAsignacion['activo'])) {
                continue;
            }
            $moduloId = filter_var((string) $moduloIdRecibido, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $rol = $datosAsignacion['rol'] ?? 'lector';
            if ($moduloId === false || !isset($modulosDisponibles[$moduloId]) || !in_array($rol, ['lector', 'editor', 'gestor'], true)) {
                $conn->rollBack();
                $volver('error', 'Hay un módulo o rol no válido en la selección.');
            }
            $insertarAsignacion->execute([
                'user_id' => $usuarioId,
                'modulo_id' => $moduloId,
                'rol' => $rol,
            ]);
        }
        $conn->commit();
        $volver('ok', 'Accesos a módulos guardados.');
    }

    if ($accion === 'guardar_permisos_tabla') {
        $usuarioId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $permisosRecibidos = $_POST['permisos'] ?? [];
        if ($usuarioId === false || !is_array($permisosRecibidos)) {
            $volver('error', 'Los permisos recibidos no son válidos.');
        }
        $usuarioExiste = $conn->prepare('SELECT 1 FROM users WHERE id = :id LIMIT 1');
        $usuarioExiste->execute(['id' => $usuarioId]);
        if (!$usuarioExiste->fetchColumn()) {
            $volver('error', 'El usuario seleccionado ya no existe.');
        }

        $tablasActivas = $conn->query('SELECT id FROM tablas_panel WHERE activa = TRUE')->fetchAll(PDO::FETCH_COLUMN);
        $guardarPermiso = $conn->prepare(
            'INSERT INTO usuario_tabla_permisos
                (user_id, tabla_id, puede_leer, puede_crear, puede_editar, puede_eliminar)
            VALUES (:user_id, :tabla_id, :puede_leer, :puede_crear, :puede_editar, :puede_eliminar)
            ON DUPLICATE KEY UPDATE
                puede_leer = VALUES(puede_leer),
                puede_crear = VALUES(puede_crear),
                puede_editar = VALUES(puede_editar),
                puede_eliminar = VALUES(puede_eliminar)'
        );
        $conn->beginTransaction();
        foreach ($tablasActivas as $tablaId) {
            $campos = $permisosRecibidos[(string) $tablaId] ?? [];
            if (!is_array($campos)) {
                $campos = [];
            }
            $puedeLeer = isset($campos['puede_leer']);
            $guardarPermiso->execute([
                'user_id' => $usuarioId,
                'tabla_id' => (int) $tablaId,
                'puede_leer' => $puedeLeer ? 1 : 0,
                'puede_crear' => $puedeLeer && isset($campos['puede_crear']) ? 1 : 0,
                'puede_editar' => $puedeLeer && isset($campos['puede_editar']) ? 1 : 0,
                'puede_eliminar' => $puedeLeer && isset($campos['puede_eliminar']) ? 1 : 0,
            ]);
        }
        $conn->commit();
        $volver('ok', 'Permisos de tablas guardados. Las operaciones de escritura se aplican además de las reglas de alcance de filas.');
    }

    $volver('error', 'La acción solicitada no está disponible.');
} catch (Throwable $error) {
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Error al gestionar módulos y permisos: ' . $error->getMessage());
    if ($error instanceof PDOException && (string) $error->getCode() === '23000') {
        $mensaje = ($accion ?? '') === 'crear_modulo'
            ? 'Ya existe un módulo con ese código. Elige otro código.'
            : 'No se pudo guardar: hay una relación duplicada o no válida.';
    } else {
        $mensaje = 'No se pudieron guardar los cambios. Revisa los datos e inténtalo de nuevo.';
    }
    $volver('error', $mensaje);
}
