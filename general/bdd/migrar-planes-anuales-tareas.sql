-- Planes anuales de tareas y columnas base en todas las pizarras.
-- Ejecutar después de migrar-tareas-tableros.sql sobre la base icare.
USE icare;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS task_annual_plans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    board_id INT UNSIGNED NOT NULL,
    empresa_id INT UNSIGNED NOT NULL,
    departamento_id INT UNSIGNED NOT NULL,
    assigned_user_id INT UNSIGNED NULL,
    title VARCHAR(100) NOT NULL,
    description VARCHAR(1000) NOT NULL DEFAULT '',
    month_of_year TINYINT UNSIGNED NOT NULL,
    day_of_month TINYINT UNSIGNED NOT NULL,
    notice_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_task_annual_plans_board_active (board_id, active),
    INDEX idx_task_annual_plans_company_department (empresa_id, departamento_id, active),
    CONSTRAINT fk_task_annual_plan_board FOREIGN KEY (board_id)
        REFERENCES task_boards(id) ON DELETE CASCADE,
    CONSTRAINT fk_task_annual_plan_company FOREIGN KEY (empresa_id)
        REFERENCES empresas(id) ON DELETE CASCADE,
    CONSTRAINT fk_task_annual_plan_department FOREIGN KEY (departamento_id)
        REFERENCES departamentos(id) ON DELETE RESTRICT,
    CONSTRAINT fk_task_annual_plan_assignee FOREIGN KEY (assigned_user_id)
        REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_task_annual_plan_creator FOREIGN KEY (created_by)
        REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

SET @task_annual_plan_id_column := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tasks' AND COLUMN_NAME = 'annual_plan_id'
);
SET @task_annual_plan_id_sql := IF(
    @task_annual_plan_id_column = 0,
    'ALTER TABLE tasks ADD COLUMN annual_plan_id INT UNSIGNED NULL',
    'SELECT 1'
);
PREPARE task_annual_plan_id_stmt FROM @task_annual_plan_id_sql;
EXECUTE task_annual_plan_id_stmt;
DEALLOCATE PREPARE task_annual_plan_id_stmt;

SET @task_annual_plan_year_column := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tasks' AND COLUMN_NAME = 'annual_plan_year'
);
SET @task_annual_plan_year_sql := IF(
    @task_annual_plan_year_column = 0,
    'ALTER TABLE tasks ADD COLUMN annual_plan_year SMALLINT UNSIGNED NULL',
    'SELECT 1'
);
PREPARE task_annual_plan_year_stmt FROM @task_annual_plan_year_sql;
EXECUTE task_annual_plan_year_stmt;
DEALLOCATE PREPARE task_annual_plan_year_stmt;

SET @task_annual_plan_unique_index := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tasks' AND INDEX_NAME = 'uq_tasks_annual_plan_year'
);
SET @task_annual_plan_unique_sql := IF(
    @task_annual_plan_unique_index = 0,
    'ALTER TABLE tasks ADD UNIQUE INDEX uq_tasks_annual_plan_year (annual_plan_id, annual_plan_year)',
    'SELECT 1'
);
PREPARE task_annual_plan_unique_stmt FROM @task_annual_plan_unique_sql;
EXECUTE task_annual_plan_unique_stmt;
DEALLOCATE PREPARE task_annual_plan_unique_stmt;

SET @task_annual_plan_fk := (
    SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'tasks' AND CONSTRAINT_NAME = 'fk_tasks_annual_plan'
);
SET @task_annual_plan_fk_sql := IF(
    @task_annual_plan_fk = 0,
    'ALTER TABLE tasks ADD CONSTRAINT fk_tasks_annual_plan FOREIGN KEY (annual_plan_id) REFERENCES task_annual_plans(id) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE task_annual_plan_fk_stmt FROM @task_annual_plan_fk_sql;
EXECUTE task_annual_plan_fk_stmt;
DEALLOCATE PREPARE task_annual_plan_fk_stmt;

-- Solo normaliza las pizarras que aún no tienen todas las cinco columnas base.
-- Así, volver a ejecutar la migración no cambia órdenes que se hayan movido a mano.
CREATE TEMPORARY TABLE tmp_task_boards_missing_base (
    board_id INT UNSIGNED PRIMARY KEY
) ENGINE=MEMORY;

INSERT INTO tmp_task_boards_missing_base (board_id)
SELECT b.id
FROM task_boards b
WHERE EXISTS (
    SELECT 1 FROM (
        SELECT 'Idea' AS nombre
        UNION ALL SELECT 'Plan'
        UNION ALL SELECT 'Pendiente'
        UNION ALL SELECT 'En curso'
        UNION ALL SELECT 'Hecho'
    ) base
    WHERE NOT EXISTS (
        SELECT 1 FROM task_lists l
        WHERE l.board_id = b.id AND LOWER(TRIM(l.nombre)) = LOWER(base.nombre)
    )
);

INSERT INTO task_lists (board_id, nombre, position)
SELECT b.board_id, base.nombre, base.position
FROM tmp_task_boards_missing_base b
CROSS JOIN (
    SELECT 'Idea' AS nombre, 0 AS position
    UNION ALL SELECT 'Plan', 1
    UNION ALL SELECT 'Pendiente', 2
    UNION ALL SELECT 'En curso', 3
    UNION ALL SELECT 'Hecho', 4
) base
WHERE NOT EXISTS (
    SELECT 1 FROM task_lists l
    WHERE l.board_id = b.board_id AND LOWER(TRIM(l.nombre)) = LOWER(base.nombre)
);

CREATE TEMPORARY TABLE tmp_task_lists_base_order AS
SELECT l.id AS list_id,
    CASE LOWER(TRIM(l.nombre))
        WHEN 'idea' THEN 0
        WHEN 'plan' THEN 1
        WHEN 'pendiente' THEN 2
        WHEN 'en curso' THEN 3
        WHEN 'hecho' THEN 4
        ELSE 5 + (
            SELECT COUNT(*) - 1
            FROM task_lists other_list
            WHERE other_list.board_id = l.board_id
                AND LOWER(TRIM(other_list.nombre)) NOT IN ('idea', 'plan', 'pendiente', 'en curso', 'hecho')
                AND (other_list.position < l.position OR (other_list.position = l.position AND other_list.id <= l.id))
        )
    END AS new_position
FROM task_lists l
INNER JOIN tmp_task_boards_missing_base b ON b.board_id = l.board_id;

UPDATE task_lists l
INNER JOIN tmp_task_lists_base_order new_order ON new_order.list_id = l.id
SET l.position = new_order.new_position;

DROP TEMPORARY TABLE tmp_task_lists_base_order;
DROP TEMPORARY TABLE tmp_task_boards_missing_base;
