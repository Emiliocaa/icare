-- Crea proyectos jerárquicos y permite asociar una tarea a varios proyectos.
-- Ejecutar sobre icare después de migrar-tareas-tableros.sql y migrar-planes-anuales-tareas.sql.
USE icare;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS projects (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT UNSIGNED NOT NULL,
    departamento_id INT UNSIGNED NULL,
    parent_project_id INT UNSIGNED NULL,
    title VARCHAR(150) NOT NULL,
    description VARCHAR(2000) NOT NULL DEFAULT '',
    color CHAR(7) NOT NULL DEFAULT '#9DB2F3',
    responsible_user_id INT UNSIGNED NULL,
    start_at DATE NULL,
    due_at DATE NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    INDEX idx_projects_company_active (empresa_id, active, sort_order),
    INDEX idx_projects_parent_order (parent_project_id, sort_order, start_at),
    INDEX idx_projects_department (departamento_id),
    CONSTRAINT fk_projects_company FOREIGN KEY (empresa_id)
        REFERENCES empresas(id) ON DELETE CASCADE,
    CONSTRAINT fk_projects_department FOREIGN KEY (departamento_id)
        REFERENCES departamentos(id) ON DELETE SET NULL,
    CONSTRAINT fk_projects_parent FOREIGN KEY (parent_project_id)
        REFERENCES projects(id) ON DELETE SET NULL,
    CONSTRAINT fk_projects_responsible FOREIGN KEY (responsible_user_id)
        REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_projects_creator FOREIGN KEY (created_by)
        REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

ALTER TABLE projects
    ADD COLUMN IF NOT EXISTS color CHAR(7) NOT NULL DEFAULT '#9DB2F3' AFTER description;

CREATE TABLE IF NOT EXISTS project_tasks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    task_id INT UNSIGNED NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_project_tasks_pair (project_id, task_id),
    INDEX idx_project_tasks_task (task_id),
    INDEX idx_project_tasks_project_order (project_id, sort_order, id),
    CONSTRAINT fk_project_tasks_project FOREIGN KEY (project_id)
        REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_project_tasks_task FOREIGN KEY (task_id)
        REFERENCES tasks(id) ON DELETE CASCADE,
    CONSTRAINT fk_project_tasks_creator FOREIGN KEY (created_by)
        REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

ALTER TABLE tasks
    ADD COLUMN IF NOT EXISTS start_at DATE NULL;

UPDATE tasks t
INNER JOIN task_annual_plans ap ON ap.id = t.annual_plan_id
SET t.start_at = DATE_SUB(DATE(t.due_at), INTERVAL ap.notice_days DAY)
WHERE t.start_at IS NULL AND t.due_at IS NOT NULL;

INSERT INTO tablas_panel (codigo, nombre, activa)
VALUES
    ('projects', 'Proyectos', TRUE),
    ('project_tasks', 'Tareas asociadas a proyectos', TRUE)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), activa = TRUE;

INSERT INTO modulo_tablas (modulo_id, tabla_id, orden)
SELECT m.id, tp.id, CASE tp.codigo WHEN 'projects' THEN 6 ELSE 7 END
FROM modulos m
CROSS JOIN tablas_panel tp
WHERE m.codigo = 'task' AND tp.codigo IN ('projects', 'project_tasks')
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

INSERT INTO usuario_tabla_permisos
    (user_id, tabla_id, puede_leer, puede_crear, puede_editar, puede_eliminar)
SELECT u.id, tp.id, TRUE, FALSE, FALSE, FALSE
FROM users u
CROSS JOIN tablas_panel tp
WHERE tp.codigo IN ('projects', 'project_tasks')
ON DUPLICATE KEY UPDATE puede_leer = TRUE;

UPDATE modulos
SET nombre = 'Proyectos - Tareas', descripcion = 'Organización de proyectos y ejecución de tareas.'
WHERE codigo = 'task';
