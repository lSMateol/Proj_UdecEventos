<?php
/**
 * API de Autenticación y Auditoría de Ingresos
 * Endpoints:
 *   GET  ?action=check  -> Verifica estado de sesión administrativa
 *   GET  ?action=audit  -> Lista registros de auditoría (requiere sesión)
 *   POST action=login   -> Inicia sesión y registra auditoría obligatoria
 *   POST action=logout  -> Cierra sesión administrativa
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

initSession();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

if ($method === 'GET') {
    if ($action === 'check') {
        $isAuth = !empty($_SESSION['admin']) && !empty($_SESSION['admin']['id']);
        jsonResponse(true, $isAuth ? 'Sesión activa.' : 'Sin sesión activa.', [
            'authenticated' => $isAuth,
            'admin'         => $isAuth ? $_SESSION['admin'] : null,
        ]);
    }

    if ($action === 'audit') {
        requireAdminSession();
        $pdo = getPDO();

        $estado = trim((string)($_GET['estado'] ?? ''));
        $limit = (int)($_GET['limit'] ?? 100);
        if ($limit <= 0 || $limit > 500) {
            $limit = 100;
        }

        $sql = 'SELECT a.id, a.admin_id, adm.nombre_completo AS admin_nombre,
                       a.usuario_intento, a.fecha_hora_ingreso, a.ip_origen,
                       a.estado_intento, a.observacion
                FROM auditoria_ingresos a
                LEFT JOIN administradores adm ON adm.id = a.admin_id';
        $params = [];

        if (in_array($estado, ['Exitoso', 'Fallido'], true)) {
            $sql .= ' WHERE a.estado_intento = :estado';
            $params[':estado'] = $estado;
        }

        $sql .= ' ORDER BY a.fecha_hora_ingreso DESC, a.id DESC LIMIT :lim';

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        jsonResponse(true, 'Historial de auditoría cargado.', $stmt->fetchAll());
    }

    jsonResponse(false, 'Acción GET no válida.', null, 400);
}

if ($method === 'POST') {
    $input = getJsonInput();
    $postAction = $input['action'] ?? $action;

    if ($postAction === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
        jsonResponse(true, 'Sesión cerrada correctamente.');
    }

    if ($postAction === 'login') {
        $usuario = trim((string)($input['usuario'] ?? ''));
        $password = (string)($input['password'] ?? '');
        $ip = getClientIp();

        if ($usuario === '' || $password === '') {
            jsonResponse(false, 'Debe ingresar usuario y contraseña.', null, 400);
        }

        $pdo = getPDO();
        $stmt = $pdo->prepare(
            'SELECT id, nombre_completo, usuario, correo, password_hash, estado
             FROM administradores
             WHERE usuario = :usuario OR correo = :correo
             LIMIT 1'
        );
        $stmt->execute([
            ':usuario' => $usuario,
            ':correo'  => $usuario,
        ]);
        $admin = $stmt->fetch();

        $auditStmt = $pdo->prepare(
            'INSERT INTO auditoria_ingresos (admin_id, usuario_intento, ip_origen, estado_intento, observacion)
             VALUES (:admin_id, :usuario_intento, :ip_origen, :estado_intento, :observacion)'
        );

        if (!$admin) {
            $auditStmt->execute([
                ':admin_id'        => null,
                ':usuario_intento' => substr($usuario, 0, 100),
                ':ip_origen'       => $ip,
                ':estado_intento'  => 'Fallido',
                ':observacion'     => 'Usuario no registrado en el sistema.',
            ]);
            jsonResponse(false, 'Credenciales inválidas.', null, 401);
        }

        if ($admin['estado'] !== 'Activo') {
            $auditStmt->execute([
                ':admin_id'        => (int)$admin['id'],
                ':usuario_intento' => substr($usuario, 0, 100),
                ':ip_origen'       => $ip,
                ':estado_intento'  => 'Fallido',
                ':observacion'     => 'Cuenta administrativa inactiva.',
            ]);
            jsonResponse(false, 'La cuenta se encuentra inactiva. Contacte al administrador.', null, 403);
        }

        if (!password_verify($password, $admin['password_hash'])) {
            $auditStmt->execute([
                ':admin_id'        => (int)$admin['id'],
                ':usuario_intento' => substr($usuario, 0, 100),
                ':ip_origen'       => $ip,
                ':estado_intento'  => 'Fallido',
                ':observacion'     => 'Contraseña incorrecta.',
            ]);
            jsonResponse(false, 'Credenciales inválidas.', null, 401);
        }

        session_regenerate_id(true);
        $_SESSION['admin'] = [
            'id'              => (int)$admin['id'],
            'nombre_completo' => $admin['nombre_completo'],
            'usuario'         => $admin['usuario'],
            'correo'          => $admin['correo'],
        ];

        $auditStmt->execute([
            ':admin_id'        => (int)$admin['id'],
            ':usuario_intento' => $admin['usuario'],
            ':ip_origen'       => $ip,
            ':estado_intento'  => 'Exitoso',
            ':observacion'     => 'Inicio de sesión exitoso en panel administrativo.',
        ]);

        jsonResponse(true, 'Inicio de sesión exitoso.', [
            'admin' => $_SESSION['admin'],
        ]);
    }

    jsonResponse(false, 'Acción POST no válida.', null, 400);
}

jsonResponse(false, 'Método HTTP no permitido.', null, 405);
