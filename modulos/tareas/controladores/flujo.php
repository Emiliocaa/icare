<?php
date_default_timezone_set('Europe/Madrid');
/** Reglas compartidas de ejecución y revisión. */
function flujoResponsable(PDO $db, int $user, int $company, ?int $department, bool $admin): bool {
    if ($admin) return true;
    if (!$department) return false;
    $q = $db->prepare('SELECT 1 FROM departamentos d INNER JOIN users u ON u.id=d.responsible_user_id AND u.activo=1 INNER JOIN usuario_empresa ue ON ue.user_id=u.id AND ue.empresa_id=d.empresa_id WHERE d.id=? AND d.empresa_id=? AND d.activo=1 AND d.responsible_user_id=?');
    $q->execute([$department,$company,$user]);
    return (bool)$q->fetchColumn();
}
function flujoTarea(PDO $db, int $id): ?array {
    $q=$db->prepare('SELECT t.*, COALESCE(a.empresa_id,b.empresa_id) AS empresa_id, COALESCE(a.departamento_id,b.departamento_id) AS departamento_id, l.nombre AS list_name FROM tasks t LEFT JOIN task_boards b ON b.id=t.board_id LEFT JOIN assets a ON a.id=t.asset_id LEFT JOIN service_plans sp ON sp.id=t.service_plan_id LEFT JOIN assets sa ON sa.id=sp.asset_id LEFT JOIN task_lists l ON l.id=t.list_id WHERE t.id=?');
    $q->execute([$id]); $t=$q->fetch();
    if (!$t) return null;
    // Los servicios generados antiguos pueden no tener asset_id.
    if ($t['service_plan_id'] && !$t['asset_id']) {
        $q=$db->prepare('SELECT a.empresa_id,a.departamento_id,a.id FROM service_plans sp INNER JOIN assets a ON a.id=sp.asset_id WHERE sp.id=?');
        $q->execute([$t['service_plan_id']]); $a=$q->fetch();
        if ($a) { $t['empresa_id']=$a['empresa_id']; $t['departamento_id']=$a['departamento_id']; $t['asset_id']=$a['id']; }
    }
    return $t;
}
function flujoHecha(array $t): bool {
    return !empty($t['completed_at']) || !empty($t['end_task']) || in_array(mb_strtolower(trim($t['list_name']??'')),['hecho','hecha','done','completado','completada','finalizado','finalizada'],true);
}
function flujoMantenimiento(array $t): bool {
    return !empty($t['service_plan_id']) || ($t['maintenance_type']??'')==='corrective';
}
function flujoPuedeLeer(PDO $db,array $t,int $user,bool $admin): bool {
    if ($admin) return true;
    if (empty($t['empresa_id']) && empty($t['board_id'])) return (int)$t['assigned_user_id']===$user || (int)$t['user_id']===$user;
    $q=$db->prepare('SELECT 1 FROM usuario_empresa WHERE user_id=? AND empresa_id=?');
    $q->execute([$user,$t['empresa_id']]); if (!$q->fetchColumn()) return false;
    if ((int)$t['assigned_user_id']===$user || flujoResponsable($db,$user,(int)$t['empresa_id'],(int)$t['departamento_id'],false)) return true;
    $q=$db->prepare('SELECT 1 FROM task_shared_users WHERE task_id=? AND user_id=? UNION SELECT 1 FROM task_board_members WHERE board_id=? AND user_id=? UNION SELECT 1 FROM usuario_empresa ue INNER JOIN task_boards b ON b.empresa_id=ue.empresa_id AND b.departamento_id=ue.departamento_id WHERE ue.user_id=? AND b.id=?');
    $q->execute([$t['id'],$user,$t['board_id'],$user,$user,$t['board_id']]); return (bool)$q->fetchColumn();
}
function flujoPuedeEjecutar(PDO $db,array $t,int $user,bool $admin): bool {
    return $admin || (flujoPuedeLeer($db,$t,$user,false) && ((int)$t['assigned_user_id']===$user || flujoResponsable($db,$user,(int)$t['empresa_id'],(int)$t['departamento_id'],false)));
}
function flujoHistorial(PDO $db,int $task,int $user,string $event,string $detail): void {
    $q=$db->prepare('INSERT INTO task_operation_history(task_id,changed_by,event,detail) VALUES(?,?,?,?)');
    $q->execute([$task,$user,$event,$detail]);
}
function flujoSinBloqueos(PDO $db,int $task): bool {
    $q=$db->prepare('SELECT COUNT(*) FROM task_dependencies dep INNER JOIN tasks t ON t.id=dep.depends_on_id WHERE dep.task_id=? AND t.completed_at IS NULL AND t.end_task=0');
    $q->execute([$task]); return (int)$q->fetchColumn()===0;
}
function flujoPuedeArchivar(PDO $db,array $t,int $user,bool $admin): bool {
    return flujoHecha($t) && flujoResponsable($db,$user,(int)$t['empresa_id'],(int)$t['departamento_id'],$admin) && (!flujoMantenimiento($t) || !empty($t['validated_at']));
}
