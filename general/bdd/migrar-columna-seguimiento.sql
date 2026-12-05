-- Separa las intervenciones terminadas que requieren continuidad de Hecho.
INSERT INTO task_lists (board_id, nombre, position)
SELECT b.id, 'Seguimiento', COALESCE(MAX(l.position), -1) + 1
FROM task_boards b
LEFT JOIN task_lists l ON l.board_id = b.id
WHERE NOT EXISTS (
    SELECT 1 FROM task_lists existente
    WHERE existente.board_id = b.id
      AND LOWER(TRIM(existente.nombre)) = 'seguimiento'
)
GROUP BY b.id;
