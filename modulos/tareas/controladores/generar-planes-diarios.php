<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__, 3) . '/general/bdd/conexion.php';

$zonaHoraria = new DateTimeZone('Europe/Madrid');
$hoy = new DateTimeImmutable('today', $zonaHoraria);
$anio = (int) $hoy->format('Y');
$soloDiagnostico = in_array('--dry-run', $argv, true);
if (!$soloDiagnostico) {
    $jobStart=$conn->prepare('INSERT INTO task_job_runs(job_name) VALUES(?)');
    $jobStart->execute(['planes-y-servicios-diarios']); $jobId=(int)$conn->lastInsertId();
    register_shutdown_function(static function() use ($conn,$jobId): void {
        $last=error_get_last(); $failed=$last && in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR],true);
        $q=$conn->prepare('UPDATE task_job_runs SET finished_at=NOW(),status=?,detail=? WHERE id=?');
        $q->execute([$failed?'error':'success',$failed?mb_substr($last['message'],0,2000):'Generación finalizada.',$jobId]);
    });
}
$planesCreados = 0;
$planesPendientes = 0;
$planesOmitidos = 0;

$planes = $conn->query("SELECT p.*, b.activo AS tablero_activo, l.id AS lista_plan_id
    FROM task_annual_plans p
    INNER JOIN task_boards b ON b.id = p.board_id AND b.activo = TRUE
    LEFT JOIN task_lists l ON l.board_id = b.id AND LOWER(TRIM(l.nombre)) = 'plan'
    WHERE p.active = TRUE
    ORDER BY p.id")->fetchAll();

$buscarExistente = $conn->prepare('SELECT id FROM tasks WHERE annual_plan_id = :plan AND annual_plan_year = :year LIMIT 1');
$siguientePosicion = $conn->prepare('SELECT COALESCE(MAX(position), -1) + 1 FROM tasks WHERE board_id = :board AND list_id = :list AND archived_at IS NULL');
$crearTarea = $conn->prepare('INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, start_at, due_at, position, priority, annual_plan_id, annual_plan_year)
    VALUES (:title, :description, :owner, :creator, :assignee, :board, :list, :start, :due, :position, :priority, :plan, :year)');
$crearPaso = $conn->prepare('INSERT INTO task_checklist_items (task_id, nombre, position, es_fijo) VALUES (:task, :nombre, :position, TRUE)');
$pasosFijos = ['Estudio', 'Preparación', 'Ejecución', 'Feedback', 'Negociación', 'Solución de problemas', 'Cierre'];

foreach ($planes as $plan) {
    $listaPlanId = (int) ($plan['lista_plan_id'] ?? 0);
    if (!$listaPlanId) {
        $planesOmitidos++;
        continue;
    }

    $mes = (int) $plan['month_of_year'];
    $ultimoDia = (int) date('t', strtotime(sprintf('%04d-%02d-01', $anio, $mes)));
    $dia = min((int) $plan['day_of_month'], $ultimoDia);
    $fechaLimite = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $anio, $mes, $dia), $zonaHoraria);
    $fechaAviso = $fechaLimite->modify('-' . (int) $plan['notice_days'] . ' days');
    if ($hoy < $fechaAviso) continue;

    $buscarExistente->execute(['plan' => (int) $plan['id'], 'year' => $anio]);
    if ($buscarExistente->fetchColumn()) continue;
    if ($soloDiagnostico) {
        $planesPendientes++;
        continue;
    }

    try {
        $conn->beginTransaction();
        $siguientePosicion->execute(['board' => (int) $plan['board_id'], 'list' => $listaPlanId]);
        $crearTarea->execute([
            'title' => $plan['title'],
            'description' => $plan['description'],
            'owner' => $plan['assigned_user_id'] ?: $plan['created_by'],
            'creator' => $plan['created_by'],
            'assignee' => $plan['assigned_user_id'] ?: null,
            'board' => (int) $plan['board_id'],
            'list' => $listaPlanId,
            'start' => $fechaAviso->format('Y-m-d'),
            'due' => $fechaLimite->format('Y-m-d') . ' 23:59:59',
            'position' => (int) $siguientePosicion->fetchColumn(),
            'priority' => $plan['priority'],
            'plan' => (int) $plan['id'],
            'year' => $anio,
        ]);
        $taskId = (int) $conn->lastInsertId();
        foreach ($pasosFijos as $posicion => $nombre) {
            $crearPaso->execute(['task' => $taskId, 'nombre' => $nombre, 'position' => $posicion]);
        }
        $conn->commit();
        $planesCreados++;
    } catch (PDOException $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        if ((string) $error->getCode() === '23000') continue;
        throw $error;
    }
}

if ($soloDiagnostico) {
    fwrite(STDOUT, sprintf("Diagnóstico: %d plan(es) listo(s) para generar; %d omitido(s) por no tener columna Plan. Año %d. No se hicieron cambios.\n", $planesPendientes, $planesOmitidos, $anio));
} else {
    fwrite(STDOUT, sprintf("Planes anuales: %d tarea(s) creada(s); %d omitida(s) por no tener columna Plan. Año %d.\n", $planesCreados, $planesOmitidos, $anio));
}

require __DIR__ . '/generar-servicios-diarios.php';
