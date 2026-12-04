-- Datos de muestra para Proyectos - Tareas en DEMO Tareas.
-- Repetible: no duplica proyectos, tareas ni relaciones con el mismo título.
USE icare;
SET NAMES utf8mb4;
START TRANSACTION;

CREATE TEMPORARY TABLE tmp_demo_projects (
    code VARCHAR(8) PRIMARY KEY,
    parent_code VARCHAR(8) NULL,
    title VARCHAR(150) NOT NULL,
    description VARCHAR(2000) NOT NULL,
    departamento_id INT UNSIGNED NULL,
    responsible_user_id INT UNSIGNED NULL,
    start_at DATE NULL,
    due_at DATE NULL,
    sort_order INT NOT NULL
) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO tmp_demo_projects VALUES
('P01', NULL, 'DEMO · Mantenimiento y fiabilidad', 'Plan global para reducir paradas y mejorar la disponibilidad de la línea de producción.', 1, 1, '2026-01-05', '2026-12-30', 0),
('P02', NULL, 'DEMO · Botella reutilizable', 'Proyecto de diseño, prototipo y preparación del lanzamiento de una nueva botella reutilizable.', 1, 11, '2026-02-02', '2027-03-31', 1),
('P03', NULL, 'DEMO · Cumplimiento documental', 'Organización de documentación corporativa, requisitos regulatorios y trazabilidad.', 2, 12, '2026-03-02', '2026-12-28', 2),
('P04', 'P01', 'DEMO · Seguridad de maquinaria', 'Revisar dispositivos de seguridad y protocolos operativos de la maquinaria.', 1, 1, '2026-01-10', '2026-12-12', 0),
('P05', 'P01', 'DEMO · Calidad del proceso', 'Validar tolerancias y mejorar el control de calidad durante la producción.', 1, 11, '2026-03-01', '2027-01-30', 1),
('P06', 'P04', 'DEMO · Calibración de sensores', 'Calibrar sensores críticos y dejar evidencia de los resultados.', 1, 1, '2026-03-02', '2026-12-20', 0),
('P07', 'P02', 'DEMO · Diseño y prototipo', 'Definir el envase y construir un prototipo funcional para pruebas.', 1, 11, '2026-02-10', '2026-12-18', 0),
('P08', 'P02', 'DEMO · Validación de mercado', 'Comprobar aceptación, resistencia y requisitos de etiquetado del producto.', 1, 1, '2026-05-01', '2027-02-15', 1),
('P09', 'P03', 'DEMO · Archivo y trazabilidad', 'Clasificar contratos y certificados para facilitar su consulta y auditoría.', 2, 12, '2026-04-01', '2026-12-22', 0),
('P10', 'P09', 'DEMO · Auditoría de expedientes', 'Comprobar integridad y trazabilidad de una muestra de expedientes.', 2, 12, '2026-05-04', '2026-12-20', 0);

-- Proyectos raíz.
INSERT INTO projects (empresa_id, departamento_id, parent_project_id, title, description, responsible_user_id, start_at, due_at, sort_order, created_by)
SELECT 30, s.departamento_id, NULL, s.title, s.description, s.responsible_user_id, s.start_at, s.due_at, s.sort_order, 16
FROM tmp_demo_projects s
WHERE s.parent_code IS NULL
  AND NOT EXISTS (SELECT 1 FROM projects p WHERE p.empresa_id = 30 AND p.title = s.title);

-- Hijos de nivel 1.
INSERT INTO projects (empresa_id, departamento_id, parent_project_id, title, description, responsible_user_id, start_at, due_at, sort_order, created_by)
SELECT 30, s.departamento_id, parent.id, s.title, s.description, s.responsible_user_id, s.start_at, s.due_at, s.sort_order, 16
FROM tmp_demo_projects s
INNER JOIN tmp_demo_projects padre ON padre.code = s.parent_code AND padre.parent_code IS NULL
INNER JOIN projects parent ON parent.empresa_id = 30 AND parent.title = padre.title
WHERE NOT EXISTS (SELECT 1 FROM projects p WHERE p.empresa_id = 30 AND p.title = s.title);

-- Hijos de nivel 2.
INSERT INTO projects (empresa_id, departamento_id, parent_project_id, title, description, responsible_user_id, start_at, due_at, sort_order, created_by)
SELECT 30, s.departamento_id, parent.id, s.title, s.description, s.responsible_user_id, s.start_at, s.due_at, s.sort_order, 16
FROM tmp_demo_projects s
INNER JOIN tmp_demo_projects padre ON padre.code = s.parent_code AND padre.parent_code IS NOT NULL
INNER JOIN projects parent ON parent.empresa_id = 30 AND parent.title = padre.title
WHERE NOT EXISTS (SELECT 1 FROM projects p WHERE p.empresa_id = 30 AND p.title = s.title);

CREATE TEMPORARY TABLE tmp_demo_tasks (
    code VARCHAR(8) PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    description VARCHAR(1000) NOT NULL,
    list_name VARCHAR(80) NOT NULL,
    start_at DATE NOT NULL,
    due_at DATE NOT NULL,
    priority ENUM('low', 'medium', 'high') NOT NULL,
    assigned_user_id INT UNSIGNED NOT NULL,
    sort_slot INT NOT NULL
) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO tmp_demo_tasks VALUES
('T01', 'DEMO PROYECTO · Definir alcance del mantenimiento', 'Acordar alcance, equipos incluidos y criterios de éxito del plan.', 'Hecho', '2026-01-05', '2026-01-30', 'medium', 1, 1),
('T02', 'DEMO PROYECTO · Inspeccionar maquinaria de línea A', 'Realizar inspección inicial y documentar anomalías de la línea A.', 'En curso', '2026-11-20', '2026-12-18', 'high', 1, 1),
('T03', 'DEMO PROYECTO · Actualizar registro de incidencias', 'Consolidar incidencias abiertas y asignar una acción de seguimiento.', 'Pendiente', '2026-12-04', '2026-12-30', 'medium', 11, 1),
('T04', 'DEMO PROYECTO · Calibrar sensores de temperatura', 'Calibrar los sensores seleccionados y registrar sus lecturas.', 'Hecho', '2026-03-01', '2026-03-20', 'high', 1, 2),
('T05', 'DEMO PROYECTO · Verificar parada de emergencia', 'Comprobar el funcionamiento de los sistemas de parada de emergencia.', 'Pendiente', '2026-12-05', '2026-12-10', 'high', 1, 2),
('T06', 'DEMO PROYECTO · Validar tolerancias de producción', 'Comparar las medidas de las piezas con las tolerancias acordadas.', 'En curso', '2026-11-25', '2026-12-15', 'medium', 11, 3),
('T07', 'DEMO PROYECTO · Medir variación del lote piloto', 'Tomar una muestra del lote piloto y registrar la variación observada.', 'Pendiente', '2026-12-12', '2026-12-22', 'low', 1, 3),
('T08', 'DEMO PROYECTO · Diseñar envase reutilizable', 'Cerrar la propuesta de diseño del envase y preparar los planos.', 'Hecho', '2026-02-01', '2026-04-15', 'medium', 11, 4),
('T09', 'DEMO PROYECTO · Construir prototipo de botella', 'Montar el prototipo físico y registrar materiales y medidas.', 'En curso', '2026-06-01', '2026-09-10', 'high', 11, 4),
('T10', 'DEMO PROYECTO · Probar resistencia y estanqueidad', 'Ejecutar pruebas de resistencia y comprobar que el cierre no pierde.', 'Pendiente', '2026-12-05', '2027-01-15', 'high', 1, 4),
('T11', 'DEMO PROYECTO · Preparar encuesta de clientes', 'Preparar preguntas breves para recoger impresiones sobre el prototipo.', 'Hecho', '2026-06-15', '2026-07-15', 'low', 11, 5),
('T12', 'DEMO PROYECTO · Revisar requisitos de etiquetado', 'Comprobar la información obligatoria y las versiones de etiqueta.', 'En curso', '2026-11-30', '2026-12-22', 'medium', 1, 5),
('T13', 'DEMO PROYECTO · Organizar archivo de cumplimiento', 'Crear una estructura común para localizar documentos de cumplimiento.', 'Pendiente', '2026-12-03', '2026-12-11', 'medium', 12, 5),
('T14', 'DEMO PROYECTO · Clasificar contratos y certificados', 'Clasificar la muestra documental por tipo, fecha y estado de vigencia.', 'Hecho', '2026-09-15', '2026-10-26', 'low', 12, 6),
('T15', 'DEMO PROYECTO · Completar auditoría de trazabilidad', 'Verificar que cada expediente conserva su origen y su historial.', 'Pendiente', '2026-12-07', '2027-01-31', 'high', 12, 6),
('T16', 'DEMO PROYECTO · Validar fichas regulatorias', 'Revisar que las fichas regulatorias coincidan con el producto y la versión actuales.', 'En curso', '2026-11-02', '2026-12-29', 'medium', 12, 7);

-- Todas las tareas de muestra se crean en DEMO Producción para que también
-- aparezcan en la pizarra. Los estados de Hecho conservan fecha de finalización.
INSERT INTO tasks (title, description, user_id, created_by, assigned_user_id, board_id, list_id, start_at, due_at, position, priority, end_task, completed_at)
SELECT s.title, s.description, s.assigned_user_id, 16, s.assigned_user_id, 1, l.id, s.start_at,
       CONCAT(s.due_at, ' 23:59:59'),
       COALESCE((SELECT MAX(t.position) + 1 FROM tasks t WHERE t.board_id = 1 AND t.list_id = l.id), 0) + s.sort_slot,
       s.priority, IF(l.nombre = 'Hecho', TRUE, FALSE),
       IF(l.nombre = 'Hecho', DATE_SUB(CONCAT(s.due_at, ' 12:00:00'), INTERVAL 1 DAY), NULL)
FROM tmp_demo_tasks s
INNER JOIN task_lists l ON l.board_id = 1 AND l.nombre = s.list_name
WHERE NOT EXISTS (SELECT 1 FROM tasks t WHERE t.board_id = 1 AND t.title = s.title);

CREATE TEMPORARY TABLE tmp_demo_task_links (
    task_code VARCHAR(8) NOT NULL,
    project_code VARCHAR(8) NOT NULL,
    sort_order INT NOT NULL,
    PRIMARY KEY (task_code, project_code)
) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO tmp_demo_task_links VALUES
('T01', 'P01', 1), ('T02', 'P01', 2), ('T02', 'P04', 1), ('T03', 'P04', 2),
('T04', 'P04', 3), ('T04', 'P06', 1), ('T05', 'P06', 2), ('T06', 'P05', 1),
('T07', 'P05', 2), ('T08', 'P02', 1), ('T08', 'P07', 1), ('T09', 'P07', 2),
('T10', 'P07', 3), ('T10', 'P08', 1), ('T11', 'P08', 2), ('T12', 'P02', 2),
('T12', 'P08', 3), ('T13', 'P03', 1), ('T13', 'P09', 1), ('T14', 'P09', 2),
('T14', 'P10', 1), ('T15', 'P10', 2), ('T16', 'P03', 2);

INSERT INTO project_tasks (project_id, task_id, sort_order, created_by)
SELECT p.id, t.id, links.sort_order, 16
FROM tmp_demo_task_links links
INNER JOIN tmp_demo_projects project_seed ON project_seed.code = links.project_code
INNER JOIN projects p ON p.empresa_id = 30 AND p.title = project_seed.title
INNER JOIN tmp_demo_tasks task_seed ON task_seed.code = links.task_code
INNER JOIN tasks t ON t.board_id = 1 AND t.title = task_seed.title
WHERE NOT EXISTS (SELECT 1 FROM project_tasks pt WHERE pt.project_id = p.id AND pt.task_id = t.id);

-- Pasos de checklist de muestra para que las tarjetas mantengan el mismo aspecto.
INSERT INTO task_checklist_items (task_id, nombre, completado, position, es_fijo)
SELECT t.id, steps.nombre,
       CASE WHEN task_seed.list_name = 'Hecho' THEN TRUE
            WHEN task_seed.list_name = 'En curso' AND steps.position < 3 THEN TRUE
            ELSE FALSE END,
       steps.position, TRUE
FROM tmp_demo_tasks task_seed
INNER JOIN tasks t ON t.board_id = 1 AND t.title = task_seed.title
CROSS JOIN (
    SELECT 0 AS position, 'Estudio' AS nombre
    UNION ALL SELECT 1, 'Preparación'
    UNION ALL SELECT 2, 'Ejecución'
    UNION ALL SELECT 3, 'Feedback'
    UNION ALL SELECT 4, 'Negociación'
    UNION ALL SELECT 5, 'Solución de problemas'
    UNION ALL SELECT 6, 'Cierre'
) steps
WHERE NOT EXISTS (SELECT 1 FROM task_checklist_items ci WHERE ci.task_id = t.id AND ci.es_fijo = TRUE);

COMMIT;
