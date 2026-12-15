-- =====================================================================
--  BIBLIOTECA DIGITAL ESCOLAR - Etapa 10: configuración del sistema
--  Archivo: database/etapa10_configuracion.sql
--  Crea la tabla "configuracion" (pares clave/valor) y la política
--  inicial de consulta del archivo histórico.
--  Ejecutar UNA sola vez desde phpMyAdmin (pestaña Importar o SQL).
-- =====================================================================
USE biblioteca_digital;

CREATE TABLE configuracion (
  clave           VARCHAR(50)  NOT NULL,
  valor           VARCHAR(255) NOT NULL,
  actualizado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (clave)
) ENGINE=InnoDB;

-- Política por defecto: la más restrictiva. La escuela decide si la cambia.
--   publico        = cualquier persona puede consultar los ciclos anteriores
--   docentes       = solo profesores y administradores con sesión iniciada
--   administracion = solo administradores
INSERT INTO configuracion (clave, valor) VALUES ('politica_historico', 'administracion');
