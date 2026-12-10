# Diagramas del Sistema (Mermaid.js)

## 1. Diagrama Entidad-Relación (ER)

```mermaid
erDiagram
    ADMINISTRADORES ||--o{ AUDITORIA_INGRESOS : "registra"
    ADMINISTRADORES ||--o{ EVENTOS : "crea"
    EVENTOS ||--o{ INSCRIPCIONES_ASISTENCIA : "tiene"
    PARTICIPANTES ||--o{ INSCRIPCIONES_ASISTENCIA : "realiza"

    ADMINISTRADORES {
        int id PK
        varchar nombre_completo
        varchar usuario UK
        varchar correo UK
        varchar password_hash
        enum estado
        datetime fecha_creacion
    }

    AUDITORIA_INGRESOS {
        int id PK
        int admin_id FK
        varchar usuario_intento
        datetime fecha_hora_ingreso
        varchar ip_origen
        enum estado_intento
        varchar observacion
    }

    EVENTOS {
        int id PK
        varchar titulo
        enum categoria
        date fecha_evento
        time hora_inicio
        time hora_fin
        varchar lugar_modalidad
        varchar ponentes
        int cupo_minimo
        int cupo_maximo
        text resumen
        varchar imagen_url
        enum estado
        int admin_creador_id FK
    }

    PARTICIPANTES {
        int id PK
        varchar identificacion UK
        varchar nombre_completo
        varchar programa_academico
        enum rol
        datetime fecha_registro
    }

    INSCRIPCIONES_ASISTENCIA {
        int id PK
        int evento_id FK
        int participante_id FK
        datetime fecha_inscripcion
        datetime fecha_confirmacion
        enum estado_asistencia
    }
```

---

## 2. Diagrama de Arquitectura del Sistema

```mermaid
flowchart LR
    subgraph Cliente["Cliente Web (Navegador)"]
        PUB["Portal Público<br/>index.html + public.js"]
        ADM["Panel Administrativo<br/>dashboard.html + admin.js<br/>Chart.js / SheetJS / jsPDF"]
    end

    subgraph Servidor["Backend PHP 8+ (API REST JSON)"]
        CFG["config/db.php<br/>PDO + America/Bogota + Sesión"]
        EPUB["eventos_publico.php"]
        EINS["inscripciones.php"]
        EAUTH["auth.php"]
        EEV["admin_eventos.php"]
        EPOB["admin_poblacion.php"]
        EDASH["admin_dashboard.php"]
    end

    subgraph Datos["MySQL 8 / MariaDB (udec_eventos)"]
        TBL["Tablas Base<br/>eventos, participantes,<br/>inscripciones_asistencia,<br/>administradores, auditoria_ingresos"]
        VWS["Vistas SQL<br/>vw_resumen_eventos<br/>vw_poblacion_eventos"]
        SP["Procedimiento Almacenado<br/>sp_inscribir_participante"]
    end

    PUB -->|fetch JSON| EPUB
    PUB -->|fetch JSON| EINS
    ADM -->|fetch JSON| EAUTH
    ADM -->|fetch JSON| EEV
    ADM -->|fetch JSON| EPOB
    ADM -->|fetch JSON| EDASH

    EPUB --> CFG
    EINS --> CFG
    EAUTH --> CFG
    EEV --> CFG
    EPOB --> CFG
    EDASH --> CFG

    CFG -->|PDO Prepared| TBL
    CFG -->|PDO Prepared| VWS
    EINS -->|CALL| SP
```

---

## 3. Diagramas de Secuencia

### 3.1 Inicio de Sesión con Auditoría (`api/auth.php`)

```mermaid
sequenceDiagram
    actor Admin as Administrador
    participant UI as admin/login.html
    participant Auth as api/auth.php
    participant DB as MySQL (udec_eventos)

    Admin->>UI: Ingresa usuario y contraseña
    UI->>Auth: POST {action: "login", usuario, password}
    Auth->>DB: SELECT * FROM administradores WHERE usuario = :u
    DB-->>Auth: Datos del administrador
    alt Credenciales válidas y estado Activo
        Auth->>DB: INSERT INTO auditoria_ingresos (Exitoso)
        Auth-->>UI: 200 OK {success: true, admin}
        UI-->>Admin: Redirige a admin/dashboard.html
    else Credenciales inválidas o usuario inactivo
        Auth->>DB: INSERT INTO auditoria_ingresos (Fallido)
        Auth-->>UI: 401/403 {success: false, message}
        UI-->>Admin: Muestra alerta de error
    end
```

### 3.2 Inscripción y Confirmación en Ventana de 20 Minutos (`api/inscripciones.php`)

```mermaid
sequenceDiagram
    actor User as Visitante
    participant UI as index.html + public.js
    participant API as api/inscripciones.php
    participant DB as MySQL (SP & Tablas)

    User->>UI: Clic en "Inscribirme" y envía formulario
    UI->>API: POST {action: "inscribir", evento_id, identificacion, ...}
    API->>DB: CALL sp_inscribir_participante(...)
    DB-->>API: @p_codigo (200/400/409), @p_mensaje
    API-->>UI: JSON {success, message}

    Note over UI,API: Durante [hora_inicio, hora_inicio + 20 min]
    User->>UI: Clic en "Confirmar Participación"
    UI->>API: POST {action: "confirmar", evento_id, identificacion}
    API->>DB: SELECT estado, fecha_evento, hora_inicio FROM eventos
    API->>API: evaluarVentanaConfirmacion() [America/Bogota]
    alt Dentro de los 20 minutos
        API->>DB: UPDATE inscripciones_asistencia SET estado_asistencia='Confirmado'
        API-->>UI: 200 OK {success: true}
    else Fuera de la ventana de 20 minutos
        API-->>UI: 400 Bad Request {success: false, "Tiempo límite finalizado"}
    end
```

### 3.3 Consulta Analítica del Dashboard (`api/admin_dashboard.php`)

```mermaid
sequenceDiagram
    actor Admin as Administrador
    participant UI as admin.js (Chart.js)
    participant API as api/admin_dashboard.php
    participant DB as MySQL (Vistas)

    Admin->>UI: Selecciona rango rápido / categoría / evento / estado
    UI->>API: GET ?fecha_inicio=&fecha_fin=&categoria=&evento_id=&estado=
    API->>API: requireAdminSession()
    API->>DB: Consultas PDO sobre vw_resumen_eventos y vw_poblacion_eventos<br/>(excluye Eliminado, Noticia y Novedad)
    DB-->>API: KPIs, por_categoria, por_rol, por_programa, tendencia_tiempo, top_eventos
    API-->>UI: 200 OK JSON
    UI->>UI: Destruye instancias Chart.js previas y renderiza 4 gráficas + tabla
```

---

## 4. Diagrama de Casos de Uso

```mermaid
flowchart LR
    V(["Visitante Público"])
    A(["Administrador"])

    subgraph Sistema["Micrositio de Eventos Académicos UDEC"]
        UC1["Explorar eventos actuales y pasados"]
        UC2["Consultar Índice de Participación (KPIs)"]
        UC3["Leer Noticias y Novedades"]
        UC4["Inscribirse a un evento"]
        UC5["Confirmar asistencia (ventana 20 min)"]
        UC6["Iniciar sesión con auditoría"]
        UC7["Analizar Dashboard (filtros y Chart.js)"]
        UC8["Gestionar eventos (CRUD / borrado lógico)"]
        UC9["Gestionar población y exportar Excel/PDF"]
        UC10["Consultar auditoría de ingresos"]
    end

    V --> UC1
    V --> UC2
    V --> UC3
    V --> UC4
    V --> UC5

    A --> UC6
    A --> UC7
    A --> UC8
    A --> UC9
    A --> UC10
```
