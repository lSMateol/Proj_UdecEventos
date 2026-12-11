<?php
/**
 * API Administrativa: Dashboard Analítico (KPIs y Gráficas Chart.js)
 * Protegida por sesión PHP administrativa.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

requireAdminSession();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(false, 'Método HTTP no permitido.', null, 405);
}

$fechaInicio = trim((string)($_GET['fecha_inicio'] ?? ''));
$fechaFin = trim((string)($_GET['fecha_fin'] ?? ''));
$categoria = trim((string)($_GET['categoria'] ?? ''));
$eventoId = (int)($_GET['evento_id'] ?? 0);
$estado = trim((string)($_GET['estado'] ?? ''));

$categoriasValidas = [
    'Cibercultura',
    'Feria Campesina',
    'Simposio',
    'Internacional',
    'Experiencias',
];
$estadosValidos = ['Activo', 'En Curso', 'Finalizado'];

$whereEv = ["e.estado <> 'Eliminado'", "e.categoria NOT IN ('Noticia', 'Novedad')"];
$wherePob = ["e.estado <> 'Eliminado'", "e.categoria NOT IN ('Noticia', 'Novedad')"];
$params = [];

if ($fechaInicio !== '') {
    $whereEv[] = 'e.fecha_evento >= :fecha_inicio';
    $wherePob[] = 'e.fecha_evento >= :fecha_inicio';
    $params[':fecha_inicio'] = $fechaInicio;
}

if ($fechaFin !== '') {
    $whereEv[] = 'e.fecha_evento <= :fecha_fin';
    $wherePob[] = 'e.fecha_evento <= :fecha_fin';
    $params[':fecha_fin'] = $fechaFin;
}

$categoriaValida = ($categoria !== '' && $categoria !== 'Todos' && in_array($categoria, $categoriasValidas, true));
if ($categoriaValida) {
    $whereEv[] = 'e.categoria = :categoria';
    $wherePob[] = 'e.categoria = :categoria';
    $params[':categoria'] = $categoria;
}

if ($eventoId > 0) {
    $whereEv[] = 'e.id = :evento_id';
    $wherePob[] = 'e.id = :evento_id';
    $params[':evento_id'] = $eventoId;
}

if ($estado !== '' && $estado !== 'Todos' && in_array($estado, $estadosValidos, true)) {
    $whereEv[] = 'e.estado = :estado';
    $wherePob[] = 'e.estado = :estado';
    $params[':estado'] = $estado;
}

$pdo = getPDO();

// Catálogo dinámico de eventos para el selector (filtrado por categoría si aplica)
$sqlCatalogo = "SELECT id, titulo, categoria, estado FROM eventos WHERE estado <> 'Eliminado' AND categoria NOT IN ('Noticia', 'Novedad')";
$paramsCatalogo = [];
if ($categoriaValida) {
    $sqlCatalogo .= ' AND categoria = :cat_catalogo';
    $paramsCatalogo[':cat_catalogo'] = $categoria;
}
$sqlCatalogo .= ' ORDER BY fecha_evento DESC, titulo ASC';
$stmtCatalogo = $pdo->prepare($sqlCatalogo);
$stmtCatalogo->execute($paramsCatalogo);
$eventosCatalogo = $stmtCatalogo->fetchAll();

// Subconsulta base equivalente a vw_resumen_eventos (sin depender de vistas SQL)
$subResumen = 'SELECT e.id AS evento_id, e.titulo, e.categoria, e.fecha_evento, e.estado,
                      e.cupo_minimo, e.cupo_maximo,
                      COUNT(ia.id) AS total_inscritos,
                      COALESCE(SUM(CASE WHEN ia.estado_asistencia = "Confirmado" THEN 1 ELSE 0 END), 0) AS total_confirmados,
                      ROUND(COALESCE((SUM(CASE WHEN ia.estado_asistencia = "Confirmado" THEN 1 ELSE 0 END) * 100.0) / NULLIF(COUNT(ia.id), 0), 0), 2) AS porcentaje_efectividad,
                      CASE WHEN COUNT(ia.id) >= e.cupo_minimo THEN "Cumplido" ELSE "Pendiente" END AS cumplimiento_cupo_minimo
               FROM eventos e
               LEFT JOIN inscripciones_asistencia ia ON ia.evento_id = e.id
               WHERE ' . implode(' AND ', $whereEv) . '
               GROUP BY e.id, e.titulo, e.categoria, e.fecha_evento, e.estado, e.cupo_minimo, e.cupo_maximo';

// 1. KPIs globales y de ocupación/cumplimiento
$sqlKpi = 'SELECT
    COUNT(*) AS total_eventos,
    COALESCE(SUM(CASE WHEN estado = "Finalizado" THEN 1 ELSE 0 END), 0) AS total_eventos_realizados,
    COALESCE(SUM(CASE WHEN estado IN ("Activo", "En Curso") THEN 1 ELSE 0 END), 0) AS total_eventos_activos,
    COALESCE(SUM(total_inscritos), 0) AS total_poblacion_inscrita,
    COALESCE(SUM(total_confirmados), 0) AS total_asistentes_confirmados,
    COALESCE(SUM(cupo_maximo), 0) AS total_cupo_maximo,
    COALESCE(SUM(CASE WHEN total_inscritos >= cupo_minimo THEN 1 ELSE 0 END), 0) AS eventos_cumplen_minimo
FROM (' . $subResumen . ') AS res';

$stmtKpi = $pdo->prepare($sqlKpi);
$stmtKpi->execute($params);
$kpiRow = $stmtKpi->fetch() ?: [];

$totalEventos = (int)($kpiRow['total_eventos'] ?? 0);
$totalInscritos = (int)($kpiRow['total_poblacion_inscrita'] ?? 0);
$totalConfirmados = (int)($kpiRow['total_asistentes_confirmados'] ?? 0);
$totalCupoMaximo = (int)($kpiRow['total_cupo_maximo'] ?? 0);
$eventosCumplenMinimo = (int)($kpiRow['eventos_cumplen_minimo'] ?? 0);

$tasaAsistencia = $totalInscritos > 0 ? round(($totalConfirmados * 100) / $totalInscritos, 2) : 0.0;
$tasaAusentismo = $totalInscritos > 0 ? round(100 - $tasaAsistencia, 1) : 0.0;
$promedioAsistentes = $totalEventos > 0 ? round($totalConfirmados / $totalEventos, 1) : 0.0;
$tasaOcupacionCupos = $totalCupoMaximo > 0 ? round(($totalInscritos * 100) / $totalCupoMaximo, 1) : 0.0;
$porcentajeCumplimientoMinimo = $totalEventos > 0 ? round(($eventosCumplenMinimo * 100) / $totalEventos, 1) : 0.0;

// 2. Gráfico comparativo triple: Inscritos vs Confirmados vs No Asistieron por categoría
$sqlCat = 'SELECT categoria,
                  COALESCE(SUM(total_inscritos), 0) AS inscritos,
                  COALESCE(SUM(total_confirmados), 0) AS confirmados,
                  GREATEST(0, COALESCE(SUM(total_inscritos - total_confirmados), 0)) AS no_asistieron
           FROM (' . $subResumen . ') AS res
           GROUP BY categoria
           ORDER BY inscritos DESC';
$stmtCat = $pdo->prepare($sqlCat);
$stmtCat->execute($params);
$porCategoria = $stmtCat->fetchAll();

// 3. Gráfico de dona: Distribución de asistentes por Rol
$sqlRol = 'SELECT p.rol, COUNT(*) AS total
           FROM inscripciones_asistencia ia
           INNER JOIN eventos e ON e.id = ia.evento_id
           INNER JOIN participantes p ON p.id = ia.participante_id
           WHERE ' . implode(' AND ', $wherePob) . '
           GROUP BY p.rol
           ORDER BY total DESC';
$stmtRol = $pdo->prepare($sqlRol);
$stmtRol->execute($params);
$porRol = $stmtRol->fetchAll();

// 4. Gráfico horizontal: Top Programas Académicos (por asistentes confirmados)
$sqlProg = 'SELECT p.programa_academico,
                   COALESCE(SUM(CASE WHEN ia.estado_asistencia = "Confirmado" THEN 1 ELSE 0 END), 0) AS confirmados,
                   COUNT(*) AS inscritos
            FROM inscripciones_asistencia ia
            INNER JOIN eventos e ON e.id = ia.evento_id
            INNER JOIN participantes p ON p.id = ia.participante_id
            WHERE ' . implode(' AND ', $wherePob) . '
            GROUP BY p.programa_academico
            ORDER BY confirmados DESC, inscritos DESC
            LIMIT 8';
$stmtProg = $pdo->prepare($sqlProg);
$stmtProg->execute($params);
$porPrograma = $stmtProg->fetchAll();

// 5. Gráfico de línea/área: Tendencia de participación en el tiempo
$sqlTendencia = 'SELECT fecha_evento,
                        COALESCE(SUM(total_inscritos), 0) AS inscritos,
                        COALESCE(SUM(total_confirmados), 0) AS confirmados
                 FROM (' . $subResumen . ') AS res
                 GROUP BY fecha_evento
                 ORDER BY fecha_evento ASC';
$stmtTendencia = $pdo->prepare($sqlTendencia);
$stmtTendencia->execute($params);
$tendenciaTiempo = $stmtTendencia->fetchAll();

// 6. Tabla ejecutiva: Top Eventos por Efectividad
$sqlTopEventos = 'SELECT evento_id, titulo, categoria, estado, cupo_minimo, cupo_maximo,
                         total_inscritos, total_confirmados,
                         GREATEST(0, total_inscritos - total_confirmados) AS no_asistieron,
                         ROUND(COALESCE((total_inscritos * 100.0) / NULLIF(cupo_maximo, 0), 0), 1) AS porcentaje_ocupacion,
                         cumplimiento_cupo_minimo
                  FROM (' . $subResumen . ') AS res
                  ORDER BY porcentaje_efectividad DESC, total_confirmados DESC';
$stmtTopEventos = $pdo->prepare($sqlTopEventos);
$stmtTopEventos->execute($params);
$topEventos = $stmtTopEventos->fetchAll();

jsonResponse(true, 'Datos analíticos del dashboard cargados.', [
    'eventos_catalogo' => $eventosCatalogo,
    'kpis' => [
        'total_eventos_realizados'     => (int)($kpiRow['total_eventos_realizados'] ?? 0),
        'total_eventos_activos'        => (int)($kpiRow['total_eventos_activos'] ?? 0),
        'total_poblacion_inscrita'     => $totalInscritos,
        'total_asistentes_confirmados' => $totalConfirmados,
        'tasa_global_asistencia'       => $tasaAsistencia,
        'promedio_asistentes_evento'   => $promedioAsistentes,
        'tasa_ocupacion_cupos'         => $tasaOcupacionCupos,
        'eventos_cumplen_minimo'       => $eventosCumplenMinimo,
        'total_eventos_filtrados'      => $totalEventos,
        'porcentaje_cumplimiento_minimo' => $porcentajeCumplimientoMinimo,
        'tasa_ausentismo'              => $tasaAusentismo,
    ],
    'graficas' => [
        'por_categoria'    => $porCategoria,
        'por_rol'          => $porRol,
        'por_programa'     => $porPrograma,
        'tendencia_tiempo' => $tendenciaTiempo,
    ],
    'top_eventos' => $topEventos,
]);
