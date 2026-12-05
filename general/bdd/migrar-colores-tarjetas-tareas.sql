CREATE TABLE IF NOT EXISTS task_board_card_colors (
    board_id INT UNSIGNED NOT NULL,
    card_type ENUM('task', 'plan', 'service', 'corrective') NOT NULL,
    priority ENUM('low', 'medium', 'high') NOT NULL,
    background_color CHAR(7) NOT NULL,
    border_color CHAR(7) NOT NULL,
    PRIMARY KEY (board_id, card_type, priority),
    CONSTRAINT fk_task_board_card_colors_board FOREIGN KEY (board_id)
        REFERENCES task_boards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS task_project_colors (
    empresa_id INT UNSIGNED NOT NULL,
    priority ENUM('low', 'medium', 'high') NOT NULL,
    background_color CHAR(7) NOT NULL,
    border_color CHAR(7) NOT NULL,
    PRIMARY KEY (empresa_id, priority),
    CONSTRAINT fk_task_project_colors_company FOREIGN KEY (empresa_id)
        REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
