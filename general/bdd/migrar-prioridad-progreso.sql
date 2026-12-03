-- Añade prioridad, colores por pizarra y listas de pasos para las tareas.
-- Ejecutar una vez en instalaciones existentes de la base icare; es repetible.
USE icare;
SET NAMES utf8mb4;

ALTER TABLE tasks
    ADD COLUMN IF NOT EXISTS priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium';

ALTER TABLE task_boards
    ADD COLUMN IF NOT EXISTS priority_low_color CHAR(7) NOT NULL DEFAULT '#70a58a',
    ADD COLUMN IF NOT EXISTS priority_medium_color CHAR(7) NOT NULL DEFAULT '#e5b64f',
    ADD COLUMN IF NOT EXISTS priority_high_color CHAR(7) NOT NULL DEFAULT '#d76c62';

CREATE TABLE IF NOT EXISTS task_checklist_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(180) NOT NULL,
    completado BOOLEAN NOT NULL DEFAULT FALSE,
    es_fijo BOOLEAN NOT NULL DEFAULT FALSE,
    position INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_task_checklist_task_position (task_id, position, id),
    CONSTRAINT fk_task_checklist_task FOREIGN KEY (task_id)
        REFERENCES tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

ALTER TABLE task_checklist_items
    ADD COLUMN IF NOT EXISTS es_fijo BOOLEAN NOT NULL DEFAULT FALSE;

UPDATE task_checklist_items
SET nombre = CASE position
    WHEN 0 THEN 'Estudio'
    WHEN 1 THEN 'Preparación'
    WHEN 2 THEN 'Ejecución'
    WHEN 3 THEN 'Feedback'
    WHEN 4 THEN 'Negociación'
    WHEN 5 THEN 'Solución de problemas'
    WHEN 6 THEN 'Cierre'
    ELSE nombre
END
WHERE es_fijo = TRUE AND position BETWEEN 0 AND 6;


-- Conserva los pasos personalizados existentes detrás de los pasos estándar.
UPDATE task_checklist_items ci
LEFT JOIN task_checklist_items f ON f.task_id = ci.task_id AND f.es_fijo = TRUE
SET ci.position = ci.position + 7
WHERE ci.es_fijo = FALSE AND f.id IS NULL;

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
WHERE NOT EXISTS (
    SELECT 1 FROM task_checklist_items ci
    WHERE ci.task_id = t.id AND ci.nombre = p.nombre AND ci.es_fijo = TRUE
);
