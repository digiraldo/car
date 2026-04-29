<?php
/**
 * config.php - Configuración global del sistema CarTracker
 * 
 * Este archivo contiene todas las constantes, configuraciones
 * y funciones auxiliares del sistema.
 */

// Iniciar sesión si no está activa
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ============================================
// CONSTANTES DEL SISTEMA
// ============================================

// Rutas del sistema
define('ROOT_PATH', __DIR__);
define('DATA_PATH', ROOT_PATH . '/data');
define('UPLOADS_PATH', ROOT_PATH . '/uploads');
define('INCLUDES_PATH', ROOT_PATH . '/includes');

// URL base (ajustar según tu configuración de Laragon)
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
define('BASE_URL', $protocol . '://' . $host . '/car');

// Configuración de la aplicación
define('APP_NAME', 'CarTracker');
define('APP_VERSION', '1.0.0');

// Configuración de uploads
define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024); // 2MB
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);

// ============================================
// AUTOLOAD DE CLASES
// ============================================

spl_autoload_register(function ($className) {
    $classFile = INCLUDES_PATH . '/' . $className . '.php';
    if (file_exists($classFile)) {
        require_once $classFile;
    }
});

// ============================================
// FUNCIONES DE SEGURIDAD
// ============================================

/**
 * Generar token CSRF
 * @return string Token CSRF
 */
function generateCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validar token CSRF
 * @param string $token Token a validar
 * @return bool True si es válido
 */
function validateCsrfToken(string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Regenerar token CSRF (usar después de operaciones sensibles)
 * @return string Nuevo token
 */
function regenerateCsrfToken(): string
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

// ============================================
// FUNCIONES DE MENSAJES FLASH
// ============================================

/**
 * Establecer mensaje flash
 * @param string $type Tipo de mensaje (success, error, warning, info)
 * @param string $message Contenido del mensaje
 */
function setFlashMessage(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Obtener mensajes flash (los elimina después de leerlos)
 * @return array Lista de mensajes
 */
function getFlashMessages(): array
{
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $messages;
}

/**
 * Verificar si hay mensajes flash pendientes
 * @return bool
 */
function hasFlashMessages(): bool
{
    return !empty($_SESSION['flash_messages']);
}

// ============================================
// FUNCIONES DE RESPUESTA JSON (APIs)
// ============================================

/**
 * Enviar respuesta JSON y terminar la ejecución
 * @param array $data Datos a enviar
 * @param int $statusCode Código HTTP (default: 200)
 */
function jsonResponse(array $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ============================================
// FUNCIONES UTILITARIAS
// ============================================

/**
 * Generar UUID único
 * @return string UUID
 */
function generateUUID(): string
{
    return uniqid('', true);
}

/**
 * Generar ID corto para entidades
 * @param string $prefix Prefijo del ID (ej: 'user', 'vehicle')
 * @return string ID único
 */
function generateId(string $prefix = ''): string
{
    $id = substr(uniqid(), -6);
    return $prefix ? $prefix . '_' . $id : $id;
}

/**
 * Sanitizar string para HTML
 * @param string $str String a sanitizar
 * @return string String sanitizado
 */
function sanitize(string $str): string
{
    return htmlspecialchars(trim($str), ENT_QUOTES, 'UTF-8');
}

/**
 * Formatear fecha para mostrar
 * @param string $date Fecha en formato ISO
 * @param string $format Formato de salida
 * @return string Fecha formateada
 */
function formatDate(string $date, string $format = 'd/m/Y H:i'): string
{
    try {
        $dateObj = new DateTime($date);
        return $dateObj->format($format);
    } catch (Exception $e) {
        return $date;
    }
}

/**
 * Verificar si la petición es AJAX
 * @return bool
 */
function isAjaxRequest(): bool
{
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/**
 * Redireccionar a una URL
 * @param string $url URL de destino
 */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

// ============================================
// CONFIGURACIÓN DE ERRORES (Desarrollo)
// ============================================

// Seguro por defecto para producción.
// Para activar en local: APP_DEBUG=true
$appDebugEnv = getenv('APP_DEBUG');
$debugMode = $appDebugEnv !== false ? filter_var($appDebugEnv, FILTER_VALIDATE_BOOLEAN) : false;
define('DEBUG_MODE', $debugMode);

if (DEBUG_MODE) {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(0);
}

// ============================================
// CONFIGURACIÓN DE ZONA HORARIA
// ============================================

date_default_timezone_set('America/Bogota');
