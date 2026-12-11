<?php
/**
 * API Administrativa: Población Asistente por Evento
 * Protegida por sesión PHP administrativa.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

requireAdminSession();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = getPDO();

if ($method === 'GET') {
    $eventoId = (int)($_GET['evento_id'] ?? 0);
    $estadoAsistencia = trim((string)($_GET['estado_asistencia'] ?? ''));
    $q = trim((string)($_GET['q'] ?? ''));

    $where = ["e.estado <> 'Eliminado'"];
    $params = [];

    if ($eventoId > 0) {
        $where[] = 'e.id = :evento_id';
        $params[':evento_id'] = $eventoId;
    }

    if (in_array($estadoAsistencia, ['Inscrito', 'Confirmado', 'No asistió'], true)) {
        $where[] = 'ia.estado_asistencia = :estado';
        $params[':estado'] = $estadoAsistencia;
    }

    if ($q !== '') {
        $where[] = '(p.nombre_completo LIKE :q1 OR p.identificacion LIKE :q2 OR p.programa_academico LIKE :q3)';
        $like = '%' . $q . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }

    $sql = 'SELECT ia.id AS inscripcion_id, e.id AS evento_id, e.titulo AS evento_titulo,
                   e.categoria AS evento_categoria, e.fecha_evento, e.estado AS evento_estado,
                   p.id AS participante_id, p.identificacion, p.nombre_completo,
                   p.programa_academico, p.rol, ia.fecha_inscripcion,
                   ia.fecha_confirmacion, ia.estado_asistencia
            FROM inscripciones_asistencia ia
            INNER JOIN eventos e ON e.id = ia.evento_id
            INNER JOIN participantes p ON p.id = ia.participante_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY ia.fecha_inscripcion DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $participantes = $stmt->fetchAll();

    $resumenEvento = null;
    if ($eventoId > 0) {
        $evStmt = $pdo->prepare(
            'SELECT e.id AS evento_id, e.titulo, e.categoria, e.fecha_evento, e.hora_inicio, e.hora_fin,
                    e.lugar_modalidad, e.ponentes, e.cupo_minimo, e.cupo_maximo, e.resumen,
                    e.imagen_url, e.estado, e.fecha_creacion,
                    COUNT(ia.id) AS total_inscritos,
                    COALESCE(SUM(CASE WHEN ia.estado_asistencia = "Confirmado" THEN 1 ELSE 0 END), 0) AS total_confirmados,
                    COALESCE(SUM(CASE WHEN ia.estado_asistencia = "No asistió" THEN 1 ELSE 0 END), 0) AS total_no_asistio,
                    GREATEST(0, CAST(e.cupo_maximo AS SIGNED) - COUNT(ia.id)) AS cupos_disponibles,
                    ROUND(COALESCE((SUM(CASE WHEN ia.estado_asistencia = "Confirmado" THEN 1 ELSE 0 END) * 100.0) / NULLIF(COUNT(ia.id), 0), 0), 2) AS porcentaje_efectividad,
                    CASE WHEN COUNT(ia.id) >= e.cupo_minimo THEN "Cumplido" ELSE "Pendiente" END AS cumplimiento_cupo_minimo
             FROM eventos e
             LEFT JOIN inscripciones_asistencia ia ON ia.evento_id = e.id
             WHERE e.id = :id
             GROUP BY e.id, e.titulo, e.categoria, e.fecha_evento, e.hora_inicio, e.hora_fin,
                      e.lugar_modalidad, e.ponentes, e.cupo_minimo, e.cupo_maximo, e.resumen,
                      e.imagen_url, e.estado, e.fecha_creacion
             LIMIT 1'
        );
        $evStmt->execute([':id' => $eventoId]);
        $resumenEvento = $evStmt->fetch() ?: null;
    }

    jsonResponse(true, 'Población asistente obtenida.', [
        'evento'        => $resumenEvento,
        'participantes' => $participantes,
    ]);
}

if ($method === 'PUT' || $method === 'POST') {
    $input = getJsonInput();
    $inscripcionId = (int)($input['inscripcion_id'] ?? 0);
    $nuevoEstado = trim((string)($input['estado_asistencia'] ?? ''));

    if ($inscripcionId <= 0 || !in_array($nuevoEstado, ['Inscrito', 'Confirmado', 'No asistió'], true)) {
        jsonResponse(false, 'Datos inválidos para actualizar el estado de asistencia.', null, 400);
    }

    $sql = $nuevoEstado === 'Confirmado'
        ? 'UPDATE inscripciones_asistencia SET estado_asistencia = :estado, fecha_confirmacion = NOW() WHERE id = :id'
        : 'UPDATE inscripciones_asistencia SET estado_asistencia = :estado, fecha_confirmacion = NULL WHERE id = :id';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':estado' => $nuevoEstado,
        ':id'     => $inscripcionId,
    ]);

    jsonResponse(true, 'Estado de asistencia actualizado a ' . $nuevoEstado . '.');
}

jsonResponse(false, 'Método HTTP no permitido.', null, 405);
