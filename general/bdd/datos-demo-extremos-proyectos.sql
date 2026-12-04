-- Datos visuales extremos para probar jerarquía, pesos, estados y cronograma 2026-2027.
-- Requiere que la empresa DEMO y sus pizarras ya existan.
-- Repetible: omite proyectos, tareas y vínculos que ya existen.
USE icare;
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
START TRANSACTION;

SET @visual_empresa = (SELECT id FROM empresas WHERE nombre = 'DEMO Tareas - entorno de prueba' ORDER BY id LIMIT 1);
SET @visual_pizarra = (SELECT id FROM task_boards WHERE empresa_id = @visual_empresa AND nombre = 'DEMO · Producción' ORDER BY id LIMIT 1);
SET @visual_departamento_produccion = (SELECT id FROM departamentos WHERE empresa_id = @visual_empresa AND nombre = 'DEMO Producción' ORDER BY id LIMIT 1);
SET @visual_departamento_oficina = (SELECT id FROM departamentos WHERE empresa_id = @visual_empresa AND nombre = 'DEMO Oficina' ORDER BY id LIMIT 1);
SET @visual_creador = (SELECT u.id FROM users u INNER JOIN `role` r ON r.id_role = u.id_role WHERE u.activo = TRUE AND r.`role` = 'administrador' ORDER BY u.id LIMIT 1);
SET @visual_usuario_1 = (SELECT user_id FROM usuario_empresa WHERE empresa_id = @visual_empresa ORDER BY user_id LIMIT 1 OFFSET 0);
SET @visual_usuario_2 = (SELECT user_id FROM usuario_empresa WHERE empresa_id = @visual_empresa ORDER BY user_id LIMIT 1 OFFSET 1);
SET @visual_usuario_3 = (SELECT user_id FROM usuario_empresa WHERE empresa_id = @visual_empresa ORDER BY user_id LIMIT 1 OFFSET 2);

CREATE TEMPORARY TABLE tmp_visual_projects (
    project_key VARCHAR(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci PRIMARY KEY,
    parent_key VARCHAR(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
    title VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    description VARCHAR(2000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    objective TEXT NULL,
    department_id INT UNSIGNED NULL,
    responsible_id INT UNSIGNED NULL,
    start_at DATE NULL,
    due_at DATE NULL,
    priority ENUM('low','medium','high') NOT NULL,
    color CHAR(7) NOT NULL,
    target_cost DECIMAL(14,2) NULL,
    target_price DECIMAL(14,2) NULL,
    sort_order INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_visual_projects VALUES
('ROOT',NULL,'VISUAL PRUEBA · Cronograma extremo 2026-2027','Proyecto raíz para revisar una escala completa de dos años, importancia, objetivos y tareas compartidas.','Completar el plan anual sin perder de vista entregas vencidas, hitos futuros ni coste objetivo.',@visual_departamento_produccion,@visual_usuario_1,'2026-01-01','2027-12-31','high','#9DB2F3',12500.00,21900.00,0),
('S1','ROOT','VISUAL PRUEBA · Primer semestre 2026','Contenedor con trabajos entre enero y junio.','Reducir retrasos y entregar el primer bloque antes de julio.',@visual_departamento_produccion,@visual_usuario_2,'2026-01-01','2026-06-30','high','#C9D8FA',5000.00,8000.00,0),
('Q1','S1','VISUAL PRUEBA · Hitos enero-marzo','Nivel adicional para comprobar el árbol con tres niveles.','Cerrar los hitos del primer trimestre.',@visual_departamento_produccion,@visual_usuario_1,'2026-01-01','2026-03-31','low','#DCE6FB',1200.00,2500.00,0),
('S2','ROOT','VISUAL PRUEBA · Segundo semestre 2026','Contenedor con tareas repartidas entre julio y diciembre.','Mantener la entrega trimestral y controlar las tareas que vencen al final del año.',@visual_departamento_oficina,@visual_usuario_3,'2026-07-01','2026-12-31','medium','#D8EAD5',4200.00,7500.00,1),
('Y27','ROOT','VISUAL PRUEBA · Horizonte 2027','Contenedor futuro para ampliar el cronograma más allá del año actual.','Preparar las entregas del año siguiente.',@visual_departamento_produccion,@visual_usuario_2,'2027-01-01','2027-12-31','low','#E5DDF5',3000.00,6000.00,2);

-- Raíz y primer nivel.
INSERT INTO projects (empresa_id,departamento_id,parent_project_id,title,description,objective,color,priority,target_cost,target_price,currency,responsible_user_id,start_at,due_at,sort_order,created_by)
SELECT @visual_empresa,p.department_id,NULL,p.title,p.description,p.objective,p.color,p.priority,p.target_cost,p.target_price,'EUR',p.responsible_id,p.start_at,p.due_at,p.sort_order,@visual_creador
FROM tmp_visual_projects p
WHERE p.parent_key IS NULL AND @visual_empresa IS NOT NULL AND @visual_creador IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM projects x WHERE x.empresa_id=@visual_empresa AND x.title COLLATE utf8mb4_unicode_ci=p.title COLLATE utf8mb4_unicode_ci);

INSERT INTO projects (empresa_id,departamento_id,parent_project_id,title,description,objective,color,priority,target_cost,target_price,currency,responsible_user_id,start_at,due_at,sort_order,created_by)
SELECT @visual_empresa,p.department_id,parent.id,p.title,p.description,p.objective,p.color,p.priority,p.target_cost,p.target_price,'EUR',p.responsible_id,p.start_at,p.due_at,p.sort_order,@visual_creador
FROM tmp_visual_projects p
INNER JOIN tmp_visual_projects pp ON pp.project_key=p.parent_key
INNER JOIN projects parent ON parent.empresa_id=@visual_empresa AND parent.title COLLATE utf8mb4_unicode_ci=pp.title COLLATE utf8mb4_unicode_ci
WHERE p.parent_key='ROOT' AND @visual_creador IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM projects x WHERE x.empresa_id=@visual_empresa AND x.title COLLATE utf8mb4_unicode_ci=p.title COLLATE utf8mb4_unicode_ci);

-- Segundo nivel bajo el proyecto del primer semestre.
INSERT INTO projects (empresa_id,departamento_id,parent_project_id,title,description,objective,color,priority,target_cost,target_price,currency,responsible_user_id,start_at,due_at,sort_order,created_by)
SELECT @visual_empresa,p.department_id,parent.id,p.title,p.description,p.objective,p.color,p.priority,p.target_cost,p.target_price,'EUR',p.responsible_id,p.start_at,p.due_at,p.sort_order,@visual_creador
FROM tmp_visual_projects p
INNER JOIN tmp_visual_projects pp ON pp.project_key=p.parent_key
INNER JOIN projects parent ON parent.empresa_id=@visual_empresa AND parent.title COLLATE utf8mb4_unicode_ci=pp.title COLLATE utf8mb4_unicode_ci
WHERE p.project_key='Q1' AND @visual_creador IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM projects x WHERE x.empresa_id=@visual_empresa AND x.title COLLATE utf8mb4_unicode_ci=p.title COLLATE utf8mb4_unicode_ci);

UPDATE projects SET code=CONCAT('PY',LPAD(id,3,'0')) WHERE code IS NULL OR code='';

CREATE TEMPORARY TABLE tmp_visual_tasks (
    task_key VARCHAR(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci PRIMARY KEY,
    title VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    description VARCHAR(1000) NOT NULL,
    list_name VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    start_at DATE NULL,
    due_at DATE NOT NULL,
    completed_at DATETIME NULL,
    priority ENUM('low','medium','high') NOT NULL,
    responsible_id INT UNSIGNED NULL,
    sort_slot INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_visual_tasks VALUES
('JAN','VISUAL PRUEBA · Enero · Hito vencido','Fecha de inicio de año, prioridad alta y vencimiento ya superado.','Pendiente','2026-01-01','2026-01-09',NULL,'high',@visual_usuario_1,1),
('FEB','VISUAL PRUEBA · Febrero · Entrega cerrada','Tarea completada antes de la fecha límite.','Hecho','2026-02-01','2026-02-28','2026-02-27 12:00:00','medium',@visual_usuario_2,2),
('MAR','VISUAL PRUEBA · Marzo · Hito compartido','Tarea compartida entre niveles del árbol; su estado es global en todos los proyectos.','En curso','2026-03-01','2026-03-31',NULL,'high',@visual_usuario_1,3),
('APR','VISUAL PRUEBA · Abril · Vencida alta','Tarea pendiente vencida con importancia alta.','Pendiente','2026-04-01','2026-04-02',NULL,'high',@visual_usuario_3,4),
('MAY','VISUAL PRUEBA · Mayo-agosto · Duración larga','Trabajo de varios meses para visualizar una barra Gantt extensa.','En curso','2026-05-01','2026-08-31',NULL,'medium',@visual_usuario_2,5),
('JUN','VISUAL PRUEBA · Junio · Plan anual','Tarjeta situada en Plan con fecha vencida para comprobar su representación.','Plan','2026-06-01','2026-06-30',NULL,'low',@visual_usuario_1,6),
('JUL','VISUAL PRUEBA · Julio · Cierre tardío','Tarea hecha cuya finalización fue posterior al vencimiento.','Hecho','2026-07-01','2026-07-15','2026-07-20 12:00:00','high',@visual_usuario_2,7),
('AUG','VISUAL PRUEBA · Agosto · Pendiente bajo','Tarea vencida con importancia baja para comparar pesos.','Pendiente','2026-08-01','2026-08-20',NULL,'low',@visual_usuario_3,8),
('SEP','VISUAL PRUEBA · Septiembre · Idea','Idea antigua con fecha límite obligatoria.','Idea','2026-09-01','2026-09-30',NULL,'medium',@visual_usuario_1,9),
('OCT','VISUAL PRUEBA · Octubre · Cierre completado','Tarea completada con retraso y fecha de finalización registrada.','Hecho','2026-10-01','2026-10-31','2026-11-03 12:00:00','high',@visual_usuario_2,10),
('NOV','VISUAL PRUEBA · Noviembre · Vencida media','Tarea abierta con vencimiento el mes pasado.','Pendiente','2026-11-01','2026-11-15',NULL,'medium',@visual_usuario_3,11),
('TODAY','VISUAL PRUEBA · Vence hoy · 04 diciembre','Vence hoy para distinguir el límite del caso ya vencido.','Pendiente','2026-12-01','2026-12-04',NULL,'high',@visual_usuario_1,12),
('TOMORROW','VISUAL PRUEBA · Vence mañana · 05 diciembre','Vence mañana; prioridad media y estado en curso.','En curso','2026-12-02','2026-12-05',NULL,'medium',@visual_usuario_2,13),
('DEC','VISUAL PRUEBA · Diciembre · Fin de año','Entrega futura de fin de año, prioridad alta.','Plan','2026-12-01','2026-12-31',NULL,'high',@visual_usuario_3,14),
('JAN27','VISUAL PRUEBA · Enero 2027 · Idea futura','Idea futura de prioridad baja.','Idea','2027-01-01','2027-01-15',NULL,'low',@visual_usuario_1,15),
('APR27','VISUAL PRUEBA · Abril 2027 · Entrega futura','Trabajo futuro pendiente con prioridad alta.','Pendiente','2027-04-01','2027-04-30',NULL,'high',@visual_usuario_2,16),
('JUL27','VISUAL PRUEBA · Julio 2027 · Tramo futuro','Trabajo futuro en curso con prioridad media.','En curso','2027-07-01','2027-07-31',NULL,'medium',@visual_usuario_3,17),
('DEC27','VISUAL PRUEBA · Diciembre 2027 · Horizonte máximo','Fecha límite extrema para extender el cronograma a dos años.','Pendiente','2027-12-01','2027-12-31',NULL,'high',@visual_usuario_1,18),
('LONG','VISUAL PRUEBA · Tarea transversal 2026-2027','Tarea de dos años y prioridad baja, asociada al proyecto raíz y a otro proyecto.','En curso','2026-01-01','2027-12-31',NULL,'low',@visual_usuario_2,19);

-- Crear las tareas en la pizarra de producción. Una fila por cada estado y mes, con fechas extremas.
INSERT INTO tasks (title,description,user_id,created_by,assigned_user_id,board_id,list_id,start_at,due_at,position,priority,end_task,completed_at)
SELECT v.title,v.description,COALESCE(v.responsible_id,@visual_creador),@visual_creador,v.responsible_id,@visual_pizarra,l.id,v.start_at,CONCAT(v.due_at,' 23:59:59'),
       COALESCE((SELECT MAX(t.position)+1 FROM tasks t WHERE t.board_id=@visual_pizarra AND t.list_id=l.id),0)+v.sort_slot,
       v.priority,IF(l.nombre='Hecho',TRUE,FALSE),IF(l.nombre='Hecho',COALESCE(v.completed_at,CONCAT(v.due_at,' 12:00:00')),NULL)
FROM tmp_visual_tasks v
INNER JOIN task_lists l ON l.board_id=@visual_pizarra AND l.nombre COLLATE utf8mb4_unicode_ci=v.list_name COLLATE utf8mb4_unicode_ci
WHERE @visual_pizarra IS NOT NULL AND @visual_creador IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM tasks t WHERE t.board_id=@visual_pizarra AND t.title COLLATE utf8mb4_unicode_ci=v.title COLLATE utf8mb4_unicode_ci);

CREATE TEMPORARY TABLE tmp_visual_links (
    task_key VARCHAR(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    project_key VARCHAR(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    sort_order INT NOT NULL,
    PRIMARY KEY(task_key,project_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_visual_links VALUES
('JAN','Q1',1),('FEB','Q1',2),('MAR','Q1',3),('MAR','S1',1),
('APR','S1',2),('MAY','S1',3),('JUN','S1',4),('MAY','ROOT',1),
('JUL','S2',1),('AUG','S2',2),('SEP','S2',3),('OCT','S2',4),('NOV','S2',5),('TODAY','S2',6),('TOMORROW','S2',7),('DEC','S2',8),
('JAN27','Y27',1),('APR27','Y27',2),('JUL27','Y27',3),('DEC27','Y27',4),('LONG','ROOT',2),('LONG','Y27',5);

INSERT INTO project_tasks (project_id,task_id,sort_order,created_by)
SELECT p.id,t.id,ln.sort_order,@visual_creador
FROM tmp_visual_links ln
INNER JOIN tmp_visual_projects ps ON ps.project_key=ln.project_key
INNER JOIN projects p ON p.empresa_id=@visual_empresa AND p.title COLLATE utf8mb4_unicode_ci=ps.title COLLATE utf8mb4_unicode_ci
INNER JOIN tmp_visual_tasks ts ON ts.task_key=ln.task_key
INNER JOIN tasks t ON t.board_id=@visual_pizarra AND t.title COLLATE utf8mb4_unicode_ci=ts.title COLLATE utf8mb4_unicode_ci
WHERE @visual_creador IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM project_tasks existing WHERE existing.project_id=p.id AND existing.task_id=t.id);


COMMIT;

SELECT 'Datos visuales de prueba listos' AS resultado,
       (SELECT COUNT(*) FROM projects WHERE empresa_id=@visual_empresa AND title LIKE 'VISUAL PRUEBA ·%') AS proyectos_visuales,
       (SELECT COUNT(*) FROM tasks WHERE board_id=@visual_pizarra AND title LIKE 'VISUAL PRUEBA ·%') AS tareas_visuales,
       @visual_pizarra AS pizarra_id;
