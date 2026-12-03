-- Añade y rellena la fecha de finalización para tareas hechas o archivadas.
USE icare;
SET NAMES utf8mb4;

ALTER TABLE tasks
    ADD COLUMN IF NOT EXISTS completed_at DATETIME NULL;

-- Conserva la fecha real de archivo y aproxima las tareas ya hechas con su última actualización.
UPDATE tasks t
LEFT JOIN task_lists l ON l.id = t.list_id
SET t.completed_at = COALESCE(t.archived_at, t.updated_at, t.created_at)
WHERE t.completed_at IS NULL
  AND (
      t.archived_at IS NOT NULL
      OR t.end_task = TRUE
      OR LOWER(TRIM(COALESCE(l.nombre, ''))) IN ('hecho', 'hecha', 'completado', 'completada', 'finalizado', 'finalizada', 'done')
  );
