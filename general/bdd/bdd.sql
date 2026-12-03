-- creamos la bdd y espeficifamos la codificacion de caracteres y en las busquedas no distinguimos entre mayusculas y minusculas, tildes,...
CREATE DATABASE IF NOT EXISTS icare
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE icare;

-- catalogo de roles de usuario
CREATE TABLE IF NOT EXISTS `role`(
    id_role INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `role` VARCHAR(50) NOT NULL,
    UNIQUE KEY uq_role_name (`role`)
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

INSERT IGNORE INTO `role` (`role`)
VALUES ('usuario'), ('administrador');

-- tabla para usuarios 
CREATE TABLE IF NOT EXISTS users(
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(20) NOT NULL,
    surnames VARCHAR(40) NOT NULL,
    email VARCHAR(40) NOT NULL,
    password VARCHAR(100) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_role INT UNSIGNED NOT NULL DEFAULT 1,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE KEY uq_users_email (email),
    INDEX idx_users_id_role (id_role),
    CONSTRAINT fk_users_role
        FOREIGN KEY (id_role) REFERENCES `role`(id_role)
)  ENGINE=InnoDB

DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS activo BOOLEAN NOT NULL DEFAULT TRUE;

-- tabla para empresas
CREATE TABLE IF NOT EXISTS empresas(
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    activa BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

-- relacion de usuarios con empresas
CREATE TABLE IF NOT EXISTS usuario_empresa(
    user_id INT UNSIGNED NOT NULL,
    empresa_id INT UNSIGNED NOT NULL,
    rol VARCHAR(50) NOT NULL,
    PRIMARY KEY (user_id, empresa_id),
    INDEX idx_usuario_empresa_empresa_id (empresa_id),
    CONSTRAINT fk_usuario_empresa_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_usuario_empresa_empresa
        FOREIGN KEY (empresa_id) REFERENCES empresas(id)
        ON DELETE CASCADE
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

-- tabla para tokens de activacion de usuarios
CREATE TABLE IF NOT EXISTS activaciones(
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    expira_en DATETIME NOT NULL,
    usado_en DATETIME NULL,
    UNIQUE KEY uq_activaciones_token_hash (token_hash),
    INDEX idx_activaciones_user_id (user_id),
    CONSTRAINT fk_activaciones_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

-- tabla para registrar tareas
CREATE TABLE IF NOT EXISTS tasks(
    id Int UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(100) NOT NULL,
    description VARCHAR(1000) NOT NULL,
    user_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    end_task BOOLEAN NOT NULL DEFAULT false
)  ENGINE=InnoDB

DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

-- tabla para guardar los datos enviados desde el formulario de contacto
CREATE TABLE IF NOT EXISTS contact_requests(
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    email VARCHAR(200) NOT NULL,
    perfil ENUM('Empresa','Particular') NOT NULL,
    empresa VARCHAR(200) NULL,
    cargo VARCHAR(150) NULL,
    servicio ENUM('Coaching','Formación','Datos','IA') NOT NULL,
    telefono VARCHAR(40) NULL,
    mensaje VARCHAR(4000) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    users_id INT UNSIGNED NULL,
    INDEX idx_contact_requests_users_id (users_id),
    CONSTRAINT fk_contact_requests_users
        FOREIGN KEY (users_id) REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

-- Catalogo de modulos/aplicaciones que se muestran en el panel.
-- Los modulos pueden compartir tablas mediante modulo_tablas.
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

-- Catalogo explicito: evita que el panel exponga automaticamente cualquier
-- tabla fisica que aparezca en la base de datos.
CREATE TABLE IF NOT EXISTS tablas_panel(
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(64) NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    activa BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE KEY uq_tablas_panel_codigo (codigo)
) ENGINE=InnoDB
DEFAULT COLLATE=utf8mb4_unicode_ci CHARSET=utf8mb4;

-- Relacion muchos-a-muchos: una misma tabla puede alimentar varios modulos.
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

-- Herramientas virtuales del panel (no son tablas de negocio).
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

-- Acceso del usuario a cada modulo. El rol global de users sigue siendo
-- para administracion de la plataforma; este rol es especifico del modulo.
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

-- Permisos de tabla por usuario. El alcance de filas (propias, empresa,
-- compartidas) se valida aparte y no se sustituye por estos permisos CRUD.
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

-- Modulo inicial para migrar el panel actual; los siguientes modulos se
-- daran de alta desde administracion sin cambiar el esquema.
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

-- Si el modulo de tareas ya fue creado, comparte la tabla tasks existente.
INSERT INTO modulo_tablas (modulo_id, tabla_id, orden)
SELECT m.id, t.id, 0
FROM modulos m
CROSS JOIN tablas_panel t
WHERE m.codigo = 'task' AND t.codigo = 'tasks'
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

-- Concede acceso inicial equivalente al panel existente. Las cuentas nuevas
-- requeriran asignacion explicita en usuario_modulos y usuario_tabla_permisos.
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

