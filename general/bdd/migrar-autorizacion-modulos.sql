-- Ejecutar en la base existente. Es seguro volver a ejecutarlo para restaurar
-- el acceso inicial de las cuentas existentes. No elimina datos de negocio.

CREATE TABLE IF NOT EXISTS modulos(
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(80) NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    descripcion VARCHAR(500) NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    orden INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_modulos_codigo (codigo),
    INDEX idx_modulos_activo_orden (activo, orden)
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tablas_panel(
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(64) NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    activa BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE KEY uq_tablas_panel_codigo (codigo)
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS modulo_tablas(
    modulo_id INT UNSIGNED NOT NULL,
    tabla_id INT UNSIGNED NOT NULL,
    orden INT NOT NULL DEFAULT 0,
    PRIMARY KEY (modulo_id, tabla_id),
    INDEX idx_modulo_tablas_tabla (tabla_id),
    CONSTRAINT fk_modulo_tablas_modulo
        FOREIGN KEY (modulo_id) REFERENCES modulos(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_modulo_tablas_tabla
        FOREIGN KEY (tabla_id) REFERENCES tablas_panel(id)
        ON DELETE CASCADE
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS elementos_panel(
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(80) NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    tipo ENUM('administracion', 'informe') NOT NULL DEFAULT 'administracion',
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE KEY uq_elementos_panel_codigo (codigo)
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS modulo_elementos(
    modulo_id INT UNSIGNED NOT NULL,
    elemento_id INT UNSIGNED NOT NULL,
    orden INT NOT NULL DEFAULT 0,
    PRIMARY KEY (modulo_id, elemento_id),
    INDEX idx_modulo_elementos_elemento (elemento_id),
    CONSTRAINT fk_modulo_elementos_modulo
        FOREIGN KEY (modulo_id) REFERENCES modulos(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_modulo_elementos_elemento
        FOREIGN KEY (elemento_id) REFERENCES elementos_panel(id)
        ON DELETE CASCADE
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS usuario_modulos(
    user_id INT UNSIGNED NOT NULL,
    modulo_id INT UNSIGNED NOT NULL,
    rol ENUM('lector', 'editor', 'gestor') NOT NULL DEFAULT 'lector',
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, modulo_id),
    INDEX idx_usuario_modulos_modulo (modulo_id),
    CONSTRAINT fk_usuario_modulos_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_usuario_modulos_modulo
        FOREIGN KEY (modulo_id) REFERENCES modulos(id)
        ON DELETE CASCADE
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS usuario_tabla_permisos(
    user_id INT UNSIGNED NOT NULL,
    tabla_id INT UNSIGNED NOT NULL,
    puede_leer BOOLEAN NOT NULL DEFAULT FALSE,
    puede_crear BOOLEAN NOT NULL DEFAULT FALSE,
    puede_editar BOOLEAN NOT NULL DEFAULT FALSE,
    puede_eliminar BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (user_id, tabla_id),
    INDEX idx_usuario_tabla_permisos_tabla (tabla_id),
    CONSTRAINT fk_usuario_tabla_permisos_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_usuario_tabla_permisos_tabla
        FOREIGN KEY (tabla_id) REFERENCES tablas_panel(id)
        ON DELETE CASCADE
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

INSERT INTO modulos (codigo, nombre, descripcion, activo, orden)
VALUES ('panel_icare', 'Panel Icare', 'Gestion de la cuenta y datos actuales de Icare.', TRUE, 0)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), activo = TRUE;

INSERT INTO elementos_panel (codigo, nombre, tipo, activo)
VALUES ('autorizaciones', 'Módulos y permisos', 'administracion', TRUE)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), activo = TRUE;

INSERT INTO modulo_elementos (modulo_id, elemento_id, orden)
SELECT m.id, e.id, 0
FROM modulos m
CROSS JOIN elementos_panel e
WHERE m.codigo = 'panel_icare' AND e.codigo = 'autorizaciones'
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

INSERT INTO tablas_panel (codigo, nombre, activa)
VALUES
    ('users', 'Usuarios', TRUE),
    ('empresas', 'Empresas', TRUE),
    ('usuario_empresa', 'Accesos a empresas', TRUE),
    ('role', 'Roles globales', TRUE),
    ('activaciones', 'Activaciones', TRUE),
    ('tasks', 'Tareas', TRUE),
    ('contact_requests', 'Solicitudes de contacto', TRUE)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), activa = TRUE;

INSERT INTO modulo_tablas (modulo_id, tabla_id, orden)
SELECT m.id, t.id, FIELD(t.codigo, 'users', 'empresas', 'usuario_empresa', 'role', 'activaciones', 'tasks', 'contact_requests')
FROM modulos m
CROSS JOIN tablas_panel t
WHERE m.codigo = 'panel_icare'
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

-- Comparte la tabla tasks con el módulo de tareas si este ya está registrado.
INSERT INTO modulo_tablas (modulo_id, tabla_id, orden)
SELECT m.id, t.id, 0
FROM modulos m
CROSS JOIN tablas_panel t
WHERE m.codigo = 'task' AND t.codigo = 'tasks'
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

INSERT INTO usuario_modulos (user_id, modulo_id, rol, activo)
SELECT u.id, m.id, IF(r.`role` = 'administrador', 'gestor', 'editor'), TRUE
FROM users u
INNER JOIN `role` r ON r.id_role = u.id_role
CROSS JOIN modulos m
WHERE m.codigo = 'panel_icare'
ON DUPLICATE KEY UPDATE rol = VALUES(rol), activo = TRUE;

INSERT INTO usuario_tabla_permisos
    (user_id, tabla_id, puede_leer, puede_crear, puede_editar, puede_eliminar)
SELECT u.id, t.id,
    TRUE,
    IF(r.`role` = 'administrador', TRUE, FALSE),
    IF(r.`role` = 'administrador' OR t.codigo IN ('users', 'tasks', 'contact_requests'), TRUE, FALSE),
    IF(r.`role` = 'administrador', TRUE, FALSE)
FROM users u
INNER JOIN `role` r ON r.id_role = u.id_role
CROSS JOIN tablas_panel t
WHERE 1 = 1
ON DUPLICATE KEY UPDATE
    puede_leer = VALUES(puede_leer),
    puede_crear = VALUES(puede_crear),
    puede_editar = VALUES(puede_editar),
    puede_eliminar = VALUES(puede_eliminar);
