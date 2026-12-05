-- Activos jerarquicos y planes periodicos de servicio para el modulo Tareas.
-- Ejecutar una vez sobre icare despues de migrar-tareas-tableros.sql,
-- migrar-planes-anuales-tareas.sql y migrar-proyectos.sql.
USE icare;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS assets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT UNSIGNED NOT NULL,
    departamento_id INT UNSIGNED NULL,
    parent_asset_id INT UNSIGNED NULL,
    code VARCHAR(40) NULL,
    name VARCHAR(150) NOT NULL,
    asset_type VARCHAR(60) NOT NULL DEFAULT 'equipo',
    location VARCHAR(180) NULL,
    manufacturer VARCHAR(120) NULL,
    model VARCHAR(120) NULL,
    serial_number VARCHAR(120) NULL,
    installed_at DATE NULL,
    notes TEXT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_assets_company_code (empresa_id, code),
    INDEX idx_assets_company_active (empresa_id, active, parent_asset_id, name),
    INDEX idx_assets_department (departamento_id),
    CONSTRAINT fk_assets_company FOREIGN KEY (empresa_id)
        REFERENCES empresas(id) ON DELETE CASCADE,
    CONSTRAINT fk_assets_department FOREIGN KEY (departamento_id)
        REFERENCES departamentos(id) ON DELETE SET NULL,
    CONSTRAINT fk_assets_parent FOREIGN KEY (parent_asset_id)
        REFERENCES assets(id) ON DELETE SET NULL,
    CONSTRAINT fk_assets_creator FOREIGN KEY (created_by)
        REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS service_plans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    board_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NULL,
    frequency_value SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    frequency_unit ENUM('days', 'weeks', 'months', 'years') NOT NULL DEFAULT 'months',
    notice_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    next_due_at DATE NOT NULL,
    execution_type ENUM('internal', 'external') NOT NULL DEFAULT 'internal',
    provider_name VARCHAR(180) NULL,
    assigned_user_id INT UNSIGNED NULL,
    priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_service_plans_due (active, next_due_at),
    INDEX idx_service_plans_asset (asset_id, active, title),
    INDEX idx_service_plans_board (board_id, active),
    CONSTRAINT fk_service_plans_asset FOREIGN KEY (asset_id)
        REFERENCES assets(id) ON DELETE RESTRICT,
    CONSTRAINT fk_service_plans_board FOREIGN KEY (board_id)
        REFERENCES task_boards(id) ON DELETE RESTRICT,
    CONSTRAINT fk_service_plans_assignee FOREIGN KEY (assigned_user_id)
        REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_service_plans_creator FOREIGN KEY (created_by)
        REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS service_plan_occurrences (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_plan_id INT UNSIGNED NOT NULL,
    scheduled_for DATE NOT NULL,
    task_id INT UNSIGNED NULL,
    generated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_service_occurrence_date (service_plan_id, scheduled_for),
    UNIQUE KEY uq_service_occurrence_task (task_id),
    INDEX idx_service_occurrences_plan_date (service_plan_id, scheduled_for),
    CONSTRAINT fk_service_occurrences_plan FOREIGN KEY (service_plan_id)
        REFERENCES service_plans(id) ON DELETE RESTRICT,
    CONSTRAINT fk_service_occurrences_task FOREIGN KEY (task_id)
        REFERENCES tasks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

-- Las intervenciones correctivas son tareas normales de la pizarra, vinculadas
-- al activo para conservar su trazabilidad incluso después de completarlas.
ALTER TABLE tasks
    ADD COLUMN IF NOT EXISTS asset_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS maintenance_type ENUM('standard', 'corrective') NOT NULL DEFAULT 'standard',
    ADD INDEX IF NOT EXISTS idx_tasks_asset_maintenance (asset_id, maintenance_type, archived_at, due_at);

SET @icare_fk_tasks_asset = (
    SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'tasks' AND CONSTRAINT_NAME = 'fk_tasks_asset'
);
SET @icare_sql_tasks_asset = IF(
    @icare_fk_tasks_asset = 0,
    'ALTER TABLE tasks ADD CONSTRAINT fk_tasks_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE RESTRICT',
    'SELECT 1'
);
PREPARE icare_stmt_tasks_asset FROM @icare_sql_tasks_asset;
EXECUTE icare_stmt_tasks_asset;
DEALLOCATE PREPARE icare_stmt_tasks_asset;

ALTER TABLE tasks
    ADD COLUMN IF NOT EXISTS service_plan_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS service_scheduled_for DATE NULL,
    ADD INDEX IF NOT EXISTS idx_tasks_service_plan (service_plan_id, service_scheduled_for);

SET @icare_fk_tasks_service_plan = (
    SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'tasks' AND CONSTRAINT_NAME = 'fk_tasks_service_plan'
);
SET @icare_sql_tasks_service_plan = IF(
    @icare_fk_tasks_service_plan = 0,
    'ALTER TABLE tasks ADD CONSTRAINT fk_tasks_service_plan FOREIGN KEY (service_plan_id) REFERENCES service_plans(id) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE icare_stmt_tasks_service_plan FROM @icare_sql_tasks_service_plan;
EXECUTE icare_stmt_tasks_service_plan;
DEALLOCATE PREPARE icare_stmt_tasks_service_plan;

INSERT INTO tablas_panel (codigo, nombre, activa)
VALUES
    ('assets', 'Activos', TRUE),
    ('service_plans', 'Servicios planificados', TRUE),
    ('service_plan_occurrences', 'Ejecuciones de servicios', TRUE)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), activa = TRUE;

INSERT INTO modulo_tablas (modulo_id, tabla_id, orden)
SELECT m.id, tp.id,
    CASE tp.codigo
        WHEN 'assets' THEN 8
        WHEN 'service_plans' THEN 9
        WHEN 'service_plan_occurrences' THEN 10
    END
FROM modulos m
CROSS JOIN tablas_panel tp
WHERE m.codigo = 'task'
    AND tp.codigo IN ('assets', 'service_plans', 'service_plan_occurrences')
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

INSERT INTO usuario_tabla_permisos
    (user_id, tabla_id, puede_leer, puede_crear, puede_editar, puede_eliminar)
SELECT u.id, tp.id, TRUE, FALSE, FALSE, FALSE
FROM users u
INNER JOIN `role` r ON r.id_role = u.id_role AND r.`role` = 'administrador'
CROSS JOIN tablas_panel tp
WHERE tp.codigo IN ('assets', 'service_plans', 'service_plan_occurrences')
ON DUPLICATE KEY UPDATE puede_leer = TRUE;
