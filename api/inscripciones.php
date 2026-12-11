<?php
/**
 * API Pública de Inscripciones y Confirmación de Participación
 * POST action=inscribir -> Transacción PDO directa sobre eventos, participantes e inscripciones_asistencia
 * POST action=confirmar -> Marca asistencia como 'Confirmado' en inscripciones_asistencia (ventana de 20 min)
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

    $identificacion = substr($identificacion, 0, 80);
    $nombreCompleto = substr($nombreCompleto, 0, 150);
    $programa = substr($programa, 0, 150);

    try {
        $pdo->beginTransaction();

        // a) Consultar estado y cupo_maximo del evento
        $evStmt = $pdo->prepare('SELECT estado, cupo_maximo FROM eventos WHERE id = :id LIMIT 1 FOR UPDATE');
        $evStmt->execute([':id' => $eventoId]);
        $evento = $evStmt->fetch();

        if (!$evento) {
            $pdo->rollBack();
            jsonResponse(false, 'El evento seleccionado no existe.', ['evento_id' => $eventoId], 404);
        }

        // b) Verificar que estado esté en ('Activo', 'En Curso')
        if (!in_array($evento['estado'], ['Activo', 'En Curso'], true)) {
            $pdo->rollBack();
            jsonResponse(false, 'Las inscripciones no están habilitadas para este estado de evento.', ['evento_id' => $eventoId], 400);
        }

        $cupoMaximo = (int)$evento['cupo_maximo'];

        // c) Contar los inscritos actuales del evento
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM inscripciones_asistencia WHERE evento_id = :evento_id');
        $cntStmt->execute([':evento_id' => $eventoId]);
        $totalInscritos = (int)$cntStmt->fetchColumn();

        // d) Buscar participante por identificacion; insertar o actualizar
        $partStmt = $pdo->prepare('SELECT id FROM participantes WHERE identificacion = :identificacion LIMIT 1');
        $partStmt->execute([':identificacion' => $identificacion]);
        $participanteId = $partStmt->fetchColumn();

        if ($participanteId === false) {
            $insPartStmt = $pdo->prepare(
                'INSERT INTO participantes (identificacion, nombre_completo, programa_academico, rol)
                 VALUES (:identificacion, :nombre, :programa, :rol)'
            );
            $insPartStmt->execute([
                ':identificacion' => $identificacion,
                ':nombre'         => $nombreCompleto,
                ':programa'       => $programa,
                ':rol'            => $rol,
            ]);
            $participanteId = (int)$pdo->lastInsertId();
        } else {
            $participanteId = (int)$participanteId;
            $updPartStmt = $pdo->prepare(
                'UPDATE participantes
                 SET nombre_completo = :nombre,
                     programa_academico = :programa,
                     rol = :rol
                 WHERE id = :id'
            );
            $updPartStmt->execute([
                ':nombre'   => $nombreCompleto,
                ':programa' => $programa,
                ':rol'      => $rol,
                ':id'       => $participanteId,
            ]);
        }

        // e) Verificar si ya existe inscripción para (evento_id, participante_id)
        $dupStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM inscripciones_asistencia
             WHERE evento_id = :evento_id AND participante_id = :participante_id'
        );
        $dupStmt->execute([
            ':evento_id'       => $eventoId,
            ':participante_id' => $participanteId,
        ]);
        if ((int)$dupStmt->fetchColumn() > 0) {
            $pdo->rollBack();
            jsonResponse(false, 'Ya te encuentras inscrito en este evento con esta identificación.', ['evento_id' => $eventoId], 409);
        }

        // f) Verificar si total_inscritos >= cupo_maximo
        if ($totalInscritos >= $cupoMaximo) {
            $pdo->rollBack();
            jsonResponse(false, 'Lo sentimos, este evento ya alcanzó su cupo máximo.', ['evento_id' => $eventoId], 400);
        }

        // g) Insertar en inscripciones_asistencia y hacer commit
        $insStmt = $pdo->prepare(
            'INSERT INTO inscripciones_asistencia (evento_id, participante_id, estado_asistencia)
             VALUES (:evento_id, :participante_id, "Inscrito")'
        );
        $insStmt->execute([
            ':evento_id'       => $eventoId,
            ':participante_id' => $participanteId,
        ]);

        $pdo->commit();
        jsonResponse(true, 'Inscripción registrada exitosamente.', ['evento_id' => $eventoId], 200);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(false, 'Error interno al procesar la inscripción en la base de datos.', null, 500);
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
