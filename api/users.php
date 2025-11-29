<?php
/**
 * API de Usuarios - CarTracker
 * 
 * Endpoints:
 * - GET    /api/users.php                  - Listar usuarios
 * - GET    /api/users.php?id={id}          - Obtener usuario
 * - POST   /api/users.php?action=create    - Crear usuario
 * - POST   /api/users.php?action=update    - Actualizar usuario
 * - POST   /api/users.php?action=delete    - Eliminar usuario
 * 
 * Solo accesible para usuarios con rol Owner
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/../config.php';

// Headers para API
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Verificar autenticación y permisos
$auth = Middleware::apiRequireRole('owner');

// Instanciar UserManager
$userManager = new UserManager();

// Obtener acción
$action = $_GET['action'] ?? '';

// Método GET
if (Middleware::isGet()) {
    // Obtener usuario específico por ID
    if (isset($_GET['id'])) {
        $user = $userManager->getById($_GET['id']);
        
        if ($user) {
            jsonResponse([
                'success' => true,
                'user' => $user
            ]);
        } else {
            jsonResponse([
                'success' => false,
                'message' => 'Usuario no encontrado.'
            ], 404);
        }
    }
    
    // Listar todos los usuarios
    $users = $userManager->getAll();
    jsonResponse([
        'success' => true,
        'users' => $users,
        'total' => count($users)
    ]);
}

// Método POST
if (Middleware::isPost()) {
    $input = getInputData();
    
    switch ($action) {
        case 'create':
            $result = $userManager->create($input);
            jsonResponse($result, $result['success'] ? 201 : 400);
            break;
            
        case 'update':
            $id = $input['id'] ?? $_GET['id'] ?? '';
            
            if (empty($id)) {
                jsonResponse([
                    'success' => false,
                    'message' => 'ID de usuario requerido.'
                ], 400);
            }
            
            $result = $userManager->update($id, $input);
            jsonResponse($result, $result['success'] ? 200 : 400);
            break;
            
        case 'delete':
            $id = $input['id'] ?? $_GET['id'] ?? '';
            
            if (empty($id)) {
                jsonResponse([
                    'success' => false,
                    'message' => 'ID de usuario requerido.'
                ], 400);
            }
            
            $result = $userManager->delete($id, $auth->getUserId());
            jsonResponse($result, $result['success'] ? 200 : 400);
            break;
            
        default:
            jsonResponse([
                'success' => false,
                'message' => 'Acción no válida.'
            ], 400);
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
