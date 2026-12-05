<?php

// Se incluye desde generar-planes-diarios.php, por lo que comparte conexión,
// fecha local y modo de diagnóstico con la tarea programada existente.
if (!isset($conn, $hoy, $zonaHoraria, $soloDiagnostico)) {
    throw new RuntimeException('Este generador debe ejecutarse desde generar-planes-diarios.php.');
}

$tablasServiciosPreparadas = $conn->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('assets', 'service_plans', 'service_plan_occurrences')")->fetchColumn();
if ((int) $tablasServiciosPreparadas !== 3) {
    fwrite(STDOUT, "Servicios: migración pendiente; no se generaron tareas.\n");
    return;
}
$columnasServicioPreparadas = $conn->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tasks' AND COLUMN_NAME IN ('service_plan_id', 'service_scheduled_for')")->fetchColumn();
if ((int) $columnasServicioPreparadas !== 2) {
    fwrite(STDOUT, "Servicios: migración incompleta; no se generaron tareas.\n");
    return;
}

$servicios = $conn->query("SELECT sp.*, a.name AS asset_name, a.code AS asset_code,
        (SELECT id FROM task_lists WHERE board_id = sp.board_id AND LOWER(TRIM(nombre)) = 'plan' LIMIT 1) AS lista_plan_id
    FROM service_plans sp
    INNER JOIN assets a ON a.id = sp.asset_id AND a.active = TRUE
    INNER JOIN task_boards b ON b.id = sp.board_id AND b.activo = TRUE
    WHERE sp.active = TRUE ORDER BY sp.id")->fetchAll();
$buscarOcurrencia = $conn->prepare('SELECT spo.id, spo.task_id, t.completed_at, t.validated_at, t.end_task, er.performed_at, l.nombre AS list_name
    FROM service_plan_occurrences spo LEFT JOIN tasks t ON t.id = spo.task_id
    LEFT JOIN task_execution_reports er ON er.task_id=t.id
    LEFT JOIN task_lists l ON l.id = t.list_id
    WHERE spo.service_plan_id = :plan AND spo.scheduled_for = :due LIMIT 1');
$siguientePosicion = $conn->prepare('SELECT COALESCE(MAX(position), -1) + 1 FROM tasks WHERE board_id = :board AND list_id = :list AND archived_at IS NULL');
$crearTarea = $conn->prepare('INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, start_at, due_at, position, priority, service_plan_id, service_scheduled_for)
    VALUES (:title, :description, :owner, :creator, :assignee, :board, :list, :start, :due, :position, :priority, :plan, :scheduled)');
$registrarOcurrencia = $conn->prepare('INSERT INTO service_plan_occurrences (service_plan_id, scheduled_for, task_id) VALUES (:plan, :due, :task)
    ON DUPLICATE KEY UPDATE task_id = VALUES(task_id)');
$actualizarProximaFecha = $conn->prepare('UPDATE service_plans SET next_due_at = :next_due WHERE id = :plan AND next_due_at = :current_due');
$crearPaso = $conn->prepare('INSERT INTO task_checklist_items (task_id, nombre, position, es_fijo) VALUES (:task, :nombre, :position, TRUE)');
$pasosFijos = ['Estudio', 'Preparación', 'Ejecución', 'Feedback', 'Negociación', 'Solución de problemas', 'Cierre'];
$serviciosCreados = 0;
$serviciosPendientes = 0;

foreach ($servicios as $servicio) {
    $listaPlanId = (int) ($servicio['lista_plan_id'] ?? 0);
    if (!$listaPlanId) continue;
    $fechaProgramada = new DateTimeImmutable($servicio['next_due_at'], $zonaHoraria);
    $buscarOcurrencia->execute(['plan' => (int) $servicio['id'], 'due' => $fechaProgramada->format('Y-m-d')]);
    $ocurrencia = $buscarOcurrencia->fetch() ?: null;

    if ($ocurrencia && $ocurrencia['task_id']) {
        $cerrada = !empty($ocurrencia['validated_at']);
        if (!$cerrada) continue;

        $fechaBaseCiclo = $servicio['recurrence_basis'] === 'completed' && !empty($ocurrencia['performed_at'])
            ? new DateTimeImmutable($ocurrencia['performed_at'],$zonaHoraria) : $fechaProgramada;

        $cantidad = (int) $servicio['frequency_value'];
        $unidad = (string) $servicio['frequency_unit'];
        if ($unidad === 'months' || $unidad === 'years') {
            $diaAncla = (int) $fechaBaseCiclo->format('d');
            $base = $fechaBaseCiclo->modify('first day of this month');
            $base = $base->modify(($unidad === 'months' ? '+' . $cantidad . ' months' : '+' . $cantidad . ' years'));
            $fechaSiguiente = $base->setDate((int) $base->format('Y'), (int) $base->format('m'), min($diaAncla, (int) $base->format('t')));
        } else {
            $fechaSiguiente = $fechaBaseCiclo->modify('+' . ($cantidad * ($unidad === 'weeks' ? 7 : 1)) . ' days');
        }
        // Una ejecución anticipada no debe hacer retroceder la fecha del plan.
        if ($fechaSiguiente <= $fechaProgramada) {
            if (in_array($unidad,['months','years'],true)) {
                $base=$fechaProgramada->modify('first day of this month')->modify('+'.$cantidad.' '.$unidad);
                $fechaSiguiente=$base->setDate((int)$base->format('Y'),(int)$base->format('m'),min((int)$fechaProgramada->format('d'),(int)$base->format('t')));
            } else $fechaSiguiente=$fechaProgramada->modify('+'.($cantidad*($unidad==='weeks'?7:1)).' days');
        }
        if (!$soloDiagnostico) {
            $actualizarProximaFecha->execute([
                'next_due' => $fechaSiguiente->format('Y-m-d'),
                'plan' => (int) $servicio['id'],
                'current_due' => $fechaProgramada->format('Y-m-d'),
            ]);
        }
        $fechaProgramada = $fechaSiguiente;
        $buscarOcurrencia->execute(['plan' => (int) $servicio['id'], 'due' => $fechaProgramada->format('Y-m-d')]);
        $ocurrencia = $buscarOcurrencia->fetch() ?: null;
        if ($ocurrencia && $ocurrencia['task_id']) continue;
    }

    $fechaAviso = $fechaProgramada->modify('-' . (int) $servicio['notice_days'] . ' days');
    if ($hoy < $fechaAviso) continue;
    if ($soloDiagnostico) {
        $serviciosPendientes++;
        continue;
    }

    try {
        $conn->beginTransaction();
        $bloquearServicio=$conn->prepare('SELECT next_due_at,active FROM service_plans WHERE id=? FOR UPDATE');
        $bloquearServicio->execute([$servicio['id']]); $servicioActual=$bloquearServicio->fetch();
        $buscarOcurrencia->execute(['plan'=>(int)$servicio['id'],'due'=>$fechaProgramada->format('Y-m-d')]);
        $yaCreada=$buscarOcurrencia->fetch();
        if (!$servicioActual || !$servicioActual['active'] || $servicioActual['next_due_at']!==$fechaProgramada->format('Y-m-d') || ($yaCreada && $yaCreada['task_id'])) { $conn->commit(); continue; }
        $siguientePosicion->execute(['board' => (int) $servicio['board_id'], 'list' => $listaPlanId]);
        $contexto = 'Activo: ' . ($servicio['asset_code'] ? $servicio['asset_code'] . ' · ' : '') . $servicio['asset_name'] . "\n"
            . 'Ejecución: ' . ($servicio['execution_type'] === 'external' ? 'Externa · ' . $servicio['provider_name'] : 'Interna');
        $descripcion = trim($contexto . ($servicio['description'] ? "\n\n" . $servicio['description'] : ''));
        $crearTarea->execute([
            'title' => mb_substr('Servicio · ' . $servicio['title'] . ' · ' . $servicio['asset_name'], 0, 100),
            'description' => mb_substr($descripcion, 0, 1000),
            'owner' => $servicio['assigned_user_id'] ?: $servicio['created_by'],
            'creator' => $servicio['created_by'],
            'assignee' => $servicio['assigned_user_id'] ?: null,
            'board' => (int) $servicio['board_id'],
            'list' => $listaPlanId,
            'start' => $fechaAviso->format('Y-m-d'),
            'due' => $fechaProgramada->format('Y-m-d') . ' 23:59:59',
            'position' => (int) $siguientePosicion->fetchColumn(),
            'priority' => $servicio['priority'],
            'plan' => (int) $servicio['id'],
            'scheduled' => $fechaProgramada->format('Y-m-d'),
        ]);
        $taskId = (int) $conn->lastInsertId();
        $registrarOcurrencia->execute(['plan' => (int) $servicio['id'], 'due' => $fechaProgramada->format('Y-m-d'), 'task' => $taskId]);
        $pasosServicio=$pasosFijos;
        if (!empty($servicio['checklist_template_id'])) {
            $qPlantilla=$conn->prepare('SELECT st.steps_json FROM task_step_templates st INNER JOIN assets a ON a.empresa_id=st.empresa_id AND a.departamento_id=st.departamento_id WHERE st.id=? AND a.id=?');
            $qPlantilla->execute([$servicio['checklist_template_id'],$servicio['asset_id']]); $jsonPlantilla=$qPlantilla->fetchColumn();
            if ($jsonPlantilla) $pasosServicio=json_decode($jsonPlantilla,true,512,JSON_THROW_ON_ERROR);
        }
        foreach ($pasosServicio as $position => $nombre) $crearPaso->execute(['task' => $taskId, 'nombre' => $nombre, 'position' => $position]);
        $conn->commit();
        $serviciosCreados++;
    } catch (PDOException $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        if ((string) $error->getCode() !== '23000') throw $error;
    }
}

if ($soloDiagnostico) {
    fwrite(STDOUT, sprintf("Servicios: %d tarea(s) lista(s) para generar. No se hicieron cambios.\n", $serviciosPendientes));
} else {
    fwrite(STDOUT, sprintf("Servicios: %d tarea(s) generada(s).\n", $serviciosCreados));
}
