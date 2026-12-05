-- Base inicial para el módulo Tareas: departamentos, pizarras, listas y tarjetas.
-- Ejecutar una vez sobre la base existente después de una copia de seguridad.
USE icare;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS departamentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    responsible_user_id INT UNSIGNED NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_departamentos_empresa_nombre (empresa_id, nombre),
    INDEX idx_departamentos_empresa_activo (empresa_id, activo),
    INDEX idx_departamentos_responsible_user_id (responsible_user_id),
    CONSTRAINT fk_departamentos_empresa FOREIGN KEY (empresa_id)
        REFERENCES empresas(id) ON DELETE CASCADE,
    CONSTRAINT fk_departamentos_responsible_user FOREIGN KEY (responsible_user_id)
        REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

ALTER TABLE usuario_empresa
    ADD COLUMN IF NOT EXISTS departamento_id INT UNSIGNED NULL,
    ADD INDEX IF NOT EXISTS idx_usuario_empresa_department (departamento_id),
    ADD CONSTRAINT fk_usuario_empresa_task_department FOREIGN KEY (departamento_id)
        REFERENCES departamentos(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS task_boards (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT UNSIGNED NOT NULL,
    departamento_id INT UNSIGNED NULL,
    nombre VARCHAR(120) NOT NULL,
    descripcion VARCHAR(500) NULL,
    position INT NOT NULL DEFAULT 0,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    priority_low_color CHAR(7) NOT NULL DEFAULT '#70a58a',
    priority_medium_color CHAR(7) NOT NULL DEFAULT '#e5b64f',
    priority_high_color CHAR(7) NOT NULL DEFAULT '#d76c62',
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_task_boards_company (empresa_id, activo, position),
    INDEX idx_task_boards_department (departamento_id, activo),
    CONSTRAINT fk_task_boards_company FOREIGN KEY (empresa_id)
        REFERENCES empresas(id) ON DELETE CASCADE,
    CONSTRAINT fk_task_boards_department FOREIGN KEY (departamento_id)
        REFERENCES departamentos(id) ON DELETE SET NULL,
    CONSTRAINT fk_task_boards_creator FOREIGN KEY (created_by)
        REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS task_board_members (
    board_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    access_level ENUM('lector', 'editor', 'gestor') NOT NULL DEFAULT 'lector',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (board_id, user_id),
    INDEX idx_task_board_members_user (user_id, board_id),
    CONSTRAINT fk_task_board_members_board FOREIGN KEY (board_id)
        REFERENCES task_boards(id) ON DELETE CASCADE,
    CONSTRAINT fk_task_board_members_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS task_lists (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    board_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    position INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_task_lists_board_name (board_id, nombre),
    INDEX idx_task_lists_board_position (board_id, position),
    CONSTRAINT fk_task_lists_board FOREIGN KEY (board_id)
        REFERENCES task_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

ALTER TABLE tasks
    ADD COLUMN IF NOT EXISTS board_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS list_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS created_by INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS assigned_user_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS position INT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS due_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS completed_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    ADD COLUMN IF NOT EXISTS archived_at DATETIME NULL,
    ADD INDEX IF NOT EXISTS idx_tasks_board_list (board_id, list_id, archived_at, position),
    ADD INDEX IF NOT EXISTS idx_tasks_assignee (assigned_user_id, archived_at, due_at),
    ADD CONSTRAINT fk_tasks_board FOREIGN KEY (board_id)
        REFERENCES task_boards(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_tasks_list FOREIGN KEY (list_id)
        REFERENCES task_lists(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_tasks_creator FOREIGN KEY (created_by)
        REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_tasks_assignee FOREIGN KEY (assigned_user_id)
        REFERENCES users(id) ON DELETE SET NULL;

-- Conserva el propietario histórico como responsable/creador cuando la cuenta existe.
UPDATE tasks t
LEFT JOIN users u ON u.id = t.user_id
SET t.created_by = u.id,
    t.assigned_user_id = u.id
WHERE t.created_by IS NULL AND u.id IS NOT NULL;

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

CREATE TABLE IF NOT EXISTS task_shared_users (
    task_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (task_id, user_id),
    INDEX idx_task_shared_users_user (user_id, task_id),
    CONSTRAINT fk_task_shared_users_task FOREIGN KEY (task_id)
        REFERENCES tasks(id) ON DELETE CASCADE,
    CONSTRAINT fk_task_shared_users_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;
