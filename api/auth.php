<?php
/**
 * API de Autenticación - CarTracker
 * 
 * Endpoints:
 * - POST /api/auth.php?action=login
 * - POST /api/auth.php?action=logout
 * - GET  /api/auth.php?action=check
 * - POST /api/auth.php?action=change-password
 * - POST /api/auth.php?action=update-profile
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/../config.php';

// Headers para API
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Obtener acción
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Instanciar Auth
$auth = new Auth();

switch ($action) {
    case 'login':
        handleLogin($auth);
        break;
        
    case 'logout':
        handleLogout($auth);
        break;
        
    case 'check':
        handleCheck($auth);
        break;
        
    case 'change-password':
        handleChangePassword($auth);
        break;
        
    case 'update-profile':
        handleUpdateProfile($auth);
        break;
        
    default:
        jsonResponse([
            'success' => false,
            'message' => 'Acción no válida.',
            'code' => 'INVALID_ACTION'
        ], 400);
}

/**
 * Maneja el login
 */
function handleLogin(Auth $auth): void
{
    Middleware::requirePost();
    
    // Obtener datos del cuerpo JSON o POST
    $input = getInputData();
    
    $username = $input['username'] ?? '';
    $password = $input['password'] ?? '';
    
    // Rate limiting
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!Middleware::checkRateLimit($ip, 5, 300)) {
        jsonResponse([
            'success' => false,
            'message' => 'Demasiados intentos fallidos. Espera 5 minutos.',
            'code' => 'RATE_LIMITED'
        ], 429);
    }
    
    $result = $auth->login($username, $password);
    
    if ($result['success']) {
        Middleware::resetRateLimit($ip);
        jsonResponse($result);
    } else {
        jsonResponse($result, 401);
    }
}

/**
 * Maneja el logout
 */
function handleLogout(Auth $auth): void
{
    $result = $auth->logout();
    jsonResponse($result);
}

/**
 * Verifica el estado de autenticación
 */
function handleCheck(Auth $auth): void
{
    if ($auth->isAuthenticated()) {
        jsonResponse([
            'success' => true,
            'authenticated' => true,
            'user' => $auth->getCurrentUser()
        ]);
    } else {
        jsonResponse([
            'success' => true,
            'authenticated' => false,
            'user' => null
        ]);
    }
}

/**
 * Maneja el cambio de contraseña
 */
function handleChangePassword(Auth $auth): void
{
    Middleware::requirePost();
    Middleware::apiRequireAuth();
    
    $input = getInputData();
    
    $currentPassword = $input['current_password'] ?? '';
    $newPassword = $input['new_password'] ?? '';
    $confirmPassword = $input['confirm_password'] ?? '';
    
    // Validar que las contraseñas coincidan
    if ($newPassword !== $confirmPassword) {
        jsonResponse([
            'success' => false,
            'message' => 'Las contraseñas no coinciden.'
        ], 400);
    }
    
    $result = $auth->changePassword($currentPassword, $newPassword);
    
    if ($result['success']) {
        jsonResponse($result);
    } else {
        jsonResponse($result, 400);
    }
}

/**
 * Maneja la actualización del perfil
 */
function handleUpdateProfile(Auth $auth): void
{
    Middleware::requirePost();
    Middleware::apiRequireAuth();
    
    $input = getInputData();
    
    // Filtrar campos permitidos
    $allowedFields = ['name', 'email', 'phone'];
    $data = array_intersect_key($input, array_flip($allowedFields));
    
    if (empty($data)) {
        jsonResponse([
            'success' => false,
            'message' => 'No hay datos para actualizar.'
        ], 400);
    }
    
    $result = $auth->updateProfile($data);
    
    if ($result['success']) {
        jsonResponse($result);
    } else {
        jsonResponse($result, 400);
    }
}

/**
 * Obtiene los datos de entrada (soporta JSON y form-data)
 */
function getInputData(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    
    if (str_contains($contentType, 'application/json')) {
        $json = file_get_contents('php://input');
        $data = json_decode($json, true);
        return is_array($data) ? $data : [];
    }
    
    return $_POST;
}
