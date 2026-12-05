<?php
$seguimientoModo='avisos';
$seguimientoId=0;
require __DIR__.'/seguimiento-datos.php';
?>
 <details class="tareas-mis-acordeon tareas-avisos-personales"><summary>Avisos personales y trabajos que requieren atención</summary>
 <?php $avisosFlujo=0; foreach ($flujoTrabajos as $aviso): if ($aviso['archived_at']) continue;
 $mensajeAviso=null;
 if (flujoMantenimiento($aviso) && flujoHecha($aviso) && !$aviso['validated_at'] && flujoResponsable($conn,$flujoUser,(int)$aviso['empresa_id'],(int)$aviso['departamento_id'],$panelEsAdministrador)) $mensajeAviso='Pendiente de validar y archivar';
 elseif (!flujoHecha($aviso) && (int)$aviso['assigned_user_id']===$flujoUser) $mensajeAviso=$aviso['due_at'] && substr($aviso['due_at'],0,10)<date('Y-m-d')?'Asignada y vencida':'Asignada a ti';
 if (!$mensajeAviso) continue; $avisosFlujo++; ?><p><a href="?modulo=<?= (int)$panelModulo['id'] ?>&amp;vista=<?= $mensajeAviso==='Pendiente de validar y archivar'?'servicios':'mis-tareas' ?>&amp;<?= $mensajeAviso==='Pendiente de validar y archivar'?'work_task':'editar_tarea' ?>=<?= (int)$aviso['id'] ?>">#<?= (int)$aviso['id'] ?> · <?= $esc($aviso['title']) ?></a> · <?= $mensajeAviso ?></p><?php endforeach; ?>
 <?php if (!$avisosFlujo): ?><p>No tienes avisos pendientes dentro de los trabajos consultados.</p><?php endif; ?>
 </details>
