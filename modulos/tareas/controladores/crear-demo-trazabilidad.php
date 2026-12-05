<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__,3).'/general/bdd/conexion.php';
require __DIR__.'/flujo.php';
$conn->beginTransaction();
try {
 $q=$conn->prepare('SELECT id FROM empresas WHERE nombre=?'); $q->execute(['DEMO · Trazabilidad y responsables']); $company=(int)$q->fetchColumn();
 if ($company) { $conn->rollBack(); echo "La demostración ya existe; se conserva su estado.\n"; exit; }
 $conn->prepare('INSERT INTO empresas(nombre) VALUES(?)')->execute(['DEMO · Trazabilidad y responsables']); $company=(int)$conn->lastInsertId();
 $module=(int)$conn->query("SELECT id FROM modulos WHERE codigo='task'")->fetchColumn();
 $departments=[]; foreach (['Activos y Mantenimiento','Proyectos'] as $name) { $conn->prepare('INSERT INTO departamentos(empresa_id,nombre) VALUES(?,?)')->execute([$company,$name]); $departments[]=(int)$conn->lastInsertId(); }
 $users=[]; $access=[];
 foreach (['Resp. Mant.','Técnico Uno','Técnico Dos','Resp. Proyectos','Proyecto Uno','Proyecto Dos'] as $i=>$name) {
  $email='demo.flujo.'.($i+1).'@icare.test'; $password=bin2hex(random_bytes(10)).'Aa!';
  $q=$conn->prepare('INSERT INTO users(name,surnames,email,password,id_role) VALUES(?,?,?,?,1)'); $q->execute([$name,'DEMO TRAZABILIDAD',$email,password_hash($password,PASSWORD_DEFAULT)]); $id=(int)$conn->lastInsertId(); $users[]=$id;
  $dept=$departments[$i<3?0:1];
  $conn->prepare('INSERT INTO usuario_empresa(user_id,empresa_id,rol,departamento_id) VALUES(?,?,?,?)')->execute([$id,$company,'usuario',$dept]);
  $conn->prepare('INSERT INTO usuario_modulos(user_id,modulo_id,rol) VALUES(?,?,?)')->execute([$id,$module,in_array($i,[0,3])?'gestor':'editor']);
  $access[]="$name | $email | $password";
 }
 foreach ([0,1] as $i) $conn->prepare('UPDATE departamentos SET responsible_user_id=? WHERE id=?')->execute([$users[$i?3:0],$departments[$i]]);
 $boards=[]; $lists=[];
 foreach (['DEMO · Mantenimiento','DEMO · Proyectos'] as $i=>$name) {
  $owner=$users[$i?3:0]; $conn->prepare('INSERT INTO task_boards(empresa_id,departamento_id,nombre,created_by) VALUES(?,?,?,?)')->execute([$company,$departments[$i],$name,$owner]); $b=(int)$conn->lastInsertId(); $boards[]=$b;
  foreach (['Idea','Plan','Pendiente','En curso','Hecho'] as $p=>$label) { $conn->prepare('INSERT INTO task_lists(board_id,nombre,position) VALUES(?,?,?)')->execute([$b,$label,$p]); $lists[$i][$label]=(int)$conn->lastInsertId(); }
  foreach ($users as $j=>$id) if (($i===0 && $j<3)||($i===1 && $j>=3)) $conn->prepare('INSERT INTO task_board_members(board_id,user_id,access_level) VALUES(?,?,?)')->execute([$b,$id,in_array($j,[0,3])?'gestor':'editor']);
 }
 $assets=[]; foreach (['DEMO-ACT-001 · Línea de envasado','DEMO-ACT-002 · Llenadora','DEMO-ACT-003 · Etiquetadora'] as $i=>$name) {
  $code=explode(' · ',$name)[0]; $conn->prepare('INSERT INTO assets(empresa_id,departamento_id,parent_asset_id,code,name,asset_type,created_by) VALUES(?,?,?,?,?,?,?)')->execute([$company,$departments[0],$i?$assets[0]:null,$code,explode(' · ',$name)[1],$i?'máquina':'línea',$users[0]]); $assets[]=(int)$conn->lastInsertId();
 }
 $today=new DateTimeImmutable('today',new DateTimeZone('Europe/Madrid'));
 $date=static fn(int $days):string=>$today->modify(($days>=0?'+':'').$days.' days')->format('Y-m-d');
 $services=[]; foreach (['DEMO-SRV-001 · Inspección mensual','DEMO-SRV-002 · Calibración externa'] as $i=>$title) {
  $conn->prepare('INSERT INTO service_plans(asset_id,board_id,title,frequency_value,frequency_unit,next_due_at,execution_type,provider_name,assigned_user_id,priority,created_by) VALUES(?,?,?,1,?,?,?,?,?,?,?)')->execute([$assets[$i+1],$boards[0],$title,'months',$date(5),$i?'external':'internal',$i?'DEMO Calibraciones SL':null,$users[$i+1],$i?'high':'medium',$users[0]]); $services[]=(int)$conn->lastInsertId();
 }
 $projects=[]; foreach (['DEMO-PY-001 · Mejorar fiabilidad','DEMO-PY-002 · Puesta a punto','DEMO-PY-003 · Lanzamiento compartido'] as $i=>$title) {
  $conn->prepare('INSERT INTO projects(code,empresa_id,departamento_id,parent_project_id,title,responsible_user_id,start_at,due_at,created_by) VALUES(?,?,?,?,?,?,?,?,?)')->execute([explode(' · ',$title)[0],$company,$departments[1],$i===1?$projects[0]:null,$title,$users[3],$date(-20),$date(30),$users[3]]); $projects[]=(int)$conn->lastInsertId();
 }
 $tasks=[];
 $cases=[['DEMO-TAR-001 · Definir alcance',1,'En curso',4,'medium',null,null,'standard','open'],['DEMO-TAR-002 · Entrega compartida',1,'Hecho',5,'high',null,null,'standard','done'],['DEMO-COR-001 · Reparar fuga',0,'Pendiente',1,'high',1,null,'corrective','open'],['DEMO-COR-002 · Vibración revisada',0,'Hecho',2,'high',2,null,'corrective','submitted'],['DEMO-SRV-001 · Inspección realizada',0,'Hecho',1,'medium',1,0,'standard','validated'],['DEMO-COR-003 · Ajuste devuelto',0,'En curso',2,'medium',2,null,'corrective','returned'],['DEMO-SRV-002 · Calibrar sensor',0,'Plan',2,'high',2,1,'standard','open'],['DEMO-COR-004 · Junta archivada',0,'Hecho',1,'low',1,null,'corrective','archived']];
 foreach ($cases as $i=>[$title,$bi,$list,$assignee,$priority,$assetIndex,$serviceIndex,$type,$stage]) {
  $completed=in_array($stage,['done','submitted','validated','archived']);
  $conn->prepare('INSERT INTO tasks(title,description,user_id,created_by,assigned_user_id,board_id,list_id,start_at,due_at,end_task,completed_at,priority,asset_id,service_plan_id,maintenance_type,validated_at,validated_by,archived_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$title,'Caso DEMO de trazabilidad: '.$stage,$users[$assignee],$users[$bi?3:0],$users[$assignee],$boards[$bi],$lists[$bi][$list],$date(-10),$date($i%2?-2:5).' 23:59:59',$completed?1:0,$completed?$date(-1).' 12:00:00':null,$priority,$assetIndex!==null?$assets[$assetIndex]:null,$serviceIndex!==null?$services[$serviceIndex]:null,$type,in_array($stage,['validated','archived'])?$date(0).' 09:00:00':null,in_array($stage,['validated','archived'])?$users[0]:null,$stage==='archived'?$date(0).' 10:00:00':null]);
  $id=(int)$conn->lastInsertId(); $tasks[]=$id;
  flujoHistorial($conn,$id,$users[$bi?3:0],'Creación DEMO','Escenario '.$stage.' · activo/proyecto y ejecutor identificables por código.');
  if ($serviceIndex!==null) $conn->prepare('INSERT INTO service_plan_occurrences(service_plan_id,scheduled_for,task_id) VALUES(?,?,?)')->execute([$services[$serviceIndex],$date(5),$id]);
  if (in_array($stage,['submitted','validated','returned','archived'])) {
   $state=['submitted'=>'submitted','validated'=>'validated','returned'=>'returned','archived'=>'validated'][$stage];
   $conn->prepare('INSERT INTO task_execution_reports(task_id,performed_at,performed_by,result,work_done,labor_minutes,downtime_minutes,cost,parts,review_state,review_note) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$id,$date(-1),$users[$assignee],'resolved','DEMO · Revisado y probado en vacío; se registran evidencias de la intervención.',45,20,75,'DEMO · Junta y lubricante',$state,$stage==='returned'?'Falta comprobar funcionamiento con carga.':'Caso de prueba '.$stage]);
   flujoHistorial($conn,$id,$users[0],'Revisión DEMO',$state);
  }
 }
 foreach ([[0,0],[0,1],[1,1],[1,3],[2,1]] as [$p,$t]) $conn->prepare('INSERT INTO project_tasks(project_id,task_id,created_by) VALUES(?,?,?)')->execute([$projects[$p],$tasks[$t],$users[3]]);
 $conn->prepare('INSERT INTO task_dependencies(task_id,depends_on_id,created_by) VALUES(?,?,?)')->execute([$tasks[0],$tasks[2],$users[3]]);
 $conn->commit();
 file_put_contents(dirname(__DIR__,3).'/.local-backups/demo-accesos.txt',implode(PHP_EOL,$access));
 echo "Empresa DEMO creada: $company. 6 usuarios, 2 departamentos, 3 activos, 2 servicios, 3 proyectos y 8 tareas. Accesos en .local-backups/demo-accesos.txt\n";
} catch (Throwable $e) { if ($conn->inTransaction()) $conn->rollBack(); throw $e; }
