-- Ejecutar después de migrar-colores-tarjetas-tareas.sql.
CREATE TABLE IF NOT EXISTS task_color_palette (
    card_type ENUM('task', 'plan', 'service', 'corrective', 'project') NOT NULL,
    priority ENUM('low', 'medium', 'high') NOT NULL,
    background_color CHAR(7) NOT NULL,
    border_color CHAR(7) NOT NULL,
    PRIMARY KEY (card_type, priority)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conserva los colores personalizados de la primera pizarra configurada.
INSERT IGNORE INTO task_color_palette (card_type, priority, background_color, border_color)
SELECT c.card_type, c.priority, c.background_color, c.border_color
FROM task_board_card_colors c
WHERE c.board_id = (SELECT MIN(board_id) FROM task_board_card_colors);

-- Conserva los colores de proyectos que ya estaban configurados.
INSERT IGNORE INTO task_color_palette (card_type, priority, background_color, border_color)
SELECT 'project', p.priority, p.background_color, p.border_color
FROM task_project_colors p
WHERE p.empresa_id = (SELECT MIN(empresa_id) FROM task_project_colors);

-- La agenda y «Mi trabajo» aún consultan estos tres campos del tablero.
UPDATE task_boards b
LEFT JOIN task_color_palette low_color ON low_color.card_type = 'task' AND low_color.priority = 'low'
LEFT JOIN task_color_palette medium_color ON medium_color.card_type = 'task' AND medium_color.priority = 'medium'
LEFT JOIN task_color_palette high_color ON high_color.card_type = 'task' AND high_color.priority = 'high'
SET b.priority_low_color = COALESCE(low_color.border_color, b.priority_low_color),
    b.priority_medium_color = COALESCE(medium_color.border_color, b.priority_medium_color),
    b.priority_high_color = COALESCE(high_color.border_color, b.priority_high_color);
