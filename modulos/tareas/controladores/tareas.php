<?php
require_once __DIR__.'/flujo.php';

$empresaIds = array_map(static fn(array $empresa): int => (int) $empresa['id'], $panelEmpresas);
$taskTableros = [];
$taskColoresTarjetas = [];
$taskColoresProyectos = [];
$taskProyectos = [];
$taskMiaProyectos = [];
$taskProyectosTareasRelacionadas = [];
$taskProyectosLista = [];
$taskProyectosProgreso = [];
$taskProyectosTareas = [];
$taskProyectosTareasDisponibles = [];
$taskProyectosListas = [];
$taskProyectosDepartamentos = [];
$taskProyectosResponsables = [];
$taskProyectosDisponibles = false;
$taskTablerosDestino = [];
$taskListas = [];
$taskTarjetas = [];
$taskAgenda = [];
$taskPlanesAnuales = [];
$taskActivos = [];
$taskServicios = [];
$taskCorrectivosPorActivo = [];
$taskHistorialServiciosPorPlan = [];
$taskListasCorrectivos = [];
$taskActivosDisponibles = false;
$taskActivosDepartamentos = [];
$taskActivosUsuarios = [];
$taskOcultarPlanesAnuales = !empty($_SESSION['task_ocultar_planes_anuales']);
$taskPlanDepartamentos = [];
$taskPlanUsuarios = [];
$taskPlanesDisponibles = false;
$taskVista = in_array($_GET['vista'] ?? '', ['agenda', 'proyectos', 'mis-tareas', 'servicios'], true) ? (string) $_GET['vista'] : 'pizarra';
$agendaVentanaSolicitada = filter_var($_GET['agenda_meses'] ?? 12, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
$agendaVentana = in_array($agendaVentanaSolicitada, [6, 12], true) ? $agendaVentanaSolicitada : 12;
$agendaTipo = in_array($_GET['agenda_tipo'] ?? 'ambos', ['ambos', 'tareas', 'proyectos'], true) ? (string) ($_GET['agenda_tipo'] ?? 'ambos') : 'ambos';
$taskMias = [];
$taskMiaChecklists = [];
$taskMiaResumen = ['total' => 0, 'sin_archivar' => 0, 'archivadas' => 0, 'planes_sin_archivar' => 0];
$taskDepartamentos = [];
$taskUsuariosEmpresa = [];
$tablasModulo = [];
$taskBoardSeleccionado = null;
$taskFlash = $_SESSION['task_flash'] ?? null;
$taskFlashPosition = $_SESSION['task_flash_position'] ?? null;
$taskError = $_SESSION['task_error'] ?? null;
unset($_SESSION['task_flash'], $_SESSION['task_flash_position'], $_SESSION['task_error'], $_SESSION['task_ocultar_planes_anuales']);

try {
    $tablasStmt = $conn->prepare(
        'SELECT tp.codigo, tp.nombre
        FROM tablas_panel tp
        INNER JOIN modulo_tablas mt ON mt.tabla_id = tp.id
        WHERE tp.activa = TRUE AND mt.modulo_id = :modulo_id'
        . ($panelEsAdministrador ? '' : ' AND EXISTS (
            SELECT 1 FROM usuario_tabla_permisos utp
            WHERE utp.user_id = :user_id AND utp.tabla_id = tp.id AND utp.puede_leer = TRUE
        )')
        . ' ORDER BY mt.orden, tp.nombre, tp.codigo'
    );
    $paramsTablas = ['modulo_id' => (int) $panelModulo['id']];
    if (!$panelEsAdministrador) $paramsTablas['user_id'] = $panelUser['id'];
    $tablasStmt->execute($paramsTablas);
    $tablasModulo = $tablasStmt->fetchAll();

    // La vista de proyectos incluye todas las empresas autorizadas para que
    // su filtro «Empresa» pueda mostrar realmente todas. Pizarra y agenda
    // siguen respetando la empresa seleccionada.
    $filtroEmpresa = in_array($taskVista, ['proyectos', 'mis-tareas', 'servicios'], true)
        ? ($empresaIds ? 'b.empresa_id IN (' . implode(',', $empresaIds) . ')' : '1 = 0')
        : ($panelEmpresa ? 'b.empresa_id = :empresa' : ($empresaIds ? 'b.empresa_id IN (' . implode(',', $empresaIds) . ')' : '1 = 0'));
    $sqlTableros = 'SELECT b.id, b.empresa_id, b.departamento_id, b.nombre,
        b.priority_low_color, b.priority_medium_color, b.priority_high_color,
        e.nombre AS empresa_nombre, d.nombre AS departamento_nombre,
        CASE WHEN :es_admin = 1 THEN "gestor"
             WHEN d.responsible_user_id = :responsable_departamento THEN "gestor"
             WHEN EXISTS (SELECT 1 FROM task_board_members bm WHERE bm.board_id = b.id AND bm.user_id = :member_user) THEN (SELECT bm.access_level FROM task_board_members bm WHERE bm.board_id = b.id AND bm.user_id = :member_level_user LIMIT 1)
             WHEN EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :dept_user AND ue.empresa_id = b.empresa_id AND ue.departamento_id = b.departamento_id AND b.departamento_id IS NOT NULL) THEN "lector"
             ELSE NULL
        END AS nivel
        FROM task_boards b INNER JOIN empresas e ON e.id = b.empresa_id
        LEFT JOIN departamentos d ON d.id = b.departamento_id
        WHERE b.activo = TRUE AND ' . $filtroEmpresa . '
        AND (:admin_visible = 1 OR EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :company_user AND ue.empresa_id = b.empresa_id))
        AND (:admin_access = 1 OR EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :dept_check_user AND ue.empresa_id = b.empresa_id AND ue.departamento_id = b.departamento_id AND b.departamento_id IS NOT NULL)
             OR d.responsible_user_id = :responsable_visible
             OR EXISTS (SELECT 1 FROM task_board_members bm WHERE bm.board_id = b.id AND bm.user_id = :member_check_user))
        ORDER BY e.nombre, b.position, b.nombre';
    $stmt = $conn->prepare($sqlTableros);
    $params = [
        'es_admin' => $panelEsAdministrador ? 1 : 0,
        'responsable_departamento' => (int)$panelUser['id'], 'responsable_visible' => (int)$panelUser['id'],
        'dept_user' => $panelUser['id'], 'member_user' => $panelUser['id'], 'member_level_user' => $panelUser['id'],
        'admin_visible' => $panelEsAdministrador ? 1 : 0, 'company_user' => $panelUser['id'],
        'admin_access' => $panelEsAdministrador ? 1 : 0, 'dept_check_user' => $panelUser['id'], 'member_check_user' => $panelUser['id'],
    ];
    if ($panelEmpresa && !in_array($taskVista, ['proyectos', 'mis-tareas', 'servicios'], true)) $params['empresa'] = $panelEmpresa['id'];
    $stmt->execute($params);
    $taskTableros = $stmt->fetchAll();

    $coloresProyectoBase = [
        'low' => ['background' => '#dff1e8', 'border' => '#70a58a'],
        'medium' => ['background' => '#9db2f3', 'border' => '#4f83dc'],
        'high' => ['background' => '#ffe3df', 'border' => '#d76c62'],
    ];
    foreach ($panelEmpresas as $empresaColores) {
        $taskColoresProyectos[(int) $empresaColores['id']] = $coloresProyectoBase;
    }
    $coloresProyectoGuardados = $conn->query("SELECT priority, background_color, border_color FROM task_color_palette WHERE card_type = 'project'");
    foreach ($coloresProyectoGuardados->fetchAll() as $colorProyectoGuardado) {
        $prioridadColor = $colorProyectoGuardado['priority'];
        foreach ($taskColoresProyectos as &$paletaEmpresa) {
            if (!isset($paletaEmpresa[$prioridadColor])) continue;
            $paletaEmpresa[$prioridadColor] = [
                'background' => $colorProyectoGuardado['background_color'],
                'border' => $colorProyectoGuardado['border_color'],
            ];
        }
        unset($paletaEmpresa);
    }

    $boardRequested = filter_var($_GET['pizarra'] ?? ($_SESSION['task_board_id'] ?? null), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    foreach ($taskTableros as $board) {
        if ($boardRequested !== false && (int) $board['id'] === $boardRequested) $taskBoardSeleccionado = $board;
    }
    if (!$taskBoardSeleccionado && $taskTableros) $taskBoardSeleccionado = $taskTableros[0];
    if ($taskBoardSeleccionado) $_SESSION['task_board_id'] = (int) $taskBoardSeleccionado['id'];

    // La paleta global también se necesita en «Mi trabajo» cuando no hay pizarra seleccionada.
    $coloresBase = [
        'task' => ['low' => '#f1f8f3', 'medium' => '#fdf8ed', 'high' => '#fcf2f1'],
        'plan' => ['low' => '#eaf3ff', 'medium' => '#eaf3ff', 'high' => '#eaf3ff'],
        'service' => ['low' => '#edf8f4', 'medium' => '#edf8f4', 'high' => '#edf8f4'],
        'corrective' => ['low' => '#fff0ef', 'medium' => '#fff0ef', 'high' => '#fff0ef'],
    ];
    $bordesBase = ['low' => '#70a58a', 'medium' => '#e5b64f', 'high' => '#d76c62'];
    foreach ($coloresBase as $tipoTarjeta => $fondosTarjeta) {
        foreach (['low', 'medium', 'high'] as $prioridadTarjeta) {
            $taskColoresTarjetas[$tipoTarjeta][$prioridadTarjeta] = [
                'background' => $fondosTarjeta[$prioridadTarjeta],
                'border' => $bordesBase[$prioridadTarjeta],
            ];
        }
    }
    $coloresGuardados = $conn->query("SELECT card_type, priority, background_color, border_color FROM task_color_palette WHERE card_type <> 'project'");
    foreach ($coloresGuardados->fetchAll() as $colorGuardado) {
        if (!isset($taskColoresTarjetas[$colorGuardado['card_type']][$colorGuardado['priority']])) continue;
        $taskColoresTarjetas[$colorGuardado['card_type']][$colorGuardado['priority']] = [
            'background' => $colorGuardado['background_color'],
            'border' => $colorGuardado['border_color'],
        ];
    }

    if (
        !$panelEmpresa
        && isset($_GET['pizarra'])
        && $boardRequested !== false
        && $taskBoardSeleccionado
        && (int) $taskBoardSeleccionado['id'] === $boardRequested
    ) {
        foreach ($panelEmpresas as $empresaTablero) {
            if ((int) $empresaTablero['id'] !== (int) $taskBoardSeleccionado['empresa_id']) continue;
            $panelEmpresa = [
                'id' => (int) $empresaTablero['id'],
                'nombre' => $empresaTablero['nombre'],
            ];
            $_SESSION['empresa_id'] = $panelEmpresa['id'];
            $_SESSION['empresa_selector_inicializado'] = true;
            $empresaIdTablero = (int) $panelEmpresa['id'];
            $taskTableros = array_values(array_filter(
                $taskTableros,
                static fn(array $tablero): bool => (int) $tablero['empresa_id'] === $empresaIdTablero
            ));
            break;
        }
    }

    if ($taskBoardSeleccionado) {
        $boardId = (int) $taskBoardSeleccionado['id'];
        foreach ($taskTableros as $boardDestino) {
            if ((int) $boardDestino['id'] === $boardId
                || (int) $boardDestino['empresa_id'] !== (int) $taskBoardSeleccionado['empresa_id']
                || $boardDestino['nivel'] === 'lector') {
                continue;
            }
            $destinoLista = $conn->prepare("SELECT id, nombre FROM task_lists WHERE board_id = :board AND LOWER(TRIM(nombre)) NOT IN ('hecho', 'hecha', 'completado', 'completada', 'finalizado', 'finalizada', 'done') ORDER BY position, id LIMIT 1");
            $destinoLista->execute(['board' => (int) $boardDestino['id']]);
            $primeraLista = $destinoLista->fetch();
            if ($primeraLista) {
                $boardDestino['lista_destino_id'] = (int) $primeraLista['id'];
                $boardDestino['lista_destino_nombre'] = $primeraLista['nombre'];
                $taskTablerosDestino[] = $boardDestino;
            }
        }
        $stmt = $conn->prepare('SELECT id, nombre, position FROM task_lists WHERE board_id = :board ORDER BY position, id');
        $stmt->execute(['board' => $boardId]); $taskListas = $stmt->fetchAll();

        $stmt = $conn->prepare('SELECT id, nombre FROM departamentos WHERE empresa_id = :empresa AND activo = TRUE ORDER BY nombre');
        $stmt->execute(['empresa' => (int) $taskBoardSeleccionado['empresa_id']]);
        $taskPlanDepartamentos = $stmt->fetchAll();
        $stmt = $conn->prepare('SELECT u.id, u.name, u.surnames FROM usuario_empresa ue INNER JOIN users u ON u.id = ue.user_id WHERE ue.empresa_id = :empresa AND u.activo = TRUE ORDER BY u.name, u.surnames');
        $stmt->execute(['empresa' => (int) $taskBoardSeleccionado['empresa_id']]);
        $taskPlanUsuarios = $stmt->fetchAll();

        $checkPlanes = $conn->prepare("SELECT COUNT(DISTINCT COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tasks' AND COLUMN_NAME IN ('annual_plan_id', 'annual_plan_year')");
        $checkPlanes->execute();
        $taskPlanesDisponibles = (int) $checkPlanes->fetchColumn() === 2;
        if ($taskPlanesDisponibles) {
            $checkPlanes = $conn->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'task_annual_plans'");
            $checkPlanes->execute();
            $taskPlanesDisponibles = (int) $checkPlanes->fetchColumn() > 0;
        }
        $listaPlanId = 0;
        foreach ($taskListas as $listaPlan) {
            if (mb_strtolower(trim((string) $listaPlan['nombre']), 'UTF-8') === 'plan') {
                $listaPlanId = (int) $listaPlan['id'];
                break;
            }
        }
        if ($taskPlanesDisponibles && $listaPlanId > 0) {
            $stmtPlanes = $conn->prepare('SELECT * FROM task_annual_plans WHERE board_id = :board AND active = TRUE ORDER BY month_of_year, day_of_month, title');
            $stmtPlanes->execute(['board' => $boardId]);
            $planesGenerables = $stmtPlanes->fetchAll();
            $hoyPlan = new DateTimeImmutable(date('Y-m-d'));
            foreach ($planesGenerables as $planAnual) {
                $anioPlan = (int) $hoyPlan->format('Y');
                $mesPlan = (int) $planAnual['month_of_year'];
                $ultimoDiaPlan = (int) date('t', strtotime(sprintf('%04d-%02d-01', $anioPlan, $mesPlan)));
                $diaPlan = min((int) $planAnual['day_of_month'], $ultimoDiaPlan);
                $fechaVencimientoPlan = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $anioPlan, $mesPlan, $diaPlan));
                $fechaAparicionPlan = $fechaVencimientoPlan->modify('-' . (int) $planAnual['notice_days'] . ' days');
                if ($hoyPlan < $fechaAparicionPlan) continue;

                $yaGenerada = $conn->prepare('SELECT id FROM tasks WHERE annual_plan_id = :plan AND annual_plan_year = :year LIMIT 1');
                $yaGenerada->execute(['plan' => (int) $planAnual['id'], 'year' => $anioPlan]);
                if ($yaGenerada->fetchColumn()) continue;

                try {
                    $conn->beginTransaction();
                    $positionStmt = $conn->prepare('SELECT COALESCE(MAX(position), -1) + 1 FROM tasks WHERE board_id = :board AND list_id = :list AND archived_at IS NULL');
                    $positionStmt->execute(['board' => $boardId, 'list' => $listaPlanId]);
                    $nuevaPosicion = (int) $positionStmt->fetchColumn();
                    $insertarTareaPlan = $conn->prepare('INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, start_at, due_at, position, priority, annual_plan_id, annual_plan_year) VALUES (:title, :description, :owner, :creator, :assignee, :board, :list, :start, :due, :position, :priority, :plan, :year)');
                    $insertarTareaPlan->execute([
                        'title' => $planAnual['title'],
                        'description' => $planAnual['description'],
                        'owner' => $planAnual['assigned_user_id'] ?: $planAnual['created_by'],
                        'creator' => $planAnual['created_by'],
                        'assignee' => $planAnual['assigned_user_id'] ?: null,
                        'board' => $boardId,
                        'list' => $listaPlanId,
                        'start' => $fechaAparicionPlan->format('Y-m-d'),
                        'due' => $fechaVencimientoPlan->format('Y-m-d') . ' 23:59:59',
                        'position' => $nuevaPosicion,
                        'priority' => $planAnual['priority'],
                        'plan' => (int) $planAnual['id'],
                        'year' => $anioPlan,
                    ]);
                    $nuevaTareaId = (int) $conn->lastInsertId();
                    $pasosFijos = ['Estudio', 'Preparación', 'Ejecución', 'Feedback', 'Negociación', 'Solución de problemas', 'Cierre'];
                    $insertarPasoPlan = $conn->prepare('INSERT INTO task_checklist_items (task_id, nombre, position, es_fijo) VALUES (:task, :nombre, :position, TRUE)');
                    foreach ($pasosFijos as $posicionPaso => $nombrePaso) $insertarPasoPlan->execute(['task' => $nuevaTareaId, 'nombre' => $nombrePaso, 'position' => $posicionPaso]);
                    $conn->commit();
                } catch (PDOException $errorGeneracion) {
                    if ($conn->inTransaction()) $conn->rollBack();
                    if ((string) $errorGeneracion->getCode() !== '23000') throw $errorGeneracion;
                }
            }
            $stmtPlanes = $conn->prepare('SELECT p.*, u.name, u.surnames, d.nombre AS departamento_nombre FROM task_annual_plans p LEFT JOIN users u ON u.id = p.assigned_user_id INNER JOIN departamentos d ON d.id = p.departamento_id WHERE p.board_id = :board ORDER BY p.active DESC, p.month_of_year, p.day_of_month, p.title');
            $stmtPlanes->execute(['board' => $boardId]);
            $taskPlanesAnuales = $stmtPlanes->fetchAll();
        }

        $stmt = $conn->prepare('SELECT t.id, t.title, t.description, t.assigned_user_id, t.created_at, t.start_at, t.due_at, t.completed_at, t.list_id, t.position, t.end_task, t.priority, t.annual_plan_id, t.annual_plan_year, t.service_plan_id, t.maintenance_type, t.asset_id, a.name AS asset_name, a.code AS asset_code, l.nombre AS list_name,
                GREATEST(DATEDIFF(COALESCE(DATE(t.completed_at), DATE(t.archived_at), CURRENT_DATE), DATE(t.created_at)), 0) AS days_elapsed,
                CASE WHEN t.due_at IS NOT NULL AND COALESCE(DATE(t.completed_at), DATE(t.archived_at), CURRENT_DATE) > DATE(t.due_at)
                     THEN DATEDIFF(COALESCE(DATE(t.completed_at), DATE(t.archived_at), CURRENT_DATE), DATE(t.due_at)) ELSE 0 END AS days_overdue,
                u.name, u.surnames,
                (SELECT COUNT(*) FROM task_checklist_items ci WHERE ci.task_id = t.id) AS checklist_total,
                (SELECT COUNT(*) FROM task_checklist_items ci WHERE ci.task_id = t.id AND ci.completado = TRUE) AS checklist_done
            FROM tasks t LEFT JOIN users u ON u.id = t.assigned_user_id LEFT JOIN task_lists l ON l.id = t.list_id LEFT JOIN assets a ON a.id = t.asset_id
            WHERE t.board_id = :board AND t.archived_at IS NULL ORDER BY t.list_id, t.position, t.id');
        $stmt->execute(['board' => $boardId]); $taskTarjetas = $stmt->fetchAll();
        $listasFinalizadas = ['hecho', 'hecha', 'completado', 'completada', 'finalizado', 'finalizada', 'done'];
        $taskAgenda = array_values(array_filter($taskTarjetas, static function (array $task) use ($listasFinalizadas): bool {
            return !(bool) $task['end_task']
                && empty($task['completed_at'])
                && !in_array(mb_strtolower(trim((string) ($task['list_name'] ?? '')), 'UTF-8'), $listasFinalizadas, true);
        }));
        if ($taskTarjetas) {
            $taskIds = array_map(static fn(array $task): int => (int) $task['id'], $taskTarjetas);
            $stmtItems = $conn->query('SELECT id, task_id, nombre, completado, position, es_fijo FROM task_checklist_items WHERE task_id IN (' . implode(',', $taskIds) . ') ORDER BY position, id');
            $itemsPorTarea = [];
            foreach ($stmtItems->fetchAll() as $item) $itemsPorTarea[(int) $item['task_id']][] = $item;
            foreach ($taskTarjetas as &$task) $task['checklist_items'] = $itemsPorTarea[(int) $task['id']] ?? [];
            unset($task);
        }
    }

    if ($panelEmpresa) {
        $stmt = $conn->prepare('SELECT u.id, u.name, u.surnames, u.email, ue.departamento_id FROM usuario_empresa ue INNER JOIN users u ON u.id = ue.user_id WHERE ue.empresa_id = :empresa AND u.activo = TRUE ORDER BY u.name, u.surnames');
        $stmt->execute(['empresa' => $panelEmpresa['id']]); $taskUsuariosEmpresa = $stmt->fetchAll();
        $sqlDepartamentos = 'SELECT d.id, d.nombre FROM departamentos d WHERE d.empresa_id = :empresa AND d.activo = TRUE';
        if (!$panelEsAdministrador) $sqlDepartamentos .= ' AND EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :usuario AND ue.empresa_id = d.empresa_id AND ue.departamento_id = d.id)';
        $sqlDepartamentos .= ' ORDER BY d.nombre';
        $stmt = $conn->prepare($sqlDepartamentos);
        $paramsDepartamentos = ['empresa' => $panelEmpresa['id']];
        if (!$panelEsAdministrador) $paramsDepartamentos['usuario'] = $panelUser['id'];
        $stmt->execute($paramsDepartamentos); $taskDepartamentos = $stmt->fetchAll();
    } elseif (count($empresaIds) > 0) {
        $sqlDepartamentos = 'SELECT d.id, d.empresa_id, d.nombre FROM departamentos d WHERE d.empresa_id IN (' . implode(',', $empresaIds) . ') AND d.activo = TRUE';
        if (!$panelEsAdministrador) $sqlDepartamentos .= ' AND EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = ' . (int) $panelUser['id'] . ' AND ue.empresa_id = d.empresa_id AND ue.departamento_id = d.id)';
        $sqlDepartamentos .= ' ORDER BY d.empresa_id, d.nombre';
        $stmt = $conn->query($sqlDepartamentos); $taskDepartamentos = $stmt->fetchAll();
    }

    $tablerosCreadosVisibles = array_map(static fn(array $board): int => (int) $board['id'], $taskTableros);
    $filtroTablerosCreados = $tablerosCreadosVisibles
        ? 't.board_id IN (' . implode(',', $tablerosCreadosVisibles) . ')'
        : '1 = 0';
    $stmt = $conn->prepare('SELECT t.id, t.title, t.description, t.created_at, t.start_at, t.due_at, t.completed_at, t.end_task, t.priority, t.annual_plan_year, t.service_plan_id, t.maintenance_type, t.asset_id, a.name AS asset_name, a.code AS asset_code, t.board_id, t.list_id, t.assigned_user_id, t.created_by, b.empresa_id AS board_empresa_id, b.nombre AS board_name, b.priority_low_color, b.priority_medium_color, b.priority_high_color, e.nombre AS empresa_nombre, d.nombre AS departamento_nombre, l.nombre AS list_name, u.name, u.surnames
        FROM tasks t LEFT JOIN task_boards b ON b.id = t.board_id LEFT JOIN empresas e ON e.id = b.empresa_id LEFT JOIN departamentos d ON d.id = b.departamento_id LEFT JOIN task_lists l ON l.id = t.list_id LEFT JOIN users u ON u.id = t.assigned_user_id LEFT JOIN assets a ON a.id = t.asset_id
        WHERE t.archived_at IS NULL
            AND (t.assigned_user_id = :assignee OR EXISTS (SELECT 1 FROM task_shared_users tsu WHERE tsu.task_id = t.id AND tsu.user_id = :shared_user) OR (t.board_id IS NULL AND t.user_id = :legacy_user) OR (t.created_by = :creator AND (t.board_id IS NULL OR ' . $filtroTablerosCreados . ')))
        ORDER BY t.due_at IS NULL, t.due_at, t.created_at DESC');
    $stmt->execute(['assignee' => $panelUser['id'], 'shared_user' => $panelUser['id'], 'legacy_user' => $panelUser['id'], 'creator' => $panelUser['id']]);
    $taskMias = $stmt->fetchAll();
    if ($taskMias) {
        $taskMiaIds = array_map(static fn(array $task): int => (int) $task['id'], $taskMias);
        $stmtPasosMios = $conn->query('SELECT id, task_id, nombre, completado, position, es_fijo FROM task_checklist_items WHERE task_id IN (' . implode(',', $taskMiaIds) . ') ORDER BY position, id');
        foreach ($stmtPasosMios->fetchAll() as $pasoMio) $taskMiaChecklists[(int) $pasoMio['task_id']][] = $pasoMio;
    }

    if ($taskVista === 'mis-tareas') {
        $stmtResumen = $conn->prepare('SELECT COUNT(*) AS total,
                COALESCE(SUM(t.archived_at IS NULL), 0) AS sin_archivar,
                COALESCE(SUM(t.archived_at IS NOT NULL), 0) AS archivadas,
                COALESCE(SUM(t.archived_at IS NULL AND t.annual_plan_year IS NOT NULL), 0) AS planes_sin_archivar
            FROM tasks t LEFT JOIN task_boards b ON b.id = t.board_id
            WHERE t.assigned_user_id = :assignee
                OR EXISTS (SELECT 1 FROM task_shared_users tsu WHERE tsu.task_id = t.id AND tsu.user_id = :shared_user)
                OR (t.board_id IS NULL AND t.user_id = :legacy_user)
                OR (t.created_by = :creator AND (t.board_id IS NULL OR ' . $filtroTablerosCreados . '))');
        $stmtResumen->execute(['assignee' => $panelUser['id'], 'shared_user' => $panelUser['id'], 'legacy_user' => $panelUser['id'], 'creator' => $panelUser['id']]);
        $taskMiaResumen = $stmtResumen->fetch() ?: $taskMiaResumen;
    }

    $proyectosPreparados = $conn->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('projects', 'project_tasks')");
    $proyectosPreparados->execute();
    $taskProyectosDisponibles = (int) $proyectosPreparados->fetchColumn() === 2;
    if ($taskProyectosDisponibles && $empresaIds) {
        $proyectosPlanos = [];
        $filtroEmpresasCatalogo = 'e.id IN (' . implode(',', $empresaIds) . ')';
        $stmtCatalogo = $conn->query('SELECT d.id, d.empresa_id, d.nombre, e.nombre AS empresa_nombre
            FROM departamentos d INNER JOIN empresas e ON e.id = d.empresa_id
            WHERE d.activo = TRUE AND ' . $filtroEmpresasCatalogo . ' ORDER BY e.nombre, d.nombre');
        $taskProyectosDepartamentos = $stmtCatalogo->fetchAll();
        $stmtCatalogo = $conn->query('SELECT u.id, u.name, u.surnames, ue.empresa_id, e.nombre AS empresa_nombre
            FROM usuario_empresa ue INNER JOIN users u ON u.id = ue.user_id
            INNER JOIN empresas e ON e.id = ue.empresa_id
            WHERE u.activo = TRUE AND ' . $filtroEmpresasCatalogo . ' ORDER BY e.nombre, u.name, u.surnames');
        $taskProyectosResponsables = $stmtCatalogo->fetchAll();
        // El selector Empresa de Proyectos es un filtro en la propia vista;
        // no limitar antes la consulta por el contexto global del panel.
        $filtroEmpresasProyectos = 'p.empresa_id IN (' . implode(',', $empresaIds) . ')';
        $sqlProyectos = 'SELECT p.id, p.code, p.empresa_id, p.departamento_id, p.parent_project_id, p.title, p.description, p.objective, p.target_cost, p.target_price, p.currency, p.color, p.priority,
                p.responsible_user_id, p.start_at, p.due_at, p.created_at, p.sort_order, p.created_by, p.completed_at,
                e.nombre AS empresa_nombre, d.nombre AS departamento_nombre,
                u.name AS responsable_nombre, u.surnames AS responsable_apellidos
            FROM projects p
            INNER JOIN empresas e ON e.id = p.empresa_id
            LEFT JOIN departamentos d ON d.id = p.departamento_id
            LEFT JOIN users u ON u.id = p.responsible_user_id
            WHERE p.active = TRUE AND ' . $filtroEmpresasProyectos . '
                AND (:admin_proyectos = 1 OR EXISTS (
                    SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = :usuario_proyectos AND ue.empresa_id = p.empresa_id
                ))
            ORDER BY e.nombre, p.start_at IS NULL, p.start_at, p.sort_order, p.id';
        $stmtProyectos = $conn->prepare($sqlProyectos);
        $parametrosProyectos = [
            'admin_proyectos' => $panelEsAdministrador ? 1 : 0,
            'usuario_proyectos' => (int) $panelUser['id'],
        ];
        $stmtProyectos->execute($parametrosProyectos);
        $proyectosPlanos = $stmtProyectos->fetchAll();
        foreach ($proyectosPlanos as &$proyectoPlano) $proyectoPlano['puede_gestionar'] = flujoResponsable($conn,(int)$panelUser['id'],(int)$proyectoPlano['empresa_id'],(int)$proyectoPlano['departamento_id'],$panelEsAdministrador);
        unset($proyectoPlano);
        $taskProyectosLista = array_values(array_filter($proyectosPlanos, static fn(array $proyecto): bool => !empty($proyecto['puede_gestionar'])));
        $idsProyecto = array_map(static fn(array $proyecto): int => (int) $proyecto['id'], $proyectosPlanos);

        if ($idsProyecto) {
            $idsProyectoSql = implode(',', $idsProyecto);
            $stmtVinculos = $conn->query('SELECT pt.project_id, t.id AS task_id, t.title, t.description, t.created_at, t.start_at, t.due_at, t.completed_at, t.archived_at, t.end_task, t.priority, t.annual_plan_year, t.service_plan_id, t.maintenance_type, t.assigned_user_id,
                    (SELECT COUNT(*) FROM task_checklist_items ci WHERE ci.task_id = t.id) AS checklist_total,
                    (SELECT COUNT(*) FROM task_checklist_items ci WHERE ci.task_id = t.id AND ci.completado = TRUE) AS checklist_done,
                    u.name AS responsable_nombre, u.surnames AS responsable_apellidos,
                    t.board_id, b.empresa_id AS board_empresa_id, b.nombre AS pizarra_nombre,
                    b.priority_low_color, b.priority_medium_color, b.priority_high_color, l.nombre AS columna_nombre,
                    CASE WHEN t.completed_at IS NOT NULL OR t.end_task = TRUE
                        OR LOWER(TRIM(COALESCE(l.nombre, ""))) IN ("hecho", "hecha", "completado", "completada", "finalizado", "finalizada", "done")
                        THEN 1 ELSE 0 END AS completada,
                    CASE WHEN LOWER(TRIM(COALESCE(l.nombre, ""))) IN ("en curso", "en progreso", "in progress", "doing")
                        THEN 1 ELSE 0 END AS en_curso
                FROM project_tasks pt
                INNER JOIN tasks t ON t.id = pt.task_id
                LEFT JOIN task_boards b ON b.id = t.board_id
                LEFT JOIN task_lists l ON l.id = t.list_id
                LEFT JOIN users u ON u.id = t.assigned_user_id
                WHERE pt.project_id IN (' . $idsProyectoSql . ')
                ORDER BY t.start_at IS NULL, t.start_at, pt.sort_order, pt.id');
            $vinculosProyecto = $stmtVinculos->fetchAll();
            $idsTareasVinculadas = array_values(array_unique(array_map(static fn(array $vinculo): int => (int) $vinculo['task_id'], $vinculosProyecto)));
            if ($idsTareasVinculadas) {
                $stmtItemsVinculados = $conn->query('SELECT id, task_id, nombre, completado, position, es_fijo FROM task_checklist_items WHERE task_id IN (' . implode(',', $idsTareasVinculadas) . ') ORDER BY position, id');
                $itemsVinculadosPorTarea = [];
                foreach ($stmtItemsVinculados->fetchAll() as $itemVinculado) $itemsVinculadosPorTarea[(int) $itemVinculado['task_id']][] = $itemVinculado;
                foreach ($vinculosProyecto as &$vinculoProyecto) $vinculoProyecto['checklist_items'] = $itemsVinculadosPorTarea[(int) $vinculoProyecto['task_id']] ?? [];
                unset($vinculoProyecto);
            }
            $proyectosPorPadre = [];
            foreach ($proyectosPlanos as $proyecto) {
                $proyectosPorPadre[(int) ($proyecto['parent_project_id'] ?? 0)][] = $proyecto;
            }
            $tablerosVisibles = array_fill_keys(array_map(static fn(array $board): int => (int) $board['id'], $taskTableros), true);
            foreach ($vinculosProyecto as $vinculo) {
                $taskProyectosTareasRelacionadas[(int) $vinculo['project_id']][] = $vinculo;
                $idTableroTarea = (int) ($vinculo['board_id'] ?? 0);
                if ($idTableroTarea > 0 && isset($tablerosVisibles[$idTableroTarea])) {
                    $taskProyectosTareas[(int) $vinculo['project_id']][] = $vinculo;
                }
            }

            $construirArbolProyectos = static function (int $padreId = 0, array $ancestros = []) use (&$construirArbolProyectos, $proyectosPorPadre): array {
                $nodos = [];
                foreach ($proyectosPorPadre[$padreId] ?? [] as $proyecto) {
                    $proyectoId = (int) $proyecto['id'];
                    if (in_array($proyectoId, $ancestros, true)) continue;
                    $proyecto['children'] = $construirArbolProyectos($proyectoId, [...$ancestros, $proyectoId]);
                    $nodos[] = $proyecto;
                }
                return $nodos;
            };
            $taskProyectos = $construirArbolProyectos();

            $conteosTareas = [];
            $pesoPrioridad = ['low' => 2, 'medium' => 5, 'high' => 10];
            $progresoTareaPorId = [];
            foreach ($vinculosProyecto as $vinculo) {
                if (!empty($vinculo['archived_at'])) continue;
                $idTableroVinculo = (int) ($vinculo['board_id'] ?? 0);
                if ($idTableroVinculo < 1 || !isset($tablerosVisibles[$idTableroVinculo])) continue;
                $idProyecto = (int) $vinculo['project_id'];
                $totalPasos = (int) ($vinculo['checklist_total'] ?? 0);
                $pasosCompletados = (int) ($vinculo['checklist_done'] ?? 0);
                $porcentajeTarea = (int) $vinculo['completada'] === 1
                    ? 100
                    : ($totalPasos > 0 ? (int) round($pasosCompletados * 100 / $totalPasos) : 0);
                $progresoTareaPorId[(int) $vinculo['task_id']] = $porcentajeTarea;
                $conteosTareas[$idProyecto]['total'] = ($conteosTareas[$idProyecto]['total'] ?? 0) + 1;
                $conteosTareas[$idProyecto]['completadas'] = ($conteosTareas[$idProyecto]['completadas'] ?? 0) + (int) $vinculo['completada'];
                $conteosTareas[$idProyecto]['en_curso'] = ($conteosTareas[$idProyecto]['en_curso'] ?? 0) + (int) $vinculo['en_curso'];
                $peso = $pesoPrioridad[$vinculo['priority'] ?? 'medium'] ?? 5;
                $conteosTareas[$idProyecto]['peso_total'] = ($conteosTareas[$idProyecto]['peso_total'] ?? 0) + $peso;
                $conteosTareas[$idProyecto]['peso_avance'] = ($conteosTareas[$idProyecto]['peso_avance'] ?? 0) + ($porcentajeTarea / 100 * $peso);
            }
            foreach ($taskProyectosTareas as &$tareasProyecto) {
                foreach ($tareasProyecto as &$tareaProyecto) {
                    $tareaProyecto['progreso_porcentaje'] = $progresoTareaPorId[(int) $tareaProyecto['task_id']] ?? 0;
                }
                unset($tareaProyecto);
            }
            unset($tareasProyecto);
            $calcularProgreso = static function (array $nodos) use (&$calcularProgreso, &$taskProyectosProgreso, $conteosTareas, $pesoPrioridad): array {
                foreach ($nodos as &$proyecto) {
                    $proyectoId = (int) $proyecto['id'];
                    $proyecto['children'] = $calcularProgreso($proyecto['children']);
                    $total = (int) ($conteosTareas[$proyectoId]['total'] ?? 0);
                    $pesoTotal = (float) ($conteosTareas[$proyectoId]['peso_total'] ?? 0);
                    $avance = (float) ($conteosTareas[$proyectoId]['peso_avance'] ?? 0);
                    $hayTareasEnCurso = (int) ($conteosTareas[$proyectoId]['en_curso'] ?? 0) > 0;
                    foreach ($proyecto['children'] as $hijo) {
                        if ($hijo['progreso_total'] > 0) {
                            $total++;
                            $pesoHijo = $pesoPrioridad[$hijo['priority'] ?? 'medium'] ?? 5;
                            $pesoTotal += $pesoHijo;
                            $avance += $pesoHijo * ($hijo['progreso_porcentaje'] / 100);
                            $hayTareasEnCurso = $hayTareasEnCurso || $hijo['progreso_en_curso'];
                        }
                    }
                    $proyecto['progreso_total'] = $total;
                    $proyecto['progreso_porcentaje'] = $pesoTotal > 0 ? (int) round($avance / $pesoTotal * 100) : 0;
                    $proyecto['progreso_en_curso'] = $hayTareasEnCurso || ($proyecto['progreso_porcentaje'] > 0 && $proyecto['progreso_porcentaje'] < 100);
                    $taskProyectosProgreso[$proyectoId] = [
                        'total' => $total,
                        'avance' => $avance,
                        'porcentaje' => $proyecto['progreso_porcentaje'],
                        'en_curso' => $proyecto['progreso_en_curso'],
                    ];
                }
                unset($proyecto);
                return $nodos;
            };
            $taskProyectos = $calcularProgreso($taskProyectos);

            // Mi trabajo incluye proyectos vinculados a las tareas del usuario,
            // los que gestiona directamente y el contexto de sus proyectos padre.
            $idsTareasMiTrabajo = array_fill_keys(array_map(static fn(array $tarea): int => (int) $tarea['id'], $taskMias), true);
            $usuarioMiTrabajo = (int) $panelUser['id'];
            $filtrarArbolMiTrabajo = static function (array $nodos, bool $heredado = false) use (&$filtrarArbolMiTrabajo, $idsTareasMiTrabajo, $taskProyectosTareasRelacionadas, $usuarioMiTrabajo): array {
                $resultado = [];
                foreach ($nodos as $nodo) {
                    $idProyectoMiTrabajo = (int) $nodo['id'];
                    $gestionDirecta = (int) ($nodo['created_by'] ?? 0) === $usuarioMiTrabajo
                        || (int) ($nodo['responsible_user_id'] ?? 0) === $usuarioMiTrabajo;
                    $tieneTareaMiTrabajo = false;
                    foreach ($taskProyectosTareasRelacionadas[$idProyectoMiTrabajo] ?? [] as $tareaVinculadaMiTrabajo) {
                        if (isset($idsTareasMiTrabajo[(int) $tareaVinculadaMiTrabajo['task_id']])) {
                            $tieneTareaMiTrabajo = true;
                            break;
                        }
                    }
                    $incluirRama = $heredado || $gestionDirecta;
                    $hijosFiltrados = $filtrarArbolMiTrabajo($nodo['children'] ?? [], $incluirRama);
                    if ($incluirRama || $tieneTareaMiTrabajo || $hijosFiltrados) {
                        $nodo['children'] = $hijosFiltrados;
                        $nodo['mi_trabajo_directo'] = $gestionDirecta || $tieneTareaMiTrabajo;
                        $resultado[] = $nodo;
                    }
                }
                return $resultado;
            };
            $arbolMiTrabajo = $filtrarArbolMiTrabajo($taskProyectos);
            $aplanarArbolMiTrabajo = static function (array $nodos, int $nivel = 0) use (&$aplanarArbolMiTrabajo, &$taskMiaProyectos): void {
                foreach ($nodos as $nodo) {
                    $nodo['mi_trabajo_nivel'] = $nivel;
                    $hijos = $nodo['children'] ?? [];
                    unset($nodo['children']);
                    $taskMiaProyectos[] = $nodo;
                    $aplanarArbolMiTrabajo($hijos, $nivel + 1);
                }
            };
            $aplanarArbolMiTrabajo($arbolMiTrabajo);

            $tablerosProyectoEditables = array_values(array_filter($taskTableros, static fn(array $board): bool => $board['nivel'] !== 'lector'));
            if ($tablerosProyectoEditables) {
                $idsTablerosProyectoEditables = implode(',', array_map(static fn(array $board): int => (int) $board['id'], $tablerosProyectoEditables));
                $stmtTareasDisponibles = $conn->query('SELECT t.id, t.title, t.board_id, b.empresa_id, b.nombre AS pizarra_nombre, e.nombre AS empresa_nombre
                    FROM tasks t INNER JOIN task_boards b ON b.id = t.board_id
                    INNER JOIN empresas e ON e.id = b.empresa_id
                    WHERE t.board_id IN (' . $idsTablerosProyectoEditables . ') AND t.archived_at IS NULL
                    ORDER BY e.nombre, b.nombre, t.title');
                $taskProyectosTareasDisponibles = $stmtTareasDisponibles->fetchAll();
                $stmtListasProyecto = $conn->query('SELECT id, board_id, nombre FROM task_lists
                    WHERE board_id IN (' . $idsTablerosProyectoEditables . ') ORDER BY board_id, position, id');
                $taskProyectosListas = $stmtListasProyecto->fetchAll();
            }

        }
    }

    if ($taskVista === 'servicios') {
        $stmtPreparadoServicios = $conn->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('assets', 'service_plans', 'service_plan_occurrences')");
        $taskActivosDisponibles = (int) $stmtPreparadoServicios->fetchColumn() === 3;
        if ($taskActivosDisponibles) {
            $stmtColumnasCorrectivos = $conn->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tasks' AND COLUMN_NAME IN ('asset_id', 'maintenance_type')");
            $taskActivosDisponibles = (int) $stmtColumnasCorrectivos->fetchColumn() === 2;
        }
        if ($taskActivosDisponibles && $empresaIds) {
            $idsEmpresasServicios = implode(',', $empresaIds);
            $stmtActivos = $conn->query('SELECT a.id, a.empresa_id, a.departamento_id, a.parent_asset_id, a.code, a.name, a.asset_type, a.location, a.manufacturer, a.model, a.serial_number, a.installed_at, a.notes, a.active,
                    e.nombre AS empresa_nombre, d.nombre AS departamento_nombre, pa.name AS parent_name
                FROM assets a INNER JOIN empresas e ON e.id = a.empresa_id
                LEFT JOIN departamentos d ON d.id = a.departamento_id
                LEFT JOIN assets pa ON pa.id = a.parent_asset_id
                WHERE a.empresa_id IN (' . $idsEmpresasServicios . ')
                ORDER BY e.nombre, a.parent_asset_id IS NOT NULL, a.parent_asset_id, a.name');
            $taskActivos = $stmtActivos->fetchAll();
            $stmtServicios = $conn->query('SELECT sp.*, a.name AS asset_name, a.code AS asset_code, a.empresa_id,
                    e.nombre AS empresa_nombre, b.nombre AS board_name, u.name AS assigned_name, u.surnames AS assigned_surnames,
                    (SELECT MAX(COALESCE(er.performed_at,DATE(t.completed_at))) FROM service_plan_occurrences spo INNER JOIN tasks t ON t.id = spo.task_id
                        LEFT JOIN task_execution_reports er ON er.task_id=t.id WHERE spo.service_plan_id = sp.id AND t.validated_at IS NOT NULL) AS latest_completed_at
                FROM service_plans sp INNER JOIN assets a ON a.id = sp.asset_id
                INNER JOIN empresas e ON e.id = a.empresa_id INNER JOIN task_boards b ON b.id = sp.board_id
                LEFT JOIN users u ON u.id = sp.assigned_user_id
                WHERE a.empresa_id IN (' . $idsEmpresasServicios . ')
                ORDER BY sp.active DESC, sp.next_due_at, a.name, sp.title');
            $taskServicios = $stmtServicios->fetchAll();
            $taskEjecucionesServicios = $conn->query("SELECT spo.id, spo.service_plan_id, sp.asset_id, sp.title AS service_title,
                    spo.scheduled_for, spo.generated_at, t.id AS task_id, t.title AS task_title, t.archived_at,
                    t.completed_at, t.validated_at, er.performed_at, t.end_task, l.nombre AS list_name, t.board_id,
                    u.name AS assigned_name, u.surnames AS assigned_surnames
                FROM service_plan_occurrences spo
                INNER JOIN service_plans sp ON sp.id = spo.service_plan_id
                LEFT JOIN tasks t ON t.id = spo.task_id
                LEFT JOIN task_execution_reports er ON er.task_id=t.id
                LEFT JOIN task_lists l ON l.id = t.list_id
                LEFT JOIN users u ON u.id = t.assigned_user_id
                INNER JOIN assets a ON a.id = sp.asset_id
                WHERE a.empresa_id IN (" . $idsEmpresasServicios . ")
                ORDER BY spo.scheduled_for DESC, spo.id DESC")->fetchAll();
            foreach ($taskEjecucionesServicios as $ejecucionServicio) $taskHistorialServiciosPorPlan[(int) $ejecucionServicio['service_plan_id']][] = $ejecucionServicio;
            $taskActivosDepartamentos = $conn->query('SELECT d.id, d.empresa_id, d.nombre, e.nombre AS empresa_nombre
                FROM departamentos d INNER JOIN empresas e ON e.id = d.empresa_id
                WHERE d.activo = TRUE AND d.empresa_id IN (' . $idsEmpresasServicios . ') ORDER BY e.nombre, d.nombre')->fetchAll();
            $taskActivosUsuarios = $conn->query('SELECT u.id, u.name, u.surnames, ue.empresa_id
                FROM usuario_empresa ue INNER JOIN users u ON u.id = ue.user_id
                WHERE u.activo = TRUE AND ue.empresa_id IN (' . $idsEmpresasServicios . ') ORDER BY u.name, u.surnames')->fetchAll();
            $tablerosEditablesCorrectivos = array_values(array_filter($taskTableros, static fn(array $tableroCorrectivo): bool => $tableroCorrectivo['nivel'] !== 'lector'));
            if ($tablerosEditablesCorrectivos) {
                $idsTablerosCorrectivos = implode(',', array_map(static fn(array $tableroCorrectivo): int => (int) $tableroCorrectivo['id'], $tablerosEditablesCorrectivos));
                $taskListasCorrectivos = $conn->query("SELECT l.id AS list_id, l.board_id, l.nombre AS list_name, b.empresa_id, b.nombre AS board_name
                    FROM task_lists l INNER JOIN task_boards b ON b.id = l.board_id
                    WHERE l.board_id IN (" . $idsTablerosCorrectivos . ")
                        AND LOWER(TRIM(l.nombre)) NOT IN ('hecho', 'hecha', 'completado', 'completada', 'finalizado', 'finalizada', 'done')
                    ORDER BY b.nombre, l.position, l.id")->fetchAll();
            }
            $taskCorrectivos = $conn->query("SELECT t.id, t.asset_id, t.title, t.description, t.created_at, t.start_at, t.due_at, t.completed_at, t.validated_at, er.performed_at, t.archived_at, t.assigned_user_id,
                    t.priority, b.id AS board_id, b.nombre AS board_name, l.nombre AS list_name,
                    u.name AS assigned_name, u.surnames AS assigned_surnames
                FROM tasks t INNER JOIN assets a ON a.id = t.asset_id
                LEFT JOIN task_execution_reports er ON er.task_id=t.id
                LEFT JOIN task_boards b ON b.id = t.board_id LEFT JOIN task_lists l ON l.id = t.list_id
                LEFT JOIN users u ON u.id = t.assigned_user_id
                WHERE a.empresa_id IN (" . $idsEmpresasServicios . ") AND t.maintenance_type = 'corrective'
                ORDER BY COALESCE(t.completed_at, t.due_at, t.created_at) DESC, t.id DESC")->fetchAll();
            foreach ($taskCorrectivos as $correctivo) $taskCorrectivosPorActivo[(int) $correctivo['asset_id']][] = $correctivo;
        }
    }
} catch (PDOException $error) {
    error_log('No se pudo cargar el módulo de tareas: ' . $error->getMessage());
    $taskError = 'Falta preparar la base de datos de Tareas. Ejecuta la migración general/bdd/migrar-tareas-tableros.sql y vuelve a cargar.';
}
