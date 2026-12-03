-- Datos de demostración aislados para probar el módulo Tareas.
-- Puede volver a ejecutarse: reutiliza la empresa, departamentos, pizarras y tareas DEMO.
USE icare;
SET NAMES utf8mb4;
START TRANSACTION;

SET @demo_company_name = 'DEMO Tareas - entorno de prueba';
SET @demo_company_id = (SELECT id FROM empresas WHERE nombre = @demo_company_name ORDER BY id LIMIT 1);
INSERT INTO empresas (nombre, activa)
SELECT @demo_company_name, TRUE WHERE @demo_company_id IS NULL;
SET @demo_company_id = (SELECT id FROM empresas WHERE nombre = @demo_company_name ORDER BY id LIMIT 1);

-- Usa hasta tres cuentas activas de tipo usuario que ya estén vinculadas a una empresa.
SET @demo_user_1 = (SELECT u.id FROM users u INNER JOIN `role` r ON r.id_role = u.id_role
    WHERE u.activo = TRUE AND r.`role` = 'usuario' AND EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = u.id)
    ORDER BY u.id LIMIT 1 OFFSET 0);
SET @demo_user_2 = (SELECT u.id FROM users u INNER JOIN `role` r ON r.id_role = u.id_role
    WHERE u.activo = TRUE AND r.`role` = 'usuario' AND EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = u.id)
    ORDER BY u.id LIMIT 1 OFFSET 1);
SET @demo_user_3 = (SELECT u.id FROM users u INNER JOIN `role` r ON r.id_role = u.id_role
    WHERE u.activo = TRUE AND r.`role` = 'usuario' AND EXISTS (SELECT 1 FROM usuario_empresa ue WHERE ue.user_id = u.id)
    ORDER BY u.id LIMIT 1 OFFSET 2);
SET @demo_creator = COALESCE(
    (SELECT u.id FROM users u INNER JOIN `role` r ON r.id_role = u.id_role WHERE u.activo = TRUE AND r.`role` = 'administrador' ORDER BY u.id LIMIT 1),
    @demo_user_1,
    @demo_user_2,
    @demo_user_3
);

INSERT INTO departamentos (empresa_id, nombre, activo)
SELECT @demo_company_id, 'DEMO Producción', TRUE
WHERE NOT EXISTS (SELECT 1 FROM departamentos WHERE empresa_id = @demo_company_id AND nombre = 'DEMO Producción');
INSERT INTO departamentos (empresa_id, nombre, activo)
SELECT @demo_company_id, 'DEMO Oficina', TRUE
WHERE NOT EXISTS (SELECT 1 FROM departamentos WHERE empresa_id = @demo_company_id AND nombre = 'DEMO Oficina');
SET @demo_production_id = (SELECT id FROM departamentos WHERE empresa_id = @demo_company_id AND nombre = 'DEMO Producción' LIMIT 1);
SET @demo_office_id = (SELECT id FROM departamentos WHERE empresa_id = @demo_company_id AND nombre = 'DEMO Oficina' LIMIT 1);

INSERT INTO usuario_empresa (user_id, empresa_id, rol, departamento_id)
SELECT @demo_user_1, @demo_company_id, 'Miembro', @demo_production_id WHERE @demo_user_1 IS NOT NULL
ON DUPLICATE KEY UPDATE departamento_id = VALUES(departamento_id);
INSERT INTO usuario_empresa (user_id, empresa_id, rol, departamento_id)
SELECT @demo_user_2, @demo_company_id, 'Miembro', @demo_production_id WHERE @demo_user_2 IS NOT NULL
ON DUPLICATE KEY UPDATE departamento_id = VALUES(departamento_id);
INSERT INTO usuario_empresa (user_id, empresa_id, rol, departamento_id)
SELECT @demo_user_3, @demo_company_id, 'Miembro', @demo_office_id WHERE @demo_user_3 IS NOT NULL
ON DUPLICATE KEY UPDATE departamento_id = VALUES(departamento_id);

INSERT INTO usuario_modulos (user_id, modulo_id, rol, activo)
SELECT u.id, m.id, 'editor', TRUE FROM users u CROSS JOIN modulos m
WHERE u.id IN (@demo_user_1, @demo_user_2, @demo_user_3) AND m.codigo = 'task'
ON DUPLICATE KEY UPDATE activo = TRUE;

INSERT INTO usuario_tabla_permisos (user_id, tabla_id, puede_leer, puede_crear, puede_editar, puede_eliminar)
SELECT u.id, tp.id, TRUE, FALSE, FALSE, FALSE
FROM users u CROSS JOIN tablas_panel tp
WHERE u.id IN (@demo_user_1, @demo_user_2, @demo_user_3)
    AND tp.codigo IN ('tasks', 'departamentos', 'task_boards', 'task_lists', 'task_board_members', 'task_shared_users')
ON DUPLICATE KEY UPDATE puede_leer = TRUE;

INSERT INTO task_boards (empresa_id, departamento_id, nombre, descripcion, position, created_by)
SELECT @demo_company_id, @demo_production_id, 'DEMO · Producción', 'Pizarra para comprobar el acceso automático del departamento.', 0, @demo_creator
WHERE @demo_creator IS NOT NULL AND NOT EXISTS (SELECT 1 FROM task_boards WHERE empresa_id = @demo_company_id AND nombre = 'DEMO · Producción');
INSERT INTO task_boards (empresa_id, departamento_id, nombre, descripcion, position, created_by)
SELECT @demo_company_id, @demo_office_id, 'DEMO · Oficina', 'Pizarra visible para las personas del departamento de oficina.', 1, @demo_creator
WHERE @demo_creator IS NOT NULL AND NOT EXISTS (SELECT 1 FROM task_boards WHERE empresa_id = @demo_company_id AND nombre = 'DEMO · Oficina');
INSERT INTO task_boards (empresa_id, departamento_id, nombre, descripcion, position, created_by)
SELECT @demo_company_id, NULL, 'DEMO · Privada', 'Pizarra privada: solo la persona gestora y las invitadas pueden verla.', 2, @demo_creator
WHERE @demo_creator IS NOT NULL AND NOT EXISTS (SELECT 1 FROM task_boards WHERE empresa_id = @demo_company_id AND nombre = 'DEMO · Privada');
SET @demo_board_production = (SELECT id FROM task_boards WHERE empresa_id = @demo_company_id AND nombre = 'DEMO · Producción' LIMIT 1);
SET @demo_board_office = (SELECT id FROM task_boards WHERE empresa_id = @demo_company_id AND nombre = 'DEMO · Oficina' LIMIT 1);
SET @demo_board_private = (SELECT id FROM task_boards WHERE empresa_id = @demo_company_id AND nombre = 'DEMO · Privada' LIMIT 1);

INSERT INTO task_board_members (board_id, user_id, access_level)
SELECT @demo_board_production, @demo_user_1, 'gestor' WHERE @demo_board_production IS NOT NULL AND @demo_user_1 IS NOT NULL
ON DUPLICATE KEY UPDATE access_level = VALUES(access_level);
INSERT INTO task_board_members (board_id, user_id, access_level)
SELECT @demo_board_office, @demo_user_3, 'gestor' WHERE @demo_board_office IS NOT NULL AND @demo_user_3 IS NOT NULL
ON DUPLICATE KEY UPDATE access_level = VALUES(access_level);
INSERT INTO task_board_members (board_id, user_id, access_level)
SELECT @demo_board_private, @demo_user_1, 'gestor' WHERE @demo_board_private IS NOT NULL AND @demo_user_1 IS NOT NULL
ON DUPLICATE KEY UPDATE access_level = VALUES(access_level);
INSERT INTO task_board_members (board_id, user_id, access_level)
SELECT @demo_board_private, @demo_user_2, 'lector' WHERE @demo_board_private IS NOT NULL AND @demo_user_2 IS NOT NULL
ON DUPLICATE KEY UPDATE access_level = VALUES(access_level);

INSERT INTO task_lists (board_id, nombre, position)
SELECT b.id, listas.nombre, listas.position
FROM task_boards b
CROSS JOIN (
    SELECT 'Idea' AS nombre, 0 AS position
    UNION ALL SELECT 'Plan', 1
    UNION ALL SELECT 'Pendiente', 2
    UNION ALL SELECT 'En curso', 3
    UNION ALL SELECT 'Hecho', 4
) listas
WHERE b.id IN (@demo_board_production, @demo_board_office, @demo_board_private)
    AND NOT EXISTS (SELECT 1 FROM task_lists l WHERE l.board_id = b.id AND l.nombre = listas.nombre);
SET @demo_list_production_todo = (SELECT id FROM task_lists WHERE board_id = @demo_board_production AND nombre = 'Pendiente' LIMIT 1);
SET @demo_list_production_progress = (SELECT id FROM task_lists WHERE board_id = @demo_board_production AND nombre = 'En curso' LIMIT 1);
SET @demo_list_office_todo = (SELECT id FROM task_lists WHERE board_id = @demo_board_office AND nombre = 'Pendiente' LIMIT 1);
SET @demo_list_private_todo = (SELECT id FROM task_lists WHERE board_id = @demo_board_private AND nombre = 'Pendiente' LIMIT 1);

INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, position, due_at)
SELECT 'DEMO · Revisar planificación', 'Tarjeta asignada a la persona gestora del tablero.', @demo_user_1, @demo_creator, @demo_user_1, @demo_board_production, @demo_list_production_todo, 0, DATE_ADD(CURDATE(), INTERVAL 3 DAY)
WHERE @demo_user_1 IS NOT NULL AND NOT EXISTS (SELECT 1 FROM tasks WHERE board_id = @demo_board_production AND title = 'DEMO · Revisar planificación');
INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, position, due_at)
SELECT 'DEMO · Confirmar materiales', 'Tarjeta en curso para probar las columnas del tablero.', @demo_user_2, @demo_creator, @demo_user_2, @demo_board_production, @demo_list_production_progress, 0, DATE_ADD(CURDATE(), INTERVAL 5 DAY)
WHERE @demo_user_2 IS NOT NULL AND NOT EXISTS (SELECT 1 FROM tasks WHERE board_id = @demo_board_production AND title = 'DEMO · Confirmar materiales');
INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, position, due_at)
SELECT 'DEMO · Preparar informe individual', 'La persona asignada pertenece a otro departamento: aparecerá en Mis tareas sin acceso a esta pizarra.', @demo_user_3, @demo_creator, @demo_user_3, @demo_board_production, @demo_list_production_todo, 1, DATE_ADD(CURDATE(), INTERVAL 7 DAY)
WHERE @demo_user_3 IS NOT NULL AND NOT EXISTS (SELECT 1 FROM tasks WHERE board_id = @demo_board_production AND title = 'DEMO · Preparar informe individual');
INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, position, due_at)
SELECT 'DEMO · Organizar documentación', 'Tarjeta de ejemplo para el departamento de oficina.', @demo_user_3, @demo_creator, @demo_user_3, @demo_board_office, @demo_list_office_todo, 0, DATE_ADD(CURDATE(), INTERVAL 10 DAY)
WHERE @demo_user_3 IS NOT NULL AND NOT EXISTS (SELECT 1 FROM tasks WHERE board_id = @demo_board_office AND title = 'DEMO · Organizar documentación');
INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, position, due_at)
SELECT 'DEMO · Revisar propuesta privada', 'Ejemplo de tarjeta compartida de forma individual con otra persona.', @demo_user_1, @demo_creator, @demo_user_1, @demo_board_private, @demo_list_private_todo, 0, DATE_ADD(CURDATE(), INTERVAL 14 DAY)
WHERE @demo_user_1 IS NOT NULL AND NOT EXISTS (SELECT 1 FROM tasks WHERE board_id = @demo_board_private AND title = 'DEMO · Revisar propuesta privada');

SET @demo_shared_task = (SELECT id FROM tasks WHERE board_id = @demo_board_private AND title = 'DEMO · Revisar propuesta privada' LIMIT 1);
INSERT IGNORE INTO task_shared_users (task_id, user_id)
SELECT @demo_shared_task, @demo_user_3 WHERE @demo_shared_task IS NOT NULL AND @demo_user_3 IS NOT NULL;

-- Quince tarjetas adicionales para probar el volumen y el desplazamiento del tablero.
INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, position, due_at)
SELECT muestra.titulo, muestra.descripcion, muestra.responsable, @demo_creator, muestra.responsable,
       muestra.pizarra, muestra.lista, muestra.posicion, DATE_ADD(CURDATE(), INTERVAL muestra.dias DAY)
FROM (
    SELECT 'DEMO - Muestra 01: Revisar orden de produccion' AS titulo, 'Comprobar la secuencia de trabajo de esta semana.' AS descripcion, @demo_user_1 AS responsable, @demo_board_production AS pizarra, @demo_list_production_todo AS lista, 10 AS posicion, 2 AS dias
    UNION ALL SELECT 'DEMO - Muestra 02: Actualizar inventario', 'Contrastar existencias con el registro del almacen.', @demo_user_2, @demo_board_production, @demo_list_production_todo, 11, 3
    UNION ALL SELECT 'DEMO - Muestra 03: Confirmar turnos', 'Validar la cobertura de personal de los proximos dias.', @demo_user_1, @demo_board_production, @demo_list_production_todo, 12, 4
    UNION ALL SELECT 'DEMO - Muestra 04: Preparar maquinaria', 'Revisar el equipo antes del siguiente ciclo.', @demo_user_2, @demo_board_production, @demo_list_production_progress, 10, 5
    UNION ALL SELECT 'DEMO - Muestra 05: Verificar calidad', 'Registrar los controles realizados durante el proceso.', @demo_user_1, @demo_board_production, @demo_list_production_progress, 11, 6
    UNION ALL SELECT 'DEMO - Muestra 06: Ordenar documentacion', 'Clasificar los documentos pendientes de archivo.', @demo_user_3, @demo_board_office, @demo_list_office_todo, 10, 2
    UNION ALL SELECT 'DEMO - Muestra 07: Preparar reunion', 'Reunir los puntos que se trataran con el equipo.', @demo_user_3, @demo_board_office, @demo_list_office_todo, 11, 3
    UNION ALL SELECT 'DEMO - Muestra 08: Revisar solicitudes', 'Comprobar las solicitudes recibidas esta semana.', @demo_user_3, @demo_board_office, @demo_list_office_todo, 12, 4
    UNION ALL SELECT 'DEMO - Muestra 09: Actualizar calendario', 'Incorporar las fechas acordadas al calendario comun.', @demo_user_3, @demo_board_office, (SELECT id FROM task_lists WHERE board_id = @demo_board_office AND nombre = 'En curso' LIMIT 1), 10, 5
    UNION ALL SELECT 'DEMO - Muestra 10: Redactar resumen', 'Preparar un resumen de los avances del departamento.', @demo_user_3, @demo_board_office, (SELECT id FROM task_lists WHERE board_id = @demo_board_office AND nombre = 'En curso' LIMIT 1), 11, 6
    UNION ALL SELECT 'DEMO - Muestra 11: Revisar propuesta', 'Anotar observaciones para la siguiente revision.', @demo_user_1, @demo_board_private, @demo_list_private_todo, 10, 2
    UNION ALL SELECT 'DEMO - Muestra 12: Comparar alternativas', 'Valorar las opciones disponibles y sus requisitos.', @demo_user_2, @demo_board_private, @demo_list_private_todo, 11, 3
    UNION ALL SELECT 'DEMO - Muestra 13: Preparar presupuesto', 'Recopilar costes para completar la estimacion.', @demo_user_1, @demo_board_private, @demo_list_private_todo, 12, 4
    UNION ALL SELECT 'DEMO - Muestra 14: Consultar proveedor', 'Solicitar informacion adicional sobre la propuesta.', @demo_user_2, @demo_board_private, (SELECT id FROM task_lists WHERE board_id = @demo_board_private AND nombre = 'En curso' LIMIT 1), 10, 5
    UNION ALL SELECT 'DEMO - Muestra 15: Organizar entregables', 'Definir los elementos que se compartiran al cerrar el trabajo.', @demo_user_1, @demo_board_private, (SELECT id FROM task_lists WHERE board_id = @demo_board_private AND nombre = 'En curso' LIMIT 1), 11, 6
) AS muestra
WHERE muestra.responsable IS NOT NULL
  AND muestra.pizarra IS NOT NULL
  AND muestra.lista IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM tasks existente WHERE existente.board_id = muestra.pizarra AND existente.title = muestra.titulo);

-- Garantiza los siete pasos estándar en las tareas DEMO aunque se creen por SQL.
INSERT INTO task_checklist_items (task_id, nombre, completado, position, es_fijo)
SELECT t.id, p.nombre, FALSE, p.position, TRUE
FROM tasks t
CROSS JOIN (
    SELECT 0 AS position, 'Estudio' AS nombre
    UNION ALL SELECT 1, 'Preparación'
    UNION ALL SELECT 2, 'Ejecución'
    UNION ALL SELECT 3, 'Feedback'
    UNION ALL SELECT 4, 'Negociación'
    UNION ALL SELECT 5, 'Solución de problemas'
    UNION ALL SELECT 6, 'Cierre'
) p
WHERE t.board_id IN (@demo_board_production, @demo_board_office, @demo_board_private)
  AND t.archived_at IS NULL
  AND NOT EXISTS (
      SELECT 1 FROM task_checklist_items ci
      WHERE ci.task_id = t.id AND ci.es_fijo = TRUE
  );

COMMIT;

SELECT 'Datos de demostración listos' AS resultado,
    @demo_company_id AS empresa_demo_id,
    @demo_user_1 AS usuario_demo_1,
    @demo_user_2 AS usuario_demo_2,
    @demo_user_3 AS usuario_demo_3;
