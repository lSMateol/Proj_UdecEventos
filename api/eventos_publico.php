<?php
/**
 * API Pública de Eventos Académicos (Sin autenticación)
 * Consulta directa sobre eventos e inscripciones_asistencia excluyendo estado 'Eliminado'.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(false, 'Método no permitido.', null, 405);
}

$action = trim((string)($_GET['action'] ?? ''));
$pdo = getPDO();

if ($action === 'kpis') {
    $resumen = $pdo->query(
        "SELECT
            COUNT(DISTINCT e.id) AS total_eventos,
            COUNT(DISTINCT CASE WHEN e.estado = 'Finalizado' THEN e.id END) AS total_eventos_realizados,
            COUNT(DISTINCT CASE WHEN e.estado IN ('Activo', 'En Curso') THEN e.id END) AS total_eventos_activos,
            COUNT(ia.id) AS total_inscritos,
            COALESCE(SUM(CASE WHEN ia.estado_asistencia = 'Confirmado' THEN 1 ELSE 0 END), 0) AS total_confirmados
         FROM eventos e
         LEFT JOIN inscripciones_asistencia ia ON ia.evento_id = e.id
         WHERE e.estado <> 'Eliminado'
           AND e.categoria NOT IN ('Noticia', 'Novedad')"
    )->fetch();

    $totalEventos = (int)($resumen['total_eventos'] ?? 0);
    $totalRealizados = (int)($resumen['total_eventos_realizados'] ?? 0);
    $totalActivos = (int)($resumen['total_eventos_activos'] ?? 0);
    $totalInscritos = (int)($resumen['total_inscritos'] ?? 0);
    $totalConfirmados = (int)($resumen['total_confirmados'] ?? 0);
    $indiceParticipacion = $totalInscritos > 0
        ? round(($totalConfirmados / $totalInscritos) * 100, 2)
        : 0.0;

    $topCatRow = $pdo->query(
        "SELECT e.categoria, COUNT(ia.id) AS confirmados
         FROM eventos e
         INNER JOIN inscripciones_asistencia ia ON ia.evento_id = e.id
         WHERE e.estado <> 'Eliminado'
           AND e.categoria NOT IN ('Noticia', 'Novedad')
           AND ia.estado_asistencia = 'Confirmado'
         GROUP BY e.categoria
         ORDER BY confirmados DESC, e.categoria ASC
         LIMIT 1"
    )->fetch();

    jsonResponse(true, 'Indicadores públicos obtenidos correctamente.', [
        'total_eventos'             => $totalEventos,
        'total_eventos_realizados'  => $totalRealizados,
        'total_eventos_activos'     => $totalActivos,
        'total_inscritos'           => $totalInscritos,
        'total_confirmados'         => $totalConfirmados,
        'indice_participacion'      => $indiceParticipacion,
        'categoria_top'             => $topCatRow['categoria'] ?? 'Sin confirmaciones',
        'categoria_top_confirmados' => (int)($topCatRow['confirmados'] ?? 0),
    ]);
}

$tipo = trim((string)($_GET['tipo'] ?? 'actuales'));
$categoria = trim((string)($_GET['categoria'] ?? 'Todos'));
$q = trim((string)($_GET['q'] ?? ''));

$where = ["e.estado <> 'Eliminado'"];
$params = [];

if ($tipo === 'actuales') {
    $where[] = "e.estado IN ('Activo', 'En Curso')";
    $where[] = "e.categoria NOT IN ('Noticia', 'Novedad')";
} elseif ($tipo === 'pasados') {
    $where[] = "e.estado = 'Finalizado'";
    $where[] = "e.categoria NOT IN ('Noticia', 'Novedad')";
} elseif ($tipo === 'noticias') {
    $where[] = "e.categoria = 'Noticia'";
} elseif ($tipo === 'novedades') {
    $where[] = "e.categoria = 'Novedad'";
}

$categoriasValidas = [
    'Cibercultura',
    'Feria Campesina',
    'Simposio',
    'Internacional',
    'Experiencias',
    'Noticia',
    'Novedad',
];

if ($categoria !== '' && $categoria !== 'Todos' && in_array($categoria, $categoriasValidas, true)) {
    $where[] = 'e.categoria = :categoria';
    $params[':categoria'] = $categoria;
}

if ($q !== '') {
    $where[] = '(e.titulo LIKE :q1 OR e.resumen LIKE :q2 OR e.ponentes LIKE :q3 OR e.lugar_modalidad LIKE :q4 OR e.categoria LIKE :q5)';
    $like = '%' . $q . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
    $params[':q4'] = $like;
    $params[':q5'] = $like;
}

$orderBy = ($tipo === 'pasados')
    ? 'e.fecha_evento DESC, e.hora_inicio DESC'
    : 'FIELD(e.estado, "En Curso", "Activo", "Finalizado"), e.fecha_evento ASC, e.hora_inicio ASC';

$sql = 'SELECT e.id AS evento_id, e.titulo, e.categoria, e.fecha_evento, e.hora_inicio, e.hora_fin,
               e.lugar_modalidad, e.ponentes, e.cupo_minimo, e.cupo_maximo, e.resumen,
               e.imagen_url, e.estado,
               COUNT(ia.id) AS total_inscritos,
               COALESCE(SUM(CASE WHEN ia.estado_asistencia = "Confirmado" THEN 1 ELSE 0 END), 0) AS total_confirmados,
               GREATEST(0, CAST(e.cupo_maximo AS SIGNED) - COUNT(ia.id)) AS cupos_disponibles
        FROM eventos e
        LEFT JOIN inscripciones_asistencia ia ON ia.evento_id = e.id
        WHERE ' . implode(' AND ', $where) . '
        GROUP BY e.id, e.titulo, e.categoria, e.fecha_evento, e.hora_inicio, e.hora_fin,
                 e.lugar_modalidad, e.ponentes, e.cupo_minimo, e.cupo_maximo, e.resumen,
                 e.imagen_url, e.estado, e.fecha_creacion
        ORDER BY ' . $orderBy;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$eventos = $stmt->fetchAll();

foreach ($eventos as &$ev) {
    $ventana = evaluarVentanaConfirmacion(
        (string)$ev['estado'],
        (string)$ev['fecha_evento'],
        (string)$ev['hora_inicio']
    );
    $ev['confirmacion_habilitada'] = $ventana['habilitada'];
    $ev['confirmacion_inicio_ts']  = $ventana['inicio_ts'];
    $ev['confirmacion_fin_ts']     = $ventana['fin_ts'];
    $ev['server_now_ts']           = $ventana['ahora_ts'];
}
unset($ev);

jsonResponse(true, 'Eventos obtenidos correctamente.', $eventos);
