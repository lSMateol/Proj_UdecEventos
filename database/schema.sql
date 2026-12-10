-- ============================================================================
-- Base de Datos: Micrositio de Gestión Interactiva de Eventos Académicos
-- Institución: Universidad de Cundinamarca - Facultad de Ingeniería
-- Motor: MySQL 8.0+ / MariaDB 10.4+
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `udec_eventos`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `udec_eventos`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabla: administradores
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `inscripciones_asistencia`;
DROP TABLE IF EXISTS `participantes`;
DROP TABLE IF EXISTS `eventos`;
DROP TABLE IF EXISTS `auditoria_ingresos`;
DROP TABLE IF EXISTS `administradores`;

CREATE TABLE `administradores` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre_completo` VARCHAR(150) NOT NULL,
  `usuario` VARCHAR(60) NOT NULL,
  `correo` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `estado` ENUM('Activo', 'Inactivo') NOT NULL DEFAULT 'Activo',
  `fecha_creacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admin_usuario` (`usuario`),
  UNIQUE KEY `uq_admin_correo` (`correo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabla: auditoria_ingresos
-- ----------------------------------------------------------------------------
CREATE TABLE `auditoria_ingresos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id` INT UNSIGNED NULL,
  `usuario_intento` VARCHAR(100) NOT NULL,
  `fecha_hora_ingreso` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ip_origen` VARCHAR(45) NOT NULL,
  `estado_intento` ENUM('Exitoso', 'Fallido') NOT NULL,
  `observacion` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_auditoria_admin` (`admin_id`),
  KEY `idx_auditoria_fecha` (`fecha_hora_ingreso`),
  CONSTRAINT `fk_auditoria_admin`
    FOREIGN KEY (`admin_id`) REFERENCES `administradores` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabla: eventos
-- ----------------------------------------------------------------------------
CREATE TABLE `eventos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `titulo` VARCHAR(200) NOT NULL,
  `categoria` ENUM(
    'Cibercultura',
    'Feria Campesina',
    'Simposio',
    'Internacional',
    'Experiencias',
    'Noticia',
    'Novedad'
  ) NOT NULL,
  `fecha_evento` DATE NOT NULL,
  `hora_inicio` TIME NOT NULL,
  `hora_fin` TIME NOT NULL,
  `lugar_modalidad` VARCHAR(180) NOT NULL,
  `ponentes` VARCHAR(255) NOT NULL,
  `cupo_minimo` INT UNSIGNED NOT NULL DEFAULT 10,
  `cupo_maximo` INT UNSIGNED NOT NULL DEFAULT 100,
  `resumen` TEXT NOT NULL,
  `imagen_url` VARCHAR(255) NULL DEFAULT NULL,
  `estado` ENUM('Activo', 'En Curso', 'Finalizado', 'Eliminado') NOT NULL DEFAULT 'Activo',
  `admin_creador_id` INT UNSIGNED NULL,
  `fecha_creacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_actualizacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_eventos_estado` (`estado`),
  KEY `idx_eventos_categoria` (`categoria`),
  KEY `idx_eventos_fecha` (`fecha_evento`),
  CONSTRAINT `fk_eventos_admin`
    FOREIGN KEY (`admin_creador_id`) REFERENCES `administradores` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_eventos_cupos` CHECK (`cupo_maximo` >= `cupo_minimo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabla: participantes
-- ----------------------------------------------------------------------------
CREATE TABLE `participantes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `identificacion` VARCHAR(80) NOT NULL,
  `nombre_completo` VARCHAR(150) NOT NULL,
  `programa_academico` VARCHAR(150) NOT NULL,
  `rol` ENUM('Estudiante', 'Docente', 'Administrativo', 'Externo') NOT NULL,
  `fecha_registro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_participante_identificacion` (`identificacion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabla intermedia N:M: inscripciones_asistencia
-- ----------------------------------------------------------------------------
CREATE TABLE `inscripciones_asistencia` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `evento_id` INT UNSIGNED NOT NULL,
  `participante_id` INT UNSIGNED NOT NULL,
  `fecha_inscripcion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_confirmacion` DATETIME NULL DEFAULT NULL,
  `estado_asistencia` ENUM('Inscrito', 'Confirmado', 'No asistió') NOT NULL DEFAULT 'Inscrito',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_evento_participante` (`evento_id`, `participante_id`),
  KEY `idx_inscripcion_evento` (`evento_id`),
  KEY `idx_inscripcion_participante` (`participante_id`),
  KEY `idx_inscripcion_estado` (`estado_asistencia`),
  CONSTRAINT `fk_inscripcion_evento`
    FOREIGN KEY (`evento_id`) REFERENCES `eventos` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_inscripcion_participante`
    FOREIGN KEY (`participante_id`) REFERENCES `participantes` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Vistas Analíticas y de Población
-- ----------------------------------------------------------------------------
DROP VIEW IF EXISTS `vw_resumen_eventos`;
CREATE VIEW `vw_resumen_eventos` AS
SELECT
  e.id AS evento_id,
  e.titulo,
  e.categoria,
  e.fecha_evento,
  e.hora_inicio,
  e.hora_fin,
  e.lugar_modalidad,
  e.ponentes,
  e.cupo_minimo,
  e.cupo_maximo,
  e.resumen,
  e.imagen_url,
  e.estado,
  e.fecha_creacion,
  COUNT(ia.id) AS total_inscritos,
  COALESCE(SUM(CASE WHEN ia.estado_asistencia = 'Confirmado' THEN 1 ELSE 0 END), 0) AS total_confirmados,
  COALESCE(SUM(CASE WHEN ia.estado_asistencia = 'No asistió' THEN 1 ELSE 0 END), 0) AS total_no_asistio,
  GREATEST(0, CAST(e.cupo_maximo AS SIGNED) - COUNT(ia.id)) AS cupos_disponibles,
  ROUND(
    COALESCE(
      (SUM(CASE WHEN ia.estado_asistencia = 'Confirmado' THEN 1 ELSE 0 END) * 100.0) / NULLIF(COUNT(ia.id), 0),
      0
    ),
    2
  ) AS porcentaje_efectividad,
  CASE
    WHEN COUNT(ia.id) >= e.cupo_minimo THEN 'Cumplido'
    ELSE 'Pendiente'
  END AS cumplimiento_cupo_minimo
FROM `eventos` e
LEFT JOIN `inscripciones_asistencia` ia ON ia.evento_id = e.id
GROUP BY
  e.id, e.titulo, e.categoria, e.fecha_evento, e.hora_inicio, e.hora_fin,
  e.lugar_modalidad, e.ponentes, e.cupo_minimo, e.cupo_maximo, e.resumen,
  e.imagen_url, e.estado, e.fecha_creacion;

DROP VIEW IF EXISTS `vw_poblacion_eventos`;
CREATE VIEW `vw_poblacion_eventos` AS
SELECT
  ia.id AS inscripcion_id,
  e.id AS evento_id,
  e.titulo AS evento_titulo,
  e.categoria AS evento_categoria,
  e.fecha_evento,
  e.estado AS evento_estado,
  p.id AS participante_id,
  p.identificacion,
  p.nombre_completo,
  p.programa_academico,
  p.rol,
  ia.fecha_inscripcion,
  ia.fecha_confirmacion,
  ia.estado_asistencia
FROM `inscripciones_asistencia` ia
INNER JOIN `eventos` e ON e.id = ia.evento_id
INNER JOIN `participantes` p ON p.id = ia.participante_id;

-- ----------------------------------------------------------------------------
-- 7. Procedimiento Almacenado: sp_inscribir_participante
-- ----------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS `sp_inscribir_participante`;
DELIMITER //
CREATE PROCEDURE `sp_inscribir_participante` (
  IN p_evento_id INT UNSIGNED,
  IN p_identificacion VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  IN p_nombre_completo VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  IN p_programa_academico VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  IN p_rol VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  OUT p_resultado_codigo INT,
  OUT p_resultado_mensaje VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
)
BEGIN
  DECLARE v_estado VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL;
  DECLARE v_cupo_maximo INT UNSIGNED DEFAULT 0;
  DECLARE v_total_inscritos INT UNSIGNED DEFAULT 0;
  DECLARE v_participante_id INT UNSIGNED DEFAULT NULL;
  DECLARE v_ya_inscrito INT DEFAULT 0;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    SET p_resultado_codigo = 500;
    SET p_resultado_mensaje = 'Error interno al procesar la inscripción en la base de datos.';
  END;

  START TRANSACTION;

  SELECT `estado`, `cupo_maximo`
    INTO v_estado, v_cupo_maximo
  FROM `eventos`
  WHERE `id` = p_evento_id
  FOR UPDATE;

  IF v_estado IS NULL THEN
    ROLLBACK;
    SET p_resultado_codigo = 404;
    SET p_resultado_mensaje = 'El evento seleccionado no existe.';
  ELSEIF v_estado NOT IN ('Activo', 'En Curso') THEN
    ROLLBACK;
    SET p_resultado_codigo = 400;
    SET p_resultado_mensaje = 'Las inscripciones no están habilitadas para este estado de evento.';
  ELSE
    SELECT COUNT(*)
      INTO v_total_inscritos
    FROM `inscripciones_asistencia`
    WHERE `evento_id` = p_evento_id;

    SELECT `id`
      INTO v_participante_id
    FROM `participantes`
    WHERE `identificacion` = p_identificacion
    LIMIT 1;

    IF v_participante_id IS NULL THEN
      INSERT INTO `participantes` (`identificacion`, `nombre_completo`, `programa_academico`, `rol`)
      VALUES (p_identificacion, p_nombre_completo, p_programa_academico, p_rol);
      SET v_participante_id = LAST_INSERT_ID();
    ELSE
      UPDATE `participantes`
      SET `nombre_completo` = p_nombre_completo,
          `programa_academico` = p_programa_academico,
          `rol` = p_rol
      WHERE `id` = v_participante_id;
    END IF;

    SELECT COUNT(*)
      INTO v_ya_inscrito
    FROM `inscripciones_asistencia`
    WHERE `evento_id` = p_evento_id
      AND `participante_id` = v_participante_id;

    IF v_ya_inscrito > 0 THEN
      ROLLBACK;
      SET p_resultado_codigo = 409;
      SET p_resultado_mensaje = 'Ya te encuentras inscrito en este evento con esta identificación.';
    ELSEIF v_total_inscritos >= v_cupo_maximo THEN
      ROLLBACK;
      SET p_resultado_codigo = 400;
      SET p_resultado_mensaje = 'Lo sentimos, este evento ya alcanzó su cupo máximo.';
    ELSE
      INSERT INTO `inscripciones_asistencia` (`evento_id`, `participante_id`, `estado_asistencia`)
      VALUES (p_evento_id, v_participante_id, 'Inscrito');
      COMMIT;
      SET p_resultado_codigo = 200;
      SET p_resultado_mensaje = 'Inscripción registrada exitosamente.';
    END IF;
  END IF;
END //
DELIMITER ;

-- ----------------------------------------------------------------------------
-- 8. Datos de Prueba (Seed)
-- ----------------------------------------------------------------------------
-- Usuario admin de prueba:
--   Usuario: admin_udec
--   Contraseña: password
-- (Hash generado con password_hash('password', PASSWORD_BCRYPT))
INSERT INTO `administradores` (`id`, `nombre_completo`, `usuario`, `correo`, `password_hash`, `estado`) VALUES
(1, 'Coordinación Facultad de Ingeniería', 'admin_udec', 'ingenieria.eventos@ucundinamarca.edu.co', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Activo'),
(2, 'Decanatura Ingeniería UDEC', 'decano_ing', 'decanatura.ing@ucundinamarca.edu.co', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Activo');

INSERT INTO `auditoria_ingresos` (`admin_id`, `usuario_intento`, `fecha_hora_ingreso`, `ip_origen`, `estado_intento`, `observacion`) VALUES
(1, 'admin_udec', '2026-11-28 08:15:20', '127.0.0.1', 'Exitoso', 'Inicio de sesión exitoso en panel administrativo.'),
(NULL, 'usuario_desconocido', '2026-11-29 14:42:10', '192.168.1.45', 'Fallido', 'Usuario no encontrado o inactivo.'),
(1, 'admin_udec', '2026-12-01 09:05:00', '127.0.0.1', 'Exitoso', 'Inicio de sesión exitoso en panel administrativo.');

INSERT INTO `eventos` (
  `id`, `titulo`, `categoria`, `fecha_evento`, `hora_inicio`, `hora_fin`,
  `lugar_modalidad`, `ponentes`, `cupo_minimo`, `cupo_maximo`, `resumen`,
  `imagen_url`, `estado`, `admin_creador_id`
) VALUES
(1, 'X Jornada de Cibercultura e Inteligencia Artificial', 'Cibercultura', '2026-12-10', '08:00:00', '12:30:00',
 'Auditorio Sede Fusagasugá / Presencial', 'Dr. Carlos Mendoza, Ing. Laura Gómez', 20, 120,
 'Espacio académico sobre ciudadanía digital, ciberseguridad ética, IA generativa y transformación tecnológica en la región del Sumapaz.',
 NULL, 'Activo', 1),

(2, 'Feria Campesina y Tecnología Agroindustrial UDEC', 'Feria Campesina', '2026-12-05', '09:00:00', '16:00:00',
 'Plazoleta Central Sede Fusagasugá / Presencial', 'Productores del Sumapaz y Semillero AgroTech', 15, 150,
 'Integración entre saberes campesinos y soluciones de ingeniería aplicada: sensores IoT para cultivos, riego inteligente y comercio justo.',
 NULL, 'En Curso', 1),

(3, 'Simposio Regional de Ingeniería de Software y Datos', 'Simposio', '2026-12-15', '14:00:00', '18:00:00',
 'Modalidad Híbrida - Sala Magistral B y Microsoft Teams', 'Ing. Andrés Rojas, PhD. Sofía Castro', 25, 100,
 'Ponencias magistrales sobre arquitecturas cloud-native, analítica de datos y buenas prácticas de desarrollo seguro.',
 NULL, 'Activo', 1),

(4, 'Encuentro Internacional de Innovación y Sostenibilidad', 'Internacional', '2026-12-18', '10:00:00', '13:00:00',
 'Transmisión Internacional Zoom / Auditorio Ingeniería', 'Prof. Javier Morales (UNAM), Dra. Elena Rossi (PoliMi)', 20, 200,
 'Diálogo académico internacional sobre transición energética, ciudades inteligentes y cooperación universitaria.',
 NULL, 'Activo', 2),

(5, 'Muestra de Experiencias Significativas de Semilleros', 'Experiencias', '2026-11-20', '08:30:00', '12:00:00',
 'Laboratorios Bloque C - Extensión Chía', 'Estudiantes Semilleros SII-UDEC', 15, 80,
 'Socialización de prototipos, proyectos de grado y soluciones desarrolladas por estudiantes de Ingeniería de Sistemas e Industrial.',
 NULL, 'Finalizado', 1),

(6, 'Hackathon Soluciones Verdes Sumapaz 2026', 'Cibercultura', '2026-11-12', '08:00:00', '18:00:00',
 'Centro de Innovación UDEC Fusagasugá', 'Comité de Innovación Facultad de Ingeniería', 20, 60,
 'Maratón de programación enfocada en retos ambientales y optimización de recursos hídricos municipales.',
 NULL, 'Finalizado', 1),

(7, 'Apertura de Convocatoria Laboratorios Abiertos 2027-1', 'Noticia', '2026-12-03', '08:00:00', '17:00:00',
 'Portal Facultad de Ingeniería / Presencial', 'Dirección de Programas de Ingeniería', 5, 50,
 'Se informa a la comunidad académica la apertura de inscripciones para prácticas libres en los laboratorios de redes, robótica y software.',
 NULL, 'Activo', 1),

(8, 'Nuevo Módulo de Certificación Digital de Asistencia', 'Novedad', '2026-12-04', '09:00:00', '11:00:00',
 'Micrositio Institucional / Virtual', 'Equipo de Arquitectura Web UDEC', 10, 100,
 'Presentación de las mejoras en el registro y confirmación de asistencia en tiempo real para todos los eventos de la facultad.',
 NULL, 'En Curso', 1),

(9, 'Acreditación de Alta Calidad para Programas de Ingeniería UDEC', 'Noticia', '2026-12-06', '08:00:00', '17:00:00',
 'Sede Fusagasugá y Extensiones · Comunicado Oficial', 'Decanatura de la Facultad de Ingeniería', 10, 200,
 'El Ministerio de Educación Nacional ratificó la renovación de la Acreditación de Alta Calidad para Ingeniería de Sistemas e Ingeniería Electrónica, destacando la producción investigativa de los semilleros, la modernización de laboratorios y el impacto regional en Cundinamarca.',
 NULL, 'Activo', 2),

(10, 'Convocatoria Semilleros de Investigación Ingeniería 2027-1', 'Noticia', '2026-12-07', '08:00:00', '18:00:00',
 'Vicerrectoría de Investigación · Todas las Sedes', 'Dirección de Investigaciones e Innovación UDEC', 15, 180,
 'Están abiertas las postulaciones para estudiantes de pregrado interesados en vincularse a los semilleros de Inteligencia Artificial, AgroTech Sumapaz, Robótica Aplicada e Ingeniería de Software Seguro. Incluye mentoría docente, acceso a laboratorios y financiación de ponencias.',
 NULL, 'Activo', 1),

(11, 'Apertura de Laboratorios de Desarrollo de Software e IoT', 'Noticia', '2026-12-08', '09:00:00', '16:00:00',
 'Bloque Tecnológico · Sede Fusagasugá y Extensión Chía', 'Coordinación de Laboratorios de Ingeniería', 10, 120,
 'La Facultad de Ingeniería inaugura dos nuevos espacios equipados con estaciones de cómputo de alto rendimiento, kits de microcontroladores ESP32/LoRaWAN, bancos de sensores ambientales y servidores locales para pruebas de aplicaciones cloud y sistemas embebidos.',
 NULL, 'Activo', 1),

(12, 'Delegación UDEC Destaca en Maratón Regional de Programación', 'Noticia', '2026-12-09', '10:00:00', '13:00:00',
 'Competencia Interuniversitaria · Bogotá y Cundinamarca', 'Club de Programación Competitiva UDEC', 10, 100,
 'Tres equipos conformados por estudiantes de Ingeniería de Sistemas obtuvieron podio en la Maratón Regional de Programación 2026, clasificando a la fase nacional con soluciones algorítmicas optimizadas en Python y C++.',
 NULL, 'Activo', 1),

(13, 'Actualización del Calendario Académico Ingeniería 2027-1', 'Novedad', '2026-12-05', '08:00:00', '17:00:00',
 'Portal Académico Institucional · Virtual', 'Consejo de Facultad de Ingeniería', 10, 200,
 'Se publican las fechas oficiales de matrícula ordinaria, inicio de clases, semanas de proyectos integradores, sustentaciones de trabajos de grado y jornadas institucionales de la Facultad de Ingeniería para el primer periodo académico de 2027.',
 NULL, 'Activo', 2),

(14, 'Ventana Estricta de 20 Minutos para Confirmar Asistencia', 'Novedad', '2026-12-07', '09:00:00', '12:00:00',
 'Micrositio de Eventos Académicos · Plataforma Web', 'Equipo de Arquitectura Web UDEC', 10, 150,
 'Con el fin de garantizar la veracidad de los indicadores de participación, el botón de Confirmar Participación se habilita automáticamente durante los primeros 20 minutos contados desde la hora de inicio oficial de cada evento.',
 NULL, 'Activo', 1),

(15, 'Nuevos Convenios de Movilidad Internacional y Prácticas', 'Novedad', '2026-12-08', '10:00:00', '16:00:00',
 'Oficina de Relaciones Internacionales UDEC', 'Comité de Internacionalización Facultad de Ingeniería', 10, 120,
 'Se habilitaron 18 nuevos cupos de intercambio académico y pasantías de investigación en universidades aliadas de México, España y Brasil para estudiantes de séptimo semestre en adelante con promedio acumulado igual o superior a 4.0.',
 NULL, 'Activo', 2),

(16, 'Repositorio Digital de Proyectos Integradores y Prototipos IoT', 'Novedad', '2026-12-09', '08:30:00', '17:00:00',
 'Biblioteca Digital y Micrositio de Ingeniería', 'Comité Curricular Facultad de Ingeniería', 10, 150,
 'Ya se encuentra disponible para consulta abierta el catálogo digital con documentación técnica, pósteres y demostraciones de los proyectos integradores destacados del periodo 2026-2 en todas las sedes y extensiones.',
 NULL, 'Activo', 1);

INSERT INTO `participantes` (`id`, `identificacion`, `nombre_completo`, `programa_academico`, `rol`) VALUES
(1, '1069754321', 'Camila Andrea Torres', 'Ingeniería de Sistemas', 'Estudiante'),
(2, '1070981234', 'Juan Sebastián Martínez', 'Ingeniería Industrial', 'Estudiante'),
(3, '79845123', 'Ing. Ricardo Pineda', 'Ingeniería de Sistemas', 'Docente'),
(4, '52412890', 'María Fernanda López', 'Ingeniería Ambiental', 'Docente'),
(5, '1069112233', 'Daniela Alejandra Ruiz', 'Ingeniería Electrónica', 'Estudiante'),
(6, '80123456', 'Luis Eduardo Vargas', 'Facultad de Ingeniería', 'Administrativo'),
(7, '1003456789', 'Mateo Nicolás Gómez', 'Ingeniería de Sistemas', 'Estudiante'),
(8, '1015432198', 'Valentina Ríos Castro', 'Ingeniería Agronómica', 'Estudiante'),
(9, '900112233', 'Ana Lucía Herrera', 'Sector Productivo Sumapaz', 'Externo'),
(10, '1069887766', 'Santiago David Morales', 'Ingeniería Electrónica', 'Estudiante');

INSERT INTO `inscripciones_asistencia` (`evento_id`, `participante_id`, `fecha_inscripcion`, `fecha_confirmacion`, `estado_asistencia`) VALUES
(1, 1, '2026-11-28 10:00:00', NULL, 'Inscrito'),
(1, 2, '2026-11-28 11:20:00', NULL, 'Inscrito'),
(1, 3, '2026-11-29 09:10:00', NULL, 'Inscrito'),
(1, 5, '2026-11-30 15:40:00', NULL, 'Inscrito'),
(2, 1, '2026-11-25 08:30:00', '2026-12-03 09:15:00', 'Confirmado'),
(2, 4, '2026-11-26 14:00:00', '2026-12-03 09:20:00', 'Confirmado'),
(2, 6, '2026-11-27 16:00:00', NULL, 'Inscrito'),
(2, 8, '2026-11-28 10:15:00', '2026-12-03 09:30:00', 'Confirmado'),
(2, 9, '2026-11-29 12:00:00', '2026-12-03 09:45:00', 'Confirmado'),
(3, 3, '2026-12-01 09:00:00', NULL, 'Inscrito'),
(3, 7, '2026-12-01 10:30:00', NULL, 'Inscrito'),
(4, 4, '2026-12-02 08:45:00', NULL, 'Inscrito'),
(4, 9, '2026-12-02 11:00:00', NULL, 'Inscrito'),
(5, 1, '2026-11-10 09:00:00', '2026-11-20 08:35:00', 'Confirmado'),
(5, 2, '2026-11-11 10:00:00', '2026-11-20 08:40:00', 'Confirmado'),
(5, 3, '2026-11-12 11:00:00', '2026-11-20 08:45:00', 'Confirmado'),
(5, 5, '2026-11-13 14:00:00', NULL, 'No asistió'),
(5, 10, '2026-11-14 16:20:00', '2026-11-20 08:50:00', 'Confirmado'),
(6, 1, '2026-11-01 08:00:00', '2026-11-12 08:10:00', 'Confirmado'),
(6, 5, '2026-11-02 09:30:00', '2026-11-12 08:15:00', 'Confirmado'),
(6, 6, '2026-11-03 10:15:00', NULL, 'No asistió'),
(6, 7, '2026-11-04 11:45:00', '2026-11-12 08:20:00', 'Confirmado'),
(6, 10, '2026-11-05 13:00:00', '2026-11-12 08:25:00', 'Confirmado'),
(8, 2, '2026-12-02 15:00:00', '2026-12-03 09:05:00', 'Confirmado'),
(8, 7, '2026-12-02 16:30:00', NULL, 'Inscrito');

SET FOREIGN_KEY_CHECKS = 1;
