-- Activos y servicios de muestra para la empresa DEMO de Tareas.
-- Repetible: crea los elementos que falten y no duplica servicios.
-- Ejecutar despues de migrar-activos-servicios.sql y datos-demo-tareas.sql.
USE icare;
SET NAMES utf8mb4;
START TRANSACTION;

SET @demo_company = (SELECT id FROM empresas WHERE nombre = 'DEMO Tareas - entorno de prueba' ORDER BY id LIMIT 1);
SET @demo_creator = COALESCE(
    (SELECT u.id FROM users u INNER JOIN `role` r ON r.id_role = u.id_role WHERE u.activo = TRUE AND r.`role` = 'administrador' ORDER BY u.id LIMIT 1),
    (SELECT created_by FROM task_boards WHERE empresa_id = @demo_company AND nombre = 'DEMO · Producción' LIMIT 1)
);
SET @demo_production = (SELECT id FROM departamentos WHERE empresa_id = @demo_company AND nombre = 'DEMO Producción' LIMIT 1);
SET @demo_board = (SELECT id FROM task_boards WHERE empresa_id = @demo_company AND nombre = 'DEMO · Producción' AND activo = TRUE LIMIT 1);
SET @demo_assignee = (SELECT ue.user_id FROM usuario_empresa ue INNER JOIN users u ON u.id = ue.user_id
    WHERE ue.empresa_id = @demo_company AND u.activo = TRUE ORDER BY ue.user_id LIMIT 1);

-- Un activo global con tres componentes individuales.
INSERT INTO assets (empresa_id, departamento_id, parent_asset_id, code, name, asset_type, location, manufacturer, model, serial_number, installed_at, notes, created_by)
SELECT @demo_company, @demo_production, NULL, 'DEMO-LIN-001', 'Línea de envasado 1', 'línea', 'Nave de producción · Línea 1', 'Demo Industrial', 'L-100', 'DEMO-LINEA-001', '2022-03-15', 'Activo global de demostración; permite asignar servicios a la línea completa y a sus componentes.', @demo_creator
WHERE @demo_company IS NOT NULL AND @demo_production IS NOT NULL AND @demo_creator IS NOT NULL
ON DUPLICATE KEY UPDATE name = VALUES(name), active = VALUES(active);

SET @demo_asset_line = (SELECT id FROM assets WHERE empresa_id = @demo_company AND code = 'DEMO-LIN-001' LIMIT 1);

INSERT INTO assets (empresa_id, departamento_id, parent_asset_id, code, name, asset_type, location, manufacturer, model, serial_number, installed_at, notes, created_by)
SELECT @demo_company, @demo_production, @demo_asset_line, 'DEMO-MAQ-001', 'Llenadora', 'máquina', 'Línea 1 · Puesto 1', 'Demo Industrial', 'FL-20', 'DEMO-LLEN-001', '2022-03-15', 'Componente individual de la línea de envasado.', @demo_creator
WHERE @demo_asset_line IS NOT NULL AND @demo_creator IS NOT NULL
ON DUPLICATE KEY UPDATE name = VALUES(name), parent_asset_id = VALUES(parent_asset_id);
INSERT INTO assets (empresa_id, departamento_id, parent_asset_id, code, name, asset_type, location, manufacturer, model, serial_number, installed_at, notes, created_by)
SELECT @demo_company, @demo_production, @demo_asset_line, 'DEMO-MAQ-002', 'Etiquetadora', 'máquina', 'Línea 1 · Puesto 2', 'Demo Industrial', 'ET-12', 'DEMO-ETIQ-002', '2022-03-15', 'Componente individual de la línea de envasado.', @demo_creator
WHERE @demo_asset_line IS NOT NULL AND @demo_creator IS NOT NULL
ON DUPLICATE KEY UPDATE name = VALUES(name), parent_asset_id = VALUES(parent_asset_id);
INSERT INTO assets (empresa_id, departamento_id, parent_asset_id, code, name, asset_type, location, manufacturer, model, serial_number, installed_at, notes, created_by)
SELECT @demo_company, @demo_production, @demo_asset_line, 'DEMO-MAQ-003', 'Flejadora', 'máquina', 'Línea 1 · Puesto 3', 'Demo Industrial', 'FJ-8', 'DEMO-FLEJ-003', '2022-03-15', 'Componente individual de la línea de envasado.', @demo_creator
WHERE @demo_asset_line IS NOT NULL AND @demo_creator IS NOT NULL
ON DUPLICATE KEY UPDATE name = VALUES(name), parent_asset_id = VALUES(parent_asset_id);

SET @demo_filler = (SELECT id FROM assets WHERE empresa_id = @demo_company AND code = 'DEMO-MAQ-001' LIMIT 1);
SET @demo_labeler = (SELECT id FROM assets WHERE empresa_id = @demo_company AND code = 'DEMO-MAQ-002' LIMIT 1);
SET @demo_strapper = (SELECT id FROM assets WHERE empresa_id = @demo_company AND code = 'DEMO-MAQ-003' LIMIT 1);

-- Servicios aplicados al conjunto y a componentes concretos, internos y externos.
INSERT INTO service_plans (asset_id, board_id, title, description, frequency_value, frequency_unit, notice_days, next_due_at, execution_type, provider_name, assigned_user_id, priority, created_by)
SELECT @demo_asset_line, @demo_board, 'Inspección general de la línea', 'Revisión de protecciones, paradas de emergencia y coordinación entre equipos.', 3, 'months', 30, DATE_ADD(CURDATE(), INTERVAL 10 DAY), 'internal', NULL, @demo_assignee, 'high', @demo_creator
WHERE @demo_asset_line IS NOT NULL AND @demo_board IS NOT NULL AND @demo_creator IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM service_plans WHERE asset_id = @demo_asset_line AND title = 'Inspección general de la línea');

INSERT INTO service_plans (asset_id, board_id, title, description, frequency_value, frequency_unit, notice_days, next_due_at, execution_type, provider_name, assigned_user_id, priority, created_by)
SELECT @demo_filler, @demo_board, 'Limpieza técnica y lubricación', 'Limpiar boquillas, comprobar niveles y lubricar puntos indicados por el fabricante.', 1, 'months', 30, DATE_ADD(CURDATE(), INTERVAL 18 DAY), 'internal', NULL, @demo_assignee, 'medium', @demo_creator
WHERE @demo_filler IS NOT NULL AND @demo_board IS NOT NULL AND @demo_creator IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM service_plans WHERE asset_id = @demo_filler AND title = 'Limpieza técnica y lubricación');

INSERT INTO service_plans (asset_id, board_id, title, description, frequency_value, frequency_unit, notice_days, next_due_at, execution_type, provider_name, assigned_user_id, priority, created_by)
SELECT @demo_labeler, @demo_board, 'Calibración de etiquetado', 'Calibrar sensores y verificar posición, presión y lectura de etiquetas.', 1, 'years', 30, DATE_ADD(CURDATE(), INTERVAL 6 DAY), 'external', 'Calibraciones Demo S.L.', @demo_assignee, 'high', @demo_creator
WHERE @demo_labeler IS NOT NULL AND @demo_board IS NOT NULL AND @demo_creator IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM service_plans WHERE asset_id = @demo_labeler AND title = 'Calibración de etiquetado');

INSERT INTO service_plans (asset_id, board_id, title, description, frequency_value, frequency_unit, notice_days, next_due_at, execution_type, provider_name, assigned_user_id, priority, created_by)
SELECT @demo_strapper, @demo_board, 'Revisión preventiva de flejadora', 'Inspeccionar cuchilla, tensión de fleje y elementos de seguridad.', 6, 'months', 15, DATE_ADD(CURDATE(), INTERVAL 45 DAY), 'external', 'Mantenimiento Demo S.L.', @demo_assignee, 'medium', @demo_creator
WHERE @demo_strapper IS NOT NULL AND @demo_board IS NOT NULL AND @demo_creator IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM service_plans WHERE asset_id = @demo_strapper AND title = 'Revisión preventiva de flejadora');

COMMIT;

SELECT 'Datos DEMO de activos y servicios listos' AS resultado,
    (SELECT COUNT(*) FROM assets WHERE empresa_id = @demo_company AND code LIKE 'DEMO-%') AS activos_demo,
    (SELECT COUNT(*) FROM service_plans sp INNER JOIN assets a ON a.id = sp.asset_id WHERE a.empresa_id = @demo_company AND sp.title IN ('Inspección general de la línea', 'Limpieza técnica y lubricación', 'Calibración de etiquetado', 'Revisión preventiva de flejadora')) AS servicios_demo;
