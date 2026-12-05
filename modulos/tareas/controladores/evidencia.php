<?php
session_start();
require dirname(__DIR__,3).'/general/bdd/conexion.php';
require __DIR__.'/flujo.php';
$user=(int)($_SESSION['user_id']??0);
$q=$conn->prepare("SELECT u.id,r.role FROM users u INNER JOIN role r ON r.id_role=u.id_role WHERE u.id=? AND u.activo=1"); $q->execute([$user]); $account=$q->fetch();
$q=$conn->prepare("SELECT 1 FROM usuario_modulos um INNER JOIN modulos m ON m.id=um.modulo_id WHERE um.user_id=? AND um.activo=1 AND m.activo=1 AND m.codigo='task'"); $q->execute([$user]);
if (!$account || ($account['role']!=='administrador' && !$q->fetchColumn())) { http_response_code(403); exit; }
$q=$conn->prepare('SELECT * FROM task_evidence WHERE id=?'); $q->execute([(int)($_GET['id']??0)]); $file=$q->fetch();
$task=$file?flujoTarea($conn,(int)$file['task_id']):null;
if (!$task || !flujoPuedeLeer($conn,$task,$user,$account['role']==='administrador')) { http_response_code(404); exit; }
$path=dirname(__DIR__,3).'/storage/private/evidence/'.$file['stored_name'];
if (!preg_match('/^[a-f0-9]{64}$/',$file['stored_name']) || !is_file($path)) { http_response_code(404); exit; }
header('Content-Type: '.$file['mime_type']); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($file['original_name']));
readfile($path);
