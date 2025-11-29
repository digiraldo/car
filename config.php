<?php
/**
 * Archivo de configuración principal - CarTracker
 * 
 * Este archivo contiene todas las configuraciones globales del sistema.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

// Prevenir acceso directo
if (!defined('CARTRACKER')) {
    define('CARTRACKER', true);
}

// ============================================================================
// CONFIGURACIÓN DE ENTORNO
// ============================================================================

/**
 * Modo de desarrollo (true para desarrollo, false para producción)
 */
define('DEBUG_MODE', true);

/**
 * Zona horaria por defecto
 */
date_default_timezone_set('America/Mexico_City');

// ============================================================================
// CONFIGURACIÓN DE RUTAS
// ============================================================================

/**
 * Ruta base del proyecto
 */
define('BASE_PATH', __DIR__);

/**
 * Ruta de la carpeta de datos JSON
 */
define('DATA_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'data');

/**
 * Ruta de la carpeta de includes
 */
define('INCLUDES_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'includes');

/**
 * Ruta de la carpeta de vistas
 */
define('VIEWS_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'views');

/**
 * Ruta de la carpeta de uploads
 */
define('UPLOADS_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'uploads');

/**
 * Ruta de la carpeta de assets
 */
define('ASSETS_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'assets');

/**
 * Ruta de la API
 */
define('API_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'api');

// ============================================================================
// CONFIGURACIÓN DE URLs
// ============================================================================

/**
 * URL base del sitio (ajustar según tu configuración)
 */
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptPath = dirname($_SERVER['SCRIPT_NAME'] ?? '');
$basePath = rtrim($scriptPath, '/');

define('BASE_URL', $protocol . '://' . $host . $basePath);
define('ASSETS_URL', BASE_URL . '/assets');
define('UPLOADS_URL', BASE_URL . '/uploads');
define('API_URL', BASE_URL . '/api');

// ============================================================================
// CONFIGURACIÓN DE ARCHIVOS JSON
// ============================================================================

/**
 * Nombres de los archivos JSON principales
 */
define('JSON_FILES', [
    'users' => 'users.json',
    'vehicles' => 'vehicles.json',
    'maintenances' => 'maintenances.json',
    'rentals' => 'rentals.json'
]);

// ============================================================================
// CONFIGURACIÓN DE SESIONES
// ============================================================================

/**
 * Nombre de la sesión
 */
define('SESSION_NAME', 'cartracker_session');

/**
 * Tiempo de expiración de sesión en segundos (2 horas)
 */
define('SESSION_LIFETIME', 7200);

/**
 * Configuración de cookies de sesión
 */
define('SESSION_COOKIE_PARAMS', [
    'lifetime' => SESSION_LIFETIME,
    'path' => '/',
    'domain' => '',
    'secure' => false, // Cambiar a true en producción con HTTPS
    'httponly' => true,
    'samesite' => 'Strict'
]);

// ============================================================================
// CONFIGURACIÓN DE ROLES Y PERMISOS
// ============================================================================

/**
 * Roles disponibles en el sistema
 */
define('ROLES', [
    'owner' => [
        'name' => 'Owner',
        'level' => 100,
        'description' => 'Gestión total del sistema y backups'
    ],
    'admin' => [
        'name' => 'Admin',
        'level' => 50,
        'description' => 'Gestión de flota y operaciones'
    ],
    'editor' => [
        'name' => 'Editor',
        'level' => 10,
        'description' => 'Registros básicos y consultas'
    ]
]);

/**
 * Permisos por módulo
 */
define('PERMISSIONS', [
    'users' => ['owner'],
    'vehicles' => ['owner', 'admin'],
    'vehicles_view' => ['owner', 'admin', 'editor'],
    'maintenances' => ['owner', 'admin'],
    'maintenances_view' => ['owner', 'admin', 'editor'],
    'rentals' => ['owner', 'admin', 'editor'],
    'rentals_checkout' => ['owner', 'admin', 'editor'],
    'rentals_checkin' => ['owner', 'admin'],
    'reports' => ['owner', 'admin'],
    'backups' => ['owner'],
    'settings' => ['owner']
]);

// ============================================================================
// CONFIGURACIÓN DE VEHÍCULOS
// ============================================================================

/**
 * Estados posibles de un vehículo
 */
define('VEHICLE_STATES', [
    'available' => [
        'name' => 'Disponible',
        'color' => 'success',
        'icon' => 'check-circle'
    ],
    'rented' => [
        'name' => 'En Renta',
        'color' => 'primary',
        'icon' => 'car-front'
    ],
    'maintenance' => [
        'name' => 'En Taller',
        'color' => 'warning',
        'icon' => 'tools'
    ],
    'unavailable' => [
        'name' => 'No Disponible',
        'color' => 'danger',
        'icon' => 'x-circle'
    ]
]);

/**
 * Tipos de combustible
 */
define('FUEL_TYPES', [
    'gasoline' => 'Gasolina',
    'diesel' => 'Diésel',
    'electric' => 'Eléctrico',
    'hybrid' => 'Híbrido',
    'gas' => 'Gas LP'
]);

/**
 * Tipos de transmisión
 */
define('TRANSMISSION_TYPES', [
    'manual' => 'Manual',
    'automatic' => 'Automática',
    'cvt' => 'CVT'
]);

// ============================================================================
// CONFIGURACIÓN DE MANTENIMIENTOS
// ============================================================================

/**
 * Tipos de mantenimiento
 */
define('MAINTENANCE_TYPES', [
    'preventive' => [
        'name' => 'Preventivo',
        'color' => 'info'
    ],
    'corrective' => [
        'name' => 'Correctivo',
        'color' => 'warning'
    ],
    'emergency' => [
        'name' => 'Emergencia',
        'color' => 'danger'
    ]
]);

// ============================================================================
// CONFIGURACIÓN DE UPLOADS
// ============================================================================

/**
 * Tipos de archivos permitidos para imágenes
 */
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/webp']);

/**
 * Extensiones permitidas para imágenes
 */
define('ALLOWED_IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp']);

/**
 * Tamaño máximo de imagen en bytes (5 MB)
 */
define('MAX_IMAGE_SIZE', 5 * 1024 * 1024);

/**
 * Tamaño máximo de imagen redimensionada (píxeles)
 */
define('MAX_IMAGE_DIMENSION', 1920);

// ============================================================================
// CONFIGURACIÓN DE PAGINACIÓN
// ============================================================================

/**
 * Elementos por página por defecto
 */
define('DEFAULT_PER_PAGE', 10);

/**
 * Opciones de elementos por página
 */
define('PER_PAGE_OPTIONS', [10, 25, 50, 100]);

// ============================================================================
// CONFIGURACIÓN DE REPORTES Y ERRORES
// ============================================================================

if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', BASE_PATH . '/logs/error.log');
}

// ============================================================================
// CONFIGURACIÓN DE INFORMACIÓN DEL SISTEMA
// ============================================================================

/**
 * Información de la aplicación
 */
define('APP_INFO', [
    'name' => 'CarTracker',
    'version' => '1.0.0',
    'description' => 'Sistema de Gestión Vehicular y Rentas',
    'author' => 'Tu Nombre',
    'year' => date('Y')
]);

// ============================================================================
// AUTOLOAD DE CLASES
// ============================================================================

/**
 * Autoloader simple para cargar clases desde includes/
 */
spl_autoload_register(function ($className) {
    $file = INCLUDES_PATH . DIRECTORY_SEPARATOR . $className . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// ============================================================================
// FUNCIONES HELPER GLOBALES
// ============================================================================

/**
 * Sanitiza una cadena de texto
 * 
 * @param string $input Cadena a sanitizar
 * @return string Cadena sanitizada
 */
function sanitize(string $input): string
{
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Valida un email
 * 
 * @param string $email Email a validar
 * @return bool True si es válido
 */
function isValidEmail(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Genera un token CSRF
 * 
 * @return string Token generado
 */
function generateCsrfToken(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Valida un token CSRF
 * 
 * @param string $token Token a validar
 * @return bool True si es válido
 */
function validateCsrfToken(string $token): bool
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Formatea una fecha
 * 
 * @param string $date Fecha a formatear
 * @param string $format Formato de salida
 * @return string Fecha formateada
 */
function formatDate(string $date, string $format = 'd/m/Y H:i'): string
{
    $dateTime = new DateTime($date);
    return $dateTime->format($format);
}

/**
 * Formatea un número como moneda
 * 
 * @param float $amount Cantidad
 * @param string $currency Símbolo de moneda
 * @return string Cantidad formateada
 */
function formatMoney(float $amount, string $currency = '$'): string
{
    return $currency . number_format($amount, 2, '.', ',');
}

/**
 * Formatea un número con separadores de miles
 * 
 * @param float $number Número a formatear
 * @param int $decimals Decimales
 * @return string Número formateado
 */
function formatNumber(float $number, int $decimals = 0): string
{
    return number_format($number, $decimals, '.', ',');
}

/**
 * Redirige a una URL
 * 
 * @param string $url URL destino
 * @param int $statusCode Código de estado HTTP
 */
function redirect(string $url, int $statusCode = 302): void
{
    header('Location: ' . $url, true, $statusCode);
    exit;
}

/**
 * Muestra un mensaje flash en la sesión
 * 
 * @param string $type Tipo de mensaje (success, error, warning, info)
 * @param string $message Mensaje a mostrar
 */
function setFlashMessage(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Obtiene y limpia los mensajes flash
 * 
 * @return array Mensajes flash
 */
function getFlashMessages(): array
{
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $messages;
}

/**
 * Verifica si el usuario actual tiene un permiso específico
 * 
 * @param string $permission Permiso a verificar
 * @return bool True si tiene el permiso
 */
function hasPermission(string $permission): bool
{
    if (!isset($_SESSION['user']['role'])) {
        return false;
    }
    
    $userRole = $_SESSION['user']['role'];
    $allowedRoles = PERMISSIONS[$permission] ?? [];
    
    return in_array($userRole, $allowedRoles);
}

/**
 * Verifica si el usuario está autenticado
 * 
 * @return bool True si está autenticado
 */
function isAuthenticated(): bool
{
    return isset($_SESSION['user']) && !empty($_SESSION['user']['id']);
}

/**
 * Responde con JSON (para APIs)
 * 
 * @param mixed $data Datos a enviar
 * @param int $statusCode Código de estado HTTP
 */
function jsonResponse(mixed $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Obtiene una variable de entorno o un valor por defecto
 * 
 * @param string $key Clave de la variable
 * @param mixed $default Valor por defecto
 * @return mixed Valor de la variable o el valor por defecto
 */
function env(string $key, mixed $default = null): mixed
{
    $value = getenv($key);
    return $value !== false ? $value : $default;
}
