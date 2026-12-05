-- Datos de demostración idempotentes para el flujo de mantenimiento correctivo.
-- Ejecutar después de migrar-activos-servicios.sql sobre icare.
USE icare;
SET NAMES utf8mb4;

INSERT INTO tasks
    (title, description, user_id, created_by, assigned_user_id, board_id, list_id,
     start_at, due_at, position, priority, asset_id, maintenance_type, created_at,
     end_task, completed_at, archived_at)
SELECT demo.title, demo.description, demo.assigned_user_id, demo.created_by,
       demo.assigned_user_id, b.id, l.id, demo.start_at, demo.due_at,
       COALESCE((SELECT MAX(t.position) + 1 FROM tasks t WHERE t.board_id = b.id AND t.list_id = l.id), 0),
       demo.priority, a.id, 'corrective', demo.created_at, demo.end_task,
       demo.completed_at, demo.archived_at
FROM (
    SELECT 'DEMO CORRECTIVO · Fuga en circuito neumático' AS title,
           'Pérdida de presión detectada en la línea. Localizar la unión, sustituir el racor y comprobar la presión de trabajo.' AS description,
           'DEMO-LIN-001' AS asset_code, 'Pendiente' AS list_name, 11 AS assigned_user_id,
           'high' AS priority, DATE_SUB(CURRENT_DATE, INTERVAL 3 DAY) AS start_at,
           CONCAT(DATE_SUB(CURRENT_DATE, INTERVAL 1 DAY), ' 23:59:59') AS due_at,
           DATE_SUB(NOW(), INTERVAL 3 DAY) AS created_at, FALSE AS end_task,
           NULL AS completed_at, NULL AS archived_at, 1 AS created_by
    UNION ALL
    SELECT 'DEMO CORRECTIVO · Sensor de presencia de etiquetadora',
           'La máquina no detecta algunos envases. Revisar alineación, cableado y respuesta del sensor antes de reiniciar la producción.',
           'DEMO-MAQ-002', 'En curso', 12, 'medium', DATE_SUB(CURRENT_DATE, INTERVAL 1 DAY),
           CONCAT(DATE_ADD(CURRENT_DATE, INTERVAL 2 DAY), ' 23:59:59'), DATE_SUB(NOW(), INTERVAL 1 DAY),
           FALSE, NULL, NULL, 1
    UNION ALL
    SELECT 'DEMO CORRECTIVO · Ajustar guía de la flejadora',
           'Corregir el desplazamiento lateral de la guía y verificar el centrado del fleje en una prueba de ciclo.',
           'DEMO-MAQ-003', 'Plan', 1, 'low', CURRENT_DATE,
           CONCAT(DATE_ADD(CURRENT_DATE, INTERVAL 25 DAY), ' 23:59:59'), NOW(),
           FALSE, NULL, NULL, 1
    UNION ALL
    SELECT 'DEMO CORRECTIVO · Sustituir junta de la llenadora',
           'Intervención terminada: se sustituyó la junta de la bomba y se comprobó la estanqueidad durante el ciclo de prueba.',
           'DEMO-MAQ-001', 'Hecho', 11, 'high', DATE_SUB(CURRENT_DATE, INTERVAL 14 DAY),
           CONCAT(DATE_SUB(CURRENT_DATE, INTERVAL 10 DAY), ' 23:59:59'), DATE_SUB(NOW(), INTERVAL 14 DAY),
           TRUE, DATE_SUB(NOW(), INTERVAL 7 DAY), NULL, 1
    UNION ALL
    SELECT 'DEMO CORRECTIVO · Vibración en motor de la línea',
           'Revisar fijaciones y rodamientos del motor. Registrar la causa encontrada y confirmar si requiere una parada de línea.',
           'DEMO-LIN-001', 'Pendiente', 1, 'high', DATE_SUB(CURRENT_DATE, INTERVAL 5 DAY),
           CONCAT(DATE_SUB(CURRENT_DATE, INTERVAL 2 DAY), ' 23:59:59'), DATE_SUB(NOW(), INTERVAL 5 DAY),
           FALSE, NULL, NULL, 1
) AS demo
INNER JOIN assets a ON a.code = demo.asset_code AND a.active = TRUE
INNER JOIN task_boards b ON b.empresa_id = a.empresa_id AND b.id = 1 AND b.activo = TRUE
INNER JOIN task_lists l ON l.board_id = b.id AND l.nombre = demo.list_name
INNER JOIN users u ON u.id = demo.assigned_user_id AND u.activo = TRUE
WHERE NOT EXISTS (
    SELECT 1 FROM tasks existente
    WHERE existente.asset_id = a.id
      AND existente.maintenance_type = 'corrective'
      AND existente.title = demo.title
);

INSERT INTO task_checklist_items (task_id, nombre, position, es_fijo)
SELECT t.id, pasos.nombre, pasos.position, TRUE
FROM tasks t
CROSS JOIN (
    SELECT 0 AS position, 'Estudio' AS nombre
    UNION ALL SELECT 1, 'Preparación'
    UNION ALL SELECT 2, 'Ejecución'
    UNION ALL SELECT 3, 'Feedback'
    UNION ALL SELECT 4, 'Negociación'
    UNION ALL SELECT 5, 'Solución de problemas'
    UNION ALL SELECT 6, 'Cierre'
) pasos
WHERE t.maintenance_type = 'corrective'
  AND t.title LIKE 'DEMO CORRECTIVO · %'
  AND NOT EXISTS (SELECT 1 FROM task_checklist_items ci WHERE ci.task_id = t.id);
