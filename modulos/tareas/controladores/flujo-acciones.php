<?php
// Incluido dentro del try del endpoint, después de autenticar y validar CSRF.
if (in_array($accion,['guardar_informe','validar_informe','devolver_informe','comentar_trabajo','dependencia_trabajo','terminar_trabajo','configurar_recurrencia','adjuntar_evidencia','crear_seguimiento','guardar_contexto_trabajo','crear_plantilla_pasos','aplicar_plantilla_pasos'],true)) {
    if ($accion==='configurar_recurrencia') {
        $q=$conn->prepare('SELECT sp.*,a.empresa_id,a.departamento_id FROM service_plans sp INNER JOIN assets a ON a.id=sp.asset_id WHERE sp.id=?');
        $q->execute([$int('service_plan_id')]); $sp=$q->fetch();
        if (!$sp || !flujoResponsable($conn,$usuarioId,(int)$sp['empresa_id'],(int)$sp['departamento_id'],$esAdmin)) throw new RuntimeException('Solo el responsable del departamento puede configurar el servicio.');
        $basis=$_POST['recurrence_basis']??'';
        if (!in_array($basis,['scheduled','completed'],true)) throw new RuntimeException('Selecciona el criterio de recurrencia.');
        $template=$int('template_id');
        if ($template) {
            $q=$conn->prepare('SELECT 1 FROM task_step_templates WHERE id=? AND empresa_id=? AND departamento_id=?'); $q->execute([$template,$sp['empresa_id'],$sp['departamento_id']]);
            if (!$q->fetchColumn()) throw new RuntimeException('Selecciona una plantilla del departamento del activo.');
        }
        $q=$conn->prepare('UPDATE service_plans SET recurrence_basis=?,checklist_template_id=? WHERE id=?'); $q->execute([$basis,$template?:null,$sp['id']]);
        $_SESSION['task_flash']='Criterio de recurrencia guardado.';
        if ($jsonRequest) $responderJson(200,['success'=>true,'message'=>$_SESSION['task_flash']]);
        $redirigir();
    }
    $t=flujoTarea($conn,$int('task_id'));
    if (!$t || !flujoPuedeLeer($conn,$t,$usuarioId,$esAdmin)) throw new RuntimeException('No tienes acceso a este trabajo.');
    $revisor=flujoResponsable($conn,$usuarioId,(int)$t['empresa_id'],(int)$t['departamento_id'],$esAdmin);
    $ejecutor=flujoPuedeEjecutar($conn,$t,$usuarioId,$esAdmin);
    if (!empty($t['archived_at'])) throw new RuntimeException('El trabajo está archivado y su historial es de consulta.');
    $conn->beginTransaction();
    $q=$conn->prepare('SELECT id FROM tasks WHERE id=? FOR UPDATE'); $q->execute([$t['id']]);
    $t=flujoTarea($conn,(int)$t['id']);
    if ($t['archived_at']) throw new RuntimeException('El trabajo ya está archivado.');
    if ($accion==='guardar_contexto_trabajo') {
        if (!$ejecutor || $t['validated_at']) throw new RuntimeException('No puedes modificar la planificación de este trabajo.');
        $reason=trim((string)($_POST['blocked_reason']??'')); $effort=trim((string)($_POST['effort_hours']??''));
        if (mb_strlen($reason)>500 || ($effort!=='' && (!is_numeric($effort) || (float)$effort<0 || (float)$effort>99999999))) throw new RuntimeException('Revisa el bloqueo y las horas previstas.');
        $q=$conn->prepare('UPDATE tasks SET blocked_reason=?,effort_hours=? WHERE id=?'); $q->execute([$reason?:null,$effort===''?null:$effort,$t['id']]);
        flujoHistorial($conn,(int)$t['id'],$usuarioId,'Planificación','Bloqueo: '.$reason.' · Horas previstas: '.$effort);
    } elseif (in_array($accion,['crear_plantilla_pasos','aplicar_plantilla_pasos'],true)) {
        if (!$revisor || !$t['departamento_id'] || $t['validated_at']) throw new RuntimeException('Solo el responsable puede administrar las plantillas de su departamento.');
        if ($accion==='crear_plantilla_pasos') {
            $title=trim((string)($_POST['template_title']??'')); $steps=array_values(array_filter(array_map('trim',preg_split('/\R/u',(string)($_POST['template_steps']??'')))));
            if ($title==='' || mb_strlen($title)>120 || count($steps)<1 || count($steps)>50) throw new RuntimeException('Indica un título y entre 1 y 50 pasos, uno por línea.');
            foreach ($steps as $step) if (mb_strlen($step)>120) throw new RuntimeException('Cada paso admite hasta 120 caracteres.');
            $q=$conn->prepare('INSERT INTO task_step_templates(empresa_id,departamento_id,title,steps_json,created_by) VALUES(?,?,?,?,?)'); $q->execute([$t['empresa_id'],$t['departamento_id'],$title,json_encode($steps,JSON_UNESCAPED_UNICODE),$usuarioId]);
            flujoHistorial($conn,(int)$t['id'],$usuarioId,'Plantilla creada',$title);
        } else {
            $q=$conn->prepare('SELECT * FROM task_step_templates WHERE id=? AND empresa_id=? AND departamento_id=?'); $q->execute([$int('template_id'),$t['empresa_id'],$t['departamento_id']]); $template=$q->fetch();
            if (!$template || flujoHecha($t)) throw new RuntimeException('Selecciona una plantilla del departamento y una tarea abierta.');
            $q=$conn->prepare('SELECT COUNT(*) FROM task_checklist_items WHERE task_id=? AND completado=1'); $q->execute([$t['id']]); if ($q->fetchColumn()>0) throw new RuntimeException('No se sustituyen pasos que ya tienen progreso.');
            $q=$conn->prepare('DELETE FROM task_checklist_items WHERE task_id=?'); $q->execute([$t['id']]);
            $q=$conn->prepare('INSERT INTO task_checklist_items(task_id,nombre,position,es_fijo) VALUES(?,?,?,0)');
            foreach (json_decode($template['steps_json'],true,512,JSON_THROW_ON_ERROR) as $pos=>$step) $q->execute([$t['id'],$step,$pos]);
            flujoHistorial($conn,(int)$t['id'],$usuarioId,'Plantilla aplicada',$template['title']);
        }
    } elseif ($accion==='adjuntar_evidencia') {
        if (!$ejecutor || $t['validated_at']) throw new RuntimeException('Solo el ejecutor puede adjuntar evidencias antes de la validación.');
        $file=$_FILES['evidence']??null;
        if (!$file || $file['error']!==UPLOAD_ERR_OK || $file['size']>5*1024*1024 || !is_uploaded_file($file['tmp_name'])) throw new RuntimeException('Selecciona un archivo de hasta 5 MB.');
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime,['image/jpeg','image/png','application/pdf','text/plain'],true)) throw new RuntimeException('Se admiten imágenes JPG/PNG, PDF y texto.');
        $name=mb_substr(basename(str_replace('\\','/',$file['name'])),0,180);
        $stored=bin2hex(random_bytes(32)); $dir=dirname(__DIR__,3).'/storage/private/evidence';
        if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new RuntimeException('No se pudo preparar el archivo.');
        $q=$conn->prepare('INSERT INTO task_evidence(task_id,original_name,stored_name,mime_type,uploaded_by) VALUES(?,?,?,?,?)'); $q->execute([$t['id'],$name,$stored,$mime,$usuarioId]);
        if (!move_uploaded_file($file['tmp_name'],$dir.'/'.$stored)) throw new RuntimeException('No se pudo guardar la evidencia.');
        flujoHistorial($conn,(int)$t['id'],$usuarioId,'Evidencia adjunta',$name);
    } elseif ($accion==='crear_seguimiento') {
        if (!$ejecutor) throw new RuntimeException('Solo el ejecutor o el responsable puede crear seguimiento.');
        $title=trim((string)($_POST['follow_up_title']??''));
        if ($title==='' || mb_strlen($title)>100) throw new RuntimeException('Indica un título de hasta 100 caracteres.');
        $due=(string)($_POST['follow_up_due']??''); if (!$fechaLimiteValida($due)) throw new RuntimeException('Indica la fecha límite del seguimiento.');
        $q=$conn->prepare("SELECT id FROM task_lists WHERE board_id=? AND LOWER(TRIM(nombre))='pendiente' LIMIT 1"); $q->execute([$t['board_id']]); $list=$q->fetchColumn();
        if (!$list) throw new RuntimeException('La pizarra necesita una columna Pendiente.');
        $q=$conn->prepare('INSERT INTO tasks(title,description,user_id,created_by,assigned_user_id,board_id,list_id,start_at,due_at,priority,asset_id,maintenance_type) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$title,'Seguimiento de intervención #'.$t['id'],$t['assigned_user_id']?:$usuarioId,$usuarioId,$t['assigned_user_id'],$t['board_id'],$list,date('Y-m-d'),$due.' 23:59:59',$t['priority'],$t['asset_id'],flujoMantenimiento($t)?'corrective':$t['maintenance_type']]); $new=(int)$conn->lastInsertId();
        flujoHistorial($conn,(int)$t['id'],$usuarioId,'Seguimiento creado','Nuevo trabajo #'.$new);
        flujoHistorial($conn,$new,$usuarioId,'Origen','Creado desde trabajo #'.$t['id']);
    } elseif ($accion==='comentar_trabajo') {
        if (!$ejecutor) throw new RuntimeException('Este trabajo está compartido contigo en solo lectura.');
        $comment=trim((string)($_POST['comment']??''));
        if ($comment==='' || mb_strlen($comment)>4000) throw new RuntimeException('Escribe un comentario de hasta 4000 caracteres.');
        flujoHistorial($conn,(int)$t['id'],$usuarioId,'Comentario',$comment);
    } elseif ($accion==='dependencia_trabajo') {
        if (!$revisor) throw new RuntimeException('Solo el responsable puede cambiar dependencias.');
        $other=flujoTarea($conn,$int('depends_on_id'));
        if (!$other || (int)$other['empresa_id']!==(int)$t['empresa_id'] || !flujoPuedeLeer($conn,$other,$usuarioId,$esAdmin) || $other['id']===$t['id']) throw new RuntimeException('Selecciona otra tarea accesible de la misma empresa.');
        if (($_POST['operation']??'')==='remove') {
            $q=$conn->prepare('DELETE FROM task_dependencies WHERE task_id=? AND depends_on_id=?'); $q->execute([$t['id'],$other['id']]);
        } else {
            // Serializa cambios del grafo por empresa para evitar ciclos concurrentes.
            $q=$conn->prepare('SELECT id FROM empresas WHERE id=? FOR UPDATE'); $q->execute([$t['empresa_id']]);
            $pending=[(int)$other['id']]; $seen=[];
            while ($pending) { $id=array_pop($pending); if ($id===(int)$t['id']) throw new RuntimeException('La dependencia crearía un ciclo.'); if (isset($seen[$id])) continue; $seen[$id]=true; $q=$conn->prepare('SELECT depends_on_id FROM task_dependencies WHERE task_id=?'); $q->execute([$id]); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $next) $pending[]=(int)$next; }
            $q=$conn->prepare('INSERT IGNORE INTO task_dependencies(task_id,depends_on_id,created_by) VALUES(?,?,?)'); $q->execute([$t['id'],$other['id'],$usuarioId]);
        }
        flujoHistorial($conn,(int)$t['id'],$usuarioId,'Dependencia',($_POST['operation']??'')==='remove'?'Retirada dependencia #'.$other['id']:'Depende de #'.$other['id']);
    } elseif ($accion==='guardar_informe') {
        if (!$ejecutor || !flujoMantenimiento($t)) throw new RuntimeException('Solo el ejecutor o el responsable puede registrar esta intervención.');
        if ($t['validated_at']) throw new RuntimeException('Devuelve primero el informe validado antes de editarlo.');
        $date=(string)($_POST['performed_at']??''); $work=trim((string)($_POST['work_done']??'')); $result=$_POST['result']??'';
        if (!$fechaLimiteValida($date) || $date>date('Y-m-d') || $work==='' || mb_strlen($work)>10000 || !in_array($result,['resolved','partial','follow_up'],true)) throw new RuntimeException('Revisa la fecha, el resultado y el trabajo realizado.');
        $labor=filter_var($_POST['labor_minutes']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);
        $down=filter_var($_POST['downtime_minutes']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);
        $cost=filter_var(str_replace(',','.',(string)($_POST['cost']??'0')),FILTER_VALIDATE_FLOAT);
        $provider=trim((string)($_POST['provider_name']??'')); $parts=trim((string)($_POST['parts']??''));
        if ($labor===false || $down===false || $cost===false || $cost<0 || $cost>9999999999 || mb_strlen($provider)>180 || mb_strlen($parts)>4000) throw new RuntimeException('Revisa tiempos, coste, proveedor y repuestos.');
        $q=$conn->prepare("INSERT INTO task_execution_reports(task_id,performed_at,performed_by,result,work_done,labor_minutes,downtime_minutes,provider_name,cost,parts,review_state) VALUES(?,?,?,?,?,?,?,?,?,?,'submitted') ON DUPLICATE KEY UPDATE performed_at=VALUES(performed_at),performed_by=VALUES(performed_by),result=VALUES(result),work_done=VALUES(work_done),labor_minutes=VALUES(labor_minutes),downtime_minutes=VALUES(downtime_minutes),provider_name=VALUES(provider_name),cost=VALUES(cost),parts=VALUES(parts),review_state='submitted'");
        $q->execute([$t['id'],$date,$usuarioId,$result,$work,$labor,$down,$provider,$cost,$parts]);
        flujoHistorial($conn,(int)$t['id'],$usuarioId,'Informe enviado',$work);
    } elseif ($accion==='terminar_trabajo') {
        if (!$ejecutor || !flujoSinBloqueos($conn,(int)$t['id']) || trim((string)$t['blocked_reason'])!=='') throw new RuntimeException('No puedes terminar este trabajo: revisa la asignación y sus bloqueos.');
        if (flujoMantenimiento($t)) {
            $q=$conn->prepare("SELECT 1 FROM task_execution_reports WHERE task_id=? AND review_state IN ('submitted','validated')"); $q->execute([$t['id']]);
            if (!$q->fetchColumn()) throw new RuntimeException('Envía primero el informe de intervención.');
        }
        $q=$conn->prepare("SELECT id FROM task_lists WHERE board_id=? AND LOWER(TRIM(nombre)) IN ('hecho','done','completado','completada') ORDER BY position LIMIT 1"); $q->execute([$t['board_id']]); $done=$q->fetchColumn();
        if (!$done) throw new RuntimeException('La pizarra no tiene una columna Hecho.');
        $destino=$done;
        if (flujoMantenimiento($t)) {
            $q=$conn->prepare("SELECT result FROM task_execution_reports WHERE task_id=? AND review_state='submitted'"); $q->execute([$t['id']]); $resultado=$q->fetchColumn();
            if (in_array($resultado,['partial','follow_up'],true)) {
                $q=$conn->prepare("SELECT id FROM task_lists WHERE board_id=? AND LOWER(TRIM(nombre))='seguimiento' ORDER BY position LIMIT 1"); $q->execute([$t['board_id']]); $seguimiento=$q->fetchColumn();
                if (!$seguimiento) throw new RuntimeException('La pizarra no tiene una columna Seguimiento.');
                $destino=$seguimiento;
            }
        }
        $q=$conn->prepare('UPDATE tasks SET list_id=?,end_task=1,completed_at=COALESCE(completed_at,NOW()) WHERE id=?'); $q->execute([$destino,$t['id']]);
        flujoHistorial($conn,(int)$t['id'],$usuarioId,'Hecho','El ejecutor declara terminado el trabajo.');
    } else {
        if (!$revisor || !flujoMantenimiento($t)) throw new RuntimeException('Solo el responsable del departamento puede revisar el informe.');
        $note=trim((string)($_POST['review_note']??''));
        if (mb_strlen($note)>4000) throw new RuntimeException('La revisión admite hasta 4000 caracteres.');
        $q=$conn->prepare('SELECT * FROM task_execution_reports WHERE task_id=? FOR UPDATE'); $q->execute([$t['id']]); $report=$q->fetch();
        if (!$report) throw new RuntimeException('No se ha presentado un informe.');
        if ($accion==='validar_informe') {
            if (!flujoHecha($t) || $report['review_state']!=='submitted' || $report['result']!=='resolved') throw new RuntimeException('Para validar, el trabajo debe estar en Hecho y el informe enviado con resultado resuelto.');
            $q=$conn->prepare('UPDATE tasks SET validated_at=NOW(),archived_at=NOW(),validated_by=? WHERE id=?'); $q->execute([$usuarioId,$t['id']]);
            $state='validated'; $event='Validado';
        } else {
            if ($note==='') throw new RuntimeException('Indica el motivo de devolución.');
            $q=$conn->prepare("SELECT id FROM task_lists WHERE board_id=? AND LOWER(TRIM(nombre)) IN ('en curso','pendiente') ORDER BY position DESC LIMIT 1"); $q->execute([$t['board_id']]); $list=$q->fetchColumn();
            if (!$list) throw new RuntimeException('La pizarra necesita una columna Pendiente o En curso.');
            $q=$conn->prepare('UPDATE tasks SET validated_at=NULL,validated_by=NULL,completed_at=NULL,end_task=0,list_id=? WHERE id=?'); $q->execute([$list,$t['id']]);
            $state='returned'; $event='Devuelto';
        }
        $q=$conn->prepare('UPDATE task_execution_reports SET review_state=?,review_note=? WHERE task_id=?'); $q->execute([$state,$note,$t['id']]);
        flujoHistorial($conn,(int)$t['id'],$usuarioId,$event,$note);
    }
    $conn->commit(); $_SESSION['task_flash']=($accion==='validar_informe') ? 'Intervención validada y archivada.' : 'Operación registrada en el historial.';
    if ($jsonRequest) $responderJson(200,['success'=>true,'message'=>$_SESSION['task_flash']]);
    $_SESSION['workflow_task']=(int)$t['id']; $redirigir((int)$t['board_id']);
}
