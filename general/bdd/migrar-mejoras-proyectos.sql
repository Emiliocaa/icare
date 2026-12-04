-- Campos de gestión, objetivos y completado explícito para proyectos.
-- Ejecutar una vez sobre icare después de migrar-proyectos.sql.
USE icare;
SET NAMES utf8mb4;

ALTER TABLE projects
    ADD COLUMN IF NOT EXISTS code VARCHAR(20) NULL AFTER id,
    ADD COLUMN IF NOT EXISTS priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium' AFTER color,
    ADD COLUMN IF NOT EXISTS objective TEXT NULL AFTER description,
    ADD COLUMN IF NOT EXISTS target_cost DECIMAL(14,2) NULL AFTER objective,
    ADD COLUMN IF NOT EXISTS target_price DECIMAL(14,2) NULL AFTER target_cost,
    ADD COLUMN IF NOT EXISTS currency CHAR(3) NOT NULL DEFAULT 'EUR' AFTER target_price,
    ADD COLUMN IF NOT EXISTS completed_at DATETIME NULL AFTER active;

UPDATE projects
SET code = CONCAT('PY', LPAD(id, 3, '0'))
WHERE code IS NULL OR code = '';

-- Azul inicial para proyectos raíz; solo se actualiza el antiguo color predeterminado.
UPDATE projects
SET color = '#9DB2F3'
WHERE parent_project_id IS NULL AND color = '#e9f1eb';

ALTER TABLE projects ALTER COLUMN color SET DEFAULT '#9DB2F3';

-- El índice se crea solo si todavía no existe para permitir repetir la migración.
SET @indice_codigo_proyecto = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'projects' AND index_name = 'uq_projects_code'
);
SET @sql_indice_codigo_proyecto = IF(
    @indice_codigo_proyecto = 0,
    'CREATE UNIQUE INDEX uq_projects_code ON projects (code)',
    'SELECT 1'
);
PREPARE stmt_indice_codigo_proyecto FROM @sql_indice_codigo_proyecto;
EXECUTE stmt_indice_codigo_proyecto;
DEALLOCATE PREPARE stmt_indice_codigo_proyecto;

CREATE TABLE IF NOT EXISTS project_status_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    status ENUM('completed', 'reopened', 'deactivated', 'reactivated') NOT NULL,
    changed_by INT UNSIGNED NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_project_status_history_project (project_id, changed_at),
    CONSTRAINT fk_project_status_history_project FOREIGN KEY (project_id)
        REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_project_status_history_user FOREIGN KEY (changed_by)
        REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

INSERT INTO project_status_history (project_id, status, changed_by)
SELECT p.id, 'completed', p.created_by
FROM projects p
WHERE p.completed_at IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM project_status_history h
      WHERE h.project_id = p.id AND h.status = 'completed'
  );

INSERT INTO tablas_panel (codigo, nombre, activa)
VALUES ('project_status_history', 'Historial de proyectos', TRUE)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), activa = TRUE;

INSERT INTO modulo_tablas (modulo_id, tabla_id, orden)
SELECT m.id, tp.id, 8
FROM modulos m
CROSS JOIN tablas_panel tp
WHERE m.codigo = 'task' AND tp.codigo = 'project_status_history'
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

INSERT INTO usuario_tabla_permisos
    (user_id, tabla_id, puede_leer, puede_crear, puede_editar, puede_eliminar)
SELECT u.id, tp.id, TRUE, FALSE, FALSE, FALSE
FROM users u
CROSS JOIN tablas_panel tp
WHERE tp.codigo = 'project_status_history'
ON DUPLICATE KEY UPDATE puede_leer = TRUE;
