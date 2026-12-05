<?php
$seguimientoModo='mantenimiento';
$seguimientoSoloMantenimiento=true;
require __DIR__.'/seguimiento-datos.php';
?>
<details class="tareas-seguimiento" <?= $flujoTrabajo?'open':'' ?>>
 <summary>Informes y revisión de mantenimiento</summary>
 <form method="get" class="tareas-flujo-form">
  <input type="hidden" name="modulo" value="<?= (int)$panelModulo['id'] ?>"><input type="hidden" name="vista" value="<?= $esc($taskVista) ?>"><input type="hidden" name="pizarra" value="<?= $boardId ?>">
  <label>Servicio o correctivo<select name="work_task"><option value="">Selecciona un trabajo</option><?php foreach ($flujoTrabajos as $f): ?><option value="<?= (int)$f['id'] ?>" <?= (int)$f['id']===(int)$flujoSeleccionado?'selected':'' ?>>#<?= (int)$f['id'] ?> · <?= $esc($f['title']) ?><?= $f['archived_at']?' · Archivada':($f['validated_at']?' · Validada':(flujoHecha($f)?' · Hecho / revisar':'')) ?></option><?php endforeach; ?></select></label><button class="boton boton-secundario">Consultar</button>
 </form>
 <p>Se muestran hasta 250 servicios y correctivos por vencimiento de tus empresas, según tus permisos. Los informes validados quedan protegidos hasta que el responsable los devuelve.</p>
 <details><summary>Intervenciones pendientes de revisión</summary>
 <?php $avisosFlujo=0; foreach ($flujoTrabajos as $aviso): if ($aviso['archived_at']) continue;
 $mensajeAviso=null;
 if (flujoMantenimiento($aviso) && flujoHecha($aviso) && !$aviso['validated_at'] && flujoResponsable($conn,$flujoUser,(int)$aviso['empresa_id'],(int)$aviso['departamento_id'],$panelEsAdministrador)) $mensajeAviso='Pendiente de validar y archivar';
 if (!$mensajeAviso) continue; $avisosFlujo++; ?><p><a href="?modulo=<?= (int)$panelModulo['id'] ?>&amp;vista=<?= $esc($taskVista) ?>&amp;work_task=<?= (int)$aviso['id'] ?>">#<?= (int)$aviso['id'] ?> · <?= $esc($aviso['title']) ?></a> · <?= $mensajeAviso ?></p><?php endforeach; ?>
 <?php if (!$avisosFlujo): ?><p>No tienes avisos pendientes dentro de los trabajos consultados.</p><?php endif; ?>
 </details>
 <?php if ($flujoTrabajos): $idsResumen=implode(',',array_map('intval',array_keys($flujoTrabajos))); $resumen=$conn->query("SELECT CASE WHEN t.maintenance_type='corrective' THEN 'Correctivos' ELSE 'Servicios' END tipo, COUNT(*) total, SUM(er.review_state='validated') validados, SUM(er.labor_minutes) mano_obra, SUM(er.downtime_minutes) parada, SUM(er.cost) coste FROM task_execution_reports er INNER JOIN tasks t ON t.id=er.task_id WHERE t.id IN ($idsResumen) GROUP BY tipo")->fetchAll(); ?>
 <details><summary>Resumen de intervenciones consultadas</summary><table><thead><tr><th>Tipo</th><th>Informes</th><th>Validados</th><th>Mano de obra (min)</th><th>Parada (min)</th><th>Coste EUR</th></tr></thead><tbody><?php foreach ($resumen as $r): ?><tr><td><?= $esc($r['tipo']) ?></td><td><?= (int)$r['total'] ?></td><td><?= (int)$r['validados'] ?></td><td><?= (int)$r['mano_obra'] ?></td><td><?= (int)$r['parada'] ?></td><td><?= number_format((float)$r['coste'],2,',','.') ?></td></tr><?php endforeach; ?></tbody></table><p>El resumen incluye los informes de los trabajos consultados, también los archivados. No representa toda la empresa si la consulta supera 250 trabajos.</p></details>
 <?php endif; ?>
 <?php require __DIR__.'/seguimiento-tarea.php'; ?>
 <?php if ($panelEsAdministrador): $jobs=$conn->query('SELECT * FROM task_job_runs ORDER BY id DESC LIMIT 5')->fetchAll(); ?><details><summary>Supervisión de generación automática</summary><?php if (!$jobs): ?><p>Todavía no hay ejecuciones registradas.</p><?php endif; ?><?php foreach ($jobs as $job): ?><p><?= $esc($job['started_at'].' · '.$job['job_name'].' · '.$job['status'].' · '.$job['detail']) ?></p><?php endforeach; ?></details><?php endif; ?>
</details>
