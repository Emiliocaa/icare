<?php
session_start();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['user_id'])) {
    http_response_code(405);
    exit('Solicitud no permitida.');
}
$token = $_POST['csrf_token'] ?? '';
if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403);
    exit('La sesión ha caducado. Recarga la página.');
}
try {
    require_once dirname(__DIR__) . '/general/bdd/conexion.php';
    $uid = (int) $_SESSION['user_id'];
    $user = $conn->prepare('SELECT r.`role` FROM users u JOIN `role` r ON r.id_role=u.id_role WHERE u.id=:id AND u.activo=TRUE');
    $user->execute(['id' => $uid]);
    $role = $user->fetchColumn();
    if (!$role) { http_response_code(403); exit('Cuenta no autorizada.'); }
    $admin = $role === 'administrador';
    $tabla = $_POST['tabla'] ?? '';
    $clave = json_decode((string) ($_POST['clave'] ?? ''), true);
    if (!is_string($tabla) || !preg_match('/^[a-zA-Z0-9_]+$/', $tabla) || !is_array($clave) || !$clave) { http_response_code(400); exit('Registro no válido.'); }
    $ti = $conn->prepare('SELECT id FROM tablas_panel WHERE codigo=:tabla AND activa=TRUE'); $ti->execute(['tabla'=>$tabla]); $tid=$ti->fetchColumn();
    $mid=(int)($_SESSION['modulo_id']??0);
    $scope=$conn->prepare('SELECT 1 FROM modulo_tablas WHERE modulo_id=:mod AND tabla_id=:tabla'); $scope->execute(['mod'=>$mid,'tabla'=>$tid]);
    if (!$tid || !$scope->fetchColumn()) { http_response_code(403); exit('Tabla no autorizada.'); }
    if (!$admin) {
        $perm=$conn->prepare('SELECT 1 FROM usuario_modulos um JOIN usuario_tabla_permisos p ON p.user_id=um.user_id JOIN modulo_tablas mt ON mt.modulo_id=um.modulo_id AND mt.tabla_id=p.tabla_id WHERE um.user_id=:u AND um.modulo_id=:m AND um.activo=TRUE AND p.puede_leer=TRUE AND p.puede_eliminar=TRUE AND p.tabla_id=:t');
        $perm->execute(['u'=>$uid,'m'=>$mid,'t'=>$tid]);
        if (!$perm->fetchColumn()) { http_response_code(403); exit('No tienes permiso para eliminar.'); }
    }
    $sql='`'.str_replace('`','``',$tabla).'`';
    $pk=$conn->query("SHOW KEYS FROM $sql WHERE Key_name='PRIMARY'")->fetchAll();
    usort($pk,static fn($a,$b)=>(int)$a['Seq_in_index']<=>(int)$b['Seq_in_index']);
    $fields=array_column($pk,'Column_name');
    if (!$fields || array_diff($fields,array_keys($clave)) || array_diff(array_keys($clave),$fields)) { http_response_code(400); exit('Clave de registro no válida.'); }
    $where=[];$params=[];
    foreach($fields as $i=>$field){$where[]='`'.str_replace('`','``',$field).'`=:k'.$i;$params['k'.$i]=$clave[$field];}
    $stmt=$conn->prepare('DELETE FROM '.$sql.' WHERE '.implode(' AND ',$where).' LIMIT 1');$stmt->execute($params);
    if (!$stmt->rowCount()) { http_response_code(404); exit('El registro ya no existe.'); }
    $_SESSION['flash_autorizaciones']='Registro eliminado.';
    header('Location: index.php?seccion=tabla&tabla='.rawurlencode($tabla),true,303);
} catch (Throwable $e) { error_log('Error al eliminar registro Setting: '.$e->getMessage()); http_response_code(400); echo 'No se pudo eliminar el registro; puede tener datos relacionados.'; }
