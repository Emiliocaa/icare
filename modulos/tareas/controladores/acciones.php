<?php

session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['user_id'])) {
    http_response_code(405);
    exit('Solicitud no permitida.');
}

require_once dirname(__DIR__, 3) . '/general/bdd/conexion.php';

$usuarioId = (int) $_SESSION['user_id'];
$usuarioConsulta = $conn->prepare(
    "SELECT u.id, r.`role` AS rol
    FROM users u INNER JOIN `role` r ON r.id_role = u.id_role
    WHERE u.id = :id AND u.activo = TRUE LIMIT 1"
);
$usuarioConsulta->execute(['id' => $usuarioId]);
$usuario = $usuarioConsulta->fetch();
if (!$usuario) {
    http_response_code(403);
    exit('La cuenta no está activa.');
}
$esAdmin = $usuario['rol'] === 'administrador';

$moduloConsulta = $conn->prepare("SELECT id FROM modulos WHERE codigo = 'task' AND activo = TRUE LIMIT 1");
$moduloConsulta->execute();
$moduloId = (int) $moduloConsulta->fetchColumn();
$accesoModulo = $esAdmin;
if (!$accesoModulo && $moduloId > 0) {
    $permisoModulo = $conn->prepare(
        'SELECT 1 FROM usuario_modulos WHERE user_id = :user_id AND modulo_id = :modulo_id AND activo = TRUE'
    );
    $permisoModulo->execute(['user_id' => $usuarioId, 'modulo_id' => $moduloId]);
    $accesoModulo = (bool) $permisoModulo->fetchColumn();
}
if (!$accesoModulo) {
    http_response_code(403);
    exit('No tienes acceso al módulo Tareas.');
}

$csrf = $_POST['csrf_token'] ?? '';
if (!is_string($csrf) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
    http_response_code(403);
    exit('La solicitud ha caducado. Recarga la página.');
}

$accion = is_string($_POST['accion'] ?? null) ? $_POST['accion'] : '';
$jsonRequest = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
$responderJson = static function (int $status, array $data): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
$int = static function (string $campo): int {
    $valor = filter_var($_POST[$campo] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $valor === false ? 0 : (int) $valor;
};
$fechaLimiteValida = static function (string $fecha): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha)) return false;
    [$anio, $mes, $dia] = array_map('intval', explode('-', $fecha));
    return checkdate($mes, $dia, $anio);
};
$empresaPermitida = static function (int $empresaId) use ($conn, $usuarioId, $esAdmin): bool {
    $sql = 'SELECT 1 FROM empresas e WHERE e.id = :empresa_id AND e.activa = TRUE';
    if (!$esAdmin) {
        $sql .= ' AND EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.empresa_id = e.id AND ue.user_id = :user_id)';
    }
    $stmt = $conn->prepare($sql);
    $params = ['empresa_id' => $empresaId];
    if (!$esAdmin) $params['user_id'] = $usuarioId;
    $stmt->execute($params);
    return (bool) $stmt->fetchColumn();
};
$tablero = static function (int $boardId) use ($conn, $usuarioId, $esAdmin): ?array {
    $stmt = $conn->prepare(
        'SELECT b.*, 
            CASE WHEN :admin = 1 THEN "gestor"
                 WHEN EXISTS (SELECT 1 FROM task_board_members bm WHERE bm.board_id = b.id AND bm.user_id = :user_member) THEN (SELECT bm.access_level FROM task_board_members bm WHERE bm.board_id = b.id AND bm.user_id = :user_member_level LIMIT 1)
                 WHEN EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :user_dept AND ue.empresa_id = b.empresa_id AND ue.departamento_id = b.departamento_id AND b.departamento_id IS NOT NULL) THEN "lector"
                 ELSE NULL
            END AS nivel
        FROM task_boards b
        WHERE b.id = :board_id AND b.activo = TRUE
            AND (:admin_visible = 1 OR EXISTS (
                SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :user_company AND ue.empresa_id = b.empresa_id
            ))'
    );
    $stmt->execute([
        'admin' => $esAdmin ? 1 : 0,
        'user_dept' => $usuarioId,
        'user_member' => $usuarioId,
        'user_member_level' => $usuarioId,
        'board_id' => $boardId,
        'admin_visible' => $esAdmin ? 1 : 0,
        'user_company' => $usuarioId,
    ]);
    $row = $stmt->fetch();
    return $row && $row['nivel'] !== null ? $row : null;
};
$proyectoVisible = static function (int $projectId) use ($conn, $usuarioId, $esAdmin): ?array {
    $stmt = $conn->prepare('SELECT p.* FROM projects p
        WHERE p.id = :project AND p.active = TRUE
            AND (:admin = 1 OR EXISTS (
                SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :user_id AND ue.empresa_id = p.empresa_id
            )) LIMIT 1');
    $stmt->execute(['project' => $projectId, 'admin' => $esAdmin ? 1 : 0, 'user_id' => $usuarioId]);
    return $stmt->fetch() ?: null;
};
$puedeGestionarProyecto = static function (?array $project) use ($usuarioId, $esAdmin): bool {
    return $project !== null && ($esAdmin || (int) ($project['created_by'] ?? 0) === $usuarioId || (int) ($project['responsible_user_id'] ?? 0) === $usuarioId);
};
$guardarCodigoProyecto = static function (int $projectId) use ($conn): void {
    $codigo = 'PY' . str_pad((string) $projectId, 3, '0', STR_PAD_LEFT);
    $stmt = $conn->prepare('UPDATE projects SET code = :code WHERE id = :project AND (code IS NULL OR code = "")');
    $stmt->execute(['code' => $codigo, 'project' => $projectId]);
};
$redirigir = static function (?int $boardId = null) use ($int): void {
    if (!$boardId) $boardId = $int('board_id') ?: null;
    if ($boardId) $_SESSION['task_board_id'] = $boardId;
    $vista = in_array($_POST['return_view'] ?? '', ['proyectos', 'agenda'], true) ? (string) $_POST['return_view'] : '';
    if ($boardId && $vista !== 'proyectos') $_SESSION['task_flash_position'] = 'board';
    else unset($_SESSION['task_flash_position']);
    header('Location: ../index.php?modulo=' . (int) ($_SESSION['modulo_id'] ?? 0) . ($vista !== '' ? '&vista=' . rawurlencode($vista) : ''), true, 303);
    exit;
};

try {
    if ($accion === 'añadir_contenido_proyecto') {
        $projectId = $int('project_id');
        $project = $projectId ? $proyectoVisible($projectId) : null;
        if (!$project) throw new RuntimeException('Selecciona un proyecto disponible.');
        if (!$puedeGestionarProyecto($project)) throw new RuntimeException('Solo la persona responsable, quien creó el proyecto o administración puede añadir contenido.');
        $tipoContenido = $_POST['content_type'] ?? '';

        if ($tipoContenido === 'tarea_existente') {
            $taskId = $int('task_id');
            $stmt = $conn->prepare('SELECT t.id, t.board_id, b.empresa_id FROM tasks t
                INNER JOIN task_boards b ON b.id = t.board_id
                WHERE t.id = :task AND t.archived_at IS NULL');
            $stmt->execute(['task' => $taskId]);
            $task = $stmt->fetch();
            $boardTask = $task ? $tablero((int) $task['board_id']) : null;
            if (!$task || !$boardTask || $boardTask['nivel'] === 'lector') throw new RuntimeException('Selecciona una tarea de una pizarra que puedas gestionar.');
            if ((int) $task['empresa_id'] !== (int) $project['empresa_id']) throw new RuntimeException('La tarea y el proyecto deben pertenecer a la misma empresa.');
            $stmt = $conn->prepare('INSERT IGNORE INTO project_tasks (project_id, task_id, created_by, sort_order)
                SELECT :project, :task, :creator, COALESCE(MAX(sort_order), -1) + 1
                FROM project_tasks WHERE project_id = :project_max');
            $stmt->execute(['project' => $projectId, 'task' => $taskId, 'creator' => $usuarioId, 'project_max' => $projectId]);
            if ($stmt->rowCount() === 0) throw new RuntimeException('Esa tarea ya está asociada a este proyecto.');
            $_SESSION['task_flash'] = 'Tarea asociada al proyecto.';
        } elseif ($tipoContenido === 'proyecto_hijo') {
            if (!$puedeGestionarProyecto($project)) throw new RuntimeException('Solo la persona responsable, quien creó el proyecto o administración puede añadir proyectos hijos.');
            $titulo = trim((string) ($_POST['title'] ?? ''));
            $descripcion = trim((string) ($_POST['description'] ?? ''));
            $colorProyecto = trim((string) ($_POST['color'] ?? '#f3f7f4'));
            $prioridadProyecto = (string) ($_POST['project_priority'] ?? 'medium');
            $objetivo = trim((string) ($_POST['objective'] ?? ''));
            $costeObjetivo = trim((string) ($_POST['target_cost'] ?? ''));
            $precioObjetivo = trim((string) ($_POST['target_price'] ?? ''));
            $moneda = strtoupper(trim((string) ($_POST['currency'] ?? 'EUR')));
            if (!in_array($prioridadProyecto, ['low', 'medium', 'high'], true) || mb_strlen($objetivo) > 4000 || !preg_match('/^[A-Z]{3}$/', $moneda)) throw new RuntimeException('Revisa la importancia y los objetivos del proyecto hijo.');
            foreach ([$costeObjetivo, $precioObjetivo] as $importe) if ($importe !== '' && (!is_numeric(str_replace(',', '.', $importe)) || (float) str_replace(',', '.', $importe) < 0)) throw new RuntimeException('Indica objetivos económicos válidos.');
            $departamentoId = $int('departamento_id');
            $responsableId = $int('responsible_user_id');
            $fechaInicio = trim((string) ($_POST['start_at'] ?? ''));
            $fechaLimite = trim((string) ($_POST['due_at'] ?? ''));
            if ($titulo === '' || mb_strlen($titulo) > 150 || mb_strlen($descripcion) > 2000 || !preg_match('/^#[0-9a-fA-F]{6}$/', $colorProyecto)) throw new RuntimeException('Revisa el nombre, la descripción y el color del proyecto hijo.');
            if (($fechaInicio !== '' && !$fechaLimiteValida($fechaInicio)) || ($fechaLimite !== '' && !$fechaLimiteValida($fechaLimite))) throw new RuntimeException('Indica fechas válidas para el proyecto hijo.');
            if ($fechaInicio !== '' && $fechaLimite !== '' && $fechaLimite < $fechaInicio) throw new RuntimeException('La fecha límite no puede ser anterior a la fecha de inicio.');
            if ($departamentoId) {
                $check = $conn->prepare('SELECT 1 FROM departamentos WHERE id = :department AND empresa_id = :company AND activo = TRUE');
                $check->execute(['department' => $departamentoId, 'company' => (int) $project['empresa_id']]);
                if (!$check->fetchColumn()) throw new RuntimeException('El departamento debe pertenecer a la empresa del proyecto.');
            }
            if ($responsableId) {
                $check = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :company');
                $check->execute(['user' => $responsableId, 'company' => (int) $project['empresa_id']]);
                if (!$check->fetchColumn()) throw new RuntimeException('La persona responsable debe pertenecer a la empresa del proyecto.');
            }
            $stmt = $conn->prepare('INSERT INTO projects
                (empresa_id, departamento_id, parent_project_id, title, description, color, priority, objective, target_cost, target_price, currency, responsible_user_id, start_at, due_at, sort_order, created_by)
                SELECT :company, :department, :parent, :title, :description, :color, :priority, :objective, :target_cost, :target_price, :currency, :responsible, :start_at, :due_at,
                    COALESCE(MAX(sort_order), -1) + 1, :creator
                FROM projects WHERE empresa_id = :company_max AND parent_project_id <=> :parent_max');
            $stmt->execute([
                'company' => (int) $project['empresa_id'], 'department' => $departamentoId ?: null, 'parent' => $projectId,
                'title' => $titulo, 'description' => $descripcion, 'color' => $colorProyecto, 'priority' => $prioridadProyecto, 'objective' => $objetivo,
                'target_cost' => $costeObjetivo === '' ? null : (float) str_replace(',', '.', $costeObjetivo),
                'target_price' => $precioObjetivo === '' ? null : (float) str_replace(',', '.', $precioObjetivo), 'currency' => $moneda, 'responsible' => $responsableId ?: $usuarioId,
                'start_at' => $fechaInicio ?: null, 'due_at' => $fechaLimite ?: null, 'creator' => $usuarioId,
                'company_max' => (int) $project['empresa_id'], 'parent_max' => $projectId,
            ]);
            $guardarCodigoProyecto((int) $conn->lastInsertId());
            $_SESSION['task_flash'] = 'Proyecto hijo creado.';
        } elseif ($tipoContenido === 'tarea_nueva') {
            $boardId = $int('board_id');
            $listId = $int('list_id');
            $titulo = trim((string) ($_POST['title'] ?? ''));
            $descripcion = trim((string) ($_POST['description'] ?? ''));
            $responsableId = $int('assigned_user_id');
            $fechaInicio = trim((string) ($_POST['start_at'] ?? ''));
            $fechaLimite = trim((string) ($_POST['due_at'] ?? ''));
            $prioridad = $_POST['priority'] ?? 'medium';
            $boardTask = $boardId ? $tablero($boardId) : null;
            if (!$boardTask || $boardTask['nivel'] === 'lector' || (int) $boardTask['empresa_id'] !== (int) $project['empresa_id']) throw new RuntimeException('Selecciona una pizarra editable de la misma empresa que el proyecto.');
            if ($titulo === '' || mb_strlen($titulo) > 100 || mb_strlen($descripcion) > 1000) throw new RuntimeException('Revisa el título y la descripción de la tarea.');
            if (!$fechaLimiteValida($fechaLimite)) throw new RuntimeException('Indica una fecha límite válida para la tarea.');
            if ($fechaInicio !== '' && (!$fechaLimiteValida($fechaInicio) || $fechaInicio > $fechaLimite)) throw new RuntimeException('La fecha de inicio debe ser válida y anterior a la fecha límite.');
            if (!in_array($prioridad, ['low', 'medium', 'high'], true)) throw new RuntimeException('Selecciona una importancia válida.');
            $check = $conn->prepare('SELECT nombre FROM task_lists WHERE id = :list AND board_id = :board');
            $check->execute(['list' => $listId, 'board' => $boardId]);
            $nombreLista = $check->fetchColumn();
            if ($nombreLista === false) throw new RuntimeException('La columna seleccionada no pertenece a la pizarra.');
            if (in_array(mb_strtolower(trim((string) $nombreLista), 'UTF-8'), ['hecho', 'hecha', 'completado', 'completada', 'finalizado', 'finalizada', 'done'], true)) throw new RuntimeException('No se pueden crear tareas en una columna finalizada.');
            if ($responsableId) {
                $check = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :company');
                $check->execute(['user' => $responsableId, 'company' => (int) $project['empresa_id']]);
                if (!$check->fetchColumn()) throw new RuntimeException('El responsable debe pertenecer a la empresa del proyecto.');
            }
            $conn->beginTransaction();
            $stmt = $conn->prepare('INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, start_at, due_at, position, priority)
                SELECT :title, :description, :legacy_user, :creator, :assignee, :board, :list, :start_at, :due, COALESCE(MAX(position), -1) + 1, :priority
                FROM tasks WHERE board_id = :board_max AND list_id = :list_max');
            $stmt->execute([
                'title' => $titulo, 'description' => $descripcion, 'legacy_user' => $responsableId ?: $usuarioId,
                'creator' => $usuarioId, 'assignee' => $responsableId ?: null, 'board' => $boardId, 'list' => $listId,
                'start_at' => $fechaInicio ?: null, 'due' => $fechaLimite . ' 23:59:59', 'priority' => $prioridad,
                'board_max' => $boardId, 'list_max' => $listId,
            ]);
            $taskIdNuevo = (int) $conn->lastInsertId();
            $pasos = ['Estudio', 'Preparación', 'Ejecución', 'Feedback', 'Negociación', 'Solución de problemas', 'Cierre'];
            $insertarPaso = $conn->prepare('INSERT INTO task_checklist_items (task_id, nombre, position, es_fijo) VALUES (:task, :name, :position, TRUE)');
            foreach ($pasos as $position => $nombrePaso) $insertarPaso->execute(['task' => $taskIdNuevo, 'name' => $nombrePaso, 'position' => $position]);
            $stmt = $conn->prepare('INSERT INTO project_tasks (project_id, task_id, created_by, sort_order)
                SELECT :project, :task, :creator, COALESCE(MAX(sort_order), -1) + 1 FROM project_tasks WHERE project_id = :project_max');
            $stmt->execute(['project' => $projectId, 'task' => $taskIdNuevo, 'creator' => $usuarioId, 'project_max' => $projectId]);
            $conn->commit();
            $_SESSION['task_flash'] = 'Tarea creada y asociada al proyecto.';
        } else {
            throw new RuntimeException('Selecciona qué tipo de contenido quieres añadir.');
        }
        $redirigir();
    }

    if ($accion === 'desactivar_proyecto') {
        $projectId = $int('project_id');
        $project = $projectId ? $proyectoVisible($projectId) : null;
        if (!$project) throw new RuntimeException('No tienes acceso a ese proyecto o ya está inactivo.');

        if (!$puedeGestionarProyecto($project)) throw new RuntimeException('Solo la persona responsable, quien creó el proyecto o administración puede desactivarlo.');

        $conn->beginTransaction();
        $stmt = $conn->prepare('SELECT id, parent_project_id, active FROM projects WHERE empresa_id = :company FOR UPDATE');
        $stmt->execute(['company' => (int) $project['empresa_id']]);
        $proyectosEmpresa = $stmt->fetchAll();
        $hijosPorPadre = [];
        $activosPorId = [];
        foreach ($proyectosEmpresa as $proyectoEmpresa) {
            $idFila = (int) $proyectoEmpresa['id'];
            $padreFila = (int) ($proyectoEmpresa['parent_project_id'] ?? 0);
            $hijosPorPadre[$padreFila][] = $idFila;
            $activosPorId[$idFila] = (bool) $proyectoEmpresa['active'];
        }
        if (empty($activosPorId[$projectId])) throw new RuntimeException('El proyecto ya está inactivo.');

        $idsRama = [];
        $pendientes = [$projectId];
        while ($pendientes) {
            $idActual = array_pop($pendientes);
            if (isset($idsRama[$idActual])) continue;
            $idsRama[$idActual] = $idActual;
            foreach ($hijosPorPadre[$idActual] ?? [] as $idHijo) $pendientes[] = $idHijo;
        }
        $idsRama = array_values($idsRama);
        $parametrosRama = [];
        $marcadoresRama = [];
        foreach ($idsRama as $indice => $idRama) {
            $marcador = 'rama_' . $indice;
            $marcadoresRama[] = ':' . $marcador;
            $parametrosRama[$marcador] = $idRama;
        }
        $listaRamaSql = implode(',', $marcadoresRama);

        $stmt = $conn->prepare('SELECT t.id FROM tasks t
            WHERE t.archived_at IS NULL AND EXISTS (
                SELECT 1 FROM project_tasks pt WHERE pt.task_id = t.id AND pt.project_id IN (' . $listaRamaSql . ')
            ) FOR UPDATE');
        $stmt->execute($parametrosRama);
        $tareasActivas = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        $tareasCompartidas = [];
        if ($tareasActivas) {
            $parametrosRamaExterna = [];
            $marcadoresRamaExterna = [];
            foreach ($idsRama as $indice => $idRama) {
                $marcador = 'rama_ext_' . $indice;
                $marcadoresRamaExterna[] = ':' . $marcador;
                $parametrosRamaExterna[$marcador] = $idRama;
            }
            $parametrosTareas = [];
            $marcadoresTareas = [];
            foreach ($tareasActivas as $indice => $idTarea) {
                $marcador = 'tarea_' . $indice;
                $marcadoresTareas[] = ':' . $marcador;
                $parametrosTareas[$marcador] = $idTarea;
            }
            $stmt = $conn->prepare('SELECT DISTINCT pt.task_id FROM project_tasks pt
                INNER JOIN projects p ON p.id = pt.project_id
                WHERE p.active = TRUE AND pt.project_id NOT IN (' . implode(',', $marcadoresRamaExterna) . ')
                    AND pt.task_id IN (' . implode(',', $marcadoresTareas) . ')');
            $stmt->execute($parametrosRamaExterna + $parametrosTareas);
            $tareasCompartidas = array_fill_keys(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)), true);
        }

        $stmt = $conn->prepare('UPDATE projects SET active = FALSE WHERE id IN (' . $listaRamaSql . ') AND active = TRUE');
        $stmt->execute($parametrosRama);
        $proyectosDesactivados = $stmt->rowCount();
        $historialProyecto = $conn->prepare("INSERT INTO project_status_history (project_id, status, changed_by) VALUES (:project, 'deactivated', :user)");
        foreach ($idsRama as $idRama) $historialProyecto->execute(['project' => $idRama, 'user' => $usuarioId]);
        $idsTareasArchivar = array_values(array_filter($tareasActivas, static fn(int $idTarea): bool => !isset($tareasCompartidas[$idTarea])));
        $tareasArchivadas = 0;
        if ($idsTareasArchivar) {
            $parametrosArchivar = [];
            $marcadoresArchivar = [];
            foreach ($idsTareasArchivar as $indice => $idTarea) {
                $marcador = 'archivar_' . $indice;
                $marcadoresArchivar[] = ':' . $marcador;
                $parametrosArchivar[$marcador] = $idTarea;
            }
            $stmt = $conn->prepare('UPDATE tasks SET archived_at = NOW()
                WHERE archived_at IS NULL AND id IN (' . implode(',', $marcadoresArchivar) . ')');
            $stmt->execute($parametrosArchivar);
            $tareasArchivadas = $stmt->rowCount();
        }
        $conn->commit();

        $mensaje = 'Proyecto desactivado junto con ' . max(0, $proyectosDesactivados - 1) . ' proyectos hijos.';
        $mensaje .= ' Se archivaron ' . $tareasArchivadas . ' tareas exclusivas.';
        if ($tareasCompartidas) $mensaje .= ' ' . count($tareasCompartidas) . ' tareas compartidas con otros proyectos se conservaron activas.';
        $_SESSION['task_flash'] = $mensaje;
        $redirigir();
    }

    if (in_array($accion, ['completar_proyecto', 'reabrir_proyecto'], true)) {
        $projectId = $int('project_id');
        $project = $projectId ? $proyectoVisible($projectId) : null;
        if (!$project) throw new RuntimeException('Proyecto no disponible.');
        if (!$puedeGestionarProyecto($project)) throw new RuntimeException('Solo la persona responsable, quien creó el proyecto o administración puede cambiar su estado.');
        if ($accion === 'completar_proyecto') {
            if (!empty($project['completed_at'])) throw new RuntimeException('El proyecto ya está completado.');
            $idsRama = [$projectId];
            $stmt = $conn->prepare('SELECT id, parent_project_id FROM projects WHERE empresa_id = :company AND active = TRUE');
            $stmt->execute(['company' => (int) $project['empresa_id']]);
            $hijosPorPadre = [];
            foreach ($stmt->fetchAll() as $filaProyecto) $hijosPorPadre[(int) ($filaProyecto['parent_project_id'] ?? 0)][] = (int) $filaProyecto['id'];
            for ($indice = 0; $indice < count($idsRama); $indice++) foreach ($hijosPorPadre[$idsRama[$indice]] ?? [] as $idHijo) $idsRama[] = $idHijo;
            $marcadores = [];
            $parametros = [];
            foreach ($idsRama as $indice => $idRama) { $nombre = 'branch_' . $indice; $marcadores[] = ':' . $nombre; $parametros[$nombre] = $idRama; }
            $sqlIds = implode(',', $marcadores);
            $stmt = $conn->prepare('SELECT COUNT(DISTINCT t.id) FROM project_tasks pt INNER JOIN tasks t ON t.id = pt.task_id
                WHERE pt.project_id IN (' . $sqlIds . ') AND t.archived_at IS NULL AND NOT (t.completed_at IS NOT NULL OR t.end_task = TRUE OR EXISTS (
                    SELECT 1 FROM task_lists l WHERE l.id = t.list_id AND LOWER(TRIM(l.nombre)) IN ("hecho", "hecha", "completado", "completada", "finalizado", "finalizada", "done")
                ))');
            $stmt->execute($parametros);
            $pendientes = (int) $stmt->fetchColumn();
            if ($pendientes) throw new RuntimeException('No se puede completar: quedan ' . $pendientes . ' tareas activas sin finalizar en el proyecto o sus hijos.');
            $stmt = $conn->prepare('SELECT COUNT(*) FROM project_tasks pt INNER JOIN tasks t ON t.id = pt.task_id WHERE pt.project_id IN (' . $sqlIds . ') AND t.archived_at IS NULL');
            $stmt->execute($parametros);
            if ((int) $stmt->fetchColumn() === 0) throw new RuntimeException('Añade tareas activas antes de completar el proyecto.');
            $conn->beginTransaction();
            $stmt = $conn->prepare('UPDATE projects SET completed_at = NOW() WHERE id = :project AND active = TRUE AND completed_at IS NULL');
            $stmt->execute(['project' => $projectId]);
            $stmt = $conn->prepare("INSERT INTO project_status_history (project_id, status, changed_by) VALUES (:project, 'completed', :user)");
            $stmt->execute(['project' => $projectId, 'user' => $usuarioId]);
            $conn->commit();
            $_SESSION['task_flash'] = 'Proyecto completado; sigue visible y se conserva el historial.';
        } else {
            if (empty($project['completed_at'])) throw new RuntimeException('El proyecto no está completado.');
            $conn->beginTransaction();
            $stmt = $conn->prepare('UPDATE projects SET completed_at = NULL WHERE id = :project AND active = TRUE');
            $stmt->execute(['project' => $projectId]);
            $stmt = $conn->prepare("INSERT INTO project_status_history (project_id, status, changed_by) VALUES (:project, 'reopened', :user)");
            $stmt->execute(['project' => $projectId, 'user' => $usuarioId]);
            $conn->commit();
            $_SESSION['task_flash'] = 'Proyecto reabierto; se conserva el historial.';
        }
        $redirigir();
    }

    if (in_array($accion, ['crear_proyecto', 'actualizar_proyecto', 'asociar_tarea_proyecto', 'desvincular_tarea_proyecto'], true)) {
        $projectId = $int('project_id');
        $project = $projectId ? $proyectoVisible($projectId) : null;
        if ($projectId && !$project) throw new RuntimeException('No tienes acceso a ese proyecto.');
        if ($accion !== 'crear_proyecto' && $project && !$puedeGestionarProyecto($project)) throw new RuntimeException('Solo la persona responsable, quien creó el proyecto o administración puede gestionarlo.');

        if ($accion === 'crear_proyecto') {
            $empresaId = $int('empresa_id');
            $departamentoId = $int('departamento_id');
            $parentId = $int('parent_project_id');
            $responsableId = $int('responsible_user_id');
            $titulo = trim((string) ($_POST['title'] ?? ''));
            $descripcion = trim((string) ($_POST['description'] ?? ''));
            $colorProyecto = trim((string) ($_POST['color'] ?? '#9DB2F3'));
            $fechaInicio = trim((string) ($_POST['start_at'] ?? ''));
            $fechaLimite = trim((string) ($_POST['due_at'] ?? ''));
            $prioridadProyecto = (string) ($_POST['project_priority'] ?? 'medium');
            $objetivo = trim((string) ($_POST['objective'] ?? ''));
            $costeObjetivo = trim((string) ($_POST['target_cost'] ?? ''));
            $precioObjetivo = trim((string) ($_POST['target_price'] ?? ''));
            $moneda = strtoupper(trim((string) ($_POST['currency'] ?? 'EUR')));
            if (!in_array($prioridadProyecto, ['low', 'medium', 'high'], true) || mb_strlen($objetivo) > 4000 || !preg_match('/^[A-Z]{3}$/', $moneda)) throw new RuntimeException('Revisa la importancia y los objetivos del proyecto.');
            foreach ([$costeObjetivo, $precioObjetivo] as $importe) if ($importe !== '' && (!is_numeric(str_replace(',', '.', $importe)) || (float) str_replace(',', '.', $importe) < 0)) throw new RuntimeException('Indica objetivos económicos válidos.');
            if (!$empresaPermitida($empresaId) || $titulo === '' || mb_strlen($titulo) > 150 || mb_strlen($descripcion) > 2000 || !preg_match('/^#[0-9a-fA-F]{6}$/', $colorProyecto)) {
                throw new RuntimeException('Revisa la empresa, el título y la descripción del proyecto.');
            }
            if (($fechaInicio !== '' && !$fechaLimiteValida($fechaInicio)) || ($fechaLimite !== '' && !$fechaLimiteValida($fechaLimite))) {
                throw new RuntimeException('Indica fechas válidas para el proyecto.');
            }
            if ($fechaInicio !== '' && $fechaLimite !== '' && $fechaLimite < $fechaInicio) {
                throw new RuntimeException('La fecha límite no puede ser anterior a la fecha de inicio.');
            }
            if ($departamentoId) {
                $check = $conn->prepare('SELECT 1 FROM departamentos WHERE id = :department AND empresa_id = :company AND activo = TRUE');
                $check->execute(['department' => $departamentoId, 'company' => $empresaId]);
                if (!$check->fetchColumn()) throw new RuntimeException('El departamento no pertenece a la empresa seleccionada.');
            }
            if ($responsableId) {
                $check = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :company');
                $check->execute(['user' => $responsableId, 'company' => $empresaId]);
                if (!$check->fetchColumn()) throw new RuntimeException('La persona responsable debe pertenecer a la empresa.');
            }
            if ($parentId) {
                $parent = $proyectoVisible($parentId);
                if (!$parent || (int) $parent['empresa_id'] !== $empresaId) throw new RuntimeException('El proyecto padre debe ser de la misma empresa.');
            }
            $stmt = $conn->prepare('INSERT INTO projects
                (empresa_id, departamento_id, parent_project_id, title, description, color, priority, objective, target_cost, target_price, currency, responsible_user_id, start_at, due_at, sort_order, created_by)
                SELECT :company, :department, :parent, :title, :description, :color, :priority, :objective, :target_cost, :target_price, :currency, :responsible, :start_at, :due_at,
                    COALESCE(MAX(sort_order), -1) + 1, :creator
                FROM projects WHERE empresa_id = :company_max AND parent_project_id <=> :parent_max');
            $stmt->execute([
                'company' => $empresaId, 'department' => $departamentoId ?: null, 'parent' => $parentId ?: null,
                'title' => $titulo, 'description' => $descripcion, 'color' => $colorProyecto, 'priority' => $prioridadProyecto, 'objective' => $objetivo,
                'target_cost' => $costeObjetivo === '' ? null : (float) str_replace(',', '.', $costeObjetivo),
                'target_price' => $precioObjetivo === '' ? null : (float) str_replace(',', '.', $precioObjetivo), 'currency' => $moneda, 'responsible' => $responsableId ?: $usuarioId,
                'start_at' => $fechaInicio ?: null, 'due_at' => $fechaLimite ?: null,
                'creator' => $usuarioId, 'company_max' => $empresaId, 'parent_max' => $parentId ?: null,
            ]);
            $guardarCodigoProyecto((int) $conn->lastInsertId());
            $_SESSION['task_flash'] = 'Proyecto creado.';
            $redirigir();
        }

        if ($accion === 'actualizar_proyecto') {
            $titulo = trim((string) ($_POST['title'] ?? ''));
            $descripcion = trim((string) ($_POST['description'] ?? ''));
            $colorProyecto = trim((string) ($_POST['color'] ?? ($project['color'] ?? '#9DB2F3')));
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $colorProyecto)) throw new RuntimeException('El color del proyecto no es válido.');
            $departamentoId = $int('departamento_id');
            $responsableId = $int('responsible_user_id');
            $fechaInicio = trim((string) ($_POST['start_at'] ?? ''));
            $fechaLimite = trim((string) ($_POST['due_at'] ?? ''));
            $prioridadProyecto = (string) ($_POST['project_priority'] ?? 'medium');
            $objetivo = trim((string) ($_POST['objective'] ?? ''));
            $costeObjetivo = trim((string) ($_POST['target_cost'] ?? ''));
            $precioObjetivo = trim((string) ($_POST['target_price'] ?? ''));
            $moneda = strtoupper(trim((string) ($_POST['currency'] ?? 'EUR')));
            if (!in_array($prioridadProyecto, ['low', 'medium', 'high'], true) || mb_strlen($objetivo) > 4000 || !preg_match('/^[A-Z]{3}$/', $moneda)) throw new RuntimeException('Revisa la importancia y los objetivos del proyecto.');
            foreach ([$costeObjetivo, $precioObjetivo] as $importe) if ($importe !== '' && (!is_numeric(str_replace(',', '.', $importe)) || (float) str_replace(',', '.', $importe) < 0)) throw new RuntimeException('Indica objetivos económicos válidos.');
            if (!$project || $titulo === '' || mb_strlen($titulo) > 150 || mb_strlen($descripcion) > 2000) throw new RuntimeException('Revisa el título y la descripción del proyecto.');
            if (($fechaInicio !== '' && !$fechaLimiteValida($fechaInicio)) || ($fechaLimite !== '' && !$fechaLimiteValida($fechaLimite))) throw new RuntimeException('Indica fechas válidas para el proyecto.');
            if ($fechaInicio !== '' && $fechaLimite !== '' && $fechaLimite < $fechaInicio) throw new RuntimeException('La fecha límite no puede ser anterior a la fecha de inicio.');
            if ($departamentoId) {
                $check = $conn->prepare('SELECT 1 FROM departamentos WHERE id = :department AND empresa_id = :company AND activo = TRUE');
                $check->execute(['department' => $departamentoId, 'company' => (int) $project['empresa_id']]);
                if (!$check->fetchColumn()) throw new RuntimeException('El departamento no pertenece a la empresa del proyecto.');
            }
            if ($responsableId) {
                $check = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :company');
                $check->execute(['user' => $responsableId, 'company' => (int) $project['empresa_id']]);
                if (!$check->fetchColumn()) throw new RuntimeException('La persona responsable debe pertenecer a la empresa.');
            }
            if (!$esAdmin && (int) $project['created_by'] !== $usuarioId && (int) ($project['responsible_user_id'] ?? 0) === $usuarioId && !$responsableId) throw new RuntimeException('Asigna otra persona responsable antes de retirar tu responsabilidad.');
            $stmt = $conn->prepare('UPDATE projects SET title = :title, description = :description, color = :color,
                priority = :priority, objective = :objective, target_cost = :target_cost, target_price = :target_price, currency = :currency,
                departamento_id = :department, responsible_user_id = :responsible, start_at = :start_at, due_at = :due_at
                WHERE id = :project');
            $stmt->execute([
                'title' => $titulo, 'description' => $descripcion, 'color' => $colorProyecto, 'department' => $departamentoId ?: null,
                'priority' => $prioridadProyecto, 'objective' => $objetivo,
                'target_cost' => $costeObjetivo === '' ? null : (float) str_replace(',', '.', $costeObjetivo),
                'target_price' => $precioObjetivo === '' ? null : (float) str_replace(',', '.', $precioObjetivo), 'currency' => $moneda,
                'responsible' => $responsableId ?: null, 'start_at' => $fechaInicio ?: null,
                'due_at' => $fechaLimite ?: null, 'project' => $projectId,
            ]);
            $_SESSION['task_flash'] = 'Proyecto actualizado.';
            $redirigir();
        }

        $taskId = $int('task_id');
        $stmt = $conn->prepare('SELECT t.id, t.board_id, b.empresa_id FROM tasks t
            INNER JOIN task_boards b ON b.id = t.board_id
            WHERE t.id = :task AND t.archived_at IS NULL');
        $stmt->execute(['task' => $taskId]);
        $task = $stmt->fetch();
        $boardTask = $task ? $tablero((int) $task['board_id']) : null;
        if (!$project || !$task || !$boardTask || $boardTask['nivel'] === 'lector') throw new RuntimeException('La tarea debe estar en una pizarra que puedas gestionar.');
        if ((int) $task['empresa_id'] !== (int) $project['empresa_id']) throw new RuntimeException('La tarea y el proyecto deben pertenecer a la misma empresa.');

        if ($accion === 'asociar_tarea_proyecto') {
            $stmt = $conn->prepare('INSERT IGNORE INTO project_tasks (project_id, task_id, created_by, sort_order)
                SELECT :project, :task, :creator, COALESCE(MAX(sort_order), -1) + 1
                FROM project_tasks WHERE project_id = :project_max');
            $stmt->execute(['project' => $projectId, 'task' => $taskId, 'creator' => $usuarioId, 'project_max' => $projectId]);
            $_SESSION['task_flash'] = 'Tarea asociada al proyecto.';
        } else {
            $stmt = $conn->prepare('DELETE FROM project_tasks WHERE project_id = :project AND task_id = :task');
            $stmt->execute(['project' => $projectId, 'task' => $taskId]);
            $_SESSION['task_flash'] = 'Tarea desvinculada del proyecto.';
        }
        $redirigir();
    }

    if ($accion === 'crear_departamento') {
        if (!$esAdmin) throw new RuntimeException('Solo administración puede crear departamentos.');
        $empresaId = $int('empresa_id');
        $nombre = trim((string) ($_POST['nombre'] ?? ''));
        if (!$empresaPermitida($empresaId) || $nombre === '' || mb_strlen($nombre) > 120) throw new RuntimeException('Revisa la empresa y el nombre del departamento.');
        $stmt = $conn->prepare('INSERT INTO departamentos (empresa_id, nombre) VALUES (:empresa, :nombre)');
        $stmt->execute(['empresa' => $empresaId, 'nombre' => $nombre]);
        $_SESSION['task_flash'] = 'Departamento creado.';
        $redirigir();
    }

    if ($accion === 'asignar_departamento') {
        if (!$esAdmin) throw new RuntimeException('Solo administración puede asignar departamentos.');
        $empresaId = $int('empresa_id'); $destinoId = $int('usuario_id'); $departamentoId = $int('departamento_id');
        if (!$empresaPermitida($empresaId)) throw new RuntimeException('Empresa no autorizada.');
        if ($departamentoId) {
            $check = $conn->prepare('SELECT 1 FROM departamentos WHERE id = :id AND empresa_id = :empresa AND activo = TRUE');
            $check->execute(['id' => $departamentoId, 'empresa' => $empresaId]);
            if (!$check->fetchColumn()) throw new RuntimeException('El departamento no pertenece a esa empresa.');
        }
        $stmt = $conn->prepare('UPDATE usuario_empresa SET departamento_id = :departamento WHERE user_id = :user_id AND empresa_id = :empresa_id');
        $stmt->execute(['departamento' => $departamentoId ?: null, 'user_id' => $destinoId, 'empresa_id' => $empresaId]);
        if ($stmt->rowCount() === 0) {
            $check = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :empresa');
            $check->execute(['user' => $destinoId, 'empresa' => $empresaId]);
            if (!$check->fetchColumn()) throw new RuntimeException('Ese usuario no pertenece a la empresa.');
        }
        $_SESSION['task_flash'] = 'Departamento asignado.';
        $redirigir();
    }

    if ($accion === 'actualizar_tarea_asignada') {
        $taskId = $int('task_id');
        $titulo = trim((string) ($_POST['title'] ?? ''));
        $descripcion = trim((string) ($_POST['description'] ?? ''));
        $fechaInicio = trim((string) ($_POST['start_at'] ?? ''));
        $fecha = trim((string) ($_POST['due_at'] ?? ''));
        if (!$fechaLimiteValida($fecha)) throw new RuntimeException('Indica una fecha lÃ­mite vÃ¡lida para la tarea.');
        if ($titulo === '' || mb_strlen($titulo) > 100 || mb_strlen($descripcion) > 1000) throw new RuntimeException('Revisa el título y la descripción.');
        if ($fechaInicio !== '' && !$fechaLimiteValida($fechaInicio)) throw new RuntimeException('Fecha de inicio no válida.');
        if ($fechaInicio !== '' && $fechaInicio > $fecha) throw new RuntimeException('La fecha de inicio no puede superar la fecha límite.');
        $stmt = $conn->prepare('UPDATE tasks SET title = :title, description = :description, start_at = :start_at, due_at = :due WHERE id = :task AND assigned_user_id = :user AND archived_at IS NULL
            AND (board_id IS NULL OR EXISTS (SELECT 1 FROM task_boards b INNER JOIN usuario_empresa ue ON ue.empresa_id = b.empresa_id WHERE b.id = tasks.board_id AND ue.user_id = :scope_user))');
        $stmt->execute(['title' => $titulo, 'description' => $descripcion, 'start_at' => $fechaInicio ?: null, 'due' => $fecha === '' ? null : $fecha . ' 23:59:59', 'task' => $taskId, 'user' => $usuarioId, 'scope_user' => $usuarioId]);
        if ($stmt->rowCount() === 0) {
            $check = $conn->prepare('SELECT 1 FROM tasks t WHERE t.id = :task AND t.assigned_user_id = :user AND t.archived_at IS NULL
                AND (t.board_id IS NULL OR EXISTS (SELECT 1 FROM task_boards b INNER JOIN usuario_empresa ue ON ue.empresa_id = b.empresa_id WHERE b.id = t.board_id AND ue.user_id = :scope_user))');
            $check->execute(['task' => $taskId, 'user' => $usuarioId, 'scope_user' => $usuarioId]);
            if (!$check->fetchColumn()) throw new RuntimeException('Solo la persona encargada puede modificar esta tarea aislada.');
        }
        $_SESSION['task_flash'] = 'Tarea actualizada.';
        $redirigir();
    }

    if ($accion === 'crear_tablero') {
        $empresaId = $int('empresa_id');
        $departamentoId = $int('departamento_id');
        if (!$esAdmin) {
            $departamentoUsuario = $conn->prepare('SELECT departamento_id FROM usuario_empresa WHERE user_id = :user AND empresa_id = :empresa LIMIT 1');
            $departamentoUsuario->execute(['user' => $usuarioId, 'empresa' => $empresaId]);
            $departamentoId = (int) $departamentoUsuario->fetchColumn();
        }
        $nombre = trim((string) ($_POST['nombre'] ?? ''));
        if (!$empresaPermitida($empresaId) || $nombre === '' || mb_strlen($nombre) > 120) throw new RuntimeException('Revisa la empresa y el nombre de la pizarra.');
        if ($departamentoId) {
            $sql = 'SELECT 1 FROM departamentos d WHERE d.id = :dept AND d.empresa_id = :empresa AND d.activo = TRUE';
            if (!$esAdmin) $sql .= ' AND EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :user AND ue.empresa_id = d.empresa_id AND ue.departamento_id = d.id)';
            $stmt = $conn->prepare($sql);
            $params = ['dept' => $departamentoId, 'empresa' => $empresaId];
            if (!$esAdmin) $params['user'] = $usuarioId;
            $stmt->execute($params);
            if (!$stmt->fetchColumn()) throw new RuntimeException('No tienes acceso a ese departamento.');
        }
        $conn->beginTransaction();
        $stmt = $conn->prepare('INSERT INTO task_boards (empresa_id, departamento_id, nombre, created_by) VALUES (:empresa, :departamento, :nombre, :creador)');
        $stmt->execute(['empresa' => $empresaId, 'departamento' => $departamentoId ?: null, 'nombre' => $nombre, 'creador' => $usuarioId]);
        $boardId = (int) $conn->lastInsertId();
        $member = $conn->prepare("INSERT INTO task_board_members (board_id, user_id, access_level) VALUES (:board, :user, 'gestor')");
        $member->execute(['board' => $boardId, 'user' => $usuarioId]);
        $list = $conn->prepare('INSERT INTO task_lists (board_id, nombre, position) VALUES (:board, :nombre, :position)');
        foreach (['Idea', 'Plan', 'Pendiente', 'En curso', 'Hecho'] as $position => $listName) $list->execute(['board' => $boardId, 'nombre' => $listName, 'position' => $position]);
        $conn->commit();
        $_SESSION['task_flash'] = 'Pizarra creada con sus cinco columnas iniciales.';
        $redirigir($boardId);
    }

    if (in_array($accion, ['crear_lista', 'crear_tarea', 'actualizar_tarea', 'mover_tarea', 'reordenar_lista', 'archivar_tarea', 'invitar_pizarra', 'compartir_tarea', 'actualizar_colores_prioridad', 'gestionar_paso', 'crear_plan_anual', 'actualizar_plan_anual', 'eliminar_plan_anual'], true)) {
        $boardId = $int('board_id');
        $board = $tablero($boardId);
        if (!$board) throw new RuntimeException('No tienes acceso a esa pizarra.');
        $nivel = $board['nivel'];
        if (in_array($accion, ['crear_lista', 'crear_tarea', 'actualizar_tarea', 'mover_tarea', 'reordenar_lista', 'archivar_tarea', 'gestionar_paso', 'actualizar_colores_prioridad'], true) && $nivel === 'lector') throw new RuntimeException('Tienes acceso de solo lectura.');

        if ($accion === 'eliminar_plan_anual') {
            if (!$esAdmin && $nivel !== 'gestor') throw new RuntimeException('Solo la persona gestora puede eliminar planes anuales.');
            $planId = $int('plan_id');
            $stmt = $conn->prepare('DELETE FROM task_annual_plans WHERE id = :plan AND board_id = :board');
            $stmt->execute(['plan' => $planId, 'board' => $boardId]);
            if ($stmt->rowCount() === 0) throw new RuntimeException('El plan ya no está disponible en esta pizarra.');
            $_SESSION['task_flash'] = 'Plan anual eliminado. Las tareas ya generadas se conservaron.';
            $redirigir($boardId);
        }

        if (in_array($accion, ['crear_plan_anual', 'actualizar_plan_anual'], true)) {
            if (!$esAdmin && $nivel !== 'gestor') throw new RuntimeException('Solo la persona gestora puede administrar los planes anuales.');
            $tituloPlan = trim((string) ($_POST['title'] ?? ''));
            $descripcionPlan = trim((string) ($_POST['description'] ?? ''));
            $departamentoId = $int('departamento_id');
            $responsableId = $int('assigned_user_id');
            $mesPlan = filter_var($_POST['month_of_year'] ?? null, FILTER_VALIDATE_INT);
            $diaPlan = filter_var($_POST['day_of_month'] ?? null, FILTER_VALIDATE_INT);
            $avisoPlan = filter_var($_POST['notice_days'] ?? null, FILTER_VALIDATE_INT);
            $prioridadPlan = (string) ($_POST['priority'] ?? 'medium');
            if ($tituloPlan === '' || mb_strlen($tituloPlan) > 100 || mb_strlen($descripcionPlan) > 1000) throw new RuntimeException('Revisa el título y la descripción del plan.');
            if (!$mesPlan || !$diaPlan || !checkdate((int) $mesPlan, (int) $diaPlan, 2024)) throw new RuntimeException('Indica un día y mes válidos para el plan anual.');
            if (!in_array($avisoPlan, [25, 30, 45, 60], true)) throw new RuntimeException('Selecciona un aviso de 25, 30, 45 o 60 días.');
            if (!in_array($prioridadPlan, ['low', 'medium', 'high'], true)) throw new RuntimeException('Selecciona una prioridad válida.');
            $validarDepartamento = $conn->prepare('SELECT 1 FROM departamentos WHERE id = :departamento AND empresa_id = :empresa AND activo = TRUE');
            $validarDepartamento->execute(['departamento' => $departamentoId, 'empresa' => (int) $board['empresa_id']]);
            if (!$validarDepartamento->fetchColumn()) throw new RuntimeException('Selecciona un departamento activo de la empresa de la pizarra.');
            if ($responsableId) {
                $validarResponsable = $conn->prepare('SELECT 1 FROM usuario_empresa ue INNER JOIN users u ON u.id = ue.user_id WHERE ue.user_id = :usuario AND ue.empresa_id = :empresa AND u.activo = TRUE');
                $validarResponsable->execute(['usuario' => $responsableId, 'empresa' => (int) $board['empresa_id']]);
                if (!$validarResponsable->fetchColumn()) throw new RuntimeException('El responsable debe pertenecer a la empresa de la pizarra.');
            }
            if ($accion === 'crear_plan_anual') {
                $stmt = $conn->prepare('INSERT INTO task_annual_plans (board_id, empresa_id, departamento_id, assigned_user_id, title, description, month_of_year, day_of_month, notice_days, priority, created_by) VALUES (:board, :empresa, :departamento, :responsable, :title, :description, :mes, :dia, :aviso, :priority, :creator)');
                $stmt->execute(['board' => $boardId, 'empresa' => (int) $board['empresa_id'], 'departamento' => $departamentoId, 'responsable' => $responsableId ?: null, 'title' => $tituloPlan, 'description' => $descripcionPlan, 'mes' => $mesPlan, 'dia' => $diaPlan, 'aviso' => $avisoPlan, 'priority' => $prioridadPlan, 'creator' => $usuarioId]);
                $_SESSION['task_flash'] = 'Plan anual creado.';
                $_SESSION['task_ocultar_planes_anuales'] = true;
                $_SESSION['task_flash_position'] = 'config';
                $_SESSION['task_board_id'] = $boardId;
                header('Location: ../index.php?modulo=' . (int) ($_SESSION['modulo_id'] ?? 0) . '&pizarra=' . $boardId . '&config=planes', true, 303);
                exit;
            } else {
                $planId = $int('plan_id');
                $activoPlan = isset($_POST['active']) ? 1 : 0;
                $stmt = $conn->prepare('UPDATE task_annual_plans SET departamento_id = :departamento, assigned_user_id = :responsable, title = :title, description = :description, month_of_year = :mes, day_of_month = :dia, notice_days = :aviso, priority = :priority, active = :active WHERE id = :plan AND board_id = :board');
                $stmt->execute(['departamento' => $departamentoId, 'responsable' => $responsableId ?: null, 'title' => $tituloPlan, 'description' => $descripcionPlan, 'mes' => $mesPlan, 'dia' => $diaPlan, 'aviso' => $avisoPlan, 'priority' => $prioridadPlan, 'active' => $activoPlan, 'plan' => $planId, 'board' => $boardId]);
                if ($stmt->rowCount() === 0) {
                    $checkPlan = $conn->prepare('SELECT 1 FROM task_annual_plans WHERE id = :plan AND board_id = :board');
                    $checkPlan->execute(['plan' => $planId, 'board' => $boardId]);
                    if (!$checkPlan->fetchColumn()) throw new RuntimeException('El plan ya no está disponible en esta pizarra.');
                }
                $_SESSION['task_flash'] = $activoPlan ? 'Plan anual actualizado.' : 'Plan anual pausado.';
            }
            $redirigir($boardId);
        }

        if ($accion === 'actualizar_colores_prioridad') {
            if (!$esAdmin && $nivel !== 'gestor') throw new RuntimeException('Solo la persona gestora puede cambiar los colores de prioridad.');
            $colores = [];
            foreach (['low', 'medium', 'high'] as $priority) {
                $color = $_POST['priority_' . $priority . '_color'] ?? '';
                if (!is_string($color) || !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) throw new RuntimeException('Selecciona un color válido para cada prioridad.');
                $colores[$priority] = strtolower($color);
            }
            $stmt = $conn->prepare('UPDATE task_boards SET priority_low_color = :low, priority_medium_color = :medium, priority_high_color = :high WHERE id = :board');
            $stmt->execute(['low' => $colores['low'], 'medium' => $colores['medium'], 'high' => $colores['high'], 'board' => $boardId]);
            $_SESSION['task_flash'] = 'Colores de prioridad guardados.';
            $redirigir($boardId);
        }

        if ($accion === 'gestionar_paso') {
            $taskId = $int('task_id');
            $taskCheck = $conn->prepare('SELECT id FROM tasks WHERE id = :task AND board_id = :board AND archived_at IS NULL');
            $taskCheck->execute(['task' => $taskId, 'board' => $boardId]);
            if (!$taskCheck->fetchColumn()) throw new RuntimeException('La tarea ya no está disponible.');
            $operacion = $_POST['operacion'] ?? '';
            $nuevoPaso = null;
            if ($operacion === 'add') {
                $nombrePaso = trim((string) ($_POST['nombre'] ?? ''));
                if ($nombrePaso === '' || mb_strlen($nombrePaso) > 180) throw new RuntimeException('Escribe un paso de hasta 180 caracteres.');
                $conn->beginTransaction();
                $bloquearTarea = $conn->prepare('SELECT id FROM tasks WHERE id = :task AND board_id = :board AND archived_at IS NULL FOR UPDATE');
                $bloquearTarea->execute(['task' => $taskId, 'board' => $boardId]);
                if (!$bloquearTarea->fetchColumn()) throw new RuntimeException('La tarea ya no está disponible.');
                $posicionStmt = $conn->prepare('SELECT COALESCE(MAX(position), -1) + 1 FROM task_checklist_items WHERE task_id = :task');
                $posicionStmt->execute(['task' => $taskId]);
                $posicionNueva = (int) $posicionStmt->fetchColumn();
                $stmt = $conn->prepare('INSERT INTO task_checklist_items (task_id, nombre, position, es_fijo) VALUES (:task, :nombre, :position, FALSE)');
                $stmt->execute(['task' => $taskId, 'nombre' => $nombrePaso, 'position' => $posicionNueva]);
                $itemStmt = $conn->prepare('SELECT id, nombre, completado, position, es_fijo FROM task_checklist_items WHERE id = :id AND task_id = :task');
                $itemStmt->execute(['id' => (int) $conn->lastInsertId(), 'task' => $taskId]);
                $nuevoPaso = $itemStmt->fetch();
                $conn->commit();
            } elseif ($operacion === 'toggle') {
                $itemId = $int('item_id');
                $completado = ($_POST['completado'] ?? '') === '1' ? 1 : 0;
                $stmt = $conn->prepare('UPDATE task_checklist_items SET completado = :completado WHERE id = :item AND task_id = :task');
                $stmt->execute(['completado' => $completado, 'item' => $itemId, 'task' => $taskId]);
                if ($stmt->rowCount() === 0) {
                    $check = $conn->prepare('SELECT 1 FROM task_checklist_items WHERE id = :item AND task_id = :task');
                    $check->execute(['item' => $itemId, 'task' => $taskId]);
                    if (!$check->fetchColumn()) throw new RuntimeException('El paso ya no está disponible.');
                }
            } elseif ($operacion === 'delete') {
                $itemId = $int('item_id');
                $stmt = $conn->prepare('DELETE FROM task_checklist_items WHERE id = :item AND task_id = :task AND es_fijo = FALSE');
                $stmt->execute(['item' => $itemId, 'task' => $taskId]);
                if ($stmt->rowCount() === 0) throw new RuntimeException('El paso ya no está disponible.');
            } else {
                throw new RuntimeException('La operación del paso no es válida.');
            }
            $stmt = $conn->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(completado = TRUE), 0) AS completados FROM task_checklist_items WHERE task_id = :task');
            $stmt->execute(['task' => $taskId]);
            $progreso = $stmt->fetch();
            $totalPasos = (int) $progreso['total'];
            $pasosCompletados = (int) $progreso['completados'];
            $porcentaje = $totalPasos > 0 ? (int) round($pasosCompletados * 100 / $totalPasos) : 0;
            if ($jsonRequest) $responderJson(200, ['success' => true, 'item' => $nuevoPaso, 'total' => $totalPasos, 'completados' => $pasosCompletados, 'porcentaje' => $porcentaje]);
            $_SESSION['task_flash'] = 'Lista de pasos actualizada.';
            $redirigir($boardId);
        }

        if ($accion === 'crear_lista') {
            $nombre = trim((string) ($_POST['nombre'] ?? ''));
            if ($nombre === '' || mb_strlen($nombre) > 100) throw new RuntimeException('El nombre de la columna no es válido.');
            $stmt = $conn->prepare('INSERT INTO task_lists (board_id, nombre, position) SELECT :board, :nombre, COALESCE(MAX(position), -1) + 1 FROM task_lists WHERE board_id = :board_max');
            $stmt->execute(['board' => $boardId, 'nombre' => $nombre, 'board_max' => $boardId]);
            $_SESSION['task_flash'] = 'Columna añadida.'; $redirigir($boardId);
        }

        if ($accion === 'crear_tarea') {
            $listId = $int('list_id'); $titulo = trim((string) ($_POST['title'] ?? '')); $descripcion = trim((string) ($_POST['description'] ?? ''));
            $fechaInicio = trim((string) ($_POST['start_at'] ?? ''));
            $responsableId = $int('assigned_user_id'); $fecha = trim((string) ($_POST['due_at'] ?? ''));
            $prioridad = $_POST['priority'] ?? 'medium';
            if ($fechaInicio !== '' && !$fechaLimiteValida($fechaInicio)) throw new RuntimeException('Fecha de inicio no válida.');
            if ($fechaInicio !== '' && $fechaInicio > $fecha) throw new RuntimeException('La fecha de inicio no puede superar la fecha límite.');
            if (!$fechaLimiteValida($fecha)) throw new RuntimeException('Indica una fecha lÃ­mite vÃ¡lida para la tarea.');
            if (!in_array($prioridad, ['low', 'medium', 'high'], true)) throw new RuntimeException('Selecciona una prioridad válida.');
            if ($titulo === '' || mb_strlen($titulo) > 100 || mb_strlen($descripcion) > 1000) throw new RuntimeException('Revisa el título y la descripción.');
            $check = $conn->prepare('SELECT nombre FROM task_lists WHERE id = :list AND board_id = :board'); $check->execute(['list' => $listId, 'board' => $boardId]);
            $nombreLista = $check->fetchColumn();
            if ($nombreLista === false) throw new RuntimeException('La columna seleccionada no pertenece a la pizarra.');
            if (in_array(mb_strtolower(trim((string) $nombreLista), 'UTF-8'), ['hecho', 'hecha', 'completado', 'completada', 'finalizado', 'finalizada', 'done'], true)) throw new RuntimeException('No se pueden crear tareas directamente en una columna finalizada.');
            if ($responsableId) {
                $check = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :empresa'); $check->execute(['user' => $responsableId, 'empresa' => $board['empresa_id']]);
                if (!$check->fetchColumn()) throw new RuntimeException('La persona encargada debe pertenecer a la empresa de la pizarra.');
            }
            $fechaSql = $fecha === '' ? null : $fecha . ' 23:59:59';
            $conn->beginTransaction();
            $stmt = $conn->prepare('INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, start_at, due_at, position, priority) SELECT :title, :description, :legacy_user, :creator, :assignee, :board, :list, :start_at, :due, COALESCE(MAX(position), -1) + 1, :priority FROM tasks WHERE board_id = :board_max AND list_id = :list_max');
            $stmt->execute(['title' => $titulo, 'description' => $descripcion, 'legacy_user' => $responsableId ?: $usuarioId, 'creator' => $usuarioId, 'assignee' => $responsableId ?: null, 'board' => $boardId, 'list' => $listId, 'start_at' => $fechaInicio ?: null, 'due' => $fechaSql, 'priority' => $prioridad, 'board_max' => $boardId, 'list_max' => $listId]);
            $taskIdNueva = (int) $conn->lastInsertId();
            $pasosIniciales = ['Estudio', 'Preparación', 'Ejecución', 'Feedback', 'Negociación', 'Solución de problemas', 'Cierre'];
            $insertarPaso = $conn->prepare('INSERT INTO task_checklist_items (task_id, nombre, position, es_fijo) VALUES (:task, :nombre, :position, TRUE)');
            foreach ($pasosIniciales as $position => $nombrePaso) $insertarPaso->execute(['task' => $taskIdNueva, 'nombre' => $nombrePaso, 'position' => $position]);
            $conn->commit();
            $_SESSION['task_flash'] = 'Tarea creada.'; $redirigir($boardId);
        }

        if ($accion === 'reordenar_lista') {
            $listId = $int('list_id');
            $targetListId = $int('target_list_id');
            $posicionSoltado = $_POST['drop_position'] ?? 'before';
            if (!in_array($posicionSoltado, ['before', 'after'], true)) $posicionSoltado = 'before';
            $validarListas = $conn->prepare('SELECT id FROM task_lists WHERE board_id = :board AND id IN (:source, :target)');
            $validarListas->execute(['board' => $boardId, 'source' => $listId, 'target' => $targetListId]);
            $idsValidos = array_map('intval', $validarListas->fetchAll(PDO::FETCH_COLUMN));
            if ($listId === $targetListId || count($idsValidos) !== 2) throw new RuntimeException('Las columnas deben pertenecer a la misma pizarra.');

            $conn->beginTransaction();
            $listarIds = $conn->prepare('SELECT id FROM task_lists WHERE board_id = :board ORDER BY position, id FOR UPDATE');
            $listarIds->execute(['board' => $boardId]);
            $ordenIds = array_map('intval', $listarIds->fetchAll(PDO::FETCH_COLUMN));
            $indiceOrigen = array_search($listId, $ordenIds, true);
            $ordenIds = array_values(array_filter($ordenIds, static fn(int $id): bool => $id !== $listId));
            $indiceDestino = array_search($targetListId, $ordenIds, true);
            if ($indiceOrigen === false || $indiceDestino === false) throw new RuntimeException('No se pudieron ordenar las columnas.');
            if ($posicionSoltado === 'after') $indiceDestino++;
            array_splice($ordenIds, $indiceDestino, 0, [$listId]);

            $actualizarPosicion = $conn->prepare('UPDATE task_lists SET position = :position WHERE id = :id AND board_id = :board');
            foreach ($ordenIds as $position => $id) $actualizarPosicion->execute(['position' => $position, 'id' => $id, 'board' => $boardId]);
            $conn->commit();
            $_SESSION['task_flash'] = 'Orden de columnas actualizado.';
            $redirigir($boardId);
        }

        $taskId = $int('task_id');
        $taskCheck = $conn->prepare('SELECT id, board_id, list_id FROM tasks WHERE id = :task AND board_id = :board AND archived_at IS NULL'); $taskCheck->execute(['task' => $taskId, 'board' => $boardId]);
        if (!$taskCheck->fetchColumn()) throw new RuntimeException('La tarea ya no está disponible.');
        if ($accion === 'mover_tarea') {
            $boardDestinoId = $int('target_board_id') ?: $boardId;
            $boardDestino = $boardDestinoId === $boardId ? $board : $tablero($boardDestinoId);
            if (!$boardDestino || $boardDestino['nivel'] === 'lector') throw new RuntimeException('No tienes permiso para mover tareas a esa pizarra.');
            if ((int) $boardDestino['empresa_id'] !== (int) $board['empresa_id']) throw new RuntimeException('Solo puedes mover tareas entre pizarras de la misma empresa.');

            $listId = $int('target_list_id') ?: $int('list_id');
            if ($listId === 0 && $boardDestinoId !== $boardId) {
                $primeraLista = $conn->prepare("SELECT id FROM task_lists WHERE board_id = :board AND LOWER(TRIM(nombre)) NOT IN ('hecho', 'hecha', 'completado', 'completada', 'finalizado', 'finalizada', 'done') ORDER BY position, id LIMIT 1");
                $primeraLista->execute(['board' => $boardDestinoId]);
                $listId = (int) $primeraLista->fetchColumn();
            }
            $check = $conn->prepare('SELECT nombre FROM task_lists WHERE id = :list AND board_id = :board');
            $check->execute(['list' => $listId, 'board' => $boardDestinoId]);
            $listaDestino = $check->fetchColumn();
            if ($listaDestino === false) throw new RuntimeException('La columna seleccionada no pertenece a la pizarra de destino.');

            $estadoFinal = in_array(mb_strtolower(trim((string) $listaDestino), 'UTF-8'), ['hecho', 'hecha', 'completado', 'completada', 'finalizado', 'finalizada', 'done'], true);
            $taskDestinoId = $int('target_task_id');
            $dropPosition = ($_POST['drop_position'] ?? 'after') === 'before' ? 'before' : 'after';
            $listaOrigenId = (int) $taskOrigen['list_id'];
            $mismaLista = $boardDestinoId === $boardId && $listId === $listaOrigenId;
            $conn->beginTransaction();
            $listarTareas = $conn->prepare('SELECT id FROM tasks WHERE board_id = :board AND list_id = :list AND archived_at IS NULL ORDER BY position, id FOR UPDATE');
            $actualizarPosicion = $conn->prepare('UPDATE tasks SET position = :position WHERE id = :id AND board_id = :board AND list_id = :list');
            $leerIds = static function (int $idTablero, int $idLista) use ($listarTareas): array {
                $listarTareas->execute(['board' => $idTablero, 'list' => $idLista]);
                return array_map('intval', $listarTareas->fetchAll(PDO::FETCH_COLUMN));
            };
            if ($mismaLista) {
                $orden = $leerIds($boardId, $listaOrigenId);
                $orden = array_values(array_filter($orden, static fn(int $id): bool => $id !== $taskId));
                if ($taskDestinoId > 0) {
                    $indiceDestino = array_search($taskDestinoId, $orden, true);
                    if ($indiceDestino === false) throw new RuntimeException('La tarea de destino ya no está en esta columna.');
                    if ($dropPosition === 'after') $indiceDestino++;
                    array_splice($orden, $indiceDestino, 0, [$taskId]);
                } else {
                    $orden[] = $taskId;
                }
                foreach ($orden as $position => $id) $actualizarPosicion->execute(['position' => $position, 'id' => $id, 'board' => $boardId, 'list' => $listaOrigenId]);
            } else {
                $ordenOrigen = $leerIds($boardId, $listaOrigenId);
                $ordenOrigen = array_values(array_filter($ordenOrigen, static fn(int $id): bool => $id !== $taskId));
                $ordenDestino = $leerIds($boardDestinoId, $listId);
                $ordenDestino = array_values(array_filter($ordenDestino, static fn(int $id): bool => $id !== $taskId));
                if ($taskDestinoId > 0) {
                    $indiceDestino = array_search($taskDestinoId, $ordenDestino, true);
                    if ($indiceDestino === false) throw new RuntimeException('La tarea de destino ya no está en la columna seleccionada.');
                    if ($dropPosition === 'after') $indiceDestino++;
                } else {
                    $indiceDestino = count($ordenDestino);
                }
                array_splice($ordenDestino, $indiceDestino, 0, [$taskId]);
                $stmt = $conn->prepare('UPDATE tasks SET board_id = :target_board, list_id = :target_list, end_task = :end_task, completed_at = CASE WHEN :completed_flag = 1 THEN COALESCE(completed_at, NOW()) ELSE NULL END WHERE id = :task');
                $stmt->execute(['target_board' => $boardDestinoId, 'target_list' => $listId, 'end_task' => $estadoFinal ? 1 : 0, 'completed_flag' => $estadoFinal ? 1 : 0, 'task' => $taskId]);
                foreach ($ordenOrigen as $position => $id) $actualizarPosicion->execute(['position' => $position, 'id' => $id, 'board' => $boardId, 'list' => $listaOrigenId]);
                foreach ($ordenDestino as $position => $id) $actualizarPosicion->execute(['position' => $position, 'id' => $id, 'board' => $boardDestinoId, 'list' => $listId]);
            }
            $conn->commit();
            $_SESSION['task_flash'] = $mismaLista ? 'Orden de la tarea actualizado.' : ($boardDestinoId === $boardId ? 'Tarea movida a «' . $listaDestino . '».' : 'Tarea movida a la pizarra «' . $boardDestino['nombre'] . '».');
            $_SESSION['task_flash_position'] = 'board';
            $redirigir($boardDestinoId);
        }
        if ($accion === 'archivar_tarea') {
            $stmt = $conn->prepare('UPDATE tasks SET archived_at = NOW() WHERE id = :task'); $stmt->execute(['task' => $taskId]);
            $_SESSION['task_flash'] = ($_POST['return_view'] ?? '') === 'proyectos'
                ? 'Tarea archivada; ya no aparece en las pizarras activas y permanece tachada en los proyectos activos.'
                : 'Tarea eliminada del tablero.';
            $redirigir($boardId);
        }
        if ($accion === 'actualizar_tarea') {
            $titulo = trim((string) ($_POST['title'] ?? '')); $descripcion = trim((string) ($_POST['description'] ?? ''));
            $responsableId = $int('assigned_user_id'); $fechaInicio = trim((string) ($_POST['start_at'] ?? '')); $fecha = trim((string) ($_POST['due_at'] ?? ''));
            $prioridad = $_POST['priority'] ?? 'medium';
            if ($fechaInicio !== '' && !$fechaLimiteValida($fechaInicio)) throw new RuntimeException('Fecha de inicio no válida.');
            if ($fechaInicio !== '' && $fechaInicio > $fecha) throw new RuntimeException('La fecha de inicio no puede superar la fecha límite.');
            if (!$fechaLimiteValida($fecha)) throw new RuntimeException('Indica una fecha lÃ­mite vÃ¡lida para la tarea.');
            if (!in_array($prioridad, ['low', 'medium', 'high'], true)) throw new RuntimeException('Selecciona una prioridad válida.');
            if ($titulo === '' || mb_strlen($titulo) > 100 || mb_strlen($descripcion) > 1000) throw new RuntimeException('Revisa el título y la descripción.');
            if ($responsableId) {
                $check = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :empresa'); $check->execute(['user' => $responsableId, 'empresa' => $board['empresa_id']]);
                if (!$check->fetchColumn()) throw new RuntimeException('La persona encargada debe pertenecer a la empresa de la pizarra.');
            }
            $stmt = $conn->prepare('UPDATE tasks SET title = :title, description = :description, assigned_user_id = :assignee, user_id = COALESCE(:legacy_user, user_id), start_at = :start_at, due_at = :due, priority = :priority WHERE id = :task');
            $stmt->execute(['title' => $titulo, 'description' => $descripcion, 'assignee' => $responsableId ?: null, 'legacy_user' => $responsableId ?: null, 'start_at' => $fechaInicio ?: null, 'due' => $fecha === '' ? null : $fecha . ' 23:59:59', 'priority' => $prioridad, 'task' => $taskId]);
            $_SESSION['task_flash'] = 'Tarea actualizada.'; $redirigir($boardId);
        }
        if ($accion === 'invitar_pizarra') {
            if (!$esAdmin && $nivel !== 'gestor') throw new RuntimeException('Solo la persona gestora puede invitar a la pizarra.');
            $destinoId = $int('usuario_id'); $nivelNuevo = $_POST['nivel'] ?? 'lector';
            if (!in_array($nivelNuevo, ['lector', 'editor', 'gestor'], true)) $nivelNuevo = 'lector';
            $check = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :empresa'); $check->execute(['user' => $destinoId, 'empresa' => $board['empresa_id']]);
            if (!$check->fetchColumn()) throw new RuntimeException('La persona invitada debe pertenecer a la empresa de la pizarra.');
            $stmt = $conn->prepare('INSERT INTO task_board_members (board_id, user_id, access_level) VALUES (:board, :user, :nivel) ON DUPLICATE KEY UPDATE access_level = VALUES(access_level)');
            $stmt->execute(['board' => $boardId, 'user' => $destinoId, 'nivel' => $nivelNuevo]);
            $_SESSION['task_flash'] = 'Acceso a la pizarra actualizado.'; $redirigir($boardId);
        }
        if ($accion === 'compartir_tarea') {
            if (!$esAdmin && !in_array($nivel, ['gestor', 'editor'], true)) throw new RuntimeException('No puedes compartir tareas de esta pizarra.');
            $destinoId = $int('usuario_id');
            $check = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :empresa'); $check->execute(['user' => $destinoId, 'empresa' => $board['empresa_id']]);
            if (!$check->fetchColumn()) throw new RuntimeException('La persona debe pertenecer a la empresa de la pizarra.');
            $stmt = $conn->prepare('INSERT IGNORE INTO task_shared_users (task_id, user_id) VALUES (:task, :user)'); $stmt->execute(['task' => $taskId, 'user' => $destinoId]);
            $_SESSION['task_flash'] = 'La tarea se ha compartido en «Mis tareas».'; $redirigir($boardId);
        }
    }

    throw new RuntimeException('La acción solicitada no es válida.');
} catch (Throwable $error) {
    if ($conn->inTransaction()) $conn->rollBack();
    error_log('Error en acciones de tareas: ' . $error->getMessage());
    if ($jsonRequest) $responderJson(400, ['success' => false, 'message' => $error instanceof RuntimeException ? $error->getMessage() : 'No se pudo completar la operación.']);
    $_SESSION['task_error'] = $error instanceof RuntimeException ? $error->getMessage() : 'No se pudo completar la operación.';
    $redirigir();
}
