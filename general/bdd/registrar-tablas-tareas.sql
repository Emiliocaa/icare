-- Registra las tablas de Tareas y el catálogo común de departamentos.
-- Ejecutar después de migrar-tareas-tableros.sql; puede repetirse sin duplicar filas.
USE icare;

INSERT INTO tablas_panel (codigo, nombre, activa)
VALUES
    ('departamentos', 'Departamentos', TRUE),
    ('task_boards', 'Pizarras', TRUE),
    ('task_lists', 'Columnas de pizarras', TRUE),
    ('task_board_members', 'Accesos a pizarras', TRUE),
    ('task_shared_users', 'Tareas compartidas', TRUE),
    ('task_annual_plans', 'Planes anuales', TRUE),
    ('assets', 'Activos', TRUE),
    ('service_plans', 'Servicios planificados', TRUE),
    ('service_plan_occurrences', 'Ejecuciones de servicios', TRUE)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), activa = TRUE;

INSERT INTO modulo_tablas (modulo_id, tabla_id, orden)
SELECT m.id, tp.id,
    CASE tp.codigo
        WHEN 'task_boards' THEN 1
        WHEN 'task_lists' THEN 2
        WHEN 'task_board_members' THEN 3
        WHEN 'task_shared_users' THEN 4
        WHEN 'task_annual_plans' THEN 5
        WHEN 'assets' THEN 8
        WHEN 'service_plans' THEN 9
        WHEN 'service_plan_occurrences' THEN 10
    END
FROM modulos m
CROSS JOIN tablas_panel tp
WHERE m.codigo = 'task'
    AND tp.codigo IN ('task_boards', 'task_lists', 'task_board_members', 'task_shared_users', 'task_annual_plans', 'assets', 'service_plans', 'service_plan_occurrences')
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

-- Departamentos es un dato común de Panel Icare, compartido entre módulos.
INSERT INTO modulo_tablas (modulo_id, tabla_id, orden)
SELECT m.id, tp.id, 5
FROM modulos m
CROSS JOIN tablas_panel tp
WHERE m.codigo = 'panel_icare' AND tp.codigo = 'departamentos'
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

-- Las tablas auxiliares son de consulta; departamentos se comparte desde
-- Panel Icare. Las asignaciones de pertenencia se gestionan desde Tareas.
INSERT INTO usuario_tabla_permisos
    (user_id, tabla_id, puede_leer, puede_crear, puede_editar, puede_eliminar)
SELECT u.id, tp.id, TRUE, FALSE, FALSE, FALSE
FROM users u
CROSS JOIN tablas_panel tp
WHERE tp.codigo IN ('departamentos', 'task_boards', 'task_lists', 'task_board_members', 'task_shared_users', 'task_annual_plans')
ON DUPLICATE KEY UPDATE puede_leer = TRUE;

-- Los activos y los planes de servicio contienen informacion empresarial; solo
-- administracion recibe lectura en el visor generico de Setting.
INSERT INTO usuario_tabla_permisos
    (user_id, tabla_id, puede_leer, puede_crear, puede_editar, puede_eliminar)
SELECT u.id, tp.id, TRUE, FALSE, FALSE, FALSE
FROM users u
INNER JOIN `role` r ON r.id_role = u.id_role AND r.`role` = 'administrador'
CROSS JOIN tablas_panel tp
WHERE tp.codigo IN ('assets', 'service_plans', 'service_plan_occurrences')
ON DUPLICATE KEY UPDATE puede_leer = TRUE;

DELETE mt FROM modulo_tablas mt
INNER JOIN modulos m ON m.id = mt.modulo_id AND m.codigo = 'task'
INNER JOIN tablas_panel tp ON tp.id = mt.tabla_id AND tp.codigo = 'departamentos';
