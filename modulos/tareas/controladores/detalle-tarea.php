<?php
session_start();
require dirname(__DIR__,3).'/general/bdd/conexion.php';
require __DIR__.'/flujo.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
$idUsuario=(int)($_SESSION['user_id']??0);
$q=$conn->prepare('SELECT u.id,r.role FROM users u INNER JOIN role r ON r.id_role=u.id_role WHERE u.id=? AND u.activo=1');
$q->execute([$idUsuario]); $cuenta=$q->fetch();
$panelEsAdministrador=$cuenta && $cuenta['role']==='administrador';
$q=$conn->prepare("SELECT 1 FROM usuario_modulos um INNER JOIN modulos m ON m.id=um.modulo_id WHERE um.user_id=? AND um.activo=1 AND m.activo=1 AND m.codigo='task'"); $q->execute([$idUsuario]);
if (!$cuenta || (!$panelEsAdministrador && !$q->fetchColumn())) { http_response_code(403); exit('No tienes acceso al módulo.'); }
$seguimientoId=filter_var($_GET['task_id']??0,FILTER_VALIDATE_INT);
if (!$seguimientoId && ($servicioId=filter_var($_GET['service_id']??0,FILTER_VALIDATE_INT))) {
    $q=$conn->prepare('SELECT t.id FROM service_plan_occurrences spo INNER JOIN tasks t ON t.id=spo.task_id WHERE spo.service_plan_id=? ORDER BY COALESCE(t.completed_at,spo.scheduled_for) DESC, t.id DESC LIMIT 1');
    $q->execute([$servicioId]);
    $seguimientoId=(int)$q->fetchColumn();
}
$tarea=$seguimientoId?flujoTarea($conn,(int)$seguimientoId):null;
if (!$tarea || !flujoPuedeLeer($conn,$tarea,$idUsuario,$panelEsAdministrador)) { http_response_code(404); exit('La tarea no está disponible.'); }
$panelUser=['id'=>$idUsuario];
$empresaIds=[(int)$tarea['empresa_id']];
$taskVista=in_array($_GET['vista']??'',['pizarra','proyectos','mis-tareas','agenda','servicios'],true)?$_GET['vista']:'pizarra';
$panelModulo=['id'=>(int)($_SESSION['modulo_id']??0)];
$esc=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$seguimientoModo=($servicioId ?? 0) || flujoMantenimiento($tarea) && ($_GET['vista'] ?? '') === 'servicios' ? 'servicios' : 'tarea';
require __DIR__.'/../vistas/seguimiento-datos.php';
require __DIR__.'/../vistas/seguimiento-tarea.php';
