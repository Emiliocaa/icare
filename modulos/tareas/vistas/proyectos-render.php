<?php
// Calendario común para que las barras de proyectos y tareas usen la misma escala.
$fechasProyecto = [];
$recogerFechasProyecto = static function (array $proyectos) use (&$recogerFechasProyecto, &$fechasProyecto, $taskProyectosTareas): void {
    foreach ($proyectos as $proyecto) {
        foreach ([$proyecto['start_at'] ?? null, $proyecto['due_at'] ?? null] as $fecha) {
            if ($fecha) $fechasProyecto[] = substr((string) $fecha, 0, 10);
        }
        foreach ($taskProyectosTareas[(int) $proyecto['id']] ?? [] as $task) {
            foreach ([$task['start_at'] ?? null, $task['due_at'] ?? null] as $fecha) {
                if ($fecha) $fechasProyecto[] = substr((string) $fecha, 0, 10);
            }
        }
        $recogerFechasProyecto($proyecto['children'] ?? []);
    }
};
$recogerFechasProyecto($taskProyectos);
$rangosProyectos = [];
$calcularRangosProyectos = static function (array $proyectos) use (&$calcularRangosProyectos, &$rangosProyectos, $taskProyectosTareas): array {
    $rangosRama = [];
    foreach ($proyectos as $proyecto) {
        $inicios = [];
        $finales = [];
        foreach ($taskProyectosTareas[(int) $proyecto['id']] ?? [] as $task) {
            if (!empty($task['start_at'])) $inicios[] = substr((string) $task['start_at'], 0, 10);
            if (!empty($task['due_at'])) $finales[] = substr((string) $task['due_at'], 0, 10);
        }
        $rangosHijos = $calcularRangosProyectos($proyecto['children'] ?? []);
        foreach ($rangosHijos as $rangoHijo) {
            if ($rangoHijo['start_at']) $inicios[] = $rangoHijo['start_at'];
            if ($rangoHijo['due_at']) $finales[] = $rangoHijo['due_at'];
        }
        $rango = [
            'start_at' => $proyecto['start_at'] ?: ($inicios ? min($inicios) : null),
            'due_at' => $proyecto['due_at'] ?: ($finales ? max($finales) : null),
        ];
        $rangosProyectos[(int) $proyecto['id']] = $rango;
        $rangosRama[(int) $proyecto['id']] = $rango;
    }
    return $rangosRama;
};
$calcularRangosProyectos($taskProyectos);
$zonaUtc = new DateTimeZone('Europe/Madrid');
$fechaHoy = new DateTimeImmutable('today', $zonaUtc);
$mesesVentana = filter_var($_GET['gantt_meses'] ?? 12, FILTER_VALIDATE_INT, ['options' => ['min_range' => 12, 'max_range' => 36]]);
$mesesVentana = in_array($mesesVentana, [12, 24, 36], true) ? $mesesVentana : 12;
$inicioSolicitado = is_string($_GET['gantt_inicio'] ?? null) && preg_match('/^(20\d{2}|21\d{2})-(0[1-9]|1[0-2])$/', $_GET['gantt_inicio']) ? $_GET['gantt_inicio'] : $fechaHoy->format('Y-01');
$cronogramaInicio = new DateTimeImmutable($inicioSolicitado . '-01', $zonaUtc);
$cronogramaFin = $cronogramaInicio->modify('+' . ($mesesVentana - 1) . ' months')->modify('last day of this month');
$cronogramaMeses = [];
$cursorMes = $cronogramaInicio;
while ($cursorMes <= $cronogramaFin) {
    $cronogramaMeses[] = $cursorMes;
    $cursorMes = $cursorMes->modify('+1 month');
}
$nombreMesesCronograma = [1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
$mesesCronogramaTotal = count($cronogramaMeses);
$posicionFechaCronograma = static function (DateTimeImmutable $fecha) use ($cronogramaInicio): float {
    $mesesDesdeInicio = ((int) $fecha->format('Y') - (int) $cronogramaInicio->format('Y')) * 12 + (int) $fecha->format('n') - (int) $cronogramaInicio->format('n');
    $diasMes = (int) $fecha->format('t');
    return $mesesDesdeInicio + ((int) $fecha->format('j') - 1) / $diasMes;
};
$cronogramaHoy = round($posicionFechaCronograma($fechaHoy) / $mesesCronogramaTotal * 100, 3);
$barraCronograma = static function (?string $inicio, ?string $fin) use ($cronogramaInicio, $mesesCronogramaTotal, $zonaUtc, $posicionFechaCronograma): ?array {
    $inicio = $inicio ? substr($inicio, 0, 10) : $fin;
    $fin = $fin ? substr($fin, 0, 10) : $inicio;
    if (!$inicio || !$fin) return null;
    if ($inicio > $fin) [$inicio, $fin] = [$fin, $inicio];
    $fechaInicio = new DateTimeImmutable($inicio, $zonaUtc);
    $fechaFin = new DateTimeImmutable($fin, $zonaUtc);
    $offsetMesInicio = $posicionFechaCronograma($fechaInicio);
    $offsetMesFin = $posicionFechaCronograma($fechaFin) + 1 / (int) $fechaFin->format('t');
    $izquierda = max(0, $offsetMesInicio);
    $derecha = min((float) $mesesCronogramaTotal, $offsetMesFin);
    if ($derecha <= $izquierda) return null;
    return [
        'left' => round($izquierda / $mesesCronogramaTotal * 100, 3),
        'width' => round(($derecha - $izquierda) / $mesesCronogramaTotal * 100, 3),
        'title' => date('d/m/Y', strtotime($inicio)) . ' – ' . date('d/m/Y', strtotime($fin)),
    ];
};
$nivelesTablerosProyectos = [];
foreach ($taskTableros as $tableroProyecto) $nivelesTablerosProyectos[(int) $tableroProyecto['id']] = $tableroProyecto['nivel'];
$renderProyecto = static function (array $proyecto, int $nivel = 0) use (&$renderProyecto, $esc, $panelModulo, $taskProyectosProgreso, $taskProyectosTareas, $rangosProyectos, $barraCronograma, $cronogramaMeses, $nivelesTablerosProyectos, $fechaHoy, $cronogramaInicio, $cronogramaFin, $posicionFechaCronograma, $mesesCronogramaTotal): void {
    $projectId = (int) $proyecto['id'];
    $progreso = $taskProyectosProgreso[$projectId] ?? ['total' => 0, 'porcentaje' => 0];
    $tareasVinculadas = $taskProyectosTareas[$projectId] ?? [];
    $fechaLimite = $proyecto['due_at'] ? substr((string) $proyecto['due_at'], 0, 10) : '';
    $porcentajeProyecto = (int) $progreso['porcentaje'];
    $responsableId = (int) ($proyecto['responsible_user_id'] ?? 0);
    $rangoProyecto = $rangosProyectos[$projectId] ?? ['start_at' => $proyecto['start_at'] ?? null, 'due_at' => $proyecto['due_at'] ?? null];
    $barraProyecto = $barraCronograma($rangoProyecto['start_at'], $rangoProyecto['due_at']);
    $fechaInicioProyecto = !empty($rangoProyecto['start_at']) ? new DateTimeImmutable(substr((string) $rangoProyecto['start_at'], 0, 10), $fechaHoy->getTimezone()) : null;
    $fechaLimiteProyecto = !empty($rangoProyecto['due_at']) ? new DateTimeImmutable(substr((string) $rangoProyecto['due_at'], 0, 10), $fechaHoy->getTimezone()) : null;
    $diasRestantes = $fechaLimiteProyecto ? (int) $fechaHoy->diff($fechaLimiteProyecto)->format('%r%a') : null;
    $diasPlazo = ($fechaInicioProyecto && $fechaLimiteProyecto) ? max(1, (int) $fechaInicioProyecto->diff($fechaLimiteProyecto)->days) : null;
    $porcentajeTiempoRestante = $diasPlazo !== null && $diasRestantes !== null ? (int) round(max(0, min(100, $diasRestantes / $diasPlazo * 100))) : null;
    $porcentajeTiempoConsumido = $fechaInicioProyecto && $diasPlazo !== null
        ? (int) round(max(0, min(100, (int) $fechaInicioProyecto->diff($fechaHoy)->format('%r%a') / $diasPlazo * 100)))
        : null;
    $progresoRealEnBarra = $porcentajeProyecto;
    $tiempoConsumidoEnBarra = $porcentajeTiempoConsumido ?? 0;
    if ($fechaInicioProyecto && $fechaLimiteProyecto && $barraProyecto) {
        $inicioProyectoEnMeses = $posicionFechaCronograma($fechaInicioProyecto);
        $finProyectoEnMeses = $posicionFechaCronograma($fechaLimiteProyecto) + 1 / (int) $fechaLimiteProyecto->format('t');
        $inicioVisibleEnMeses = max(0, $inicioProyectoEnMeses);
        $finVisibleEnMeses = min((float) $mesesCronogramaTotal, $finProyectoEnMeses);
        $duracionVisibleEnMeses = $finVisibleEnMeses - $inicioVisibleEnMeses;
        $duracionProyecto = max(1, (int) $fechaInicioProyecto->diff($fechaLimiteProyecto)->days);
        $finAvanceReal = $fechaInicioProyecto->modify('+' . (int) round($duracionProyecto * $porcentajeProyecto / 100) . ' days');
        if ($duracionVisibleEnMeses > 0) {
            $posicionAvanceReal = $posicionFechaCronograma($finAvanceReal);
            $posicionHoy = $posicionFechaCronograma($fechaHoy);
            $progresoRealEnBarra = $posicionAvanceReal <= $inicioVisibleEnMeses ? 0 : ($posicionAvanceReal >= $finVisibleEnMeses ? 100 : (int) round(($posicionAvanceReal - $inicioVisibleEnMeses) / $duracionVisibleEnMeses * 100));
            $tiempoConsumidoEnBarra = $posicionHoy <= $inicioVisibleEnMeses ? 0 : ($posicionHoy >= $finVisibleEnMeses ? 100 : (int) round(($posicionHoy - $inicioVisibleEnMeses) / $duracionVisibleEnMeses * 100));
        }
    }
    $completado = !empty($proyecto['completed_at']);
    $retrasado = !$completado && $fechaLimiteProyecto && $fechaLimiteProyecto < $fechaHoy;
    $enRiesgo = !$completado && !$retrasado && $porcentajeTiempoConsumido !== null && $porcentajeTiempoConsumido >= 20 && $porcentajeProyecto + 15 < $porcentajeTiempoConsumido;
    $barraRetrasoProyecto = $retrasado ? $barraCronograma($fechaLimiteProyecto->modify('+1 day')->format('Y-m-d'), $fechaHoy->format('Y-m-d')) : null;
    $sinResponsableProyecto = $responsableId === 0;
    $sinFechaProyecto = $fechaLimiteProyecto === null;
    $alertaProyecto = $retrasado || $enRiesgo || $sinResponsableProyecto || $sinFechaProyecto;
    $fechaLimite = $fechaLimiteProyecto?->format('Y-m-d') ?? '';
    $estadoProyecto = $completado
        ? 'Completado'
        : ((int) $progreso['porcentaje'] >= 100 && (int) $progreso['total'] > 0 ? 'Listo para completar' : (!empty($progreso['en_curso']) ? 'En curso' : 'Sin iniciar'));
    $filtroEstado = $retrasado ? 'retrasado' : ($enRiesgo ? 'en-riesgo' : strtolower(str_replace(' ', '-', $estadoProyecto)));
    $nombreResponsable = trim(($proyecto['responsable_nombre'] ?? '') . ' ' . ($proyecto['responsable_apellidos'] ?? ''));
    $anchoMesCronograma = count($cronogramaMeses) > 0 ? round(100 / count($cronogramaMeses), 5) : 100;
    $colorProyecto = is_string($proyecto['color'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $proyecto['color']) ? $proyecto['color'] : '#9DB2F3';
    $prioridadProyecto = ['low' => ['Baja', 2], 'medium' => ['Media', 5], 'high' => ['Alta', 10]][$proyecto['priority'] ?? 'medium'] ?? ['Media', 5];
    $textoAlertaProyecto = $retrasado ? abs((int) $diasRestantes) . " días fuera de plazo" : ($enRiesgo ? "El plazo avanza más rápido que el progreso" : ($sinFechaProyecto ? "Falta fecha límite" : "Falta responsable"));
    ?>
    <details class="tareas-proyecto-nodo" data-filtro-proyecto data-filtro-texto="<?= $esc(($proyecto['code'] ?? '') . ' ' . $proyecto['title'] . ' ' . $nombreResponsable) ?>" data-filtro-estado="<?= $esc($filtroEstado) ?>" data-filtro-prioridad="<?= $esc($proyecto['priority'] ?? 'medium') ?>" data-filtro-responsable="<?= $responsableId ?>" data-filtro-empresa="<?= (int) $proyecto['empresa_id'] ?>" data-filtro-departamento="<?= (int) ($proyecto['departamento_id'] ?? 0) ?>" data-filtro-retrasado="<?= $retrasado ? '1' : '0' ?>" data-filtro-alerta="<?= $alertaProyecto ? '1' : '0' ?>" style="--nivel-proyecto: <?= $nivel ?>">
        <summary class="tareas-proyectos-fila tareas-proyectos-fila-proyecto tareas-proyectos-fila-nivel-<?= $nivel % 3 ?>" style="--color-proyecto: <?= $esc($colorProyecto) ?>">
            <span class="tareas-proyectos-celda-nombre tareas-proyectos-celda-fija"><span class="tareas-proyectos-flecha" aria-hidden="true"></span><strong><?= $esc(($proyecto['code'] ?? '') . ' · ' . $proyecto['title']) ?></strong><?php if ($alertaProyecto): ?><span class="tareas-proyectos-alerta<?= $retrasado ? ' tareas-proyectos-alerta-retraso' : '' ?>" title="<?= $esc($textoAlertaProyecto) ?>" aria-label="Alerta del proyecto">!</span><?php endif; ?></span>
            <span><span class="tareas-proyectos-estado tareas-proyectos-estado-<?= $esc(strtolower(str_replace(' ', '-', $estadoProyecto))) ?>"><?= $estadoProyecto ?></span><?php if ($retrasado): ?><small class="tareas-proyectos-alerta-texto tareas-proyectos-alerta-texto-retraso">Retrasado</small><?php elseif ($enRiesgo): ?><small class="tareas-proyectos-alerta-texto tareas-proyectos-alerta-texto-riesgo">En riesgo</small><?php endif; ?></span>
            <span class="tareas-proyectos-progreso-celda"><span class="tareas-proyectos-progreso-datos"><strong><?= $porcentajeProyecto ?>%</strong><small><?= (int) $progreso['total'] ?> elem.</small></span><span class="tareas-proyectos-progreso-escala" role="meter" aria-label="Progreso real del proyecto <?= $esc($proyecto['title']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $porcentajeProyecto ?>" style="--progreso-valor: <?= $porcentajeProyecto ?>%"><span></span></span><small class="tareas-proyectos-plazo<?= $retrasado ? ' tareas-proyectos-plazo-retrasado' : ($enRiesgo ? ' tareas-proyectos-plazo-riesgo' : '') ?>"><?php if ($completado): ?>Plazo cerrado<?php elseif ($retrasado): ?>⚠ <?= abs((int) $diasRestantes) ?> d excedido<?php elseif ($diasRestantes !== null): ?><?= $porcentajeTiempoRestante !== null ? $porcentajeTiempoRestante . '% · ' : '' ?><?= $diasRestantes ?> d restantes<?php else: ?>Sin fecha límite<?php endif; ?></small></span>
            <span><?= $nombreResponsable !== '' ? $esc($nombreResponsable) : 'Sin asignar' ?></span>
            <time><?= !empty($rangoProyecto['start_at']) ? $esc(date('d/m/Y', strtotime($rangoProyecto['start_at']))) : '—' ?></time>
            <time><?= $fechaLimite ? $esc(date('d/m/Y', strtotime($fechaLimite))) : '—' ?></time>
            <span class="tareas-proyectos-acciones-celda"><?php if (!empty($proyecto['puede_gestionar'])): ?><button class="tareas-proyecto-menu-toggle" type="button" data-menu-acciones aria-label="Mostrar acciones del proyecto" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg></button><span class="tareas-proyecto-menu" data-menu-acciones-panel hidden><button class="tareas-proyecto-menu-item" type="button" data-editar-proyecto data-id="<?= $projectId ?>" data-company="<?= (int) $proyecto['empresa_id'] ?>" data-code="<?= $esc($proyecto['code'] ?? '') ?>" data-title="<?= $esc($proyecto['title']) ?>" data-description="<?= $esc($proyecto['description']) ?>" data-objective="<?= $esc($proyecto['objective'] ?? '') ?>" data-color="<?= $esc($colorProyecto) ?>" data-priority="<?= $esc($proyecto['priority'] ?? 'medium') ?>" data-cost="<?= $esc($proyecto['target_cost'] ?? '') ?>" data-price="<?= $esc($proyecto['target_price'] ?? '') ?>" data-currency="<?= $esc($proyecto['currency'] ?? 'EUR') ?>" data-department="<?= (int) ($proyecto['departamento_id'] ?? 0) ?>" data-responsible="<?= (int) ($proyecto['responsible_user_id'] ?? 0) ?>" data-start="<?= $esc($proyecto['start_at'] ?? '') ?>" data-due="<?= $esc($proyecto['due_at'] ?? '') ?>">Editar proyecto</button><form action="controladores/acciones.php" method="post"><input type="hidden" name="csrf_token" value="<?= $esc($_SESSION['csrf_token']) ?>"><input type="hidden" name="accion" value="<?= !empty($proyecto['completed_at']) ? 'reabrir_proyecto' : 'completar_proyecto' ?>"><input type="hidden" name="return_view" value="proyectos"><input type="hidden" name="project_id" value="<?= $projectId ?>"><button class="tareas-proyecto-menu-item<?= !empty($proyecto['completed_at']) ? '' : ' tareas-proyecto-menu-item-completar' ?>" type="submit" data-estado-proyecto><?= !empty($proyecto['completed_at']) ? 'Reabrir proyecto' : 'Terminar proyecto' ?></button></form><form action="controladores/acciones.php" method="post"><input type="hidden" name="csrf_token" value="<?= $esc($_SESSION['csrf_token']) ?>"><input type="hidden" name="accion" value="desactivar_proyecto"><input type="hidden" name="return_view" value="proyectos"><input type="hidden" name="project_id" value="<?= $projectId ?>"><button class="tareas-proyecto-menu-item tareas-proyecto-menu-item-desactivar" type="submit" data-desactivar-proyecto>Desactivar proyecto</button></form></span><?php else: ?><span title="Solo la persona responsable o quien creó el proyecto puede gestionarlo">Solo lectura</span><?php endif; ?></span>
            <span class="tareas-proyectos-cronograma" style="--meses-cronograma: <?= count($cronogramaMeses) ?>; --ancho-mes: <?= $anchoMesCronograma ?>%; --hoy-pos: <?= $cronogramaHoy ?>%" aria-label="Cronograma de <?= $esc($proyecto['title']) ?>"><?php if ($barraProyecto): ?><span class="tareas-proyectos-barra tareas-proyectos-barra-proyecto<?= $retrasado ? ' tareas-proyectos-barra-retrasada' : ($enRiesgo ? ' tareas-proyectos-barra-riesgo' : '') ?>" style="--barra-inicio: <?= $barraProyecto['left'] ?>%; --barra-ancho: <?= $barraProyecto['width'] ?>%; --progreso-real: <?= $progresoRealEnBarra ?>%; --tiempo-consumido: <?= $tiempoConsumidoEnBarra ?>%" title="<?= $esc($barraProyecto['title'] . ($retrasado ? ' · ' . abs((int) $diasRestantes) . ' días de retraso' : ($diasRestantes !== null ? ' · ' . $diasRestantes . ' días restantes' : ''))) ?>"></span><?php endif; ?><?php if ($barraRetrasoProyecto): ?><span class="tareas-proyectos-barra tareas-proyectos-barra-retraso-extension" style="--barra-inicio: <?= $barraRetrasoProyecto['left'] ?>%; --barra-ancho: <?= $barraRetrasoProyecto['width'] ?>%" title="Plazo vencido; proyecto sigue abierto"></span><?php endif; ?></span>
        </summary>
        <div class="tareas-proyecto-contenido">
            <?php if (!empty($proyecto['objective']) || $proyecto['target_cost'] !== null || $proyecto['target_price'] !== null): ?><p class="tareas-proyecto-descripcion"><?php if (!empty($proyecto['objective'])): ?><span><strong>Objetivo:</strong> <?= nl2br($esc($proyecto['objective'])) ?></span><?php endif; ?><?php if ($proyecto['target_cost'] !== null): ?><span><strong>Coste objetivo:</strong> <?= $esc(number_format((float) $proyecto['target_cost'], 2, ',', '.')) ?> <?= $esc($proyecto['currency'] ?? 'EUR') ?></span><?php endif; ?><?php if ($proyecto['target_price'] !== null): ?><span><strong>Precio objetivo:</strong> <?= $esc(number_format((float) $proyecto['target_price'], 2, ',', '.')) ?> <?= $esc($proyecto['currency'] ?? 'EUR') ?></span><?php endif; ?></p><?php endif; ?>
            <?php foreach ($tareasVinculadas as $task):
                $archivada = !empty($task['archived_at']);
                $estadoTarea = $archivada ? 'Archivada' : ($task['columna_nombre'] ?: 'Sin estado');
                $completadaTarea = (int) $task['completada'] === 1;
                $vencida = !$archivada && !$completadaTarea && !empty($task['due_at']) && substr((string) $task['due_at'], 0, 10) < $fechaHoy->format('Y-m-d');
                $estadoFiltroTarea = $vencida ? 'retrasado' : ($completadaTarea ? 'completado' : strtolower(str_replace([' ', 'á', 'é', 'í', 'ó', 'ú'], ['-', 'a', 'e', 'i', 'o', 'u'], $estadoTarea)));
                $barraTarea = $barraCronograma($task['start_at'] ?? null, $task['due_at'] ?? null);
                $fechaLimiteTarea = !empty($task['due_at']) ? new DateTimeImmutable(substr((string) $task['due_at'], 0, 10), $fechaHoy->getTimezone()) : null;
                $barraRetrasoTarea = $vencida && $fechaLimiteTarea ? $barraCronograma($fechaLimiteTarea->modify('+1 day')->format('Y-m-d'), $fechaHoy->format('Y-m-d')) : null;
                $rutaTarea = $task['board_id'] ? '?modulo=' . (int) $panelModulo['id'] . '&pizarra=' . (int) $task['board_id'] . '&vista=pizarra' : '';
                $responsableTarea = trim(($task['responsable_nombre'] ?? '') . ' ' . ($task['responsable_apellidos'] ?? ''));
                $sinResponsableTarea = empty($task['assigned_user_id']);
                $sinFechaTarea = empty($task['due_at']);
                $alertaTarea = !$archivada && ($vencida || $sinResponsableTarea || $sinFechaTarea);
                $puedeArchivarTarea = !$archivada && (int) $task['completada'] === 1 && isset($nivelesTablerosProyectos[(int) $task['board_id']]) && $nivelesTablerosProyectos[(int) $task['board_id']] !== 'lector';
                $prioridadTarea = ['low' => ['Baja', 2], 'medium' => ['Media', 5], 'high' => ['Alta', 10]][$task['priority'] ?? 'medium'] ?? ['Media', 5];
            ?>
                <div class="tareas-proyectos-fila tareas-proyectos-fila-tarea<?= $archivada ? ' tareas-proyectos-fila-archivada' : ((int) $task['completada'] === 1 ? ' tareas-proyectos-fila-hecha' : '') ?>" data-filtro-tarea data-filtro-texto="<?= $esc($task['title'] . ' ' . $responsableTarea) ?>" data-filtro-estado="<?= $esc($estadoFiltroTarea) ?>" data-filtro-prioridad="<?= $esc($task['priority'] ?? 'medium') ?>" data-filtro-responsable="<?= (int) ($task['assigned_user_id'] ?? 0) ?>" data-filtro-empresa="<?= (int) $proyecto['empresa_id'] ?>" data-filtro-departamento="<?= (int) ($proyecto['departamento_id'] ?? 0) ?>" data-filtro-retrasado="<?= $vencida ? '1' : '0' ?>" data-filtro-alerta="<?= $alertaTarea ? '1' : '0' ?>" style="--nivel-proyecto: <?= $nivel + 1 ?>">
                    <span class="tareas-proyectos-celda-nombre tareas-proyectos-celda-fija"><span class="tareas-proyectos-tipo-tarea" aria-hidden="true">↳</span><?php if ($rutaTarea && !$archivada): ?><a href="<?= $esc($rutaTarea) ?>" title="Abrir en Pizarra"><?= $esc($task['title']) ?></a><?php else: ?><span><?= $esc($task['title']) ?></span><?php endif; ?><?php if ($archivada): ?><small class="tareas-proyectos-etiqueta-archivada">Archivada</small><?php elseif ($alertaTarea): ?><span class="tareas-proyectos-alerta<?= $vencida ? ' tareas-proyectos-alerta-retraso' : '' ?>" title="<?= $vencida ? 'Tarea fuera de plazo' : ($sinFechaTarea ? 'Falta fecha límite' : 'Falta responsable') ?>" aria-label="Alerta de tarea">!</span><?php endif; ?></span>
                    <span><span class="tareas-proyectos-estado<?= $archivada ? ' tareas-proyectos-estado-archivada' : ((int) $task['completada'] === 1 ? ' tareas-proyectos-estado-completado' : '') ?>"><?= $esc($estadoTarea) ?></span><?php if ($vencida): ?><small class="tareas-proyectos-alerta-texto tareas-proyectos-alerta-texto-retraso">Retrasada</small><?php endif; ?><small class="tareas-proyectos-prioridad"><?= $prioridadTarea[0] ?> · <?= $prioridadTarea[1] ?></small></span>
                    <?php $porcentajeTarea = $archivada || (int) $task['completada'] === 1 ? 100 : 0; ?><span class="tareas-proyectos-progreso-celda"><span class="tareas-proyectos-progreso-datos"><strong><?= $porcentajeTarea ?>%</strong></span><span class="tareas-proyectos-progreso-escala" role="meter" aria-label="Progreso de la tarea <?= $esc($task['title']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $porcentajeTarea ?>" style="--progreso-valor: <?= $porcentajeTarea ?>%"><span></span></span></span>
                    <span><?= $responsableTarea !== '' ? $esc($responsableTarea) : 'Sin asignar' ?></span>
                    <time><?= !empty($task['start_at']) ? $esc(date('d/m/Y', strtotime($task['start_at']))) : '—' ?></time>
                    <time><?= !empty($task['due_at']) ? $esc(date('d/m/Y', strtotime($task['due_at']))) : '—' ?></time>
                    <span class="tareas-proyectos-acciones-celda"><?php if (!empty($proyecto['puede_gestionar']) || $puedeArchivarTarea): ?><button class="tareas-proyecto-menu-toggle" type="button" data-menu-acciones aria-label="Mostrar acciones de la tarea" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg></button><span class="tareas-proyecto-menu" data-menu-acciones-panel hidden><?php if (!$archivada && (int) $task['completada'] === 1): ?><?php if ($puedeArchivarTarea): ?><form action="controladores/acciones.php" method="post"><input type="hidden" name="csrf_token" value="<?= $esc($_SESSION['csrf_token']) ?>"><input type="hidden" name="accion" value="archivar_tarea"><input type="hidden" name="return_view" value="proyectos"><input type="hidden" name="board_id" value="<?= (int) $task['board_id'] ?>"><input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>"><button class="tareas-proyecto-menu-item tareas-proyecto-menu-item-desactivar" type="submit" data-archivar-tarea-proyecto>Archivar tarea</button></form><?php else: ?><span class="tareas-proyecto-menu-item tareas-proyecto-menu-item-deshabilitado" title="Necesitas permiso de edición en esta pizarra para archivar la tarea">Archivar tarea · sin permiso</span><?php endif; ?><?php endif; ?><?php if (!empty($proyecto['puede_gestionar'])): ?><form action="controladores/acciones.php" method="post"><input type="hidden" name="csrf_token" value="<?= $esc($_SESSION['csrf_token']) ?>"><input type="hidden" name="accion" value="desvincular_tarea_proyecto"><input type="hidden" name="return_view" value="proyectos"><input type="hidden" name="project_id" value="<?= $projectId ?>"><input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>"><button class="tareas-proyecto-menu-item" type="submit" data-desvincular-tarea-proyecto>Desvincular tarea</button></form><?php endif; ?></span><?php endif; ?></span>
                    <span class="tareas-proyectos-cronograma" style="--meses-cronograma: <?= count($cronogramaMeses) ?>; --ancho-mes: <?= $anchoMesCronograma ?>%; --hoy-pos: <?= $cronogramaHoy ?>%" aria-label="Cronograma de <?= $esc($task['title']) ?>"><?php if ($barraTarea): ?><span class="tareas-proyectos-barra<?= $vencida ? ' tareas-proyectos-barra-retrasada' : ((int) $task['completada'] === 1 ? ' tareas-proyectos-barra-hecha' : '') ?>" style="--barra-inicio: <?= $barraTarea['left'] ?>%; --barra-ancho: <?= $barraTarea['width'] ?>%" title="<?= $esc($barraTarea['title']) ?>"></span><?php endif; ?><?php if ($barraRetrasoTarea): ?><span class="tareas-proyectos-barra tareas-proyectos-barra-retraso-extension" style="--barra-inicio: <?= $barraRetrasoTarea['left'] ?>%; --barra-ancho: <?= $barraRetrasoTarea['width'] ?>%" title="Plazo vencido; tarea sigue abierta"></span><?php endif; ?></span>
                </div>
            <?php endforeach; ?>
            <?php if ($proyecto['children']): ?><div class="tareas-proyectos-hijos"><?php foreach ($proyecto['children'] as $hijo) $renderProyecto($hijo, $nivel + 1); ?></div><?php endif; ?>
        </div>
    </details>
    <?php
};
