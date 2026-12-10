# Micrositio de Gestión Interactiva de Eventos Académicos
**Universidad de Cundinamarca — Facultad de Ingeniería**

Sistema web full-stack para la difusión, inscripción, confirmación de asistencia en tiempo real y analítica de eventos académicos de la Facultad de Ingeniería.

---

## Descripción, Objetivos y Alcance

- **Objetivo general:** Centralizar la oferta de eventos académicos (simposios, jornadas de cibercultura, ferias campesinas, encuentros internacionales y experiencias de semilleros), noticias y novedades de la Facultad de Ingeniería, permitiendo inscripciones con control de cupos y confirmación de asistencia en sitio.
- **Alcance:**
  - **Portal Público (`index.html`):** Catálogo filtrable de eventos actuales/pasados, módulo en tiempo real de *Índice de Participación Académica (KPIs)*, inscripción en línea, confirmación de participación con ventana estricta de 20 minutos, secciones de *Noticias* y *Novedades* con modal de detalle, y Centro de Ayuda (FAQ).
  - **Panel Administrativo (`admin/login.html` y `admin/dashboard.html`):** Autenticación por sesión PHP con auditoría de ingresos, Dashboard Analítico con filtros inteligentes, 4 gráficas Chart.js y tabla de rendimiento, gestión CRUD de eventos con borrado lógico, gestión de población asistente con exportación a Excel/PDF y consulta de auditoría.

---

## Stack Tecnológico

| Capa | Tecnología |
| --- | --- |
| **Frontend** | HTML5, CSS3 (diseño institucional UDEC responsive), JavaScript Vanilla (ES6+, `fetch` API) |
| **Visualización y Exportación** | Chart.js 4.4.3, SheetJS (XLSX), jsPDF |
| **Backend** | PHP 8+ (API REST JSON, `strict_types=1`, sesiones HTTP-only, zona horaria `America/Bogota`) |
| **Base de Datos** | MySQL 8.0+ / MariaDB 10.4+ (PDO con consultas preparadas, vistas SQL y procedimientos almacenados) |

---

## Estructura del Proyecto

```text
├── index.html                  # Portal público de eventos, KPIs, noticias, novedades y FAQ
├── admin/
│   ├── login.html              # Inicio de sesión administrativo
│   └── dashboard.html          # Panel privado (Dashboard, CRUD Eventos, Población, Auditoría)
├── api/
│   ├── auth.php                # Autenticación, verificación de sesión, logout y auditoría
│   ├── eventos_publico.php     # Catálogo público, noticias/novedades y KPIs (?action=kpis)
│   ├── inscripciones.php       # Inscripción (SP) y confirmación en ventana de 20 minutos
│   ├── admin_eventos.php       # CRUD y eliminación lógica de eventos
│   ├── admin_poblacion.php     # Consulta y actualización de asistencia por evento
│   └── admin_dashboard.php     # KPIs avanzados, gráficas Chart.js y tabla de efectividad
├── assets/
│   ├── css/styles.css          # Hoja de estilos institucional UDEC (Responsive)
│   ├── js/public.js            # Lógica asíncrona del portal público
│   ├── js/admin.js             # Lógica del panel administrativo + Chart.js / SheetJS / jsPDF
│   └── img/logoucundi.png      # Logo institucional Universidad de Cundinamarca
├── config/
│   └── db.php                  # Conexión PDO, zona horaria America/Bogota y helpers JSON/sesión
├── database/
│   └── schema.sql              # Tablas, vistas, procedimiento almacenado y datos iniciales
└── docs/
    ├── BASE_DE_DATOS.md        # Diccionario de datos, vistas y procedimientos almacenados
    ├── FLUJOS_Y_REGLAS.md      # Reglas de negocio, seguridad y ventana de 20 minutos
    └── DIAGRAMAS.md            # Diagramas Mermaid.js (ER, arquitectura, secuencias, casos de uso)
```

---

## Instalación en Entorno Local (XAMPP / Laragon)

1. **Ubicar los archivos:** Copia el repositorio dentro del directorio público de tu servidor local:
   - **Laragon:** `C:\laragon\www\udec-eventos`
   - **XAMPP:** `C:\xampp\htdocs\udec-eventos`
2. **Importar la Base de Datos:**
   - Inicia **Apache** y **MySQL**.
   - Abre **phpMyAdmin** (`http://localhost/phpmyadmin`) o usa la consola MySQL e importa `database/schema.sql`.
3. **Configurar Credenciales (`config/db.php`):**
   - Para subir a GitHub, evita versionar credenciales reales; utiliza variables de entorno (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`) o crea un `config/db.example.php` con placeholders:
     ```php
     define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
     define('DB_PORT', getenv('DB_PORT') ?: '3306');
     define('DB_NAME', getenv('DB_NAME') ?: 'udec_eventos');
     define('DB_USER', getenv('DB_USER') ?: 'TU_USUARIO_DB');
     define('DB_PASS', getenv('DB_PASS') ?: 'TU_CONTRASENA_DB');
     ```
4. **Probar el Sistema:**
   - **Portal Público:** `http://localhost/udec-eventos/index.html`
   - **Panel Administrativo:** `http://localhost/udec-eventos/admin/login.html`

---

## Despliegue en Hosting Gratuito (PHP / MySQL)

1. Crea una base de datos MySQL desde el panel del hosting y anota `Host`, `Database Name`, `Username` y `Password`.
2. Antes de importar `database/schema.sql` en phpMyAdmin, comenta o elimina las líneas `CREATE DATABASE IF NOT EXISTS ...;` y `USE udec_eventos;`.
3. Sube los archivos del proyecto al directorio `htdocs/` o `public_html/`.
4. Configura las credenciales de conexión en `config/db.php` (o mediante variables de entorno del servidor).

---

## Resumen de Endpoints de la API (`api/*.php`)

Todas las respuestas siguen el formato JSON estándar:
`{ "success": bool, "message": string, "data": mixed }`

| Endpoint | Método | Autenticación | Parámetros Principales | Descripción |
| --- | --- | --- | --- | --- |
| `api/eventos_publico.php` | `GET` | Pública | `action=kpis` \| `tipo` (`actuales`, `pasados`, `noticias`, `novedades`), `categoria`, `q` | Lista eventos/publicaciones con metadata de ventana de 20 min o retorna los 5 KPIs públicos. |
| `api/inscripciones.php` | `POST` | Pública | `action=inscribir` (`evento_id`, `identificacion`, `nombre_completo`, `programa_academico`, `rol`) \| `action=confirmar` (`evento_id`, `identificacion`) | Registra inscripción vía `sp_inscribir_participante` o confirma asistencia dentro de la ventana de 20 min. |
| `api/auth.php` | `GET` / `POST` | Mixta | `GET ?action=check`, `GET ?action=audit&estado=&limit=`, `POST action=login\|logout` | Verifica sesión, lista auditoría de ingresos, autentica administradores y cierra sesión. |
| `api/admin_eventos.php` | `GET`, `POST`, `PUT`, `DELETE` | Sesión Admin | `GET` (`estado`, `categoria`, `q`); `POST/PUT` (campos del evento); `DELETE` (`id`) | Lista eventos desde `vw_resumen_eventos`, crea, actualiza o realiza borrado lógico (`Eliminado`). |
| `api/admin_poblacion.php` | `GET`, `PUT` | Sesión Admin | `GET` (`evento_id`, `estado_asistencia`, `q`); `PUT` (`inscripcion_id`, `estado_asistencia`) | Consulta asistentes desde `vw_poblacion_eventos` y actualiza su estado de asistencia. |
| `api/admin_dashboard.php` | `GET` | Sesión Admin | `fecha_inicio`, `fecha_fin`, `categoria`, `evento_id`, `estado` | Retorna KPIs de ocupación/ausentismo, 4 datasets para Chart.js y tabla de efectividad (excluye `Noticia` y `Novedad`). |

---

## Documentación Técnica Adicional

- [Diccionario de Base de Datos](docs/BASE_DE_DATOS.md)
- [Flujos y Reglas de Negocio](docs/FLUJOS_Y_REGLAS.md)
- [Diagramas de Arquitectura y Secuencia (Mermaid.js)](docs/DIAGRAMAS.md)
