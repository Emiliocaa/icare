-- Traslada los departamentos existentes a la tabla compartida de Panel Icare.
-- Conserva IDs y las claves foráneas de usuario_empresa y task_boards.
-- Ejecutar una vez en la base icare; puede repetirse.
USE icare;

SET @tabla_departamentos_anterior := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'task_departments'
);
SET @tabla_departamentos_nueva := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'departamentos'
);
SET @sql_migrar_departamentos := IF(
    @tabla_departamentos_anterior = 1 AND @tabla_departamentos_nueva = 0,
    'RENAME TABLE task_departments TO departamentos',
    'SELECT 1'
);
PREPARE migrar_departamentos_stmt FROM @sql_migrar_departamentos;
EXECUTE migrar_departamentos_stmt;
DEALLOCATE PREPARE migrar_departamentos_stmt;

-- Actualiza el catálogo conservando el ID y los permisos ya asignados.
UPDATE tablas_panel anterior
LEFT JOIN tablas_panel nuevo ON nuevo.codigo = 'departamentos'
SET anterior.codigo = 'departamentos', anterior.nombre = 'Departamentos', anterior.activa = TRUE
WHERE anterior.codigo = 'task_departments' AND nuevo.id IS NULL;

UPDATE tablas_panel
SET nombre = 'Departamentos', activa = TRUE
WHERE codigo = 'departamentos';

-- Muestra la tabla global en Setting de Panel Icare, no dentro de Tareas.
INSERT INTO modulo_tablas (modulo_id, tabla_id, orden)
SELECT m.id, tp.id, 5
FROM modulos m
CROSS JOIN tablas_panel tp
WHERE m.codigo = 'panel_icare' AND tp.codigo = 'departamentos'
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

DELETE mt FROM modulo_tablas mt
INNER JOIN modulos m ON m.id = mt.modulo_id AND m.codigo = 'task'
INNER JOIN tablas_panel tp ON tp.id = mt.tabla_id AND tp.codigo = 'departamentos';

-- Mantiene lectura de departamentos a las cuentas ya existentes.
INSERT INTO usuario_tabla_permisos
    (user_id, tabla_id, puede_leer, puede_crear, puede_editar, puede_eliminar)
SELECT u.id, tp.id, TRUE, FALSE, FALSE, FALSE
FROM users u
CROSS JOIN tablas_panel tp
WHERE tp.codigo = 'departamentos'
ON DUPLICATE KEY UPDATE puede_leer = TRUE;

