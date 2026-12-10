<?php
/**
 * Configuración de Conexión PDO y Utilidades Core de la API
 * Micrositio de Eventos Académicos - Universidad de Cundinamarca
 */

declare(strict_types=1);

date_default_timezone_set('America/Bogota');

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'udec_eventos');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Retorna una instancia única de PDO configurada con consultas preparadas reales.
 */
function getPDO(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET time_zone = '-05:00'");
        return $pdo;
    } catch (PDOException $e) {
        jsonResponse(false, 'Error de conexión con la base de datos.', null, 500);
        exit;
    }
}

/**
 * Envía una respuesta JSON estandarizada y finaliza la ejecución.
 *
 * @param bool        $success
 * @param string      $message
 * @param mixed       $data
 * @param int         $statusCode
 */
function jsonResponse(bool $success, string $message, $data = null, int $statusCode = 200): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        http_response_code($statusCode);
    }

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Inicia la sesión PHP de manera segura si aún no está activa.
 */
function initSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Verifica que exista una sesión administrativa válida; de lo contrario retorna 401.
 */
function requireAdminSession(): array
{
    initSession();

    if (empty($_SESSION['admin']) || empty($_SESSION['admin']['id'])) {
        jsonResponse(false, 'Sesión no autorizada o expirada. Inicie sesión nuevamente.', null, 401);
    }

    return $_SESSION['admin'];
}

/**
 * Lee el cuerpo JSON de la petición HTTP o $_POST como respaldo.
 */
function getJsonInput(): array
{
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return $_POST;
}

/**
 * Obtiene la dirección IP del cliente.
 */
function getClientIp(): string
{
    $keys = ['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
    foreach ($keys as $key) {
        if (!empty($_SERVER[$key])) {
            $parts = explode(',', $_SERVER[$key]);
            return substr(trim($parts[0]), 0, 45);
        }
    }
    return '0.0.0.0';
}

/**
 * Evalúa si un evento se encuentra dentro de la ventana estricta de 20 minutos
 * desde su hora_inicio en la fecha_evento (zona horaria America/Bogota).
 */
function evaluarVentanaConfirmacion(string $estado, string $fechaEvento, string $horaInicio): array
{
    $tz = new DateTimeZone('America/Bogota');
    $ahora = new DateTimeImmutable('now', $tz);
    $ahoraTs = $ahora->getTimestamp();

    if ($estado === 'Eliminado' || $estado === 'Finalizado') {
        return [
            'habilitada' => false,
            'motivo'     => 'El evento ha finalizado o no se encuentra disponible para confirmación.',
            'inicio_ts'  => 0,
            'fin_ts'     => 0,
            'ahora_ts'   => $ahoraTs,
        ];
    }

    $horaNorm = strlen($horaInicio) === 5 ? $horaInicio . ':00' : $horaInicio;
    $inicio = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $fechaEvento . ' ' . $horaNorm, $tz);

    if ($inicio === false) {
        return [
            'habilitada' => false,
            'motivo'     => 'No fue posible validar el horario del evento.',
            'inicio_ts'  => 0,
            'fin_ts'     => 0,
            'ahora_ts'   => $ahoraTs,
        ];
    }

    $finVentana = $inicio->modify('+20 minutes');
    $inicioTs = $inicio->getTimestamp();
    $finTs = $finVentana->getTimestamp();

    if ($ahoraTs < $inicioTs) {
        return [
            'habilitada' => false,
            'motivo'     => 'La confirmación de participación solo se habilita al iniciar el evento (' . $inicio->format('Y-m-d H:i') . ').',
            'inicio_ts'  => $inicioTs,
            'fin_ts'     => $finTs,
            'ahora_ts'   => $ahoraTs,
        ];
    }

    if ($ahoraTs > $finTs || $ahora->format('Y-m-d') !== $inicio->format('Y-m-d')) {
        return [
            'habilitada' => false,
            'motivo'     => 'El tiempo límite de 20 minutos para confirmar participación ha finalizado.',
            'inicio_ts'  => $inicioTs,
            'fin_ts'     => $finTs,
            'ahora_ts'   => $ahoraTs,
        ];
    }

    return [
        'habilitada' => true,
        'motivo'     => 'Ventana de confirmación activa.',
        'inicio_ts'  => $inicioTs,
        'fin_ts'     => $finTs,
        'ahora_ts'   => $ahoraTs,
    ];
}
