<?php

session_start();
header('Content-Type: application/json; charset=utf-8');

$responder = static function (int $estado, array $respuesta): void {
    http_response_code($estado);
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $responder(405, ['success' => false, 'message' => 'Método no permitido.']);
}

$token = $_POST['csrf_token'] ?? '';
if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    $responder(403, ['success' => false, 'message' => 'La sesión ha caducado. Recarga la página.']);
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($userId === false) {
    $responder(401, ['success' => false, 'message' => 'Inicia sesión para editar registros.']);
}

try {
    require_once dirname(__DIR__) . '/general/bdd/conexion.php';

    $usuarioConsulta = $conn->prepare(
        'SELECT u.id, r.`role` AS account_role
        FROM users u
        INNER JOIN `role` r ON r.id_role = u.id_role
        WHERE u.id = :user_id AND u.activo = TRUE
        LIMIT 1'
    );
    $usuarioConsulta->execute(['user_id' => $userId]);
    $usuario = $usuarioConsulta->fetch();
    if (!$usuario) {
        $responder(403, ['success' => false, 'message' => 'La cuenta no tiene acceso al panel.']);
    }

    $esAdministrador = $usuario['account_role'] === 'administrador';
    $empresaSesion = $_SESSION['empresa_id'] ?? 'todas';
    $empresaId = null;
    if ($empresaSesion !== 'todas') {
        $empresaId = filter_var($empresaSesion, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($empresaId === false) {
            $responder(403, ['success' => false, 'message' => 'La empresa seleccionada no es válida.']);
        }
        $empresaConsulta = $conn->prepare(
            'SELECT 1 FROM empresas e
            WHERE e.id = :empresa_id AND e.activa = TRUE
                AND (:es_admin = 1 OR EXISTS (
                    SELECT 1 FROM usuario_empresa ue
                    WHERE ue.empresa_id = e.id AND ue.user_id = :user_id
                ))'
        );
        $empresaConsulta->execute([
            'empresa_id' => $empresaId,
            'es_admin' => $esAdministrador ? 1 : 0,
            'user_id' => $userId,
        ]);
        if (!$empresaConsulta->fetchColumn()) {
            $responder(403, ['success' => false, 'message' => 'No tienes acceso a la empresa seleccionada.']);
        }
    }

    $tabla = $_POST['tabla'] ?? '';
    $claveJson = $_POST['clave'] ?? '';
    $valores = $_POST['valores'] ?? null;
    if (!is_string($tabla) || !is_string($claveJson) || !is_array($valores)) {
        $responder(400, ['success' => false, 'message' => 'La solicitud de edición no es válida.']);
    }

    $tablaConsulta = $conn->prepare(
        'SELECT id FROM tablas_panel WHERE codigo = :tabla AND activa = TRUE LIMIT 1'
    );
    $tablaConsulta->execute(['tabla' => $tabla]);
    $tablaId = $tablaConsulta->fetchColumn();
    if (!$tablaId) {
        $responder(404, ['success' => false, 'message' => 'La tabla no existe o no está habilitada en el panel.']);
    }

    $moduloId = filter_var($_SESSION['modulo_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($moduloId === false) {
        $responder(403, ['success' => false, 'message' => 'Selecciona un módulo antes de editar.']);
    }
    $moduloConsulta = $conn->prepare(
        'SELECT 1
        FROM modulos m
        WHERE m.id = :modulo_id AND m.activo = TRUE
            AND (:es_admin = 1 OR EXISTS (
                SELECT 1 FROM usuario_modulos um
                WHERE um.modulo_id = m.id AND um.user_id = :user_id AND um.activo = TRUE
            ))
            AND EXISTS (
                SELECT 1 FROM modulo_tablas mt
                WHERE mt.modulo_id = m.id AND mt.tabla_id = :tabla_id
            )
        LIMIT 1'
    );
    $moduloConsulta->execute([
        'modulo_id' => $moduloId,
        'es_admin' => $esAdministrador ? 1 : 0,
        'user_id' => $userId,
        'tabla_id' => $tablaId,
    ]);
    if (!$moduloConsulta->fetchColumn()) {
        $responder(403, ['success' => false, 'message' => 'La tabla no pertenece a un módulo al que tengas acceso.']);
    }

    if (!$esAdministrador) {
        $permisoTabla = $conn->prepare(
            'SELECT 1
            FROM modulo_tablas mt
            INNER JOIN usuario_modulos um ON um.modulo_id = mt.modulo_id
            INNER JOIN usuario_tabla_permisos utp ON utp.tabla_id = mt.tabla_id AND utp.user_id = um.user_id
            WHERE mt.tabla_id = :tabla_id
                AND um.user_id = :user_id
                AND um.modulo_id = :modulo_id
                AND um.activo = TRUE
                AND utp.puede_leer = TRUE
                AND utp.puede_editar = TRUE
            LIMIT 1'
        );
        $permisoTabla->execute([
            'tabla_id' => $tablaId,
            'user_id' => $userId,
            'modulo_id' => $moduloId,
        ]);
        if (!$permisoTabla->fetchColumn()) {
            $responder(403, ['success' => false, 'message' => 'No tienes permiso para editar esta tabla.']);
        }
    }

    $permisosUsuario = [
        'users' => ['name', 'surnames'],
        'tasks' => ['title', 'description', 'end_task'],
        'contact_requests' => ['nombre', 'email', 'perfil', 'empresa', 'cargo', 'servicio', 'telefono', 'mensaje'],
    ];
    if (!$esAdministrador && !isset($permisosUsuario[$tabla])) {
        $responder(403, ['success' => false, 'message' => 'No tienes permiso para editar registros de esta tabla.']);
    }

    $tablaSql = '`' . str_replace('`', '``', $tabla) . '`';
    $columnasDb = $conn->query('SHOW FULL COLUMNS FROM ' . $tablaSql)->fetchAll();
    $columnasPorNombre = [];
    foreach ($columnasDb as $columna) {
        $columnasPorNombre[$columna['Field']] = $columna;
    }

    $clavesDb = $conn->query("SHOW KEYS FROM $tablaSql WHERE Key_name = 'PRIMARY'")->fetchAll();
    usort($clavesDb, static fn(array $a, array $b): int => (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index']);
    $camposClave = array_column($clavesDb, 'Column_name');
    $clave = json_decode($claveJson, true);
    if (!$camposClave || !is_array($clave) || array_diff($camposClave, array_keys($clave)) || array_diff(array_keys($clave), $camposClave)) {
        $responder(400, ['success' => false, 'message' => 'No se pudo identificar el registro.']);
    }

    $condiciones = [];
    $parametros = [];
    foreach ($camposClave as $indice => $campo) {
        if (!is_scalar($clave[$campo]) || !isset($columnasPorNombre[$campo])) {
            $responder(400, ['success' => false, 'message' => 'La clave del registro no es válida.']);
        }
        $placeholder = 'pk_' . $indice;
        $condiciones[] = 't.`' . str_replace('`', '``', $campo) . '` = :' . $placeholder;
        $parametros[$placeholder] = (string) $clave[$campo];
    }

    if (!$esAdministrador) {
        if ($tabla === 'users') {
            $condiciones[] = 't.`id` = :scope_user';
            $parametros['scope_user'] = $userId;
        } elseif ($tabla === 'tasks') {
            $condiciones[] = 't.`user_id` = :scope_user';
            $parametros['scope_user'] = $userId;
        } elseif ($tabla === 'contact_requests') {
            $condiciones[] = 't.`users_id` = :scope_user';
            $parametros['scope_user'] = $userId;
        }
    } elseif ($empresaId !== null) {
        if ($tabla === 'empresas') {
            $condiciones[] = 't.`id` = :scope_empresa AND t.`activa` = TRUE';
            $parametros['scope_empresa'] = $empresaId;
        } elseif ($tabla === 'usuario_empresa') {
            $condiciones[] = 't.`empresa_id` = :scope_empresa';
            $parametros['scope_empresa'] = $empresaId;
        } elseif (in_array($tabla, ['users', 'activaciones'], true)) {
            $userField = $tabla === 'users' ? 'id' : 'user_id';
            $condiciones[] = 'EXISTS (
                SELECT 1 FROM usuario_empresa ue
                WHERE ue.user_id = t.`' . $userField . '` AND ue.empresa_id = :scope_empresa
            )';
            $parametros['scope_empresa'] = $empresaId;
        } elseif (in_array($tabla, ['tasks', 'contact_requests'], true)) {
            $userField = $tabla === 'tasks' ? 'user_id' : 'users_id';
            $condiciones[] = 'EXISTS (
                SELECT 1 FROM usuario_empresa ue
                WHERE ue.user_id = t.`' . $userField . '` AND ue.empresa_id = :scope_empresa
            )';
            $parametros['scope_empresa'] = $empresaId;
        } elseif ($tabla === 'departamentos' || $tabla === 'task_boards') {
            $condiciones[] = 't.`empresa_id` = :scope_empresa';
            $parametros['scope_empresa'] = $empresaId;
        } elseif (in_array($tabla, ['task_lists', 'task_board_members'], true)) {
            $condiciones[] = 'EXISTS (SELECT 1 FROM task_boards b WHERE b.id = t.`board_id` AND b.empresa_id = :scope_empresa)';
            $parametros['scope_empresa'] = $empresaId;
        } elseif ($tabla === 'task_shared_users') {
            $condiciones[] = 'EXISTS (SELECT 1 FROM tasks task_row INNER JOIN task_boards b ON b.id = task_row.board_id WHERE task_row.id = t.`task_id` AND b.empresa_id = :scope_empresa)';
            $parametros['scope_empresa'] = $empresaId;
        }
    }

    $seleccion = $conn->prepare('SELECT t.* FROM ' . $tablaSql . ' AS t WHERE ' . implode(' AND ', $condiciones) . ' LIMIT 1');
    $seleccion->execute($parametros);
    $registro = $seleccion->fetch();
    if (!$registro) {
        $responder(404, ['success' => false, 'message' => 'El registro ya no existe o no tienes acceso a él.']);
    }

    $actualizaciones = [];
    $valoresSql = [];
    foreach ($valores as $campo => $valor) {
        if (!is_string($campo) || !isset($columnasPorNombre[$campo]) || !is_string($valor)) {
            $responder(400, ['success' => false, 'message' => 'Hay campos de edición no válidos.']);
        }
        $meta = $columnasPorNombre[$campo];
        $tipoOriginal = $meta['Type'];
        $tipo = strtolower($tipoOriginal);
        $esClave = in_array($campo, $camposClave, true);
        $esProtegido = in_array(strtolower($campo), ['password', 'token_hash'], true);
        $esGenerado = str_contains(strtolower($meta['Extra']), 'auto_increment')
            || str_contains(strtolower($meta['Extra']), 'generated');
        $campoDeAlcanceEmpresa = $empresaId !== null && in_array(
            [$tabla, $campo],
            [
                ['empresas', 'activa'], ['activaciones', 'user_id'],
                ['tasks', 'user_id'], ['tasks', 'board_id'], ['tasks', 'list_id'],
                ['tasks', 'created_by'], ['tasks', 'assigned_user_id'],
                ['contact_requests', 'users_id'],
                ['departamentos', 'empresa_id'],
                ['task_boards', 'empresa_id'], ['task_boards', 'departamento_id'],
            ],
            true
        );
        $campoPermitido = $esAdministrador
            ? (!$esClave && !$esProtegido && !$esGenerado && !$campoDeAlcanceEmpresa)
            : (in_array($campo, $permisosUsuario[$tabla] ?? [], true) && !$esClave);
        if (!$campoPermitido) {
            $responder(403, ['success' => false, 'message' => 'No puedes modificar uno de los campos enviados.']);
        }

        if ($valor === '' && $meta['Null'] === 'YES') {
            $valor = null;
        } elseif ($valor === '' && $meta['Null'] !== 'YES') {
            $responder(400, ['success' => false, 'message' => 'El campo "' . $campo . '" es obligatorio.']);
        }

        if ($valor !== null && preg_match('/^(datetime|timestamp)/i', $tipo) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $valor)) {
            $valor = str_replace('T', ' ', $valor) . ':00';
        } elseif ($valor !== null && preg_match('/^time/i', $tipo) && preg_match('/^\d{2}:\d{2}$/', $valor)) {
            $valor .= ':00';
        }

        if ($tabla === 'departamentos' && $campo === 'responsible_user_id' && $valor !== null) {
            $responsableDepartamento = $conn->prepare('SELECT 1
                FROM usuario_empresa ue
                INNER JOIN users u ON u.id = ue.user_id
                WHERE ue.user_id = :user_id AND ue.empresa_id = :empresa_id AND u.activo = TRUE
                LIMIT 1');
            $responsableDepartamento->execute([
                'user_id' => $valor,
                'empresa_id' => (int) $registro['empresa_id'],
            ]);
            if (!$responsableDepartamento->fetchColumn()) {
                $responder(400, ['success' => false, 'message' => 'El responsable debe ser un usuario activo vinculado a la empresa del departamento.']);
            }
        }

        if ($valor !== null && preg_match('/^enum\((.*)\)$/i', $tipoOriginal, $coincidencia)) {
            preg_match_all("/'((?:\\\\.|[^'])*)'/", $coincidencia[1], $opciones);
            $opcionesEnum = array_map(static fn(string $opcion): string => stripcslashes($opcion), $opciones[1]);
            if (!in_array($valor, $opcionesEnum, true)) {
                $responder(400, ['success' => false, 'message' => 'El valor seleccionado para "' . $campo . '" no es válido.']);
            }
        } elseif ($valor !== null && preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint|decimal|numeric|float|double|real)/i', $tipo)) {
            if (!is_numeric($valor)) {
                $responder(400, ['success' => false, 'message' => 'El valor de "' . $campo . '" debe ser numérico.']);
            }
            if (preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint)/i', $tipo) && filter_var($valor, FILTER_VALIDATE_INT) === false) {
                $responder(400, ['success' => false, 'message' => 'El valor de "' . $campo . '" debe ser un número entero.']);
            }
        }

        $placeholder = 'valor_' . count($actualizaciones);
        $actualizaciones[] = '`' . str_replace('`', '``', $campo) . '` = :' . $placeholder;
        $valoresSql[$placeholder] = $valor;
    }

    if (!$actualizaciones) {
        $responder(400, ['success' => false, 'message' => 'No se recibieron campos para guardar.']);
    }

    $guardar = $conn->prepare(
        'UPDATE ' . $tablaSql . ' AS t SET ' . implode(', ', $actualizaciones)
        . ' WHERE ' . implode(' AND ', $condiciones)
    );
    $guardar->execute($valoresSql + $parametros);

    $seleccion->execute($parametros);
    $actualizado = $seleccion->fetch();
    if (!$actualizado) {
        $responder(404, ['success' => false, 'message' => 'No se pudo recuperar el registro actualizado.']);
    }
    if ($tabla === 'departamentos' && array_key_exists('responsible_user_id', $actualizado)) {
        $nombreResponsable = $conn->prepare('SELECT CONCAT_WS(" ", name, surnames) FROM users WHERE id = :user_id');
        $nombreResponsable->execute(['user_id' => $actualizado['responsible_user_id']]);
        $actualizado['responsible_user_label'] = (string) ($nombreResponsable->fetchColumn() ?: '');
    }
    unset($actualizado['password'], $actualizado['token_hash']);
    $responder(200, ['success' => true, 'message' => 'Los cambios se han guardado.', 'registro' => $actualizado]);
} catch (PDOException $error) {
    error_log('Error al editar un registro del panel: ' . $error->getMessage());
    $mensaje = $error->getCode() === '23000'
        ? 'El cambio incumple una restricción de la base de datos (por ejemplo, un valor duplicado o una relación inexistente).'
        : 'No se pudieron guardar los cambios. Revisa los valores e inténtalo de nuevo.';
    $responder(400, ['success' => false, 'message' => $mensaje]);
}
