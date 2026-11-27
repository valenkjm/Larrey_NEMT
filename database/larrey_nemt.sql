-- ============================================================================
-- Larrey NEMT ("Adaptado") - Base de datos MySQL / MariaDB para phpMyAdmin
-- Descripción: Módulo complementario de transporte médico no crítico (NEMT)
--              integrado dentro de una app de transporte existente.
-- Motor: InnoDB | Codificación: utf8mb4_unicode_ci
-- ============================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "-03:00";
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `larrey_nemt`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `larrey_nemt`;

-- Limpieza segura para re-importación idempotente en phpMyAdmin
DROP VIEW IF EXISTS `vista_viajes_completos`;
DROP VIEW IF EXISTS `vista_conductores_adaptado`;

DROP TABLE IF EXISTS `calificaciones_asistencia`;
DROP TABLE IF EXISTS `alertas_sos`;
DROP TABLE IF EXISTS `viajes`;
DROP TABLE IF EXISTS `turnos_recurrentes`;
DROP TABLE IF EXISTS `hospitales`;
DROP TABLE IF EXISTS `conductores`;
DROP TABLE IF EXISTS `usuarios`;

-- ----------------------------------------------------------------------------
-- 1. Tabla: usuarios (Personas mayores, familiares y cuidadores)
-- Nota de privacidad: No almacena diagnósticos médicos sensibles reales;
-- solo preferencias simples de movilidad y contacto de emergencia.
-- ----------------------------------------------------------------------------
CREATE TABLE `usuarios` (
  `id` CHAR(36) NOT NULL,
  `nombre` VARCHAR(120) NOT NULL,
  `edad` TINYINT UNSIGNED NOT NULL,
  `tipo_usuario` ENUM('persona_mayor', 'familiar', 'cuidador') NOT NULL DEFAULT 'persona_mayor',
  `contacto_emergencia_nombre` VARCHAR(120) NOT NULL,
  `contacto_emergencia_telefono` VARCHAR(40) NOT NULL,
  `condiciones_relevantes` VARCHAR(255) DEFAULT NULL COMMENT 'Datos simples no sensibles: ej. Usa silla de ruedas',
  `usa_silla_ruedas` TINYINT(1) NOT NULL DEFAULT 0,
  `requiere_asistencia_caminar` TINYINT(1) NOT NULL DEFAULT 0,
  `ubicacion_habitual` VARCHAR(200) NOT NULL,
  `lat_habitual` DECIMAL(10,7) NOT NULL,
  `lng_habitual` DECIMAL(10,7) NOT NULL,
  `obra_social` VARCHAR(80) NOT NULL DEFAULT 'Particular',
  `consentimiento_datos` TINYINT(1) NOT NULL DEFAULT 1,
  `relacionado_con_id` CHAR(36) DEFAULT NULL COMMENT 'ID de la persona mayor asociada si es familiar/cuidador',
  `creado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_usuarios_tipo` (`tipo_usuario`),
  KEY `idx_usuarios_relacionado` (`relacionado_con_id`),
  CONSTRAINT `fk_usuario_relacionado`
    FOREIGN KEY (`relacionado_con_id`) REFERENCES `usuarios` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabla: conductores (Conductores activos de la app + certificación NEMT)
-- Restricción: Solo habilitados si completaron curso básico RCP/Primeros Auxilios,
-- certificación vigente, vehículo adaptado y kit básico (rampa + anclaje 4 pts + botiquín).
-- ----------------------------------------------------------------------------
CREATE TABLE `conductores` (
  `id` CHAR(36) NOT NULL,
  `nombre` VARCHAR(120) NOT NULL,
  `telefono` VARCHAR(40) NOT NULL,
  `vehiculo_modelo` VARCHAR(100) NOT NULL,
  `patente` VARCHAR(20) NOT NULL,
  `certificacion_asistencia` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Curso básico Primeros Auxilios / RCP',
  `fecha_certificacion` DATE DEFAULT NULL,
  `fecha_vencimiento_cert` DATE DEFAULT NULL COMMENT 'Control de recertificación periódica',
  `kit_adquirido` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Kit básico completo adquirido',
  `tiene_rampa` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Rampa de pendiente suave',
  `tiene_anclaje_4pts` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Anclaje de 4 puntos para silla de ruedas',
  `tiene_botiquin` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Botiquín de primeros auxilios básico',
  `vehiculo_adaptado` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Espacio para silla de ruedas / puerta corrediza',
  `disponible` TINYINT(1) NOT NULL DEFAULT 1,
  `lat_actual` DECIMAL(10,7) NOT NULL,
  `lng_actual` DECIMAL(10,7) NOT NULL,
  `calificacion_promedio` DECIMAL(3,2) NOT NULL DEFAULT 5.00,
  `viajes_adaptados_realizados` INT UNSIGNED NOT NULL DEFAULT 0,
  `bono_porcentaje` DECIMAL(5,2) NOT NULL DEFAULT 10.00 COMMENT 'Incentivo +10% sobre tarifa adaptado',
  `creado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_conductores_habilitado` (`certificacion_asistencia`, `kit_adquirido`, `vehiculo_adaptado`, `disponible`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabla: hospitales (Lista rápida de hospitales y centros cercanos)
-- ----------------------------------------------------------------------------
CREATE TABLE `hospitales` (
  `id` CHAR(36) NOT NULL,
  `nombre` VARCHAR(140) NOT NULL,
  `tipo_centro` ENUM('hospital', 'clinica', 'centro_dialisis', 'rehabilitacion') NOT NULL DEFAULT 'hospital',
  `direccion` VARCHAR(200) NOT NULL,
  `lat` DECIMAL(10,7) NOT NULL,
  `lng` DECIMAL(10,7) NOT NULL,
  `acceso_rampa` TINYINT(1) NOT NULL DEFAULT 1,
  `especialidades_destacadas` VARCHAR(200) NOT NULL,
  `telefono` VARCHAR(40) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabla: turnos_recurrentes (Turnos médicos periódicos, ej. diálisis 3x/semana)
-- ----------------------------------------------------------------------------
CREATE TABLE `turnos_recurrentes` (
  `id` CHAR(36) NOT NULL,
  `id_usuario` CHAR(36) NOT NULL,
  `id_hospital` CHAR(36) NOT NULL,
  `motivo_traslado` VARCHAR(100) NOT NULL DEFAULT 'Control médico',
  `dias_semana` VARCHAR(60) NOT NULL COMMENT 'Ej: Lun,Mié,Vie',
  `hora_programada` TIME NOT NULL,
  `metodo_pago` ENUM('tarjeta', 'efectivo', 'obra_social', 'pami') NOT NULL DEFAULT 'pami',
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  `creado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_turnos_usuario` (`id_usuario`),
  KEY `idx_turnos_hospital` (`id_hospital`),
  CONSTRAINT `fk_turno_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_turno_hospital`
    FOREIGN KEY (`id_hospital`) REFERENCES `hospitales` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabla: viajes (Viajes programados o bajo demanda no crítica)
-- ----------------------------------------------------------------------------
CREATE TABLE `viajes` (
  `id` CHAR(36) NOT NULL,
  `id_usuario` CHAR(36) NOT NULL COMMENT 'Persona que realiza el traslado',
  `solicitado_por_id` CHAR(36) DEFAULT NULL COMMENT 'Familiar o cuidador si fue pedido a distancia',
  `id_hospital` CHAR(36) DEFAULT NULL,
  `id_turno_recurrente` CHAR(36) DEFAULT NULL,
  `origen_direccion` VARCHAR(200) NOT NULL,
  `origen_lat` DECIMAL(10,7) NOT NULL,
  `origen_lng` DECIMAL(10,7) NOT NULL,
  `destino_nombre` VARCHAR(160) NOT NULL,
  `destino_direccion` VARCHAR(200) NOT NULL,
  `destino_lat` DECIMAL(10,7) NOT NULL,
  `destino_lng` DECIMAL(10,7) NOT NULL,
  `categoria` ENUM('adaptado', 'autox', 'moto', 'confort') NOT NULL DEFAULT 'adaptado',
  `modalidad` ENUM('programado', 'bajo_demanda') NOT NULL DEFAULT 'bajo_demanda',
  `es_recurrente` TINYINT(1) NOT NULL DEFAULT 0,
  `estado` ENUM('solicitado', 'en_camino', 'en_curso', 'finalizado', 'cancelado') NOT NULL DEFAULT 'solicitado',
  `id_conductor` CHAR(36) DEFAULT NULL,
  `hora_solicitud` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_programada` DATETIME DEFAULT NULL,
  `hora_llegada_estimada` DATETIME DEFAULT NULL,
  `duracion_minutos` SMALLINT UNSIGNED DEFAULT NULL,
  `distancia_km` DECIMAL(6,2) DEFAULT NULL,
  `progreso_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `metodo_pago` ENUM('tarjeta', 'efectivo', 'obra_social', 'pami') NOT NULL DEFAULT 'tarjeta',
  `tarifa_base` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `bono_conductor` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `cobertura_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `monto_final_usuario` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `sos_activado` TINYINT(1) NOT NULL DEFAULT 0,
  `calificacion` TINYINT UNSIGNED DEFAULT NULL,
  `token_seguimiento` VARCHAR(64) NOT NULL,
  `notas_asistencia` VARCHAR(255) DEFAULT NULL,
  `motivo_cancelacion` VARCHAR(200) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_viajes_token` (`token_seguimiento`),
  KEY `idx_viajes_usuario` (`id_usuario`),
  KEY `idx_viajes_conductor` (`id_conductor`),
  KEY `idx_viajes_estado` (`estado`),
  CONSTRAINT `fk_viaje_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_viaje_solicitado_por`
    FOREIGN KEY (`solicitado_por_id`) REFERENCES `usuarios` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_viaje_hospital`
    FOREIGN KEY (`id_hospital`) REFERENCES `hospitales` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_viaje_turno`
    FOREIGN KEY (`id_turno_recurrente`) REFERENCES `turnos_recurrentes` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_viaje_conductor`
    FOREIGN KEY (`id_conductor`) REFERENCES `conductores` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabla: alertas_sos (Registro de activación del botón SOS en viaje)
-- ----------------------------------------------------------------------------
CREATE TABLE `alertas_sos` (
  `id` CHAR(36) NOT NULL,
  `id_viaje` CHAR(36) NOT NULL,
  `id_usuario` CHAR(36) NOT NULL,
  `contacto_notificado` VARCHAR(160) NOT NULL,
  `telefono_notificado` VARCHAR(40) NOT NULL,
  `lat` DECIMAL(10,7) NOT NULL,
  `lng` DECIMAL(10,7) NOT NULL,
  `mensaje` VARCHAR(255) NOT NULL,
  `estado` ENUM('activa', 'atendida') NOT NULL DEFAULT 'activa',
  `creada_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sos_viaje` (`id_viaje`),
  CONSTRAINT `fk_sos_viaje`
    FOREIGN KEY (`id_viaje`) REFERENCES `viajes` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_sos_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Tabla: calificaciones_asistencia (Valoración post-viaje enfocada en trato)
-- ----------------------------------------------------------------------------
CREATE TABLE `calificaciones_asistencia` (
  `id` CHAR(36) NOT NULL,
  `id_viaje` CHAR(36) NOT NULL,
  `id_conductor` CHAR(36) NOT NULL,
  `id_usuario` CHAR(36) NOT NULL,
  `puntuacion_general` TINYINT UNSIGNED NOT NULL,
  `trato_cordial` TINYINT(1) NOT NULL DEFAULT 1,
  `asistencia_subida_bajada` TINYINT(1) NOT NULL DEFAULT 1,
  `uso_correcto_anclaje` TINYINT(1) NOT NULL DEFAULT 1,
  `conduccion_suave` TINYINT(1) NOT NULL DEFAULT 1,
  `comentario` TEXT DEFAULT NULL,
  `creada_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_calif_viaje` (`id_viaje`),
  KEY `idx_calif_conductor` (`id_conductor`),
  CONSTRAINT `fk_calif_viaje`
    FOREIGN KEY (`id_viaje`) REFERENCES `viajes` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_calif_conductor`
    FOREIGN KEY (`id_conductor`) REFERENCES `conductores` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_calif_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Vistas útiles para inspección en phpMyAdmin
-- ----------------------------------------------------------------------------
CREATE VIEW `vista_conductores_adaptado` AS
SELECT
  `id`,
  `nombre`,
  `vehiculo_modelo`,
  `patente`,
  `certificacion_asistencia`,
  `fecha_certificacion`,
  `fecha_vencimiento_cert`,
  `kit_adquirido`,
  `vehiculo_adaptado`,
  `disponible`,
  `calificacion_promedio`,
  `viajes_adaptados_realizados`,
  `bono_porcentaje`,
  CASE
    WHEN `certificacion_asistencia` = 1
      AND (`fecha_vencimiento_cert` IS NULL OR `fecha_vencimiento_cert` >= CURDATE())
      AND `kit_adquirido` = 1
      AND `vehiculo_adaptado` = 1
    THEN 'HABILITADO'
    ELSE 'PENDIENTE'
  END AS `estado_habilitacion`
FROM `conductores`;

CREATE VIEW `vista_viajes_completos` AS
SELECT
  v.`id`,
  u.`nombre` AS `pasajero`,
  sol.`nombre` AS `solicitado_por`,
  v.`origen_direccion`,
  v.`destino_nombre`,
  v.`categoria`,
  v.`modalidad`,
  v.`es_recurrente`,
  v.`estado`,
  c.`nombre` AS `conductor`,
  c.`vehiculo_modelo`,
  v.`hora_solicitud`,
  v.`hora_llegada_estimada`,
  v.`duracion_minutos`,
  v.`metodo_pago`,
  v.`monto_final_usuario`,
  v.`sos_activado`,
  v.`calificacion`,
  v.`token_seguimiento`
FROM `viajes` v
INNER JOIN `usuarios` u ON u.`id` = v.`id_usuario`
LEFT JOIN `usuarios` sol ON sol.`id` = v.`solicitado_por_id`
LEFT JOIN `conductores` c ON c.`id` = v.`id_conductor`;

-- ----------------------------------------------------------------------------
-- Datos de prueba iniciales (Seed Data)
-- ----------------------------------------------------------------------------
INSERT INTO `usuarios` (
  `id`, `nombre`, `edad`, `tipo_usuario`,
  `contacto_emergencia_nombre`, `contacto_emergencia_telefono`,
  `condiciones_relevantes`, `usa_silla_ruedas`, `requiere_asistencia_caminar`,
  `ubicacion_habitual`, `lat_habitual`, `lng_habitual`, `obra_social`,
  `consentimiento_datos`, `relacionado_con_id`
) VALUES
(
  '11111111-1111-4111-8111-111111111101',
  'Marta Gómez', 74, 'persona_mayor',
  'Lucas Gómez (Hijo)', '+54 9 11 5555-0192',
  'Usa silla de ruedas; requiere asistencia para subir y bajar', 1, 1,
  'Av. Rivadavia 4520, Caballito, CABA', -34.6176500, -58.4316200, 'PAMI',
  1, NULL
),
(
  '11111111-1111-4111-8111-111111111102',
  'Roberto Álvarez', 81, 'persona_mayor',
  'Elena Álvarez (Hija)', '+54 9 11 5555-0244',
  'Requiere asistencia para caminar; usa bastón', 0, 1,
  'Av. Acoyte 420, Caballito, CABA', -34.6142100, -58.4368900, 'OSDE',
  1, NULL
),
(
  '11111111-1111-4111-8111-111111111103',
  'Lucas Gómez', 42, 'familiar',
  'Marta Gómez', '+54 9 11 5555-0191',
  'Familiar / Cuidador autorizado de Marta Gómez', 0, 0,
  'Av. Corrientes 3850, Almagro, CABA', -34.6038200, -58.4191400, 'Particular',
  1, '11111111-1111-4111-8111-111111111101'
);

INSERT INTO `conductores` (
  `id`, `nombre`, `telefono`, `vehiculo_modelo`, `patente`,
  `certificacion_asistencia`, `fecha_certificacion`, `fecha_vencimiento_cert`,
  `kit_adquirido`, `tiene_rampa`, `tiene_anclaje_4pts`, `tiene_botiquin`,
  `vehiculo_adaptado`, `disponible`, `lat_actual`, `lng_actual`,
  `calificacion_promedio`, `viajes_adaptados_realizados`, `bono_porcentaje`
) VALUES
(
  '22222222-2222-4222-8222-222222222201',
  'Carlos Méndez', '+54 9 11 4401-8821', 'Renault Kangoo Express Adaptada', 'AE 482 KL',
  1, '2026-06-15', '2027-06-15',
  1, 1, 1, 1,
  1, 1, -34.6151000, -58.4335000,
  4.92, 47, 10.00
),
(
  '22222222-2222-4222-8222-222222222202',
  'Laura Fernández', '+54 9 11 4409-3104', 'Peugeot Partner Patagónica', 'AF 915 MZ',
  1, '2026-08-10', '2027-08-10',
  1, 1, 1, 1,
  1, 1, -34.6119000, -58.4292000,
  4.88, 31, 10.00
),
(
  '22222222-2222-4222-8222-222222222203',
  'Diego Morales', '+54 9 11 4412-7760', 'Citroën Berlingo Multispace', 'AD 204 TR',
  1, '2026-04-02', '2027-04-02',
  1, 1, 1, 1,
  1, 1, -34.6212000, -58.4361000,
  4.79, 19, 10.00
),
(
  '22222222-2222-4222-8222-222222222204',
  'Sofía Ruiz', '+54 9 11 4488-1903', 'Fiat Doblo Cargo (Sin kit todavía)', 'AF 331 PQ',
  0, NULL, NULL,
  0, 0, 0, 0,
  1, 1, -34.6168000, -58.4250000,
  4.85, 0, 10.00
);

INSERT INTO `hospitales` (
  `id`, `nombre`, `tipo_centro`, `direccion`, `lat`, `lng`, `acceso_rampa`, `especialidades_destacadas`, `telefono`
) VALUES
(
  '33333333-3333-4333-8333-333333333301',
  'Hospital Italiano de Buenos Aires', 'hospital',
  'Tte. Gral. J. D. Perón 4190, Almagro', -34.6061900, -58.4258900, 1,
  'Consultorios externos, Oncología, Cardiología, Altas', '(011) 4959-0200'
),
(
  '33333333-3333-4333-8333-333333333302',
  'Hospital General de Agudos Carlos G. Durand', 'hospital',
  'Av. Díaz Vélez 5044, Caballito', -34.6088500, -58.4383600, 1,
  'Controles médicos, Traumatología, Laboratorio', '(011) 4982-5555'
),
(
  '33333333-3333-4333-8333-333333333303',
  'Centro de Diálisis Caballito Sur', 'centro_dialisis',
  'Av. Pedro Goyena 780, Caballito', -34.6248200, -58.4389100, 1,
  'Hemodiálisis programada, Nefrología, Acceso nivelado', '(011) 4924-1180'
),
(
  '33333333-3333-4333-8333-333333333304',
  'Hospital de Clínicas José de San Martín', 'hospital',
  'Av. Córdoba 2351, Recoleta', -34.5991500, -58.4005800, 1,
  'Consultas programadas, Diagnóstico por imágenes, Geriatría', '(011) 5950-8000'
),
(
  '33333333-3333-4333-8333-333333333305',
  'Instituto Médico Alexander Fleming', 'clinica',
  'Crámer 1180, Colegiales', -34.5734200, -58.4481100, 1,
  'Quimioterapia ambulatoria, Radioterapia, Hospital de día', '(011) 3221-8900'
);

INSERT INTO `turnos_recurrentes` (
  `id`, `id_usuario`, `id_hospital`, `motivo_traslado`, `dias_semana`, `hora_programada`, `metodo_pago`, `activo`
) VALUES
(
  '44444444-4444-4444-8444-444444444401',
  '11111111-1111-4111-8111-111111111101',
  '33333333-3333-4333-8333-333333333303',
  'Sesión de Diálisis', 'Lun,Mié,Vie', '09:00:00', 'pami', 1
);

INSERT INTO `viajes` (
  `id`, `id_usuario`, `solicitado_por_id`, `id_hospital`, `id_turno_recurrente`,
  `origen_direccion`, `origen_lat`, `origen_lng`,
  `destino_nombre`, `destino_direccion`, `destino_lat`, `destino_lng`,
  `categoria`, `modalidad`, `es_recurrente`, `estado`, `id_conductor`,
  `hora_solicitud`, `fecha_programada`, `hora_llegada_estimada`, `duracion_minutos`,
  `distancia_km`, `progreso_pct`, `metodo_pago`, `tarifa_base`, `bono_conductor`,
  `cobertura_pct`, `monto_final_usuario`, `sos_activado`, `calificacion`,
  `token_seguimiento`, `notas_asistencia`
) VALUES
(
  '55555555-5555-4555-8555-555555555501',
  '11111111-1111-4111-8111-111111111101', '11111111-1111-4111-8111-111111111103',
  '33333333-3333-4333-8333-333333333303', '44444444-4444-4444-8444-444444444401',
  'Av. Rivadavia 4520, Caballito, CABA', -34.6176500, -58.4316200,
  'Centro de Diálisis Caballito Sur', 'Av. Pedro Goyena 780, Caballito', -34.6248200, -58.4389100,
  'adaptado', 'programado', 1, 'finalizado', '22222222-2222-4222-8222-222222222201',
  '2026-11-25 08:30:00', '2026-11-25 09:00:00', '2026-11-25 08:48:00', 18,
  1.45, 100, 'pami', 4200.00, 420.00,
  100, 0.00, 0, 5,
  'trk-marta-dialisis-01', 'Silla de ruedas asegurada con anclaje de 4 puntos.'
),
(
  '55555555-5555-4555-8555-555555555502',
  '11111111-1111-4111-8111-111111111101', NULL,
  '33333333-3333-4333-8333-333333333301', NULL,
  'Av. Rivadavia 4520, Caballito, CABA', -34.6176500, -58.4316200,
  'Hospital Italiano de Buenos Aires', 'Tte. Gral. J. D. Perón 4190, Almagro', -34.6061900, -58.4258900,
  'adaptado', 'bajo_demanda', 0, 'finalizado', '22222222-2222-4222-8222-222222222202',
  '2026-11-20 14:10:00', NULL, '2026-11-20 14:31:00', 21,
  1.92, 100, 'tarjeta', 4800.00, 480.00,
  0, 5280.00, 0, 5,
  'trk-marta-italiano-02', 'Control cardiológico ambulatorio. Asistencia al descenso.'
),
(
  '55555555-5555-4555-8555-555555555503',
  '11111111-1111-4111-8111-111111111102', NULL,
  '33333333-3333-4333-8333-333333333302', NULL,
  'Av. Acoyte 420, Caballito, CABA', -34.6142100, -58.4368900,
  'Hospital General de Agudos Carlos G. Durand', 'Av. Díaz Vélez 5044, Caballito', -34.6088500, -58.4383600,
  'adaptado', 'bajo_demanda', 0, 'finalizado', '22222222-2222-4222-8222-222222222203',
  '2026-11-18 10:05:00', NULL, '2026-11-18 10:19:00', 14,
  0.85, 100, 'obra_social', 3600.00, 360.00,
  80, 792.00, 0, 4,
  'trk-roberto-durand-03', 'Usa bastón; conductor acompañó hasta entrada con rampa.'
);

INSERT INTO `calificaciones_asistencia` (
  `id`, `id_viaje`, `id_conductor`, `id_usuario`,
  `puntuacion_general`, `trato_cordial`, `asistencia_subida_bajada`,
  `uso_correcto_anclaje`, `conduccion_suave`, `comentario`
) VALUES
(
  '66666666-6666-4666-8666-666666666601',
  '55555555-5555-4555-8555-555555555501',
  '22222222-2222-4222-8222-222222222201',
  '11111111-1111-4111-8111-111111111101',
  5, 1, 1, 1, 1,
  'Carlos esperó con mucha paciencia, bajó la rampa suave y aseguró muy bien la silla.'
),
(
  '66666666-6666-4666-8666-666666666602',
  '55555555-5555-4555-8555-555555555502',
  '22222222-2222-4222-8222-222222222202',
  '11111111-1111-4111-8111-111111111101',
  5, 1, 1, 1, 1,
  'Laura muy atenta y cordial durante todo el traslado al Hospital Italiano.'
);
