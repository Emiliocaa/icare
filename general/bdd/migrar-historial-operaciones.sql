DELIMITER $$
CREATE OR REPLACE TRIGGER icare_task_validated_guard BEFORE UPDATE ON tasks FOR EACH ROW
BEGIN
 IF OLD.validated_at IS NOT NULL AND NEW.validated_at IS NOT NULL AND (
 NOT(OLD.title <=> NEW.title) OR NOT(OLD.description <=> NEW.description) OR NOT(OLD.assigned_user_id <=> NEW.assigned_user_id) OR NOT(OLD.due_at <=> NEW.due_at) OR NOT(OLD.start_at <=> NEW.start_at) OR NOT(OLD.priority <=> NEW.priority) OR NOT(OLD.list_id <=> NEW.list_id) OR NOT(OLD.board_id <=> NEW.board_id) OR NOT(OLD.completed_at <=> NEW.completed_at)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='El trabajo esta validado: debe devolverse antes de modificarlo';
 END IF;
END$$
CREATE OR REPLACE TRIGGER icare_task_audit AFTER UPDATE ON tasks FOR EACH ROW
BEGIN
 IF NOT(OLD.title <=> NEW.title) OR NOT(OLD.description <=> NEW.description) OR NOT(OLD.assigned_user_id <=> NEW.assigned_user_id) OR NOT(OLD.due_at <=> NEW.due_at) OR NOT(OLD.start_at <=> NEW.start_at) OR NOT(OLD.priority <=> NEW.priority) OR NOT(OLD.list_id <=> NEW.list_id) OR NOT(OLD.archived_at <=> NEW.archived_at) THEN
  INSERT INTO task_operation_history(task_id,changed_by,event,detail) VALUES(NEW.id,@icare_actor,'Cambio de tarea',JSON_OBJECT('titulo_anterior',OLD.title,'titulo',NEW.title,'usuario_anterior',OLD.assigned_user_id,'usuario',NEW.assigned_user_id,'inicio_anterior',OLD.start_at,'inicio',NEW.start_at,'limite_anterior',OLD.due_at,'limite',NEW.due_at,'importancia_anterior',OLD.priority,'importancia',NEW.priority,'columna_anterior',OLD.list_id,'columna',NEW.list_id,'archivo',NEW.archived_at));
 END IF;
END$$
DELIMITER ;
