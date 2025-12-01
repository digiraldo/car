<?php
/**
 * api/areas.php - API para gestión de áreas organizacionales
 * 
 * Endpoints:
 * - GET:  ?action=list          → Listar áreas accesibles
 * - GET:  ?action=get&id=xxx    → Obtener área específica
 * - POST: action=create         → Crear área (solo Owner)
 * - POST: action=update         → Actualizar área (solo Owner)
 * - POST: action=delete         → Eliminar área (solo Owner)
 * - POST: action=upload_logo    → Subir logo de área (solo Owner)
 * - POST: action=remove_logo    → Remover logo de área (solo Owner)
 * - GET:  ?action=stats&id=xxx  → Estadísticas del área
 */

require_once __DIR__ . '/../config.php';

// Verificar autenticación
Middleware::apiRequireAuth();

$areaManager = new AreaManager();

// Determinar método y acción
$method = $_SERVER['REQUEST_METHOD'];
$input = [];

if ($method === 'POST') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    
    if (strpos($contentType, 'application/json') !== false) {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
    } else {
        $input = $_POST;
    }
}

$action = $input['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    // ==========================================
    // LISTAR ÁREAS
    // ==========================================
    case 'list':
        $includeInactive = isset($_GET['include_inactive']) && $_GET['include_inactive'] === '1';
        
        // Owner ve todas las áreas
        if (Middleware::isOwner()) {
            $areas = $areaManager->getAll(!$includeInactive);
        } else {
            // Otros usuarios solo ven sus áreas accesibles
            $areas = Middleware::getUserAreas();
        }
        
        // Agregar estadísticas a cada área
        foreach ($areas as &$area) {
            $area['stats'] = $areaManager->getAreaStats($area['id']);
        }
        
        jsonResponse([
            'success' => true,
            'areas' => array_values($areas),
            'total' => count($areas)
        ]);
        break;
    
    // ==========================================
    // OBTENER ÁREA ESPECÍFICA
    // ==========================================
    case 'get':
        $areaId = $_GET['id'] ?? $input['id'] ?? '';
        
        if (empty($areaId)) {
            jsonResponse(['success' => false, 'message' => 'ID de área requerido'], 400);
        }
        
        // Verificar acceso al área
        if (!Middleware::isOwner() && !Middleware::requireAreaAccess($areaId)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta área'], 403);
        }
        
        $area = $areaManager->getById($areaId);
        
        if (!$area) {
            jsonResponse(['success' => false, 'message' => 'Área no encontrada'], 404);
        }
        
        // Agregar estadísticas
        $area['stats'] = $areaManager->getAreaStats($areaId);
        
        jsonResponse([
            'success' => true,
            'area' => $area
        ]);
        break;
    
    // ==========================================
    // CREAR ÁREA (solo Owner)
    // ==========================================
    case 'create':
        Middleware::apiRequireRole('owner');
        
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        // Validar nombre
        $name = trim($input['name'] ?? '');
        if (empty($name)) {
            jsonResponse(['success' => false, 'message' => 'El nombre del área es requerido'], 400);
        }
        
        if (strlen($name) < 2 || strlen($name) > 100) {
            jsonResponse(['success' => false, 'message' => 'El nombre debe tener entre 2 y 100 caracteres'], 400);
        }
        
        // Validar color
        $color = $input['color'] ?? '#667eea';
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            $color = '#667eea';
        }
        
        // Validar website
        $website = trim($input['website'] ?? '');
        if (!empty($website) && !filter_var($website, FILTER_VALIDATE_URL)) {
            jsonResponse(['success' => false, 'message' => 'URL del sitio web inválida'], 400);
        }
        
        $areaData = [
            'name' => $name,
            'description' => trim($input['description'] ?? ''),
            'color' => $color,
            'website' => $website,
            'admins' => $input['admins'] ?? [],
            'editors' => $input['editors'] ?? [],
            'vehicles' => []
        ];
        
        $result = $areaManager->create($areaData);
        
        if ($result['success']) {
            jsonResponse([
                'success' => true,
                'message' => 'Área creada exitosamente',
                'area' => $result['area']
            ]);
        } else {
            jsonResponse(['success' => false, 'message' => $result['message']], 400);
        }
        break;
    
    // ==========================================
    // ACTUALIZAR ÁREA (solo Owner)
    // ==========================================
    case 'update':
        Middleware::apiRequireRole('owner');
        
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $areaId = $input['id'] ?? '';
        if (empty($areaId)) {
            jsonResponse(['success' => false, 'message' => 'ID de área requerido'], 400);
        }
        
        $area = $areaManager->getById($areaId);
        if (!$area) {
            jsonResponse(['success' => false, 'message' => 'Área no encontrada'], 404);
        }
        
        // Validar nombre si se proporciona
        if (isset($input['name'])) {
            $name = trim($input['name']);
            if (empty($name)) {
                jsonResponse(['success' => false, 'message' => 'El nombre del área es requerido'], 400);
            }
            if (strlen($name) < 2 || strlen($name) > 100) {
                jsonResponse(['success' => false, 'message' => 'El nombre debe tener entre 2 y 100 caracteres'], 400);
            }
        }
        
        // Validar color si se proporciona
        if (isset($input['color'])) {
            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $input['color'])) {
                jsonResponse(['success' => false, 'message' => 'Color hexadecimal inválido'], 400);
            }
        }
        
        // Validar website si se proporciona
        if (isset($input['website']) && !empty($input['website'])) {
            if (!filter_var($input['website'], FILTER_VALIDATE_URL)) {
                jsonResponse(['success' => false, 'message' => 'URL del sitio web inválida'], 400);
            }
        }
        
        // Preparar datos de actualización
        $updateData = [];
        $allowedFields = ['name', 'description', 'color', 'website', 'admins', 'editors', 'active'];
        
        foreach ($allowedFields as $field) {
            if (isset($input[$field])) {
                $updateData[$field] = is_string($input[$field]) ? trim($input[$field]) : $input[$field];
            }
        }
        
        if (empty($updateData)) {
            jsonResponse(['success' => false, 'message' => 'No hay datos para actualizar'], 400);
        }
        
        $result = $areaManager->update($areaId, $updateData);
        
        if ($result['success']) {
            $updatedArea = $areaManager->getById($areaId);
            jsonResponse([
                'success' => true,
                'message' => 'Área actualizada exitosamente',
                'area' => $updatedArea
            ]);
        } else {
            jsonResponse(['success' => false, 'message' => $result['message']], 400);
        }
        break;
    
    // ==========================================
    // ACTUALIZAR SOLO USUARIOS DEL ÁREA (solo Owner)
    // ==========================================
    case 'update_users':
        Middleware::apiRequireRole('owner');
        
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $areaId = $input['id'] ?? '';
        if (empty($areaId)) {
            jsonResponse(['success' => false, 'message' => 'ID de área requerido'], 400);
        }
        
        $area = $areaManager->getById($areaId);
        if (!$area) {
            jsonResponse(['success' => false, 'message' => 'Área no encontrada'], 404);
        }
        
        // Validar que admins y editors sean arrays
        $admins = $input['admins'] ?? [];
        $editors = $input['editors'] ?? [];
        
        if (!is_array($admins)) $admins = [];
        if (!is_array($editors)) $editors = [];
        
        // Asegurar que un usuario no esté en ambos arrays
        $editors = array_filter($editors, fn($e) => !in_array($e, $admins));
        
        // Actualizar solo usuarios
        $result = $areaManager->update($areaId, [
            'admins' => array_values($admins),
            'editors' => array_values($editors)
        ]);
        
        if ($result['success']) {
            $updatedArea = $areaManager->getById($areaId);
            jsonResponse([
                'success' => true,
                'message' => 'Usuarios del área actualizados exitosamente',
                'area' => $updatedArea
            ]);
        } else {
            jsonResponse(['success' => false, 'message' => $result['message']], 400);
        }
        break;
    
    // ==========================================
    // ELIMINAR ÁREA (solo Owner)
    // ==========================================
    case 'delete':
        Middleware::apiRequireRole('owner');
        
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $areaId = $input['id'] ?? '';
        if (empty($areaId)) {
            jsonResponse(['success' => false, 'message' => 'ID de área requerido'], 400);
        }
        
        $area = $areaManager->getById($areaId);
        if (!$area) {
            jsonResponse(['success' => false, 'message' => 'Área no encontrada'], 404);
        }
        
        // Usar hard delete o soft delete según parámetro
        $permanent = isset($input['permanent']) && $input['permanent'] === true;
        
        if ($permanent) {
            // Eliminar logo si existe
            if (!empty($area['logo']) && file_exists(ROOT_PATH . '/' . $area['logo'])) {
                @unlink(ROOT_PATH . '/' . $area['logo']);
            }
            $result = $areaManager->hardDelete($areaId);
        } else {
            $result = $areaManager->delete($areaId);
        }
        
        if ($result['success']) {
            jsonResponse([
                'success' => true,
                'message' => $result['message']
            ]);
        } else {
            jsonResponse(['success' => false, 'message' => $result['message']], 400);
        }
        break;
    
    // ==========================================
    // SUBIR LOGO (solo Owner)
    // ==========================================
    case 'upload_logo':
        Middleware::apiRequireRole('owner');
        
        // Validar CSRF
        $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $areaId = $_POST['id'] ?? '';
        if (empty($areaId)) {
            jsonResponse(['success' => false, 'message' => 'ID de área requerido'], 400);
        }
        
        $area = $areaManager->getById($areaId);
        if (!$area) {
            jsonResponse(['success' => false, 'message' => 'Área no encontrada'], 404);
        }
        
        // Verificar que se subió un archivo
        if (!isset($_FILES['logo']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE => 'El archivo excede el tamaño máximo permitido por el servidor',
                UPLOAD_ERR_FORM_SIZE => 'El archivo excede el tamaño máximo permitido',
                UPLOAD_ERR_PARTIAL => 'El archivo se subió parcialmente',
                UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo',
                UPLOAD_ERR_NO_TMP_DIR => 'Error del servidor: falta carpeta temporal',
                UPLOAD_ERR_CANT_WRITE => 'Error del servidor: no se puede escribir',
                UPLOAD_ERR_EXTENSION => 'Una extensión de PHP detuvo la subida'
            ];
            $error = $uploadErrors[$_FILES['logo']['error'] ?? 0] ?? 'Error desconocido al subir archivo';
            jsonResponse(['success' => false, 'message' => $error], 400);
        }
        
        // Validar tipo de archivo
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
        $fileType = mime_content_type($_FILES['logo']['tmp_name']);
        
        if (!in_array($fileType, $allowedTypes)) {
            jsonResponse(['success' => false, 'message' => 'Tipo de archivo no permitido. Usa JPG, PNG, GIF, WebP o SVG'], 400);
        }
        
        // Validar tamaño (máx 2MB)
        $maxSize = 2 * 1024 * 1024;
        if ($_FILES['logo']['size'] > $maxSize) {
            jsonResponse(['success' => false, 'message' => 'El archivo no debe superar 2MB'], 400);
        }
        
        // Crear directorio si no existe
        $uploadDir = ROOT_PATH . '/uploads/areas/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Eliminar logo anterior si existe
        if (!empty($area['logo']) && file_exists(ROOT_PATH . '/' . $area['logo'])) {
            @unlink(ROOT_PATH . '/' . $area['logo']);
        }
        
        // Generar nombre de archivo
        $extension = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        if ($fileType === 'image/svg+xml' && $extension !== 'svg') {
            $extension = 'svg';
        }
        $filename = $areaId . '.' . $extension;
        $destination = $uploadDir . $filename;
        $relativePath = 'uploads/areas/' . $filename;
        
        // Mover archivo
        if (move_uploaded_file($_FILES['logo']['tmp_name'], $destination)) {
            // Actualizar área con la ruta del logo
            $result = $areaManager->update($areaId, ['logo' => $relativePath]);
            
            if ($result['success']) {
                jsonResponse([
                    'success' => true,
                    'message' => 'Logo subido exitosamente',
                    'logo' => $relativePath,
                    'logo_url' => BASE_URL . '/' . $relativePath
                ]);
            } else {
                // Si falla la actualización, eliminar el archivo
                @unlink($destination);
                jsonResponse(['success' => false, 'message' => 'Error al actualizar el área'], 500);
            }
        } else {
            jsonResponse(['success' => false, 'message' => 'Error al guardar el archivo'], 500);
        }
        break;
    
    // ==========================================
    // REMOVER LOGO (solo Owner)
    // ==========================================
    case 'remove_logo':
        Middleware::apiRequireRole('owner');
        
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $areaId = $input['id'] ?? '';
        if (empty($areaId)) {
            jsonResponse(['success' => false, 'message' => 'ID de área requerido'], 400);
        }
        
        $area = $areaManager->getById($areaId);
        if (!$area) {
            jsonResponse(['success' => false, 'message' => 'Área no encontrada'], 404);
        }
        
        // Eliminar archivo si existe
        if (!empty($area['logo']) && file_exists(ROOT_PATH . '/' . $area['logo'])) {
            @unlink(ROOT_PATH . '/' . $area['logo']);
        }
        
        // Actualizar área
        $result = $areaManager->update($areaId, ['logo' => null]);
        
        if ($result['success']) {
            jsonResponse([
                'success' => true,
                'message' => 'Logo eliminado exitosamente'
            ]);
        } else {
            jsonResponse(['success' => false, 'message' => 'Error al actualizar el área'], 500);
        }
        break;
    
    // ==========================================
    // ESTADÍSTICAS DEL ÁREA
    // ==========================================
    case 'stats':
        $areaId = $_GET['id'] ?? $input['id'] ?? '';
        
        if (empty($areaId)) {
            jsonResponse(['success' => false, 'message' => 'ID de área requerido'], 400);
        }
        
        // Verificar acceso
        if (!Middleware::isOwner() && !Middleware::requireAreaAccess($areaId)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta área'], 403);
        }
        
        $area = $areaManager->getById($areaId);
        if (!$area) {
            jsonResponse(['success' => false, 'message' => 'Área no encontrada'], 404);
        }
        
        $stats = $areaManager->getAreaStats($areaId);
        
        jsonResponse([
            'success' => true,
            'area_id' => $areaId,
            'area_name' => $area['name'],
            'stats' => $stats
        ]);
        break;
    
    // ==========================================
    // OBTENER USUARIOS DISPONIBLES PARA ASIGNAR
    // ==========================================
    case 'available_users':
        Middleware::apiRequireRole('owner');
        
        $authManager = new AuthManager();
        $users = $authManager->getAll();
        
        // Filtrar solo usuarios activos que no sean owner
        $availableUsers = array_filter($users, function($user) {
            return ($user['active'] ?? true) && ($user['role'] ?? '') !== 'owner';
        });
        
        // Simplificar datos
        $userList = array_map(function($user) {
            return [
                'id' => $user['id'],
                'username' => $user['username'],
                'full_name' => $user['full_name'] ?? $user['username'],
                'email' => $user['email'],
                'role' => $user['role'] ?? 'editor'
            ];
        }, $availableUsers);
        
        jsonResponse([
            'success' => true,
            'users' => array_values($userList)
        ]);
        break;
    
    // ==========================================
    // ACCIÓN NO VÁLIDA
    // ==========================================
    default:
        jsonResponse([
            'success' => false, 
            'message' => 'Acción no válida',
            'available_actions' => ['list', 'get', 'create', 'update', 'delete', 'upload_logo', 'remove_logo', 'stats', 'available_users']
        ], 400);
}
