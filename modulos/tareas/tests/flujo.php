<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__,3).'/general/bdd/conexion.php';
require __DIR__.'/../controladores/flujo.php';
$check=static function(bool $ok,string $label): void { if (!$ok) throw new RuntimeException($label); echo "OK: $label\n"; };
$users=$conn->query("SELECT id,email FROM users WHERE email LIKE 'demo.flujo.%@icare.test' ORDER BY email")->fetchAll();
$check(count($users)===6,'Seis cuentas DEMO independientes');
$q=$conn->query("SELECT t.id FROM tasks t INNER JOIN task_boards b ON b.id=t.board_id INNER JOIN empresas e ON e.id=b.empresa_id WHERE e.nombre='DEMO · Trazabilidad y responsables'");
$tasks=[]; foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) { $t=flujoTarea($conn,(int)$id); $tasks[explode(' · ',$t['title'])[0]]=$t; }
$t=$tasks['DEMO-COR-002'];
$check(flujoPuedeEjecutar($conn,$t,(int)$users[2]['id'],false),'Ejecutor puede registrar la intervención asignada');
$check(!flujoPuedeArchivar($conn,$t,(int)$users[2]['id'],false),'Ejecutor no puede archivar');
$check(flujoResponsable($conn,(int)$users[0]['id'],(int)$t['empresa_id'],(int)$t['departamento_id'],false),'Responsable de Mantenimiento puede revisar');
$check(!flujoResponsable($conn,(int)$users[3]['id'],(int)$t['empresa_id'],(int)$t['departamento_id'],false),'Responsable de Proyectos no valida Mantenimiento');
$check(!flujoPuedeArchivar($conn,$t,(int)$users[0]['id'],false),'Informe enviado aún no se puede archivar');
$check(flujoPuedeArchivar($conn,$tasks['DEMO-SRV-001'],(int)$users[0]['id'],false),'Servicio validado se puede archivar por su responsable');
$check(!flujoSinBloqueos($conn,(int)$tasks['DEMO-TAR-001']['id']),'Dependencia abierta bloquea la tarea');
$check(!flujoPuedeLeer($conn,$t,(int)$users[4]['id'],false),'Usuario de Proyectos no obtiene acceso a mantenimiento');
$q=$conn->prepare('SELECT COUNT(*) FROM project_tasks WHERE task_id=?'); $q->execute([$tasks['DEMO-TAR-002']['id']]);
$check((int)$q->fetchColumn()===3,'Tarea compartida conserva tres vínculos');
$conn->beginTransaction();
try {
 $conn->exec('SET @icare_actor='.(int)$users[0]['id']);
 $q=$conn->prepare('UPDATE tasks SET title=CONCAT(title,?) WHERE id=?'); $q->execute([' [prueba]',$t['id']]);
 $q=$conn->prepare("SELECT COUNT(*) FROM task_operation_history WHERE task_id=? AND event='Cambio de tarea' AND changed_by=?"); $q->execute([$t['id'],$users[0]['id']]);
 $check((int)$q->fetchColumn()>0,'Cambio auditado con usuario');
} finally { $conn->rollBack(); }
echo "Pruebas finalizadas sin alterar los casos DEMO.\n";
