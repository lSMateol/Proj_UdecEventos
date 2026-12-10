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

---

## 5. Diagrama UML de Clases (`classDiagram`)

```mermaid
classDiagram
    class Categoria {
        <<enumeration>>
        Cibercultura
        Feria Campesina
        Simposio
        Internacional
        Experiencias
        Noticia
        Novedad
    }

    class EstadoEvento {
        <<enumeration>>
        Activo
        En Curso
        Finalizado
        Eliminado
    }

    class RolParticipante {
        <<enumeration>>
        Estudiante
        Docente
        Administrativo
        Externo
    }

    class EstadoAsistencia {
        <<enumeration>>
        Inscrito
        Confirmado
        No asistio
    }

    class Administrador {
        +int id
        +string nombre_completo
        +string usuario
        +string correo
        -string password_hash
        +string estado
        +datetime fecha_creacion
    }

    class AuditoriaIngreso {
        +int id
        +int admin_id
        +string usuario_intento
        +datetime fecha_hora_ingreso
        +string ip_origen
        +string estado_intento
        +string observacion
    }

    class Evento {
        +int id
        +string titulo
        +Categoria categoria
        +date fecha_evento
        +time hora_inicio
        +time hora_fin
        +string lugar_modalidad
        +string ponentes
        +int cupo_minimo
        +int cupo_maximo
        +string resumen
        +string imagen_url
        +EstadoEvento estado
        +int admin_creador_id
    }

    class Participante {
        +int id
        +string identificacion
        +string nombre_completo
        +string programa_academico
        +RolParticipante rol
        +datetime fecha_registro
    }

    class InscripcionAsistencia {
        +int id
        +int evento_id
        +int participante_id
        +datetime fecha_inscripcion
        +datetime fecha_confirmacion
        +EstadoAsistencia estado_asistencia
    }

    class DatabaseConnection {
        <<config/db.php>>
        +getPDO() PDO
        +jsonResponse(success, message, data, code) void
        +initSession() void
        +requireAdminSession() array
        +evaluarVentanaConfirmacion(estado, fecha, hora) array
        +getClientIp() string
    }

    class AuthController {
        <<api/auth.php>>
        +checkSession() void
        +listAudit(estado, limit) void
        +login(usuario, password) void
        +logout() void
    }

    class EventoPublicoController {
        <<api/eventos_publico.php>>
        +getKpis() void
        +listarEventos(tipo, categoria, q) void
    }

    class InscripcionController {
        <<api/inscripciones.php>>
        +inscribir(eventoId, datos) void
        +confirmar(eventoId, identificacion) void
    }

    class AdminEventoController {
        <<api/admin_eventos.php>>
        +listar(estado, categoria, q) void
        +crear(datos) void
        +actualizar(id, datos) void
        +eliminarLogico(id) void
    }

    class AdminPoblacionController {
        <<api/admin_poblacion.php>>
        +consultar(eventoId, estado, q) void
        +actualizarAsistencia(inscripcionId, estado) void
    }

    class DashboardController {
        <<api/admin_dashboard.php>>
        +obtenerAnalitica(fechaInicio, fechaFin, categoria, eventoId, estado) void
    }

    Administrador "1" --> "0..*" AuditoriaIngreso : registra
    Administrador "1" --> "0..*" Evento : crea
    Evento "1" *-- "0..*" InscripcionAsistencia : contiene
    Participante "1" --> "0..*" InscripcionAsistencia : realiza

    AuthController ..> DatabaseConnection : usa
    EventoPublicoController ..> DatabaseConnection : usa
    InscripcionController ..> DatabaseConnection : usa
    AdminEventoController ..> DatabaseConnection : usa
    AdminPoblacionController ..> DatabaseConnection : usa
    DashboardController ..> DatabaseConnection : usa
```

**Explicación técnica:** El diagrama modela las cinco entidades persistentes de `database/schema.sql` junto con sus enumeraciones de dominio (`Categoria`, `EstadoEvento`, `RolParticipante`, `EstadoAsistencia`) y la relación N:M resuelta mediante `InscripcionAsistencia`. En la capa de infraestructura y servicios, `DatabaseConnection` (`config/db.php`) centraliza la instancia PDO, el control de sesiones y `evaluarVentanaConfirmacion()`, siendo consumida por los seis controladores REST de `api/*.php`.

---

## 6. Diagrama UML de Actividades (`flowchart TD`)

```mermaid
flowchart TD
    Start(["Inicio: Usuario ingresa al sistema"]) --> Portal["Portal Público (index.html)<br/>Consulta asíncrona fetch()"]
    Portal --> DecisionAccion{"¿Qué acción realiza?"}

    %% Rama A: Inscripción
    DecisionAccion -->|"Rama A: Inscribirse"| SelEv["Seleccionar evento Activo o En Curso"]
    SelEv --> CallSP["POST api/inscripciones.php -> sp_inscribir_participante"]
    CallSP --> ValCupo{"¿Cupo disponible y<br/>no duplicado?"}
    ValCupo -->|"Sí"| RegIns["Insertar en participantes e<br/>inscripciones_asistencia (Inscrito)"]
    ValCupo -->|"No"| ErrIns["Retornar HTTP 400 / 409<br/>Mostrar alerta en UI"]
    RegIns --> Fin(["Fin del flujo"])
    ErrIns --> Fin

    %% Rama B: Confirmación de Asistencia
    DecisionAccion -->|"Rama B: Confirmar Asistencia"| ValWin["Validar ventana en America/Bogota:<br/>fecha_evento == hoy AND<br/>hora_inicio <= ahora <= hora_inicio + 20 min"]
    ValWin -->|"Dentro de 20 min"| UpdConf["UPDATE inscripciones_asistencia<br/>SET estado_asistencia = 'Confirmado'"]
    ValWin -->|"Fuera de tiempo"| BloqConf["Rechazar HTTP 400:<br/>Tiempo límite de 20 min finalizado"]
    UpdConf --> Fin
    BloqConf --> Fin

    %% Rama C: Gestión Administrativa
    DecisionAccion -->|"Rama C: Acceso Administrativo"| Login["POST api/auth.php (login)"]
    Login --> Aud["INSERT INTO auditoria_ingresos<br/>(Exitoso / Fallido)"]
    Aud --> ValAuth{"¿Sesión válida?"}
    ValAuth -->|"No"| ErrAuth["HTTP 401/403 - Acceso denegado"]
    ValAuth -->|"Sí"| Panel["Panel Administrativo (dashboard.html)"]
    Panel --> AdminOps{"Módulo seleccionado"}
    AdminOps -->|"CRUD Eventos"| CrudEv["Crear, editar o borrado lógico<br/>(estado = 'Eliminado')"]
    AdminOps -->|"Población"| PobExp["Consultar asistentes y<br/>exportar a Excel / PDF"]
    AdminOps -->|"Dashboard"| DashAnalit["Consultar KPIs y 4 gráficas Chart.js<br/>(excluye Noticia y Novedad)"]
    CrudEv --> Fin
    PobExp --> Fin
    DashAnalit --> Fin
    ErrAuth --> Fin
```

**Explicación técnica:** Este diagrama de actividades describe el comportamiento completo de extremo a extremo en sus tres flujos principales: inscripción transaccional con control de cupos en MySQL (Rama A), confirmación de asistencia sujeta a la ventana estricta de 20 minutos en zona horaria `America/Bogota` (Rama B) y gestión administrativa protegida por sesión PHP con auditoría obligatoria, borrado lógico, exportación y analítica sin publicaciones informativas (Rama C).

---

## 7. Diagrama UML de Colaboración / Comunicación (`flowchart LR` numerado)

```mermaid
flowchart LR
    V([":Visitante"])
    UI[" :InterfazPublica (public.js) "]
    API[" :APIServidor (inscripciones.php) "]
    PDO[" :ConexionPDO (db.php) "]
    DB[(" :BaseDatosMySQL ")]

    V -->|"1: solicitarInscripcion(datos)<br/>2: confirmarParticipacion(id, eventoId)"| UI
    UI -->|"1.1: POST /api/inscripciones.php (JSON)<br/>2.1: POST action=confirmar"| API
    API -->|"1.2: ejecutarSP_Inscribir(params)<br/>2.2: validarVentana20Minutos(America/Bogota)"| PDO
    PDO -->|"1.3: validarCupoYGuardar()<br/>2.3: UPDATE estado='Confirmado'"| DB
    DB -.->|"1.4: respuestaJSON(exito)<br/>2.4: confirmacionExitosa()"| API
```

**Explicación técnica:** El diagrama de comunicación representa la colaboración entre los cinco objetos participantes en el caso de uso crítico de inscripción y confirmación de asistencia. La numeración jerárquica (`1` a `1.4` para inscripción mediante `sp_inscribir_participante`, y `2` a `2.4` para confirmación dentro de los 20 minutos en `America/Bogota`) muestra la secuencia exacta de mensajes sobre los enlaces estructurales entre cliente, API PHP, capa PDO y MySQL.
