# Flujos Técnicos y Reglas de Negocio

Este documento detalla las reglas implementadas en el backend PHP (`config/db.php`, `api/*.php`) y el frontend (`assets/js/public.js`, `assets/js/admin.js`).

---

## 1. Zona Horaria y Configuración Core (`config/db.php`)

- **Zona horaria explícita:** `date_default_timezone_set('America/Bogota');` y `SET time_zone = '-05:00'` en la conexión PDO, garantizando consistencia entre PHP y MySQL (`NOW()`, `fecha_confirmacion`, `fecha_hora_ingreso`).
- **Seguridad PDO:** `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION` y `PDO::ATTR_EMULATE_PREPARES => false` (consultas preparadas reales).
- **Sesiones HTTP:** `initSession()` activa `session.use_strict_mode = 1` con cookie `httponly = true` y `samesite = 'Lax'`. Todos los endpoints administrativos ejecutan `requireAdminSession()`, respondiendo `401` si no hay sesión válida.

---

## 2. Autenticación y Auditoría de Ingresos (`api/auth.php`)

1. El administrador envía `POST` con `action: "login"`, `usuario` y `password`.
2. Se consulta `administradores` por `usuario` y se valida `password_verify($password, $hash)`.
3. **Auditoría obligatoria:** Tanto si el ingreso es `Exitoso` como `Fallido` (usuario inexistente, inactivo o contraseña incorrecta), se inserta un registro en `auditoria_ingresos` con `admin_id`, `usuario_intento`, `ip_origen` (`getClientIp()`), `estado_intento` y `observacion`.
4. Si es exitoso, se regenera el ID de sesión (`session_regenerate_id(true)`) y se almacena `$_SESSION['admin']`.

---

## 3. Inscripción con Validación de Cupos (`api/inscripciones.php`)

1. El visitante envía `POST` con `action: "inscribir"`, `evento_id`, `identificacion`, `nombre_completo`, `programa_academico` y `rol` (`Estudiante`, `Docente`, `Administrativo`, `Externo`).
2. PHP invoca `CALL sp_inscribir_participante(...)` dentro de un bloque `try / catch (PDOException)`.
3. El procedimiento almacenado bloquea la fila del evento (`FOR UPDATE`), valida estado (`Activo` o `En Curso`), actualiza o crea el participante, rechaza duplicados (`409`) y verifica `v_total_inscritos < v_cupo_maximo` (`400` si está lleno).

---

## 4. Ventana Estricta de 20 Minutos para Confirmar Participación

Implementada de forma centralizada en `evaluarVentanaConfirmacion()` (`config/db.php`) y replicada en tiempo real en `assets/js/public.js`:

- **Regla de habilitación:** La confirmación solo se muestra y acepta cuando:
  1. `estado` no es `'Eliminado'` ni `'Finalizado'`.
  2. La fecha actual en `America/Bogota` coincide exactamente con `fecha_evento`.
  3. La hora actual está en el rango **`[hora_inicio, hora_inicio + 20 minutos]`** (inclusive).
- **Comportamiento en Frontend (`public.js`):**
  - `api/eventos_publico.php` retorna `confirmacion_habilitada`, `confirmacion_inicio_ts`, `confirmacion_fin_ts` y `server_now_ts`.
  - Un temporizador (`setInterval` cada 15 s) re-evalúa `estaEnVentanaConfirmacion(ev)` usando el desfase sincronizado con el servidor y oculta automáticamente el botón **"Confirmar Participación"** al vencer los 20 minutos.
- **Validación en Backend (`api/inscripciones.php` `action=confirmar`):**
  - Vuelve a ejecutar `evaluarVentanaConfirmacion()`. Si la ventana aún no inicia o ya expiró, hace `rollBack()` y responde `400` con el motivo exacto.
  - Si está dentro de la ventana y el participante está inscrito, actualiza `estado_asistencia = 'Confirmado'` y `fecha_confirmacion = NOW()`.

---

## 5. Borrado Lógico y Exclusión de Publicaciones Informativas

- **Borrado lógico (`api/admin_eventos.php`):** `DELETE` no elimina físicamente la fila; ejecuta `UPDATE eventos SET estado = 'Eliminado' WHERE id = :id`, preservando el historial de inscripciones y auditoría.
- **Exclusión de `Noticia` y `Novedad`:**
  - En el **Dashboard Analítico** (`api/admin_dashboard.php`) y en el selector de **Población Asistente** (`assets/js/admin.js`), se excluyen `Noticia` y `Novedad` (`categoria NOT IN ('Noticia', 'Novedad')`) para que no distorsionen los KPIs ni las gráficas.
  - En el módulo público **Índice de Participación Académica** (`api/eventos_publico.php?action=kpis`), también se excluyen `Noticia`, `Novedad` y `Eliminado`.
