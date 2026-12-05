-- Añade una persona responsable a cada departamento del catálogo global.
-- Puede ejecutarse varias veces; conserva los registros y relaciones actuales.
USE icare;

SET @existe_columna_responsable_departamento := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'departamentos'
      AND COLUMN_NAME = 'responsible_user_id'
);
SET @sql_columna_responsable_departamento := IF(
    @existe_columna_responsable_departamento = 0,
    'ALTER TABLE departamentos ADD COLUMN responsible_user_id INT UNSIGNED NULL AFTER nombre',
    'SELECT 1'
);
PREPARE stmt_columna_responsable_departamento FROM @sql_columna_responsable_departamento;
EXECUTE stmt_columna_responsable_departamento;
DEALLOCATE PREPARE stmt_columna_responsable_departamento;

SET @existe_indice_responsable_departamento := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'departamentos'
      AND INDEX_NAME = 'idx_departamentos_responsible_user_id'
);
SET @sql_indice_responsable_departamento := IF(
    @existe_indice_responsable_departamento = 0,
    'CREATE INDEX idx_departamentos_responsible_user_id ON departamentos (responsible_user_id)',
    'SELECT 1'
);
PREPARE stmt_indice_responsable_departamento FROM @sql_indice_responsable_departamento;
EXECUTE stmt_indice_responsable_departamento;
DEALLOCATE PREPARE stmt_indice_responsable_departamento;

SET @existe_fk_responsable_departamento := (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'departamentos'
      AND CONSTRAINT_NAME = 'fk_departamentos_responsible_user'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql_fk_responsable_departamento := IF(
    @existe_fk_responsable_departamento = 0,
    'ALTER TABLE departamentos ADD CONSTRAINT fk_departamentos_responsible_user FOREIGN KEY (responsible_user_id) REFERENCES users(id) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_fk_responsable_departamento FROM @sql_fk_responsable_departamento;
EXECUTE stmt_fk_responsable_departamento;
DEALLOCATE PREPARE stmt_fk_responsable_departamento;

-- Da acceso de lectura al nuevo campo mediante la tabla Departamentos de Setting.
