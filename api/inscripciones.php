<?php
/**
 * API Pública de Inscripciones y Confirmación de Participación
 * POST action=inscribir -> Ejecuta el procedimiento almacenado sp_inscribir_participante
 * POST action=confirmar -> Marca asistencia como 'Confirmado' en inscripciones_asistencia
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(false, 'Método no permitido.', null, 405);
}

$input = getJsonInput();
$action = trim((string)($input['action'] ?? 'inscribir'));
$eventoId = (int)($input['evento_id'] ?? 0);
$identificacion = trim((string)($input['identificacion'] ?? ''));

if ($eventoId <= 0 || $identificacion === '') {
    jsonResponse(false, 'El evento y la identificación son obligatorios.', null, 400);
}

$pdo = getPDO();

if ($action === 'inscribir') {
    $nombreCompleto = trim((string)($input['nombre_completo'] ?? ''));
    $programa = trim((string)($input['programa_academico'] ?? ''));
    $rol = trim((string)($input['rol'] ?? ''));
    $rolesValidos = ['Estudiante', 'Docente', 'Administrativo', 'Externo'];

    if ($nombreCompleto === '' || $programa === '' || !in_array($rol, $rolesValidos, true)) {
        jsonResponse(false, 'Complete todos los campos requeridos con un rol válido.', null, 400);
    }

    try {
        $stmt = $pdo->prepare(
            'CALL sp_inscribir_participante(:evento_id, :identificacion, :nombre, :programa, :rol, @p_codigo, @p_mensaje)'
        );
        $stmt->execute([
            ':evento_id'      => $eventoId,
            ':identificacion' => substr($identificacion, 0, 80),
            ':nombre'         => substr($nombreCompleto, 0, 150),
            ':programa'       => substr($programa, 0, 150),
            ':rol'            => $rol,
        ]);
        $stmt->closeCursor();

        $res = $pdo->query('SELECT @p_codigo AS codigo, @p_mensaje AS mensaje')->fetch();
        $codigo = (int)($res['codigo'] ?? 500);
        $mensaje = (string)($res['mensaje'] ?? 'Error al procesar inscripción.');

        jsonResponse($codigo === 200, $mensaje, ['evento_id' => $eventoId], $codigo);
    } catch (PDOException $e) {
        jsonResponse(false, 'Error interno al procesar la inscripción.', null, 500);
    }
}

if ($action === 'confirmar') {
    try {
        $pdo->beginTransaction();

        $evStmt = $pdo->prepare('SELECT id, titulo, estado, fecha_evento, hora_inicio FROM eventos WHERE id = :id LIMIT 1');
        $evStmt->execute([':id' => $eventoId]);
        $evento = $evStmt->fetch();

        if (!$evento || $evento['estado'] === 'Eliminado') {
            $pdo->rollBack();
            jsonResponse(false, 'El evento no existe o no está disponible.', null, 404);
        }

        $ventana = evaluarVentanaConfirmacion(
            (string)$evento['estado'],
            (string)$evento['fecha_evento'],
            (string)$evento['hora_inicio']
        );

        if (!$ventana['habilitada']) {
            $pdo->rollBack();
            jsonResponse(false, $ventana['motivo'], null, 400);
        }

        $insStmt = $pdo->prepare(
            'SELECT ia.id, ia.estado_asistencia, p.nombre_completo
             FROM inscripciones_asistencia ia
             INNER JOIN participantes p ON p.id = ia.participante_id
             WHERE ia.evento_id = :evento_id AND p.identificacion = :identificacion
             LIMIT 1
             FOR UPDATE'
        );
        $insStmt->execute([
            ':evento_id'      => $eventoId,
            ':identificacion' => $identificacion,
        ]);
        $inscripcion = $insStmt->fetch();

        if (!$inscripcion) {
            $pdo->rollBack();
            jsonResponse(
                false,
                'No encontramos una inscripción previa con esa identificación para este evento. Por favor inscríbete primero.',
                null,
                404
            );
        }

        if ($inscripcion['estado_asistencia'] === 'Confirmado') {
            $pdo->commit();
            jsonResponse(true, 'Tu participación ya se encontraba confirmada, ' . $inscripcion['nombre_completo'] . '.', [
                'nombre_completo' => $inscripcion['nombre_completo'],
                'estado'          => 'Confirmado',
            ]);
        }

        $updStmt = $pdo->prepare(
            'UPDATE inscripciones_asistencia
             SET estado_asistencia = "Confirmado", fecha_confirmacion = NOW()
             WHERE id = :id'
        );
        $updStmt->execute([':id' => (int)$inscripcion['id']]);
        $pdo->commit();

        jsonResponse(true, '¡Participación confirmada! Gracias por asistir, ' . $inscripcion['nombre_completo'] . '.', [
            'nombre_completo' => $inscripcion['nombre_completo'],
            'estado'          => 'Confirmado',
        ]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(false, 'Error al confirmar participación.', null, 500);
    }
}

jsonResponse(false, 'Acción no válida.', null, 400);
