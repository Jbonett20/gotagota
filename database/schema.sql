-- ============================================================
-- LA GÓTICA - Esquema de Base de Datos
-- Sistema de gestión de préstamos gota a gota
-- Versión: 1.0
-- ============================================================

CREATE DATABASE IF NOT EXISTS lagotica
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE lagotica;

-- ============================================================
-- TABLA: usuarios (Admin + Cobradores)
-- ============================================================
CREATE TABLE IF NOT EXISTS usuarios (
    id VARCHAR(36) PRIMARY KEY,                              -- UUID v4
    nombre VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,                     -- BCRYPT cost=12
    rol ENUM('admin', 'collector') NOT NULL DEFAULT 'collector',
    telefono VARCHAR(20),
    direccion TEXT,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    ultimo_acceso DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLA: clientes
-- ============================================================
CREATE TABLE IF NOT EXISTS clientes (
    id VARCHAR(36) PRIMARY KEY,                              -- UUID v4
    nombre VARCHAR(100) NOT NULL,
    telefono VARCHAR(20),
    direccion TEXT,
    identificacion VARCHAR(50),                              -- Cédula / DNI
    cobrador_id VARCHAR(36) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (cobrador_id) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLA: cartulinas
-- ============================================================
CREATE TABLE IF NOT EXISTS cartulinas (
    id VARCHAR(36) PRIMARY KEY,                              -- UUID v4
    cliente_id VARCHAR(36) NOT NULL,
    monto_inicial DECIMAL(12,2) NOT NULL,
    interes_porcentaje DECIMAL(5,2) NOT NULL,
    frecuencia ENUM('diario', 'semanal', 'quincenal', 'mensual') NOT NULL,
    saldo_actual DECIMAL(12,2) NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE,
    estado ENUM('activa', 'pagada', 'inactiva') NOT NULL DEFAULT 'activa',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLA: abonos (con fecha + hora y trazabilidad)
-- ============================================================
CREATE TABLE IF NOT EXISTS abonos (
    id VARCHAR(36) PRIMARY KEY,                              -- UUID v4
    cartulina_id VARCHAR(36) NOT NULL,
    monto DECIMAL(12,2) NOT NULL,
    saldo_antes DECIMAL(12,2) NOT NULL,                      -- Saldo antes del abono
    saldo_despues DECIMAL(12,2) NOT NULL,                    -- Saldo después del abono
    fecha_pago DATE NOT NULL,                                 -- Fecha del pago
    hora_pago TIME NOT NULL,                                  -- Hora del pago
    cobrador_id VARCHAR(36) NOT NULL,                         -- Quién registró el abono
    observaciones TEXT,
    sync_status ENUM('synced', 'pending') NOT NULL DEFAULT 'synced',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (cartulina_id) REFERENCES cartulinas(id) ON DELETE RESTRICT,
    FOREIGN KEY (cobrador_id) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLA: auditoria (seguridad - registro de acciones)
-- ============================================================
CREATE TABLE IF NOT EXISTS auditoria (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    usuario_id VARCHAR(36),
    accion VARCHAR(50) NOT NULL,                              -- CREATE, UPDATE, DELETE, LOGIN, LOGOUT
    entidad VARCHAR(50) NOT NULL,                             -- clientes, cartulinas, abonos, usuarios
    entidad_id VARCHAR(36),
    detalle JSON,                                             -- Datos modificados (antes/después)
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLA: sync_queue (cola de sincronización offline)
-- ============================================================
CREATE TABLE IF NOT EXISTS sync_queue (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    usuario_id VARCHAR(36) NOT NULL,
    operacion VARCHAR(10) NOT NULL,                           -- INSERT, UPDATE, DELETE
    entidad VARCHAR(50) NOT NULL,
    entidad_id VARCHAR(36) NOT NULL,
    payload JSON NOT NULL,                                    -- Datos completos
    uuid_cliente VARCHAR(36) NOT NULL,                        -- UUID generado en cliente
    procesado TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- ÍNDICES para optimización
-- ============================================================
CREATE INDEX idx_clientes_cobrador ON clientes(cobrador_id);
CREATE INDEX idx_cartulinas_cliente ON cartulinas(cliente_id);
CREATE INDEX idx_cartulinas_estado ON cartulinas(estado);
CREATE INDEX idx_abonos_cartulina ON abonos(cartulina_id);
CREATE INDEX idx_abonos_fecha ON abonos(fecha_pago, hora_pago);
CREATE INDEX idx_auditoria_usuario ON auditoria(usuario_id);
CREATE INDEX idx_auditoria_accion ON auditoria(accion, created_at);

-- ============================================================
-- INSERT del administrador por defecto
-- Contraseña: Admin123! (cambiar en producción)
-- ============================================================
INSERT INTO usuarios (id, nombre, email, password_hash, rol, activo)
VALUES (
    'a0000000-0000-0000-0000-000000000001',
    'Administrador',
    'admin@lagotica.com',
    '$2y$12$z.C4zpzhKSGr.Obb/e4Hqu6Kuluo0uKR84so/6dLIeAxPXLMeX.R6', -- Admin123!
    'admin',
    1
);
