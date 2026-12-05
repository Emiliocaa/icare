<?php

session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['user_id'])) {
    http_response_code(405);
    exit('Solicitud no permitida.');
}

require_once dirname(__DIR__, 3) . '/general/bdd/conexion.php';
require_once __DIR__ . '/flujo.php';

$usuarioId = (int) $_SESSION['user_id'];
$conn->exec('SET @icare_actor = ' . $usuarioId);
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
    if ($row && flujoResponsable($conn,$usuarioId,(int)$row['empresa_id'],(int)$row['departamento_id'],$esAdmin)) $row['nivel']='gestor';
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
$puedeGestionarProyecto = static function (?array $project) use ($conn, $usuarioId, $esAdmin): bool {
    return $project !== null && flujoResponsable($conn,$usuarioId,(int)$project['empresa_id'],(int)$project['departamento_id'],$esAdmin);
};
$guardarCodigoProyecto = static function (int $projectId) use ($conn): void {
    $codigo = 'PY' . str_pad((string) $projectId, 3, '0', STR_PAD_LEFT);
    $stmt = $conn->prepare('UPDATE projects SET code = :code WHERE id = :project AND (code IS NULL OR code = "")');
    $stmt->execute(['code' => $codigo, 'project' => $projectId]);
};
$redirigir = static function (?int $boardId = null) use ($int): void {
    if (!$boardId) $boardId = $int('board_id') ?: null;
    if ($boardId) $_SESSION['task_board_id'] = $boardId;
    $vista = in_array($_POST['return_view'] ?? '', ['proyectos', 'agenda', 'mis-tareas', 'servicios'], true) ? (string) $_POST['return_view'] : '';
    if ($boardId && !in_array($vista, ['proyectos', 'mis-tareas', 'servicios'], true)) $_SESSION['task_flash_position'] = 'board';
    else unset($_SESSION['task_flash_position']);
    $activoAbrir = $vista === 'servicios' ? $int('asset_id') : 0;
    header('Location: ../index.php?modulo=' . (int) ($_SESSION['modulo_id'] ?? 0) . ($vista !== '' ? '&vista=' . rawurlencode($vista) : '') . ($activoAbrir > 0 ? '&activo=' . $activoAbrir : ''), true, 303);
    exit;
};

try {
    require __DIR__ . '/flujo-acciones.php';
    // Los permisos del servidor se aplican también a envíos directos y al arrastre.
    if ($accion==='crear_proyecto' && !flujoResponsable($conn,$usuarioId,$int('empresa_id'),$int('departamento_id'),$esAdmin)) throw new RuntimeException('Solo el responsable del departamento puede crear proyectos.');
    if ($accion==='actualizar_proyecto') {
        $proyectoDestino=$proyectoVisible($int('project_id'));
        if ($proyectoDestino && !flujoResponsable($conn,$usuarioId,(int)$proyectoDestino['empresa_id'],$int('departamento_id'),$esAdmin)) throw new RuntimeException('El proyecto debe permanecer en un departamento que puedas gestionar.');
    }
    if (in_array($accion,['crear_activo','actualizar_activo','cambiar_estado_activo','crear_servicio','actualizar_servicio','cambiar_estado_servicio'],true)) {
        $department=$int('departamento_id'); $company=$int('empresa_id');
        if ($int('asset_id')) { $q=$conn->prepare('SELECT empresa_id,departamento_id FROM assets WHERE id=?'); $q->execute([$int('asset_id')]); $scope=$q->fetch(); if ($scope) { $company=(int)$scope['empresa_id']; $department=(int)$scope['departamento_id']; } }
        elseif ($int('service_plan_id')) { $q=$conn->prepare('SELECT a.empresa_id,a.departamento_id FROM service_plans sp INNER JOIN assets a ON a.id=sp.asset_id WHERE sp.id=?'); $q->execute([$int('service_plan_id')]); $scope=$q->fetch(); if ($scope) { $company=(int)$scope['empresa_id']; $department=(int)$scope['departamento_id']; } }
        if (!flujoResponsable($conn,$usuarioId,$company,$department,$esAdmin)) throw new RuntimeException('Solo el responsable del departamento puede gestionar activos y planes de servicio.');
        if ($int('departamento_id') && !flujoResponsable($conn,$usuarioId,$company,$int('departamento_id'),$esAdmin)) throw new RuntimeException('No eres responsable del departamento de destino.');
    }
    if ($int('task_id') && in_array($accion,['archivar_tarea','mover_tarea','actualizar_tarea','actualizar_tarea_asignada','gestionar_paso','actualizar_tarea_correctiva'],true)) {
        $scopeTask=flujoTarea($conn,$int('task_id'));
        if (!$scopeTask || !flujoPuedeEjecutar($conn,$scopeTask,$usuarioId,$esAdmin)) throw new RuntimeException('Solo el usuario asignado, el responsable o administración puede modificar este trabajo.');
        if ($scopeTask['validated_at'] && $accion!=='archivar_tarea') throw new RuntimeException('El informe está validado. El responsable debe devolverlo antes de modificar el trabajo.');
        if ($accion==='archivar_tarea' && !flujoPuedeArchivar($conn,$scopeTask,$usuarioId,$esAdmin)) throw new RuntimeException('Solo el responsable puede archivar un trabajo hecho; las intervenciones deben estar validadas.');
        if ($accion==='mover_tarea' && $int('list_id') && $int('list_id')!==(int)$scopeTask['list_id']) {
            if (!flujoSinBloqueos($conn,(int)$scopeTask['id']) || trim((string)$scopeTask['blocked_reason'])!=='') throw new RuntimeException('El trabajo está bloqueado. Resuelve sus dependencias antes de moverlo.');
            $q=$conn->prepare('SELECT nombre FROM task_lists WHERE id=?'); $q->execute([$int('list_id')]); $targetName=$q->fetchColumn();
            if (flujoMantenimiento($scopeTask) && in_array(mb_strtolower(trim((string)$targetName)),['hecho','done','completado','completada'],true)) {
                $q=$conn->prepare("SELECT 1 FROM task_execution_reports WHERE task_id=? AND review_state='submitted'"); $q->execute([$scopeTask['id']]);
                if (!$q->fetchColumn()) throw new RuntimeException('Envía el informe de intervención antes de pasar a Hecho. Abre Seguimiento y revisión.');
            }
        }
    }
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
            $departamentoId = $int('departamento_id') ?: (int)$project['departamento_id'];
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
            if (!flujoResponsable($conn,$usuarioId,(int)$project['empresa_id'],$departamentoId,$esAdmin)) throw new RuntimeException('El proyecto hijo debe pertenecer a un departamento que puedas gestionar.');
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
        foreach ($idsTareasArchivar as $idComprobar) {
            $trabajoComprobar=flujoTarea($conn,$idComprobar);
            if (!$trabajoComprobar || !flujoPuedeArchivar($conn,$trabajoComprobar,$usuarioId,$esAdmin)) throw new RuntimeException('La rama contiene trabajos sin terminar, intervenciones sin validar o trabajos de otro departamento. Su responsable debe revisarlos antes de archivar.');
        }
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

        $mensaje = 'Proyecto archivado junto con ' . max(0, $proyectosDesactivados - 1) . ' proyectos hijos.';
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
            if ($pendientes) throw new RuntimeException('No se puede marcar como completado: quedan ' . $pendientes . ' tareas activas fuera de Hecho en el proyecto o sus hijos.');
            $qRevision=$conn->prepare('SELECT t.id FROM project_tasks pt INNER JOIN tasks t ON t.id=pt.task_id WHERE pt.project_id IN (' . $sqlIds . ') AND t.archived_at IS NULL AND (t.service_plan_id IS NOT NULL OR t.maintenance_type="corrective") AND t.validated_at IS NULL');
            $qRevision->execute($parametros);
            if ($qRevision->fetchColumn()) throw new RuntimeException('Hay intervenciones pendientes de validación por Mantenimiento.');
            $stmt = $conn->prepare('SELECT COUNT(*) FROM project_tasks pt INNER JOIN tasks t ON t.id = pt.task_id WHERE pt.project_id IN (' . $sqlIds . ') AND t.archived_at IS NULL');
            $stmt->execute($parametros);
            if ((int) $stmt->fetchColumn() === 0) throw new RuntimeException('Añade tareas activas antes de completar el proyecto.');
            $conn->beginTransaction();
            $stmt = $conn->prepare('UPDATE projects SET completed_at = NOW() WHERE id = :project AND active = TRUE AND completed_at IS NULL');
            $stmt->execute(['project' => $projectId]);
            $stmt = $conn->prepare("INSERT INTO project_status_history (project_id, status, changed_by) VALUES (:project, 'completed', :user)");
            $stmt->execute(['project' => $projectId, 'user' => $usuarioId]);
            $conn->commit();
            $_SESSION['task_flash'] = 'Proyecto marcado como completado; sigue visible y se conserva el historial.';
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

    if ($accion === 'crear_tarea_correctiva') {
        $assetId = $int('asset_id');
        $stmt = $conn->prepare('SELECT id, empresa_id, active FROM assets WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $assetId]);
        $activoCorrectivo = $stmt->fetch();
        if (!$activoCorrectivo || !$activoCorrectivo['active'] || !$empresaPermitida((int) $activoCorrectivo['empresa_id'])) {
            throw new RuntimeException('Selecciona un activo activo de una empresa autorizada.');
        }

        $listId = $int('list_id');
        $stmt = $conn->prepare("SELECT l.id, l.board_id, l.nombre, b.empresa_id
            FROM task_lists l INNER JOIN task_boards b ON b.id = l.board_id
            WHERE l.id = :list AND b.empresa_id = :empresa AND b.activo = TRUE
                AND LOWER(TRIM(l.nombre)) NOT IN ('hecho', 'hecha', 'completado', 'completada', 'finalizado', 'finalizada', 'done')
            LIMIT 1");
        $stmt->execute(['list' => $listId, 'empresa' => (int) $activoCorrectivo['empresa_id']]);
        $destinoCorrectivo = $stmt->fetch();
        $boardCorrectivo = $destinoCorrectivo ? $tablero((int) $destinoCorrectivo['board_id']) : null;
        if (!$destinoCorrectivo || !$boardCorrectivo || $boardCorrectivo['nivel'] === 'lector') {
            throw new RuntimeException('Selecciona una columna editable de una pizarra de la misma empresa del activo.');
        }

        $titulo = trim((string) ($_POST['title'] ?? ''));
        $descripcion = trim((string) ($_POST['description'] ?? ''));
        $fechaInicio = trim((string) ($_POST['start_at'] ?? ''));
        $fechaLimite = trim((string) ($_POST['due_at'] ?? ''));
        $prioridad = (string) ($_POST['priority'] ?? 'medium');
        $responsableId = $int('assigned_user_id');
        if ($titulo === '' || mb_strlen($titulo) > 100 || mb_strlen($descripcion) > 1000) throw new RuntimeException('Revisa el título y la descripción de la intervención.');
        if (!$fechaLimiteValida($fechaLimite)) throw new RuntimeException('Indica una fecha límite válida para la tarea correctiva.');
        if ($fechaInicio !== '' && (!$fechaLimiteValida($fechaInicio) || $fechaInicio > $fechaLimite)) throw new RuntimeException('La fecha de inicio no es válida o supera la fecha límite.');
        if (!in_array($prioridad, ['low', 'medium', 'high'], true)) throw new RuntimeException('Selecciona una importancia válida.');
        if ($responsableId) {
            $stmt = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :empresa');
            $stmt->execute(['user' => $responsableId, 'empresa' => (int) $activoCorrectivo['empresa_id']]);
            if (!$stmt->fetchColumn()) throw new RuntimeException('El usuario asignado debe pertenecer a la empresa del activo.');
        }

        $conn->beginTransaction();
        $stmt = $conn->prepare("INSERT INTO tasks
            (title, description, user_id, created_by, assigned_user_id, board_id, list_id, start_at, due_at, position, priority, asset_id, maintenance_type)
            SELECT :title, :description, :legacy_user, :creator, :assignee, :board, :list, :start_at, :due, COALESCE(MAX(position), -1) + 1, :priority, :asset, 'corrective'
            FROM tasks WHERE board_id = :board_max AND list_id = :list_max");
        $stmt->execute([
            'title' => $titulo,
            'description' => $descripcion,
            'legacy_user' => $responsableId ?: $usuarioId,
            'creator' => $usuarioId,
            'assignee' => $responsableId ?: null,
            'board' => (int) $destinoCorrectivo['board_id'],
            'list' => $listId,
            'start_at' => $fechaInicio ?: null,
            'due' => $fechaLimite . ' 23:59:59',
            'priority' => $prioridad,
            'asset' => $assetId,
            'board_max' => (int) $destinoCorrectivo['board_id'],
            'list_max' => $listId,
        ]);
        $taskIdCorrectiva = (int) $conn->lastInsertId();
        $pasosCorrectivos = ['Estudio', 'Preparación', 'Ejecución', 'Feedback', 'Negociación', 'Solución de problemas', 'Cierre'];
        $insertarPasoCorrectivo = $conn->prepare('INSERT INTO task_checklist_items (task_id, nombre, position, es_fijo) VALUES (:task, :nombre, :position, TRUE)');
        foreach ($pasosCorrectivos as $posicion => $pasoCorrectivo) {
            $insertarPasoCorrectivo->execute(['task' => $taskIdCorrectiva, 'nombre' => $pasoCorrectivo, 'position' => $posicion]);
        }
        $conn->commit();
        $_SESSION['task_flash'] = 'Tarea correctiva creada y vinculada al activo.';
        $redirigir((int) $destinoCorrectivo['board_id']);
    }

    if ($accion === 'actualizar_tarea_correctiva') {
        $taskId = $int('task_id');
        $assetId = $int('asset_id');
        $stmt = $conn->prepare("SELECT t.*, b.empresa_id FROM tasks t
            INNER JOIN task_boards b ON b.id = t.board_id
            WHERE t.id = :task AND t.asset_id = :asset AND t.maintenance_type = 'corrective' AND t.archived_at IS NULL LIMIT 1");
        $stmt->execute(['task' => $taskId, 'asset' => $assetId]);
        $correctivo = $stmt->fetch();
        if (!$correctivo || !$empresaPermitida((int) $correctivo['empresa_id'])) throw new RuntimeException('La intervención correctiva ya no está disponible.');
        $board = $tablero((int) $correctivo['board_id']);
        if (!$board || $board['nivel'] === 'lector') throw new RuntimeException('No tienes permiso para editar esta intervención.');
        $titulo = trim((string) ($_POST['title'] ?? ''));
        $descripcion = trim((string) ($_POST['description'] ?? ''));
        $fechaInicio = trim((string) ($_POST['start_at'] ?? ''));
        $fechaLimite = trim((string) ($_POST['due_at'] ?? ''));
        $prioridad = (string) ($_POST['priority'] ?? 'medium');
        $responsableId = $int('assigned_user_id');
        if ($titulo === '' || mb_strlen($titulo) > 100 || mb_strlen($descripcion) > 1000) throw new RuntimeException('Revisa el título y la descripción de la intervención.');
        if (!$fechaLimiteValida($fechaLimite)) throw new RuntimeException('Indica una fecha límite válida.');
        if ($fechaInicio !== '' && (!$fechaLimiteValida($fechaInicio) || $fechaInicio > $fechaLimite)) throw new RuntimeException('La fecha de inicio no es válida o supera la fecha límite.');
        if (!in_array($prioridad, ['low', 'medium', 'high'], true)) throw new RuntimeException('Selecciona una importancia válida.');
        if ($responsableId) {
            $stmt = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :empresa');
            $stmt->execute(['user' => $responsableId, 'empresa' => (int) $correctivo['empresa_id']]);
            if (!$stmt->fetchColumn()) throw new RuntimeException('El usuario asignado debe pertenecer a la empresa del activo.');
        }
        $stmt = $conn->prepare('UPDATE tasks SET title = :title, description = :description, assigned_user_id = :assignee, user_id = COALESCE(:legacy_user, user_id), start_at = :start_at, due_at = :due, priority = :priority WHERE id = :task AND asset_id = :asset');
        $stmt->execute(['title' => $titulo, 'description' => $descripcion, 'assignee' => $responsableId ?: null, 'legacy_user' => $responsableId ?: null, 'start_at' => $fechaInicio ?: null, 'due' => $fechaLimite . ' 23:59:59', 'priority' => $prioridad, 'task' => $taskId, 'asset' => $assetId]);
        $_SESSION['task_flash'] = 'Intervención correctiva actualizada.';
        $_POST['return_view'] = 'servicios';
        $redirigir((int) $correctivo['board_id']);
    }

    if (in_array($accion, ['crear_activo', 'actualizar_activo', 'cambiar_estado_activo'], true)) {
        $assetId = $int('asset_id');
        $asset = null;
        if ($assetId) {
            $stmt = $conn->prepare('SELECT * FROM assets WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $assetId]);
            $asset = $stmt->fetch() ?: null;
            if (!$asset || !$empresaPermitida((int) $asset['empresa_id'])) throw new RuntimeException('No tienes acceso a ese activo.');
        }
        $empresaId = $asset ? (int) $asset['empresa_id'] : $int('empresa_id');
        if (!$empresaPermitida($empresaId)) throw new RuntimeException('No tienes acceso a esa empresa.');
        $puedeGestionar = flujoResponsable($conn,$usuarioId,$empresaId,(int)($asset['departamento_id']??$int('departamento_id')),$esAdmin);
        if (!$puedeGestionar) {
            $stmt = $conn->prepare("SELECT 1 FROM task_boards b INNER JOIN task_board_members bm ON bm.board_id = b.id
                WHERE b.empresa_id = :empresa AND b.activo = TRUE AND bm.user_id = :user AND bm.access_level IN ('editor', 'gestor') LIMIT 1");
            $stmt->execute(['empresa' => $empresaId, 'user' => $usuarioId]);
            $puedeGestionar = (bool) $stmt->fetchColumn();
        }
        if (!$puedeGestionar) throw new RuntimeException('Solo administración o una persona editora de la empresa puede gestionar activos.');
        if ($accion === 'cambiar_estado_activo') {
            $activo = (int) ($_POST['active'] ?? 0) === 1;
            if (!$activo) {
                $stmt = $conn->prepare('SELECT COUNT(*) FROM assets WHERE parent_asset_id = :id AND active = TRUE');
                $stmt->execute(['id' => $assetId]);
                if ((int) $stmt->fetchColumn() > 0) throw new RuntimeException('Desactiva primero los componentes activos de este activo.');
                $stmt = $conn->prepare('SELECT COUNT(*) FROM service_plans WHERE asset_id = :id AND active = TRUE');
                $stmt->execute(['id' => $assetId]);
                if ((int) $stmt->fetchColumn() > 0) throw new RuntimeException('Pausa primero los servicios periódicos de este activo.');
            }
            $stmt = $conn->prepare('UPDATE assets SET active = :active WHERE id = :id');
            $stmt->execute(['active' => $activo ? 1 : 0, 'id' => $assetId]);
            $_SESSION['task_flash'] = $activo ? 'Activo reactivado.' : 'Activo desactivado; su historial se conserva.';
            $redirigir();
        }
        $nombre = trim((string) ($_POST['name'] ?? ''));
        $codigo = trim((string) ($_POST['code'] ?? ''));
        $tipo = trim((string) ($_POST['asset_type'] ?? 'equipo'));
        $ubicacion = trim((string) ($_POST['location'] ?? ''));
        $fabricante = trim((string) ($_POST['manufacturer'] ?? ''));
        $modelo = trim((string) ($_POST['model'] ?? ''));
        $serie = trim((string) ($_POST['serial_number'] ?? ''));
        $notas = trim((string) ($_POST['notes'] ?? ''));
        $departamentoId = $int('departamento_id');
        $padreId = $int('parent_asset_id');
        $fechaAlta = trim((string) ($_POST['installed_at'] ?? ''));
        if ($nombre === '' || mb_strlen($nombre) > 150 || mb_strlen($codigo) > 40 || mb_strlen($tipo) > 60 || mb_strlen($ubicacion) > 180 || mb_strlen($fabricante) > 120 || mb_strlen($modelo) > 120 || mb_strlen($serie) > 120 || mb_strlen($notas) > 5000) throw new RuntimeException('Revisa los datos del activo.');
        if ($fechaAlta !== '' && !$fechaLimiteValida($fechaAlta)) throw new RuntimeException('La fecha de alta del activo no es válida.');
        if ($departamentoId) {
            $stmt = $conn->prepare('SELECT 1 FROM departamentos WHERE id = :id AND empresa_id = :empresa AND activo = TRUE');
            $stmt->execute(['id' => $departamentoId, 'empresa' => $empresaId]);
            if (!$stmt->fetchColumn()) throw new RuntimeException('El departamento debe pertenecer a la empresa del activo.');
        }
        if ($padreId) {
            $stmt = $conn->prepare('SELECT empresa_id FROM assets WHERE id = :id AND active = TRUE');
            $stmt->execute(['id' => $padreId]);
            if ((int) $stmt->fetchColumn() !== $empresaId || $padreId === $assetId) throw new RuntimeException('El activo padre debe estar activo y pertenecer a la misma empresa.');
            $buscarPadre = $conn->prepare('SELECT parent_asset_id FROM assets WHERE id = :id AND empresa_id = :empresa');
            $actualId = $padreId;
            $visitadosPadre = [];
            while ($actualId && !isset($visitadosPadre[$actualId])) {
                if ($actualId === $assetId) throw new RuntimeException('No se puede crear una jerarquía circular de activos.');
                $visitadosPadre[$actualId] = true;
                $buscarPadre->execute(['id' => $actualId, 'empresa' => $empresaId]);
                $actualId = (int) $buscarPadre->fetchColumn();
            }
        }
        $datos = ['departamento' => $departamentoId ?: null, 'padre' => $padreId ?: null, 'codigo' => $codigo ?: null, 'nombre' => $nombre, 'tipo' => $tipo ?: 'equipo', 'ubicacion' => $ubicacion ?: null, 'fabricante' => $fabricante ?: null, 'modelo' => $modelo ?: null, 'serie' => $serie ?: null, 'alta' => $fechaAlta ?: null, 'notas' => $notas ?: null];
        if ($accion === 'crear_activo') {
            $stmt = $conn->prepare('INSERT INTO assets (empresa_id, departamento_id, parent_asset_id, code, name, asset_type, location, manufacturer, model, serial_number, installed_at, notes, created_by) VALUES (:empresa, :departamento, :padre, :codigo, :nombre, :tipo, :ubicacion, :fabricante, :modelo, :serie, :alta, :notas, :creador)');
            $stmt->execute(['empresa' => $empresaId] + $datos + ['creador' => $usuarioId]);
            $_SESSION['task_flash'] = 'Activo creado.';
        } else {
            if (!$asset) throw new RuntimeException('No se encontró el activo.');
            $stmt = $conn->prepare('UPDATE assets SET departamento_id = :departamento, parent_asset_id = :padre, code = :codigo, name = :nombre, asset_type = :tipo, location = :ubicacion, manufacturer = :fabricante, model = :modelo, serial_number = :serie, installed_at = :alta, notes = :notas WHERE id = :id');
            $stmt->execute($datos + ['id' => $assetId]);
            $_SESSION['task_flash'] = 'Activo actualizado.';
        }
        $redirigir();
    }

    if (in_array($accion, ['crear_servicio', 'actualizar_servicio', 'cambiar_estado_servicio'], true)) {
        $serviceId = $int('service_plan_id');
        $service = null;
        if ($serviceId) {
            $stmt = $conn->prepare('SELECT sp.*, a.empresa_id FROM service_plans sp INNER JOIN assets a ON a.id = sp.asset_id WHERE sp.id = :id LIMIT 1');
            $stmt->execute(['id' => $serviceId]);
            $service = $stmt->fetch() ?: null;
            if (!$service || !$empresaPermitida((int) $service['empresa_id'])) throw new RuntimeException('No tienes acceso a ese servicio.');
        }
        $assetId = $service ? (int) $service['asset_id'] : $int('asset_id');
        $stmt = $conn->prepare('SELECT id, empresa_id, active FROM assets WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $assetId]);
        $assetServicio = $stmt->fetch();
        if (!$assetServicio || !$assetServicio['active'] || !$empresaPermitida((int) $assetServicio['empresa_id'])) throw new RuntimeException('Selecciona un activo disponible de una empresa autorizada.');
        $empresaId = (int) $assetServicio['empresa_id'];
        $boardId = $service ? (int) $service['board_id'] : $int('board_id');
        $boardServicio = $tablero($boardId);
        if (!$boardServicio || $boardServicio['nivel'] === 'lector' || (int) $boardServicio['empresa_id'] !== $empresaId) throw new RuntimeException('El servicio debe usar una pizarra editable de la misma empresa del activo.');
        $stmt = $conn->prepare("SELECT id FROM task_lists WHERE board_id = :board AND LOWER(TRIM(nombre)) = 'plan' LIMIT 1");
        $stmt->execute(['board' => $boardId]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('La pizarra seleccionada no tiene la columna Plan necesaria para los servicios.');
        if ($accion === 'cambiar_estado_servicio') {
            $activo = (int) ($_POST['active'] ?? 0) === 1;
            $stmt = $conn->prepare('UPDATE service_plans SET active = :active WHERE id = :id');
            $stmt->execute(['active' => $activo ? 1 : 0, 'id' => $serviceId]);
            $_SESSION['task_flash'] = $activo ? 'Servicio reactivado.' : 'Servicio pausado; se conserva el historial.';
            $redirigir();
        }
        $titulo = trim((string) ($_POST['title'] ?? ''));
        $descripcion = trim((string) ($_POST['description'] ?? ''));
        $frecuencia = filter_var($_POST['frequency_value'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
        $unidad = (string) ($_POST['frequency_unit'] ?? 'months');
        $aviso = filter_var($_POST['notice_days'] ?? 30, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 365]]);
        $vencimiento = trim((string) ($_POST['next_due_at'] ?? ''));
        $tipoEjecucion = (string) ($_POST['execution_type'] ?? 'internal');
        $proveedor = trim((string) ($_POST['provider_name'] ?? ''));
        $responsableId = $int('assigned_user_id');
        $prioridad = (string) ($_POST['priority'] ?? 'medium');
        if ($titulo === '' || mb_strlen($titulo) > 180 || mb_strlen($descripcion) > 5000 || $frecuencia === false || $aviso === false || !in_array($unidad, ['days', 'weeks', 'months', 'years'], true) || !$fechaLimiteValida($vencimiento) || !in_array($tipoEjecucion, ['internal', 'external'], true) || !in_array($prioridad, ['low', 'medium', 'high'], true) || mb_strlen($proveedor) > 180) throw new RuntimeException('Revisa los datos y la periodicidad del servicio.');
        if ($tipoEjecucion === 'external' && $proveedor === '') throw new RuntimeException('Indica el proveedor que realizará el servicio externo.');
        if ($accion === 'actualizar_servicio' && $service && $vencimiento !== $service['next_due_at']) {
            $stmt = $conn->prepare('SELECT t.completed_at, t.end_task, l.nombre AS list_name
                FROM service_plan_occurrences o LEFT JOIN tasks t ON t.id = o.task_id
                LEFT JOIN task_lists l ON l.id = t.list_id
                WHERE o.service_plan_id = :service AND o.scheduled_for = :due LIMIT 1');
            $stmt->execute(['service' => $serviceId, 'due' => $service['next_due_at']]);
            $ocurrenciaActual = $stmt->fetch();
            if ($ocurrenciaActual && empty($ocurrenciaActual['completed_at']) && !(bool) $ocurrenciaActual['end_task']
                && !in_array(mb_strtolower(trim((string) $ocurrenciaActual['list_name'])), ['hecho', 'hecha', 'completado', 'completada', 'finalizado', 'finalizada', 'done'], true)) {
                throw new RuntimeException('Completa primero la tarea de servicio pendiente antes de cambiar su fecha programada.');
            }
        }
        if ($responsableId) {
            $stmt = $conn->prepare('SELECT 1 FROM usuario_empresa WHERE user_id = :user AND empresa_id = :empresa');
            $stmt->execute(['user' => $responsableId, 'empresa' => $empresaId]);
            if (!$stmt->fetchColumn()) throw new RuntimeException('El usuario responsable debe pertenecer a la empresa del activo.');
        }
        $datos = ['title' => $titulo, 'description' => $descripcion ?: null, 'frequency' => $frecuencia, 'unit' => $unidad, 'notice' => $aviso, 'due' => $vencimiento, 'execution' => $tipoEjecucion, 'provider' => $tipoEjecucion === 'external' ? $proveedor : null, 'assignee' => $responsableId ?: null, 'priority' => $prioridad];
        if ($accion === 'crear_servicio') {
            $stmt = $conn->prepare('INSERT INTO service_plans (asset_id, board_id, title, description, frequency_value, frequency_unit, notice_days, next_due_at, execution_type, provider_name, assigned_user_id, priority, created_by) VALUES (:asset, :board, :title, :description, :frequency, :unit, :notice, :due, :execution, :provider, :assignee, :priority, :creator)');
            $stmt->execute(['asset' => $assetId, 'board' => $boardId] + $datos + ['creator' => $usuarioId]);
            $_SESSION['task_flash'] = 'Servicio planificado creado.';
        } else {
            if (!$service) throw new RuntimeException('No se encontró el servicio.');
            $stmt = $conn->prepare('UPDATE service_plans SET title = :title, description = :description, frequency_value = :frequency, frequency_unit = :unit, notice_days = :notice, next_due_at = :due, execution_type = :execution, provider_name = :provider, assigned_user_id = :assignee, priority = :priority WHERE id = :id');
            $stmt->execute($datos + ['id' => $serviceId]);
            $_SESSION['task_flash'] = 'Servicio planificado actualizado.';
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
        $responsableId = $int('responsible_user_id');
        if ($responsableId > 0) {
            $validarResponsable = $conn->prepare('SELECT 1 FROM usuario_empresa ue
                INNER JOIN users u ON u.id = ue.user_id
                WHERE ue.user_id = :usuario AND ue.empresa_id = :empresa AND u.activo = TRUE LIMIT 1');
            $validarResponsable->execute(['usuario' => $responsableId, 'empresa' => $empresaId]);
            if (!$validarResponsable->fetchColumn()) throw new RuntimeException('El responsable debe ser un usuario activo de la empresa seleccionada.');
        }
        $stmt = $conn->prepare('INSERT INTO departamentos (empresa_id, nombre, responsible_user_id) VALUES (:empresa, :nombre, :responsable)');
        $stmt->execute(['empresa' => $empresaId, 'nombre' => $nombre, 'responsable' => $responsableId > 0 ? $responsableId : null]);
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
        $coloresIniciales = $conn->query("SELECT priority, border_color FROM task_color_palette WHERE card_type = 'task'")->fetchAll(PDO::FETCH_KEY_PAIR);
        $inicializarColores = $conn->prepare('UPDATE task_boards SET priority_low_color = :low, priority_medium_color = :medium, priority_high_color = :high WHERE id = :board');
        $inicializarColores->execute([
            'low' => $coloresIniciales['low'] ?? '#70a58a',
            'medium' => $coloresIniciales['medium'] ?? '#e5b64f',
            'high' => $coloresIniciales['high'] ?? '#d76c62',
            'board' => $boardId,
        ]);
        $member = $conn->prepare("INSERT INTO task_board_members (board_id, user_id, access_level) VALUES (:board, :user, 'gestor')");
        $member->execute(['board' => $boardId, 'user' => $usuarioId]);
        $list = $conn->prepare('INSERT INTO task_lists (board_id, nombre, position) VALUES (:board, :nombre, :position)');
        foreach (['Idea', 'Plan', 'Pendiente', 'En curso', 'Hecho', 'Seguimiento'] as $position => $listName) $list->execute(['board' => $boardId, 'nombre' => $listName, 'position' => $position]);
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
            if (!$esAdmin) throw new RuntimeException('Solo el administrador puede cambiar la paleta común.');
            $colores = $_POST['card_colors'] ?? null;
            if (!is_array($colores)) throw new RuntimeException('Selecciona los colores de las tarjetas.');
            $filasColores = [];
            foreach (['task', 'plan', 'service', 'corrective', 'project'] as $tipoTarjeta) {
                foreach (['low', 'medium', 'high'] as $priority) {
                    $fondo = $colores[$tipoTarjeta][$priority]['background'] ?? null;
                    $borde = $colores[$tipoTarjeta][$priority]['border'] ?? null;
                    if (!is_string($fondo) || !preg_match('/^#[0-9a-fA-F]{6}$/', $fondo)
                        || !is_string($borde) || !preg_match('/^#[0-9a-fA-F]{6}$/', $borde)) {
                        throw new RuntimeException('Selecciona un color válido para cada fondo y borde.');
                    }
                    $filasColores[] = [$tipoTarjeta, $priority, strtolower($fondo), strtolower($borde)];
                }
            }
            $conn->beginTransaction();
            try {
                $guardarColor = $conn->prepare('INSERT INTO task_color_palette (card_type, priority, background_color, border_color) VALUES (:type, :priority, :background, :border) ON DUPLICATE KEY UPDATE background_color = VALUES(background_color), border_color = VALUES(border_color)');
                foreach ($filasColores as [$tipoTarjeta, $priority, $fondo, $borde]) {
                    $guardarColor->execute(['type' => $tipoTarjeta, 'priority' => $priority, 'background' => $fondo, 'border' => $borde]);
                }
                $coloresTareas = $colores['task'];
                $stmt = $conn->prepare('UPDATE task_boards SET priority_low_color = :low, priority_medium_color = :medium, priority_high_color = :high');
                $stmt->execute(['low' => strtolower($coloresTareas['low']['border']), 'medium' => strtolower($coloresTareas['medium']['border']), 'high' => strtolower($coloresTareas['high']['border'])]);
                $conn->commit();
            } catch (Throwable $errorColores) {
                if ($conn->inTransaction()) $conn->rollBack();
                throw $errorColores;
            }
            $_SESSION['task_flash'] = 'Colores de las tarjetas guardados.';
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
            $stmt = $conn->prepare('SELECT service_plan_id, completed_at, end_task FROM tasks WHERE id = :task');
            $stmt->execute(['task' => $taskId]);
            $servicioAsociado = $stmt->fetch();
            if ($servicioAsociado && $servicioAsociado['service_plan_id'] && empty($servicioAsociado['completed_at']) && !(bool) $servicioAsociado['end_task']) {
                throw new RuntimeException('Completa primero el servicio moviendo su tarea a Hecho; después podrás archivarla.');
            }
            $stmt = $conn->prepare('UPDATE tasks SET archived_at = NOW() WHERE id = :task'); $stmt->execute(['task' => $taskId]);
            $_SESSION['task_flash'] = ($_POST['return_view'] ?? '') === 'proyectos'
                ? 'Tarea archivada; ya no aparece en las pizarras activas y permanece tachada en los proyectos activos.'
                : ((($_POST['return_view'] ?? '') === 'servicios')
                    ? 'Intervención archivada; se conserva en el historial del activo.'
                    : 'Tarea eliminada del tablero.');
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
