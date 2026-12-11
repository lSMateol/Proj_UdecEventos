<?php
/**
 * API Administrativa: Gestión CRUD de Eventos
 * Protegida por sesión PHP administrativa.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$admin = requireAdminSession();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = getPDO();

$categoriasValidas = [
    'Cibercultura',
    'Feria Campesina',
    'Simposio',
    'Internacional',
    'Experiencias',
    'Noticia',
    'Novedad',
];
$estadosValidos = ['Activo', 'En Curso', 'Finalizado', 'Eliminado'];

if ($method === 'GET') {
    $estado = trim((string)($_GET['estado'] ?? ''));
    $categoria = trim((string)($_GET['categoria'] ?? ''));
    $q = trim((string)($_GET['q'] ?? ''));

    $where = [];
    $params = [];

    if ($estado !== '' && $estado !== 'Todos' && in_array($estado, $estadosValidos, true)) {
        $where[] = 'e.estado = :estado';
        $params[':estado'] = $estado;
    } else {
        $where[] = "e.estado <> 'Eliminado'";
    }

    if ($categoria !== '' && $categoria !== 'Todos' && in_array($categoria, $categoriasValidas, true)) {
        $where[] = 'e.categoria = :categoria';
        $params[':categoria'] = $categoria;
    }

    if ($q !== '') {
        $where[] = '(e.titulo LIKE :q1 OR e.ponentes LIKE :q2 OR e.lugar_modalidad LIKE :q3)';
        $like = '%' . $q . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }

    $sql = 'SELECT e.id AS evento_id, e.titulo, e.categoria, e.fecha_evento, e.hora_inicio, e.hora_fin,
                   e.lugar_modalidad, e.ponentes, e.cupo_minimo, e.cupo_maximo, e.resumen,
                   e.imagen_url, e.estado, e.fecha_creacion,
                   COUNT(ia.id) AS total_inscritos,
                   COALESCE(SUM(CASE WHEN ia.estado_asistencia = "Confirmado" THEN 1 ELSE 0 END), 0) AS total_confirmados,
                   COALESCE(SUM(CASE WHEN ia.estado_asistencia = "No asistió" THEN 1 ELSE 0 END), 0) AS total_no_asistio,
                   GREATEST(0, CAST(e.cupo_maximo AS SIGNED) - COUNT(ia.id)) AS cupos_disponibles,
                   ROUND(COALESCE((SUM(CASE WHEN ia.estado_asistencia = "Confirmado" THEN 1 ELSE 0 END) * 100.0) / NULLIF(COUNT(ia.id), 0), 0), 2) AS porcentaje_efectividad,
                   CASE WHEN COUNT(ia.id) >= e.cupo_minimo THEN "Cumplido" ELSE "Pendiente" END AS cumplimiento_cupo_minimo
            FROM eventos e
            LEFT JOIN inscripciones_asistencia ia ON ia.evento_id = e.id';
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' GROUP BY e.id, e.titulo, e.categoria, e.fecha_evento, e.hora_inicio, e.hora_fin,
                       e.lugar_modalidad, e.ponentes, e.cupo_minimo, e.cupo_maximo, e.resumen,
                       e.imagen_url, e.estado, e.fecha_creacion
              ORDER BY e.fecha_evento DESC, e.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    jsonResponse(true, 'Listado de eventos obtenido.', $stmt->fetchAll());
}

if ($method === 'POST') {
    $input = getJsonInput();
    $data = validarDatosEvento($input, $categoriasValidas, $estadosValidos);

    $stmt = $pdo->prepare(
        'INSERT INTO eventos (
            titulo, categoria, fecha_evento, hora_inicio, hora_fin,
            lugar_modalidad, ponentes, cupo_minimo, cupo_maximo,
            resumen, imagen_url, estado, admin_creador_id
         ) VALUES (
            :titulo, :categoria, :fecha_evento, :hora_inicio, :hora_fin,
            :lugar_modalidad, :ponentes, :cupo_minimo, :cupo_maximo,
            :resumen, :imagen_url, :estado, :admin_id
         )'
    );
    $stmt->execute([
        ':titulo'          => $data['titulo'],
        ':categoria'       => $data['categoria'],
        ':fecha_evento'    => $data['fecha_evento'],
        ':hora_inicio'     => $data['hora_inicio'],
        ':hora_fin'        => $data['hora_fin'],
        ':lugar_modalidad' => $data['lugar_modalidad'],
        ':ponentes'        => $data['ponentes'],
        ':cupo_minimo'     => $data['cupo_minimo'],
        ':cupo_maximo'     => $data['cupo_maximo'],
        ':resumen'         => $data['resumen'],
        ':imagen_url'      => $data['imagen_url'],
        ':estado'          => $data['estado'],
        ':admin_id'        => $admin['id'],
    ]);

    jsonResponse(true, 'Evento creado correctamente.', ['id' => (int)$pdo->lastInsertId()], 201);
}

if ($method === 'PUT') {
    $input = getJsonInput();
    $id = (int)($input['id'] ?? $input['evento_id'] ?? 0);
    if ($id <= 0) {
        jsonResponse(false, 'ID de evento inválido.', null, 400);
    }

    if (($input['action'] ?? '') === 'cambiar_estado') {
        $nuevoEstado = trim((string)($input['estado'] ?? ''));
        if (!in_array($nuevoEstado, $estadosValidos, true)) {
            jsonResponse(false, 'Estado no válido.', null, 400);
        }

        $stmt = $pdo->prepare('UPDATE eventos SET estado = :estado WHERE id = :id');
        $stmt->execute([':estado' => $nuevoEstado, ':id' => $id]);
        jsonResponse(true, 'Estado del evento actualizado a ' . $nuevoEstado . '.');
    }

    $data = validarDatosEvento($input, $categoriasValidas, $estadosValidos);

    $stmt = $pdo->prepare(
        'UPDATE eventos SET
            titulo = :titulo,
            categoria = :categoria,
            fecha_evento = :fecha_evento,
            hora_inicio = :hora_inicio,
            hora_fin = :hora_fin,
            lugar_modalidad = :lugar_modalidad,
            ponentes = :ponentes,
            cupo_minimo = :cupo_minimo,
            cupo_maximo = :cupo_maximo,
            resumen = :resumen,
            imagen_url = :imagen_url,
            estado = :estado
         WHERE id = :id'
    );
    $stmt->execute([
        ':titulo'          => $data['titulo'],
        ':categoria'       => $data['categoria'],
        ':fecha_evento'    => $data['fecha_evento'],
        ':hora_inicio'     => $data['hora_inicio'],
        ':hora_fin'        => $data['hora_fin'],
        ':lugar_modalidad' => $data['lugar_modalidad'],
        ':ponentes'        => $data['ponentes'],
        ':cupo_minimo'     => $data['cupo_minimo'],
        ':cupo_maximo'     => $data['cupo_maximo'],
        ':resumen'         => $data['resumen'],
        ':imagen_url'      => $data['imagen_url'],
        ':estado'          => $data['estado'],
        ':id'              => $id,
    ]);

    jsonResponse(true, 'Evento actualizado correctamente.');
}

if ($method === 'DELETE') {
    $input = getJsonInput();
    $id = (int)($_GET['id'] ?? $input['id'] ?? 0);
    if ($id <= 0) {
        jsonResponse(false, 'ID de evento inválido.', null, 400);
    }

    // Eliminación lógica: preserva el historial en base de datos
    $stmt = $pdo->prepare("UPDATE eventos SET estado = 'Eliminado' WHERE id = :id");
    $stmt->execute([':id' => $id]);

    jsonResponse(true, 'Evento eliminado lógicamente del portal público.');
}

jsonResponse(false, 'Método HTTP no permitido.', null, 405);

function validarDatosEvento(array $input, array $categoriasValidas, array $estadosValidos): array
{
    $titulo = trim((string)($input['titulo'] ?? ''));
    $categoria = trim((string)($input['categoria'] ?? ''));
    $fecha = trim((string)($input['fecha_evento'] ?? ''));
    $horaInicio = trim((string)($input['hora_inicio'] ?? ''));
    $horaFin = trim((string)($input['hora_fin'] ?? ''));
    $lugar = trim((string)($input['lugar_modalidad'] ?? ''));
    $ponentes = trim((string)($input['ponentes'] ?? ''));
    $cupoMin = (int)($input['cupo_minimo'] ?? 10);
    $cupoMax = (int)($input['cupo_maximo'] ?? 100);
    $resumen = trim((string)($input['resumen'] ?? ''));
    $imagenUrl = trim((string)($input['imagen_url'] ?? ''));
    $estado = trim((string)($input['estado'] ?? 'Activo'));

    if ($titulo === '' || $fecha === '' || $horaInicio === '' || $horaFin === '' || $lugar === '' || $ponentes === '' || $resumen === '') {
        jsonResponse(false, 'Todos los campos obligatorios del evento deben estar completos.', null, 400);
    }

    if (!in_array($categoria, $categoriasValidas, true)) {
        jsonResponse(false, 'Categoría de evento no válida.', null, 400);
    }

    if (!in_array($estado, $estadosValidos, true)) {
        jsonResponse(false, 'Estado de evento no válido.', null, 400);
    }

    if ($cupoMin < 1 || $cupoMax < $cupoMin) {
        jsonResponse(false, 'El cupo máximo debe ser mayor o igual al cupo mínimo (mínimo 1).', null, 400);
    }

    return [
        'titulo'          => substr($titulo, 0, 200),
        'categoria'       => $categoria,
        'fecha_evento'    => $fecha,
        'hora_inicio'     => $horaInicio,
        'hora_fin'        => $horaFin,
        'lugar_modalidad' => substr($lugar, 0, 180),
        'ponentes'        => substr($ponentes, 0, 255),
        'cupo_minimo'     => $cupoMin,
        'cupo_maximo'     => $cupoMax,
        'resumen'         => $resumen,
        'imagen_url'      => $imagenUrl !== '' ? substr($imagenUrl, 0, 255) : null,
        'estado'          => $estado,
    ];
}
