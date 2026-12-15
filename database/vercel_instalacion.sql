-- =====================================================================
--  BIBLIOTECA DIGITAL ESCOLAR - Instalación para producción
--  Archivo: database/instalacion_produccion.sql
--
--  Crea todas las tablas y carga los datos iniciales (roles, años y las
--  25 divisiones). NO incluye datos de prueba ni ciclo lectivo: el ciclo
--  se crea desde el panel de administración (Ciclos lectivos).
--
--  CÓMO USARLO: en phpMyAdmin, primero SELECCIONAR la base de datos del
--  hosting (a la izquierda) y después usar la pestaña Importar.
--  Ejecutarlo UNA sola vez, sobre una base vacía.
-- =====================================================================

-- ---------------------------------------------------------------------
CREATE TABLE ciclos_lectivos (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  anio_lectivo   SMALLINT UNSIGNED NOT NULL,
  estado         ENUM('activo','cerrado','archivado') NOT NULL DEFAULT 'activo',
  fecha_inicio   DATE NULL,
  fecha_cierre   DATE NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ciclo_anio (anio_lectivo)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. AÑOS (1° a 7°)
-- ---------------------------------------------------------------------
CREATE TABLE anios (
  id      TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  numero  TINYINT UNSIGNED NOT NULL,
  nombre  VARCHAR(20) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_anio_numero (numero)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. DIVISIONES (pertenecen a un año). Administrables desde el panel.
-- ---------------------------------------------------------------------
CREATE TABLE divisiones (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  anio_id   TINYINT UNSIGNED NOT NULL,
  nombre    VARCHAR(20) NOT NULL,
  activa    TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_division (anio_id, nombre),
  CONSTRAINT fk_division_anio
    FOREIGN KEY (anio_id) REFERENCES anios (id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. MATERIAS (catálogo único, sin repetir nombres)
-- ---------------------------------------------------------------------
CREATE TABLE materias (
  id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre  VARCHAR(100) NOT NULL,
  activa  TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_materia_nombre (nombre)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. MATERIAS_DIVISION: "qué materia se dicta en qué división en qué ciclo"
--    Es la tabla que permite que las materias varíen entre cursos y años.
-- ---------------------------------------------------------------------
CREATE TABLE materias_division (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ciclo_id     INT UNSIGNED NOT NULL,
  division_id  INT UNSIGNED NOT NULL,
  materia_id   INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_materia_division_ciclo (ciclo_id, division_id, materia_id),
  CONSTRAINT fk_md_ciclo
    FOREIGN KEY (ciclo_id) REFERENCES ciclos_lectivos (id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_md_division
    FOREIGN KEY (division_id) REFERENCES divisiones (id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_md_materia
    FOREIGN KEY (materia_id) REFERENCES materias (id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. ROLES
-- ---------------------------------------------------------------------
CREATE TABLE roles (
  id      TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre  VARCHAR(30) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rol_nombre (nombre)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. USUARIOS (profesores y administradores; los alumnos no tienen cuenta)
--    La contraseña NUNCA se guarda en texto plano: solo su hash.
--    estado "pendiente" = recién registrado, falta aprobación del admin.
-- ---------------------------------------------------------------------
CREATE TABLE usuarios (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  rol_id             TINYINT UNSIGNED NOT NULL,
  nombre             VARCHAR(60) NOT NULL,
  apellido           VARCHAR(60) NOT NULL,
  email              VARCHAR(150) NOT NULL,
  password_hash      VARCHAR(255) NOT NULL,
  estado             ENUM('pendiente','activo','suspendido') NOT NULL DEFAULT 'pendiente',
  intentos_fallidos  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueado_hasta    DATETIME NULL,
  creado_en          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultimo_acceso      DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuario_email (email),
  CONSTRAINT fk_usuario_rol
    FOREIGN KEY (rol_id) REFERENCES roles (id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. ASIGNACIONES DE PROFESOR: qué materia/división puede gestionar cada uno
-- ---------------------------------------------------------------------
CREATE TABLE asignaciones_profesor (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id            INT UNSIGNED NOT NULL,
  materia_division_id   INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_asignacion (usuario_id, materia_division_id),
  CONSTRAINT fk_asig_usuario
    FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_asig_md
    FOREIGN KEY (materia_division_id) REFERENCES materias_division (id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. DOCUMENTOS (los PDF)
--    El archivo físico se guarda en storage/documentos/ con un nombre
--    aleatorio (nombre_archivo). Aquí se registra todo lo demás.
--    No se borra nada de golpe: "eliminado" oculta el documento y
--    conserva el registro (copia de seguridad antes de borrar de verdad).
-- ---------------------------------------------------------------------
CREATE TABLE documentos (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  materia_division_id   INT UNSIGNED NOT NULL,
  subido_por            INT UNSIGNED NOT NULL,
  titulo                VARCHAR(150) NOT NULL,
  descripcion           TEXT NULL,
  nombre_original       VARCHAR(255) NOT NULL,
  nombre_archivo        VARCHAR(100) NOT NULL,
  tamano_bytes          INT UNSIGNED NOT NULL,
  hash_sha256           CHAR(64) NOT NULL,
  estado                ENUM('publicado','oculto','eliminado') NOT NULL DEFAULT 'publicado',
  fecha_publicacion     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_modificacion    DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_documento_archivo (nombre_archivo),
  KEY idx_documento_lista (materia_division_id, estado),
  CONSTRAINT fk_doc_md
    FOREIGN KEY (materia_division_id) REFERENCES materias_division (id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_doc_usuario
    FOREIGN KEY (subido_por) REFERENCES usuarios (id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 10. CONFIGURACIÓN (política del archivo histórico)
--   publico        = cualquier persona puede consultar los ciclos anteriores
--   docentes       = solo profesores y administradores con sesión iniciada
--   administracion = solo administradores (la más restrictiva)
-- ---------------------------------------------------------------------
CREATE TABLE configuracion (
  clave           VARCHAR(50)  NOT NULL,
  valor           VARCHAR(255) NOT NULL,
  actualizado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (clave)
) ENGINE=InnoDB;

INSERT INTO configuracion (clave, valor) VALUES ('politica_historico', 'administracion');

-- =====================================================================
--  DATOS INICIALES
-- =====================================================================

INSERT INTO roles (nombre) VALUES ('alumno'), ('profesor'), ('administrador');

INSERT INTO anios (id, numero, nombre) VALUES
  (1, 1, '1° año'),
  (2, 2, '2° año'),
  (3, 3, '3° año'),
  (4, 4, '4° año'),
  (5, 5, '5° año'),
  (6, 6, '6° año'),
  (7, 7, '7° año');

-- 25 divisiones: 1° y 2° (5 c/u), 3° (4), 4° 5° y 6° (3 c/u), 7° (2)
INSERT INTO divisiones (anio_id, nombre) VALUES
  (1,'1ra'),(1,'2da'),(1,'3ra'),(1,'4ta'),(1,'5ta'),
  (2,'1ra'),(2,'2da'),(2,'3ra'),(2,'4ta'),(2,'5ta'),
  (3,'1ra'),(3,'2da'),(3,'3ra'),(3,'4ta'),
  (4,'1ra'),(4,'2da'),(4,'3ra'),
  (5,'1ra'),(5,'2da'),(5,'3ra'),
  (6,'1ra'),(6,'2da'),(6,'3ra'),
  (7,'1ra'),(7,'2da');

-- =====================================================================
--  TABLAS EXTRA PARA VERCEL (sin disco permanente)
--  Los PDF, las sesiones y las copias de seguridad viven en la base.
-- =====================================================================

CREATE TABLE archivos_pdf (
  nombre_archivo VARCHAR(64) NOT NULL,
  contenido      LONGBLOB    NOT NULL,
  reemplazado    TINYINT(1)  NOT NULL DEFAULT 0,
  creado_en      DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (nombre_archivo)
) ENGINE=InnoDB;

CREATE TABLE sesiones (
  id          VARCHAR(128) NOT NULL,
  datos       MEDIUMBLOB   NOT NULL,
  actualizado INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sesiones_actualizado (actualizado)
) ENGINE=InnoDB;

CREATE TABLE respaldos (
  nombre    VARCHAR(64)  NOT NULL,
  ciclo_id  INT UNSIGNED NOT NULL,
  tamano    INT UNSIGNED NOT NULL,
  contenido LONGBLOB     NOT NULL,
  creado    INT UNSIGNED NOT NULL,
  PRIMARY KEY (nombre)
) ENGINE=InnoDB;
