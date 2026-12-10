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

    $where = ["evento_estado <> 'Eliminado'"];
    $params = [];

    if ($eventoId > 0) {
        $where[] = 'evento_id = :evento_id';
        $params[':evento_id'] = $eventoId;
    }

    if (in_array($estadoAsistencia, ['Inscrito', 'Confirmado', 'No asistió'], true)) {
        $where[] = 'estado_asistencia = :estado';
        $params[':estado'] = $estadoAsistencia;
    }

    if ($q !== '') {
        $where[] = '(nombre_completo LIKE :q1 OR identificacion LIKE :q2 OR programa_academico LIKE :q3)';
        $like = '%' . $q . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }

    $sql = 'SELECT inscripcion_id, evento_id, evento_titulo, evento_categoria,
                   fecha_evento, evento_estado, participante_id, identificacion,
                   nombre_completo, programa_academico, rol,
                   fecha_inscripcion, fecha_confirmacion, estado_asistencia
            FROM vw_poblacion_eventos
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY fecha_inscripcion DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $participantes = $stmt->fetchAll();

    $resumenEvento = null;
    if ($eventoId > 0) {
        $evStmt = $pdo->prepare('SELECT * FROM vw_resumen_eventos WHERE evento_id = :id LIMIT 1');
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
