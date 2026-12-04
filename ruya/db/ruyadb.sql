-- ============================================================
-- SIGIB–Rüya · Esquema de base de datos
-- Compatible con MariaDB 10.4+ (XAMPP) y MySQL 8
-- Motor InnoDB: llaves foráneas y transacciones.
-- Las llaves foráneas ya crean sus índices automáticamente.
-- No se incluyen índices adicionales ni triggers (se agregarán después).
-- ============================================================

SET NAMES utf8mb4;   -- los acentos se guardan bien sin importar la configuración del cliente

CREATE DATABASE IF NOT EXISTS ruya_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ruya_db;

-- ---------- SEGURIDAD ----------
CREATE TABLE IF NOT EXISTS roles (
  id     TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(30) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_nombre (nombre)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usuarios (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  cedula            VARCHAR(12) NULL,
  correo            VARCHAR(120) NULL,          -- para recuperar la contraseña
  nombre            VARCHAR(100) NOT NULL,
  usuario           VARCHAR(40) NOT NULL,
  clave_hash        VARCHAR(255) NOT NULL,
  rol_id            TINYINT UNSIGNED NOT NULL,
  activo            TINYINT(1) NOT NULL DEFAULT 1,
  pendiente         TINYINT(1) NOT NULL DEFAULT 0,  -- 1 = se registró solo y espera aprobación
  intentos_fallidos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueado_hasta   DATETIME NULL,
  ultimo_acceso     DATETIME NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_usuario (usuario),
  UNIQUE KEY uq_usuarios_cedula (cedula),
  UNIQUE KEY uq_usuarios_correo (correo),
  CONSTRAINT fk_usuarios_rol FOREIGN KEY (rol_id) REFERENCES roles (id)
) ENGINE=InnoDB;

-- Enlaces de recuperación de contraseña (se guarda solo el hash del token)
CREATE TABLE IF NOT EXISTS recuperaciones (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expira     DATETIME NOT NULL,
  usado      TINYINT(1) NOT NULL DEFAULT 0,
  ip         VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_recuperaciones_token (token_hash),
  CONSTRAINT fk_recup_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- CATÁLOGOS ----------
CREATE TABLE IF NOT EXISTS planteles (
  id        SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo    VARCHAR(20) NOT NULL,
  nombre    VARCHAR(120) NOT NULL,
  direccion VARCHAR(200) NULL,
  matricula INT UNSIGNED NOT NULL DEFAULT 0,
  activo    TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_planteles_codigo (codigo)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categorias (
  id     SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(60) NOT NULL,
  tipo   ENUM('insumo','bien') NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categorias_tipo_nombre (tipo, nombre)
) ENGINE=InnoDB;

-- ---------- MÓDULO DE INVENTARIOS ----------
CREATE TABLE IF NOT EXISTS insumos (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo       VARCHAR(20) NOT NULL,
  nombre       VARCHAR(120) NOT NULL,
  categoria_id SMALLINT UNSIGNED NOT NULL,
  unidad       VARCHAR(20) NOT NULL,
  stock_actual DECIMAL(12,2) NOT NULL DEFAULT 0,
  stock_minimo DECIMAL(12,2) NOT NULL DEFAULT 0,
  activo       TINYINT(1) NOT NULL DEFAULT 1,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_insumos_codigo (codigo),
  CONSTRAINT fk_insumos_categoria FOREIGN KEY (categoria_id) REFERENCES categorias (id),
  CONSTRAINT ck_insumos_stock CHECK (stock_actual >= 0 AND stock_minimo >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS movimientos_inventario (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  insumo_id  INT UNSIGNED NOT NULL,
  tipo       ENUM('entrada','salida') NOT NULL,
  cantidad   DECIMAL(12,2) NOT NULL,
  plantel_id SMALLINT UNSIGNED NULL,          -- plantel destino (salida) u origen (entrada)
  motivo     VARCHAR(150) NULL,
  usuario_id INT UNSIGNED NOT NULL,
  fecha      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_movinv_insumo  FOREIGN KEY (insumo_id)  REFERENCES insumos (id),
  CONSTRAINT fk_movinv_plantel FOREIGN KEY (plantel_id) REFERENCES planteles (id),
  CONSTRAINT fk_movinv_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id),
  CONSTRAINT ck_movinv_cantidad CHECK (cantidad > 0)
) ENGINE=InnoDB;

-- ---------- MÓDULO DE BIENES MUEBLES ----------
CREATE TABLE IF NOT EXISTS bienes (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo            VARCHAR(30) NOT NULL,       -- código de bien (inventario patrimonial)
  descripcion       VARCHAR(150) NOT NULL,
  categoria_id      SMALLINT UNSIGNED NOT NULL,
  marca             VARCHAR(60) NULL,
  modelo            VARCHAR(60) NULL,
  serial            VARCHAR(60) NULL,
  estado            ENUM('bueno','regular','malo','desincorporado') NOT NULL,
  plantel_id        SMALLINT UNSIGNED NULL,     -- NULL = bien sin asignar
  fecha_adquisicion DATE NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bienes_codigo (codigo),
  CONSTRAINT fk_bienes_categoria FOREIGN KEY (categoria_id) REFERENCES categorias (id),
  CONSTRAINT fk_bienes_plantel   FOREIGN KEY (plantel_id)   REFERENCES planteles (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS movimientos_bienes (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bien_id            INT UNSIGNED NOT NULL,
  plantel_origen_id  SMALLINT UNSIGNED NULL,
  plantel_destino_id SMALLINT UNSIGNED NULL,
  motivo             VARCHAR(150) NULL,
  usuario_id         INT UNSIGNED NOT NULL,
  fecha              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_movbien_bien    FOREIGN KEY (bien_id)            REFERENCES bienes (id),
  CONSTRAINT fk_movbien_origen  FOREIGN KEY (plantel_origen_id)  REFERENCES planteles (id),
  CONSTRAINT fk_movbien_destino FOREIGN KEY (plantel_destino_id) REFERENCES planteles (id),
  CONSTRAINT fk_movbien_usuario FOREIGN KEY (usuario_id)         REFERENCES usuarios (id)
) ENGINE=InnoDB;

-- ---------- MÓDULO DE PROGRAMAS SOCIALES ----------
CREATE TABLE IF NOT EXISTS programas_sociales (
  id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre      VARCHAR(100) NOT NULL,
  descripcion VARCHAR(255) NULL,
  activo      TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_programas_nombre (nombre)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS beneficiarios (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  cedula     VARCHAR(12) NOT NULL,
  nombre     VARCHAR(100) NOT NULL,
  tipo       ENUM('estudiante','docente','comunidad') NOT NULL,
  plantel_id SMALLINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_beneficiarios_cedula (cedula),
  CONSTRAINT fk_benef_plantel FOREIGN KEY (plantel_id) REFERENCES planteles (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS entregas_programa (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  programa_id    SMALLINT UNSIGNED NOT NULL,
  beneficiario_id INT UNSIGNED NOT NULL,
  insumo_id      INT UNSIGNED NULL,             -- NULL = entrega que no descuenta inventario
  cantidad       DECIMAL(12,2) NOT NULL,
  movimiento_id  BIGINT UNSIGNED NULL,          -- salida de inventario generada por la entrega
  usuario_id     INT UNSIGNED NOT NULL,
  fecha          DATE NOT NULL,
  observacion    VARCHAR(150) NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_entregas_movimiento (movimiento_id),
  CONSTRAINT fk_entr_programa FOREIGN KEY (programa_id)     REFERENCES programas_sociales (id),
  CONSTRAINT fk_entr_benef    FOREIGN KEY (beneficiario_id) REFERENCES beneficiarios (id),
  CONSTRAINT fk_entr_insumo   FOREIGN KEY (insumo_id)       REFERENCES insumos (id),
  CONSTRAINT fk_entr_mov      FOREIGN KEY (movimiento_id)   REFERENCES movimientos_inventario (id),
  CONSTRAINT fk_entr_usuario  FOREIGN KEY (usuario_id)      REFERENCES usuarios (id),
  CONSTRAINT ck_entr_cantidad CHECK (cantidad > 0),
  CONSTRAINT ck_entr_coherencia CHECK ((insumo_id IS NULL) = (movimiento_id IS NULL))
) ENGINE=InnoDB;

-- ---------- AUDITORÍA ----------
CREATE TABLE IF NOT EXISTS auditoria (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id  INT UNSIGNED NULL,
  accion      VARCHAR(30) NOT NULL,
  tabla       VARCHAR(40) NULL,
  registro_id BIGINT UNSIGNED NULL,
  detalle     VARCHAR(255) NULL,
  ip          VARCHAR(45) NULL,
  fecha       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_audit_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB;
-- Datos iniciales mínimos (ejecutar después de schema.sql)
SET NAMES utf8mb4;   -- los acentos se guardan bien sin importar la configuración del cliente
USE ruya_db;

INSERT IGNORE INTO roles (id, nombre) VALUES (1,'Directivo'), (2,'Administrativo'), (3,'Supervisor');

-- Usuario inicial: admin / Ruya2026*   (cámbiela al entrar: menú "Mi cuenta")
INSERT IGNORE INTO usuarios (nombre, usuario, clave_hash, rol_id)
VALUES ('Administrador del Sistema', 'admin', '$2y$10$EJwg0cmbZ.4XPR2t/7TUPeqHDRa1I0hDjkaywdS/KDWMu4/Mp2Pny', 1);

INSERT IGNORE INTO categorias (tipo, nombre) VALUES
 ('insumo','Alimentos'), ('insumo','Útiles escolares'), ('insumo','Limpieza'),
 ('bien','Mobiliario'), ('bien','Equipos de computación'), ('bien','Equipos audiovisuales'), ('bien','Electrodomésticos');

INSERT IGNORE INTO programas_sociales (nombre, descripcion) VALUES
 ('Alimentación escolar', 'Entrega de alimentos a la población estudiantil'),
 ('Dotación escolar', 'Entrega de útiles y uniformes'),
 ('Apoyo comunitario', 'Apoyo a familias y comunidad del plantel');
-- OPCIONAL: datos de ejemplo para probar y demostrar el sistema (ejecutar después de seed.sql)
-- Usuarios de prueba: administrativo / Demo2026*   y   supervisor / Demo2026*
SET NAMES utf8mb4;   -- los acentos se guardan bien sin importar la configuración del cliente
USE ruya_db;

INSERT IGNORE INTO usuarios (nombre, usuario, correo, clave_hash, rol_id) VALUES
 ('Usuario Administrativo', 'administrativo', 'administrativo@ruya.local', '$2y$10$lKHMpHCmKW63pIscyVVp.uwhO12X3okCO7U4fd7KMpl7R0W3puTdC', 2),
 ('Usuario Supervisor',     'supervisor',     'supervisor@ruya.local',     '$2y$10$lKHMpHCmKW63pIscyVVp.uwhO12X3okCO7U4fd7KMpl7R0W3puTdC', 3);

INSERT IGNORE INTO planteles (codigo, nombre, direccion, matricula) VALUES
 ('PL-001', 'U.E. Ejemplo Uno', 'Punto Fijo, Falcón', 320),
 ('PL-002', 'U.E. Ejemplo Dos', 'Buena Vista, Falcón', 180);

INSERT IGNORE INTO insumos (codigo, nombre, categoria_id, unidad, stock_minimo)
SELECT 'INS-001', 'Arroz', id, 'kg', 100 FROM categorias WHERE tipo='insumo' AND nombre='Alimentos';
INSERT IGNORE INTO insumos (codigo, nombre, categoria_id, unidad, stock_minimo)
SELECT 'INS-002', 'Cuadernos', id, 'unidad', 200 FROM categorias WHERE tipo='insumo' AND nombre='Útiles escolares';

INSERT INTO movimientos_inventario (insumo_id, tipo, cantidad, motivo, usuario_id)
SELECT i.id, 'entrada', 500, 'Carga inicial (demo)', 1 FROM insumos i WHERE i.codigo='INS-001'
  AND NOT EXISTS (SELECT 1 FROM movimientos_inventario);
INSERT INTO movimientos_inventario (insumo_id, tipo, cantidad, motivo, usuario_id)
SELECT i.id, 'entrada', 150, 'Carga inicial (demo)', 1 FROM insumos i WHERE i.codigo='INS-002'
  AND (SELECT COUNT(*) FROM movimientos_inventario) = 1;

-- El stock se recalcula a partir de los movimientos para que sea coherente
UPDATE insumos i SET stock_actual =
  (SELECT COALESCE(SUM(IF(m.tipo='entrada', m.cantidad, -m.cantidad)), 0)
     FROM movimientos_inventario m WHERE m.insumo_id = i.id);

INSERT IGNORE INTO bienes (codigo, descripcion, categoria_id, marca, modelo, serial, estado, plantel_id)
SELECT 'BM-0001', 'Computadora de escritorio', c.id, 'Lenovo', 'ThinkCentre', 'SN-DEMO-001', 'bueno', p.id
  FROM categorias c, planteles p WHERE c.tipo='bien' AND c.nombre='Equipos de computación' AND p.codigo='PL-001';
INSERT IGNORE INTO bienes (codigo, descripcion, categoria_id, estado)
SELECT 'BM-0002', 'Pupitre unipersonal', c.id, 'regular' FROM categorias c WHERE c.tipo='bien' AND c.nombre='Mobiliario';

INSERT IGNORE INTO beneficiarios (cedula, nombre, tipo, plantel_id)
SELECT 'V-30000001', 'Estudiante de Ejemplo', 'estudiante', id FROM planteles WHERE codigo='PL-001';
-- ============================================================
-- SIGIB–Rüya · Índices adicionales y triggers
-- Importar DESPUÉS de schema.sql + seed.sql (la BD ya debe existir).
-- Se puede ejecutar más de una vez: usa IF NOT EXISTS y DROP IF EXISTS.
-- Compatible con MariaDB 10.4+ (XAMPP) y MySQL 8
-- ============================================================

SET NAMES utf8mb4;
USE ruya_db;

-- ============================================================
-- ÍNDICES ADICIONALES
-- (Las llaves foráneas y UNIQUE ya crearon sus índices automáticamente;
--  estos cubren los filtros y ordenamientos más frecuentes del sistema.)
-- ============================================================

-- movimientos_inventario: búsquedas por insumo y por fecha (historial, reportes)
CREATE INDEX IF NOT EXISTS idx_movinv_insumo_fecha
    ON movimientos_inventario (insumo_id, fecha);

-- movimientos_inventario: reportes de movimientos en un rango de fechas
CREATE INDEX IF NOT EXISTS idx_movinv_fecha
    ON movimientos_inventario (fecha);

-- entregas_programa: reportes de entregas por fecha y por programa
CREATE INDEX IF NOT EXISTS idx_entregas_fecha
    ON entregas_programa (fecha);

CREATE INDEX IF NOT EXISTS idx_entregas_programa_fecha
    ON entregas_programa (programa_id, fecha);

-- bienes: búsqueda por número de serial (consulta frecuente en inventario patrimonial)
CREATE INDEX IF NOT EXISTS idx_bienes_serial
    ON bienes (serial);

-- bienes: filtro por estado (ej. todos los 'malo' o 'desincorporado')
CREATE INDEX IF NOT EXISTS idx_bienes_estado
    ON bienes (estado);

-- auditoria: consultas por fecha y por usuario
CREATE INDEX IF NOT EXISTS idx_auditoria_fecha
    ON auditoria (fecha);

CREATE INDEX IF NOT EXISTS idx_auditoria_usuario
    ON auditoria (usuario_id, fecha);

-- recuperaciones: limpieza de tokens vencidos
CREATE INDEX IF NOT EXISTS idx_recuperaciones_expira
    ON recuperaciones (expira);

-- beneficiarios: búsqueda por nombre (listados y autocompletado)
CREATE INDEX IF NOT EXISTS idx_beneficiarios_nombre
    ON beneficiarios (nombre);

-- insumos: filtro por activo + stock (pantalla de inicio y alertas)
CREATE INDEX IF NOT EXISTS idx_insumos_activo_stock
    ON insumos (activo, stock_actual);


-- ============================================================
-- TRIGGERS
-- ============================================================

-- ------------------------------------------------------------
-- TR 1: trg_stock_entrada / trg_stock_salida
-- Actualiza stock_actual en insumos automáticamente al insertar
-- un movimiento, en lugar de hacerlo desde PHP.
--
-- IMPORTANTE: al activar estos triggers hay que eliminar los
-- UPDATE manuales en registrar_movimiento() (app/servicios.php),
-- de lo contrario el stock se actualizaría dos veces.
-- Ver nota al final de este archivo.
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_stock_entrada;
DELIMITER $$
CREATE TRIGGER trg_stock_entrada
AFTER INSERT ON movimientos_inventario
FOR EACH ROW
BEGIN
    IF NEW.tipo = 'entrada' THEN
        UPDATE insumos
           SET stock_actual = stock_actual + NEW.cantidad
         WHERE id = NEW.insumo_id;
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_stock_salida;
DELIMITER $$
CREATE TRIGGER trg_stock_salida
AFTER INSERT ON movimientos_inventario
FOR EACH ROW
BEGIN
    IF NEW.tipo = 'salida' THEN
        -- La verificación de stock suficiente se sigue haciendo en PHP
        -- antes del INSERT, así que aquí solo se descuenta.
        UPDATE insumos
           SET stock_actual = stock_actual - NEW.cantidad
         WHERE id = NEW.insumo_id;
    END IF;
END$$
DELIMITER ;

-- ------------------------------------------------------------
-- TR 2: trg_auditoria_insumos
-- Registra en la tabla auditoria cada vez que se modifica un
-- insumo (nombre, stock_minimo, activo, etc.) directamente.
-- Los movimientos de stock ya los audita registrar_movimiento().
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_auditoria_insumos;
DELIMITER $$
CREATE TRIGGER trg_auditoria_insumos
AFTER UPDATE ON insumos
FOR EACH ROW
BEGIN
    IF OLD.nombre      <> NEW.nombre      OR
       OLD.stock_minimo <> NEW.stock_minimo OR
       OLD.activo      <> NEW.activo      OR
       OLD.unidad      <> NEW.unidad      THEN
        INSERT INTO auditoria (accion, tabla, registro_id, detalle)
        VALUES ('modificar', 'insumos', NEW.id,
                CONCAT('Cambio en insumo: ', NEW.codigo, ' - ', NEW.nombre));
    END IF;
END$$
DELIMITER ;

-- ------------------------------------------------------------
-- TR 3: trg_auditoria_bienes
-- Registra en auditoria cada cambio de estado o plantel de un bien.
-- Los traslados también los audita trasladar_bien(), pero este
-- trigger actúa como red de seguridad ante cambios directos en BD.
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_auditoria_bienes;
DELIMITER $$
CREATE TRIGGER trg_auditoria_bienes
AFTER UPDATE ON bienes
FOR EACH ROW
BEGIN
    IF OLD.estado     <> NEW.estado     OR
       IFNULL(OLD.plantel_id, 0) <> IFNULL(NEW.plantel_id, 0) THEN
        INSERT INTO auditoria (accion, tabla, registro_id, detalle)
        VALUES ('modificar', 'bienes', NEW.id,
                CONCAT('Bien ', NEW.codigo, ': estado=', NEW.estado,
                       ', plantel_id=', IFNULL(NEW.plantel_id, 'NULL')));
    END IF;
END$$
DELIMITER ;

-- ------------------------------------------------------------
-- TR 4: trg_limpiar_recuperaciones
-- Marca como usados los tokens vencidos del mismo usuario cuando
-- se genera un enlace nuevo, evitando acumulación de filas viejas.
-- (La limpieza masiva de tokens vencidos se puede hacer con un
--  evento programado o con DELETE ... WHERE expira < NOW().)
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_limpiar_recuperaciones;
DELIMITER $$
CREATE TRIGGER trg_limpiar_recuperaciones
BEFORE INSERT ON recuperaciones
FOR EACH ROW
BEGIN
    -- Marca como usados los tokens vencidos anteriores del mismo usuario
    UPDATE recuperaciones
       SET usado = 1
     WHERE usuario_id = NEW.usuario_id
       AND usado = 0
       AND expira < NOW();
END$$
DELIMITER ;


-- ============================================================
-- NOTA IMPORTANTE: ajuste en app/servicios.php
-- ============================================================
-- Con los triggers trg_stock_entrada y trg_stock_salida activos,
-- la función registrar_movimiento() actualizaría el stock DOS VECES
-- (una en PHP y otra en el trigger).
--
-- Para evitarlo, en app/servicios.php:
--   · En el bloque 'salida': elimine el UPDATE de stock_actual y
--     mantenga solo la comprobación de stock suficiente (SELECT).
--   · En el bloque 'entrada': elimine el UPDATE de stock_actual.
--
-- El código resultante quedaría así:
--
--   function registrar_movimiento(...) {
--       return en_transaccion(function () use (...) {
--           if ($tipo === 'salida') {
--               // Solo verifica que hay stock; el trigger descuenta
--               $ok = fila('SELECT id FROM insumos
--                           WHERE id = ? AND activo = 1 AND stock_actual >= ?',
--                          [$insumoId, $cantidad]);
--               if (!$ok) throw new RuntimeException('Stock insuficiente o insumo inactivo.');
--           } else {
--               $ok = fila('SELECT id FROM insumos WHERE id = ? AND activo = 1', [$insumoId]);
--               if (!$ok) throw new RuntimeException('Insumo no encontrado o inactivo.');
--           }
--           ejecutar('INSERT INTO movimientos_inventario ...', [...]);
--           // El trigger actualiza stock_actual automáticamente.
--           ...
--       });
--   }
-- ============================================================
