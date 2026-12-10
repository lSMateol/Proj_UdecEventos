# Diccionario de Base de Datos (`udec_eventos`)

**Motor:** MySQL 8.0+ / MariaDB 10.4+  
**Codificación:** `utf8mb4` / `utf8mb4_unicode_ci`  
**Definición fuente:** [`database/schema.sql`](../database/schema.sql)

---

## 1. Tablas

### 1.1 `administradores`
Almacena las cuentas autorizadas para acceder al panel administrativo.

| Columna | Tipo | Restricciones | Descripción |
| --- | --- | --- | --- |
| `id` | `INT UNSIGNED` | `PK`, `AUTO_INCREMENT` | Identificador único del administrador. |
| `nombre_completo` | `VARCHAR(150)` | `NOT NULL` | Nombre completo o dependencia. |
| `usuario` | `VARCHAR(60)` | `NOT NULL`, `UNIQUE` (`uq_admin_usuario`) | Nombre de usuario para inicio de sesión. |
| `correo` | `VARCHAR(150)` | `NOT NULL`, `UNIQUE` (`uq_admin_correo`) | Correo institucional. |
| `password_hash` | `VARCHAR(255)` | `NOT NULL` | Hash BCRYPT generado con `password_hash()`. |
| `estado` | `ENUM('Activo','Inactivo')` | `NOT NULL`, `DEFAULT 'Activo'` | Controla si la cuenta puede iniciar sesión. |
| `fecha_creacion` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Fecha de creación del registro. |

---

### 1.2 `auditoria_ingresos`
Registra cada intento de inicio de sesión (exitoso o fallido) en el panel administrativo.

| Columna | Tipo | Restricciones | Descripción |
| --- | --- | --- | --- |
| `id` | `INT UNSIGNED` | `PK`, `AUTO_INCREMENT` | Identificador del registro de auditoría. |
| `admin_id` | `INT UNSIGNED` | `NULL`, `FK -> administradores(id)` (`ON DELETE SET NULL`) | Administrador asociado (si existe). |
| `usuario_intento` | `VARCHAR(100)` | `NOT NULL` | Usuario ingresado en el formulario de login. |
| `fecha_hora_ingreso` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Fecha y hora del intento. |
| `ip_origen` | `VARCHAR(45)` | `NOT NULL` | Dirección IP del cliente (IPv4/IPv6). |
| `estado_intento` | `ENUM('Exitoso','Fallido')` | `NOT NULL` | Resultado de la autenticación. |
| `observacion` | `VARCHAR(255)` | `NOT NULL` | Detalle del evento de autenticación. |

---

### 1.3 `eventos`
Contiene tanto los eventos académicos como las publicaciones informativas (`Noticia`, `Novedad`).

| Columna | Tipo | Restricciones | Descripción |
| --- | --- | --- | --- |
| `id` | `INT UNSIGNED` | `PK`, `AUTO_INCREMENT` | Identificador único del evento. |
| `titulo` | `VARCHAR(200)` | `NOT NULL` | Título del evento o publicación. |
| `categoria` | `ENUM('Cibercultura','Feria Campesina','Simposio','Internacional','Experiencias','Noticia','Novedad')` | `NOT NULL` | Línea temática o tipo de publicación. |
| `fecha_evento` | `DATE` | `NOT NULL` | Fecha programada del evento o publicación. |
| `hora_inicio` | `TIME` | `NOT NULL` | Hora de inicio (base para la ventana de 20 min). |
| `hora_fin` | `TIME` | `NOT NULL` | Hora de finalización. |
| `lugar_modalidad` | `VARCHAR(180)` | `NOT NULL` | Sede, auditorio o enlace/modalidad virtual. |
| `ponentes` | `VARCHAR(255)` | `NOT NULL` | Ponentes o dependencia responsable. |
| `cupo_minimo` | `INT UNSIGNED` | `NOT NULL`, `DEFAULT 10` | Meta mínima de asistentes. |
| `cupo_maximo` | `INT UNSIGNED` | `NOT NULL`, `DEFAULT 100`, `CHECK (cupo_maximo >= cupo_minimo)` | Capacidad máxima permitida. |
| `resumen` | `TEXT` | `NOT NULL` | Descripción detallada. |
| `imagen_url` | `VARCHAR(255)` | `NULL` | URL opcional de imagen asociada. |
| `estado` | `ENUM('Activo','En Curso','Finalizado','Eliminado')` | `NOT NULL`, `DEFAULT 'Activo'` | Estado operativo (soporta borrado lógico). |
| `admin_creador_id` | `INT UNSIGNED` | `NULL`, `FK -> administradores(id)` (`ON DELETE SET NULL`) | Administrador que creó el registro. |
| `fecha_creacion` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Fecha de creación. |
| `fecha_actualizacion` | `DATETIME` | `NOT NULL`, `ON UPDATE CURRENT_TIMESTAMP` | Última modificación. |

---

### 1.4 `participantes`
Catálogo único de personas inscritas, identificadas por su documento, código o correo.

| Columna | Tipo | Restricciones | Descripción |
| --- | --- | --- | --- |
| `id` | `INT UNSIGNED` | `PK`, `AUTO_INCREMENT` | Identificador interno del participante. |
| `identificacion` | `VARCHAR(80)` | `NOT NULL`, `UNIQUE` (`uq_participante_identificacion`) | Cédula, código estudiantil o correo. |
| `nombre_completo` | `VARCHAR(150)` | `NOT NULL` | Nombre completo del participante. |
| `programa_academico` | `VARCHAR(150)` | `NOT NULL` | Programa académico, dependencia o empresa. |
| `rol` | `ENUM('Estudiante','Docente','Administrativo','Externo')` | `NOT NULL` | Estamento o rol del participante. |
| `fecha_registro` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Primera fecha de registro. |

---

### 1.5 `inscripciones_asistencia`
Tabla intermedia N:M entre `eventos` y `participantes` que controla inscripción y confirmación.

| Columna | Tipo | Restricciones | Descripción |
| --- | --- | --- | --- |
| `id` | `INT UNSIGNED` | `PK`, `AUTO_INCREMENT` | Identificador de la inscripción. |
| `evento_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> eventos(id)` (`ON DELETE CASCADE`) | Evento asociado. |
| `participante_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> participantes(id)` (`ON DELETE CASCADE`) | Participante asociado. |
| `fecha_inscripcion` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Momento de la inscripción. |
| `fecha_confirmacion` | `DATETIME` | `NULL` | Momento de confirmación de asistencia. |
| `estado_asistencia` | `ENUM('Inscrito','Confirmado','No asistió')` | `NOT NULL`, `DEFAULT 'Inscrito'` | Estado actual de asistencia. |
| — | `UNIQUE KEY` | `uq_evento_participante (evento_id, participante_id)` | Impide doble inscripción al mismo evento. |

---

## 2. Vistas SQL

- **`vw_resumen_eventos`:** Consolida por cada evento `total_inscritos`, `total_confirmados`, `total_no_asistio`, `cupos_disponibles`, `porcentaje_efectividad` y `cumplimiento_cupo_minimo` (`'Cumplido'` / `'Pendiente'`). Es consultada por `api/eventos_publico.php`, `api/admin_eventos.php`, `api/admin_poblacion.php` y `api/admin_dashboard.php`.
- **`vw_poblacion_eventos`:** Une `inscripciones_asistencia`, `participantes` y `eventos` para exponer el detalle de cada asistente junto con los metadatos del evento (`evento_categoria`, `evento_estado`, `fecha_evento`).

---

## 3. Procedimiento Almacenado

### `sp_inscribir_participante`
**Parámetros:**
- `IN p_evento_id INT UNSIGNED`
- `IN p_identificacion VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`
- `IN p_nombre_completo VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`
- `IN p_programa_academico VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`
- `IN p_rol VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`
- `OUT p_resultado_codigo INT`
- `OUT p_resultado_mensaje VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`

**Comportamiento transaccional:**
1. Bloquea la fila del evento con `SELECT ... FOR UPDATE` para evitar condiciones de carrera sobre el cupo.
2. Verifica que el evento exista (`404`) y esté en estado `'Activo'` o `'En Curso'` (`400`).
3. Busca al participante por `identificacion`; si no existe lo inserta, y si existe actualiza su nombre, programa y rol.
4. Verifica si ya está inscrito en ese evento (`409` si ya existe) y si `v_total_inscritos >= v_cupo_maximo` (`400` si no hay cupo).
5. Inserta en `inscripciones_asistencia` con estado `'Inscrito'` y ejecuta `COMMIT` (`200`). Ante cualquier `SQLEXCEPTION`, ejecuta `ROLLBACK` y retorna `500`.
