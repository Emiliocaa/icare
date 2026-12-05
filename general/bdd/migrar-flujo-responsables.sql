SET NAMES utf8mb4;
ALTER TABLE tasks ADD COLUMN IF NOT EXISTS validated_at DATETIME NULL,
 ADD COLUMN IF NOT EXISTS validated_by INT UNSIGNED NULL,
 ADD COLUMN IF NOT EXISTS blocked_reason VARCHAR(500) NULL,
 ADD COLUMN IF NOT EXISTS effort_hours DECIMAL(10,2) NULL;
ALTER TABLE service_plans ADD COLUMN IF NOT EXISTS recurrence_basis ENUM('scheduled','completed') NOT NULL DEFAULT 'scheduled';
ALTER TABLE service_plans ADD COLUMN IF NOT EXISTS checklist_template_id INT UNSIGNED NULL;
CREATE TABLE IF NOT EXISTS task_execution_reports (
 task_id INT UNSIGNED PRIMARY KEY,
 performed_at DATE NOT NULL,
 performed_by INT UNSIGNED NOT NULL,
 result ENUM('resolved','partial','follow_up') NOT NULL,
 work_done TEXT NOT NULL,
 labor_minutes INT UNSIGNED NOT NULL DEFAULT 0,
 downtime_minutes INT UNSIGNED NOT NULL DEFAULT 0,
 provider_name VARCHAR(180) NULL,
 cost DECIMAL(12,2) NOT NULL DEFAULT 0,
 parts TEXT NULL,
 review_note TEXT NULL,
 review_state ENUM('draft','submitted','returned','validated') NOT NULL DEFAULT 'draft',
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE RESTRICT,
 FOREIGN KEY(performed_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS task_operation_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 task_id INT UNSIGNED NOT NULL,
 changed_by INT UNSIGNED NULL,
 event VARCHAR(50) NOT NULL,
 detail TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX(task_id,created_at),
 FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS task_dependencies (
 task_id INT UNSIGNED NOT NULL,
 depends_on_id INT UNSIGNED NOT NULL,
 created_by INT UNSIGNED NOT NULL,
 PRIMARY KEY(task_id,depends_on_id),
 FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE RESTRICT,
 FOREIGN KEY(depends_on_id) REFERENCES tasks(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS task_job_runs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 job_name VARCHAR(80) NOT NULL,
 started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 finished_at DATETIME NULL,
 status ENUM('running','success','error') NOT NULL DEFAULT 'running',
 detail TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS task_evidence (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 task_id INT UNSIGNED NOT NULL,
 original_name VARCHAR(180) NOT NULL,
 stored_name CHAR(64) NOT NULL,
 mime_type VARCHAR(80) NOT NULL,
 uploaded_by INT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS task_step_templates (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 empresa_id INT UNSIGNED NOT NULL,
 departamento_id INT UNSIGNED NOT NULL,
 title VARCHAR(120) NOT NULL,
 steps_json TEXT NOT NULL,
 created_by INT UNSIGNED NOT NULL,
 FOREIGN KEY(empresa_id) REFERENCES empresas(id) ON DELETE RESTRICT,
 FOREIGN KEY(departamento_id) REFERENCES departamentos(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO tablas_panel(codigo,nombre,activa) VALUES
 ('task_execution_reports','Informes de intervención',1),
 ('task_operation_history','Historial de operaciones',1),
 ('task_dependencies','Dependencias de tareas',1),
 ('task_evidence','Evidencias de trabajos',1),
 ('task_step_templates','Plantillas de pasos',1),
 ('task_job_runs','Ejecuciones automáticas',1)
ON DUPLICATE KEY UPDATE nombre=VALUES(nombre);
INSERT INTO modulo_tablas(modulo_id,tabla_id,orden)
 SELECT m.id,tp.id,20 FROM modulos m CROSS JOIN tablas_panel tp
 WHERE m.codigo='task' AND tp.codigo IN ('task_execution_reports','task_operation_history','task_dependencies','task_evidence','task_step_templates','task_job_runs')
ON DUPLICATE KEY UPDATE orden=VALUES(orden);
INSERT INTO usuario_tabla_permisos(user_id,tabla_id,puede_leer,puede_crear,puede_editar,puede_eliminar)
 SELECT u.id,tp.id,1,0,0,0 FROM users u INNER JOIN role r ON r.id_role=u.id_role CROSS JOIN tablas_panel tp
 WHERE r.role='administrador' AND tp.codigo IN ('task_execution_reports','task_operation_history','task_dependencies','task_evidence','task_step_templates','task_job_runs')
ON DUPLICATE KEY UPDATE puede_leer=1;
