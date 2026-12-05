<?php
require_once __DIR__.'/../controladores/flujo.php';
$flujoUser=(int)$panelUser['id'];
$flujoIds=implode(',',array_map('intval',$empresaIds));
$flujoTrabajos=[];
if ($flujoIds!=='') {
    $filtroFlujoMantenimiento=!empty($seguimientoSoloMantenimiento)?" AND (t.service_plan_id IS NOT NULL OR t.maintenance_type='corrective')":'';
    $qFlujo=$conn->query('SELECT t.id FROM tasks t LEFT JOIN task_boards b ON b.id=t.board_id WHERE b.empresa_id IN ('.$flujoIds.')'.$filtroFlujoMantenimiento.' ORDER BY t.archived_at IS NOT NULL,t.due_at,t.id LIMIT 250');
    foreach ($qFlujo->fetchAll(PDO::FETCH_COLUMN) as $idFlujo) {
        $filaFlujo=flujoTarea($conn,(int)$idFlujo);
        if ($filaFlujo && flujoPuedeLeer($conn,$filaFlujo,$flujoUser,$panelEsAdministrador)) $flujoTrabajos[(int)$idFlujo]=$filaFlujo;
    }
}
$flujoSeleccionado=filter_var($seguimientoId??($_GET['work_task']??($_SESSION['workflow_task']??0)),FILTER_VALIDATE_INT);
if (($seguimientoModo??'')!=='tarea') unset($_SESSION['workflow_task']);
$flujoTrabajo=$flujoTrabajos[(int)$flujoSeleccionado]??null;
if (!$flujoTrabajo && $flujoSeleccionado) {
    $candidatoFlujo=flujoTarea($conn,(int)$flujoSeleccionado);
    if ($candidatoFlujo && flujoPuedeLeer($conn,$candidatoFlujo,$flujoUser,$panelEsAdministrador) && (empty($seguimientoSoloMantenimiento)||flujoMantenimiento($candidatoFlujo))) $flujoTrabajo=$candidatoFlujo;
}
$flujoInforme=null; $flujoEventos=[]; $flujoDeps=[];
if ($flujoTrabajo) {
    $q=$conn->prepare('SELECT * FROM task_execution_reports WHERE task_id=?'); $q->execute([$flujoTrabajo['id']]); $flujoInforme=$q->fetch()?:[];
    $q=$conn->prepare('SELECT h.*,u.name,u.surnames FROM task_operation_history h LEFT JOIN users u ON u.id=h.changed_by WHERE h.task_id=? ORDER BY h.id DESC LIMIT 100'); $q->execute([$flujoTrabajo['id']]); $flujoEventos=$q->fetchAll();
    $q=$conn->prepare('SELECT dep.depends_on_id,t.title,t.end_task FROM task_dependencies dep INNER JOIN tasks t ON t.id=dep.depends_on_id WHERE dep.task_id=?'); $q->execute([$flujoTrabajo['id']]); $flujoDeps=$q->fetchAll();
    foreach ($flujoDeps as &$depVisible) {
        $taskDep=flujoTarea($conn,(int)$depVisible['depends_on_id']);
        if (!$taskDep || !flujoPuedeLeer($conn,$taskDep,$flujoUser,$panelEsAdministrador)) $depVisible['title']='Trabajo de otro ámbito; consultar al responsable';
    }
    unset($depVisible);
}
$flujoHidden=static function(string $action,int $id) use ($esc,$taskVista,$seguimientoModo): void { ?>
    <input type="hidden" name="csrf_token" value="<?= $esc($_SESSION['csrf_token']) ?>"><input type="hidden" name="accion" value="<?= $esc($action) ?>"><input type="hidden" name="task_id" value="<?= $id ?>"><input type="hidden" name="return_view" value="<?= $esc($taskVista) ?>">
    <?php if ($seguimientoModo==='tarea'): ?><input type="hidden" name="return_task_modal" value="1"><?php endif; ?>
<?php };
?>
