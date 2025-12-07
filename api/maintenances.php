<?php
/**
 * api/maintenances.php - API REST para Gestión de Mantenimientos
 * 
 * Endpoints disponibles:
 * - GET  ?action=list          → Lista mantenimientos según permisos
 * - GET  ?action=get&id=xxx    → Obtener mantenimiento específico
 * - GET  ?action=stats         → Estadísticas de mantenimientos
 * - POST action=create         → Crear nuevo mantenimiento
 * - POST action=update         → Actualizar mantenimiento
 * - POST action=start          → Iniciar mantenimiento (cambiar a in_progress)
 * - POST action=complete       → Completar mantenimiento
 * - POST action=cancel         → Cancelar mantenimiento
 * - POST action=delete         → Eliminar mantenimiento (soft delete)
 * - POST action=upload_attachment   → Subir archivo adjunto
 * - POST action=remove_attachment   → Eliminar archivo adjunto
 */

// Desactivar display_errors para API
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

// Capturar errores PHP
set_error_handler(function($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {

require_once __DIR__ . '/../config.php';

// Headers para API JSON
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Solo métodos GET y POST
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'])) {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

// Verificar autenticación
Middleware::apiRequireAuth();

// Clase para validación de archivos adjuntos
class AttachmentValidator {
    const ALLOWED_TYPES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    ];
    
    const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx'];
    const MAX_SIZE = 5 * 1024 * 1024; // 5 MB
    const MAX_FILES = 10;
    
    public static function validate(array $file): array {
        // Verificar errores de subida
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errorMessages = [
                UPLOAD_ERR_INI_SIZE => 'El archivo excede el tamaño máximo permitido por el servidor',
                UPLOAD_ERR_FORM_SIZE => 'El archivo excede el tamaño máximo permitido',
                UPLOAD_ERR_PARTIAL => 'El archivo se subió parcialmente',
                UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo',
                UPLOAD_ERR_NO_TMP_DIR => 'Error de configuración del servidor',
                UPLOAD_ERR_CANT_WRITE => 'Error al escribir el archivo',
                UPLOAD_ERR_EXTENSION => 'Extensión bloqueada por el servidor'
            ];
            return ['success' => false, 'message' => $errorMessages[$file['error']] ?? 'Error al subir archivo'];
        }
        
        // Verificar tamaño
        if ($file['size'] > self::MAX_SIZE) {
            return ['success' => false, 'message' => 'El archivo excede el tamaño máximo (5 MB)'];
        }
        
        // Verificar extensión
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS)) {
            return ['success' => false, 'message' => 'Tipo de archivo no permitido. Permitidos: ' . implode(', ', self::ALLOWED_EXTENSIONS)];
        }
        
        // Verificar MIME type real
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);
        if (!in_array($mimeType, self::ALLOWED_TYPES)) {
            return ['success' => false, 'message' => 'El contenido del archivo no coincide con su extensión'];
        }
        
        return ['success' => true, 'mime_type' => $mimeType, 'extension' => $ext];
    }
}

// Instancias necesarias
$maintenanceManager = new MaintenanceManager();
$vehicleManager = new VehicleManager();
$areaManager = new AreaManager();
$authManager = new AuthManager();

// Obtener acción
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Para POST, leer body JSON
$input = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    
    // Para upload de archivos (multipart/form-data)
    if (strpos($contentType, 'multipart/form-data') !== false) {
        $input = $_POST;
    } else {
        // JSON body
        $rawBody = file_get_contents('php://input');
        $input = json_decode($rawBody, true) ?? [];
        
        if (empty($input)) {
            $input = $_POST;
        }
    }
    
    $action = $input['action'] ?? $action;
}

// Contexto del usuario
$isOwner = Middleware::isOwner();
$userId = $_SESSION['user_id'] ?? '';
$userRole = Middleware::getUserRole();
$selectedAreaId = $_SESSION['selected_area_id'] ?? null;
$selectedVehicleId = $_SESSION['selected_vehicle_id'] ?? null;

// IDs de vehículos accesibles
$accessibleVehicleIds = Middleware::getUserVehicleIds();

// Función helper: verificar si puede gestionar mantenimientos
function canManageMaintenances(): bool {
    global $userRole, $isOwner;
    return $isOwner || in_array($userRole, ['primary_admin', 'admin']);
}

// Función helper: verificar si puede editar un mantenimiento específico
function canEditMaintenance(array $maintenance): bool {
    global $isOwner, $userRole, $userId, $accessibleVehicleIds;
    
    if ($isOwner) return true;
    
    // Verificar que tiene acceso al vehículo
    if (!in_array($maintenance['vehicle_id'] ?? '', $accessibleVehicleIds)) {
        return false;
    }
    
    // Admin+ puede editar cualquier mantenimiento de su área
    if (in_array($userRole, ['primary_admin', 'admin'])) {
        return true;
    }
    
    // Editor solo puede editar los que creó (si está habilitado)
    return ($maintenance['created_by'] ?? '') === $userId;
}

// Switch de acciones
switch ($action) {
    
    // ==========================================
    // LISTAR MANTENIMIENTOS
    // ==========================================
    case 'list':
        // Filtros opcionales desde query params
        $filters = [
            'vehicle_ids' => $accessibleVehicleIds,
            'type' => $_GET['type'] ?? null,
            'status' => $_GET['status'] ?? null,
            'priority' => $_GET['priority'] ?? null,
            'date_from' => $_GET['date_from'] ?? null,
            'date_to' => $_GET['date_to'] ?? null,
            'search' => $_GET['search'] ?? null
        ];
        
        // Filtrar por vehículo seleccionado
        if ($selectedVehicleId && in_array($selectedVehicleId, $accessibleVehicleIds)) {
            $filters['vehicle_id'] = $selectedVehicleId;
            unset($filters['vehicle_ids']);
        } elseif ($selectedAreaId) {
            // Filtrar por área
            $areaVehicles = $areaManager->getVehicleIds($selectedAreaId);
            $filters['vehicle_ids'] = array_intersect($areaVehicles, $accessibleVehicleIds);
        }
        
        // Limpiar filtros vacíos
        $filters = array_filter($filters, fn($v) => !empty($v) || $v === '0');
        
        $maintenances = $maintenanceManager->search($filters);
        
        // Enriquecer datos
        $types = MaintenanceManager::getMaintenanceTypes();
        $statuses = MaintenanceManager::getMaintenanceStatuses();
        $priorities = MaintenanceManager::getMaintenancePriorities();
        
        $enrichedMaintenances = [];
        
        foreach ($maintenances as $mnt) {
            $vehicle = $vehicleManager->getById($mnt['vehicle_id']);
            $area = $areaManager->getById($mnt['area_id']);
            $creator = $authManager->getUserById($mnt['created_by'] ?? '');
            
            // Datos del vehículo
            $mnt['vehicle_plate'] = $vehicle['plate'] ?? 'N/A';
            $mnt['vehicle_brand'] = $vehicle['brand'] ?? '';
            $mnt['vehicle_model'] = $vehicle['model'] ?? '';
            $mnt['vehicle_info'] = ($vehicle['brand'] ?? '') . ' ' . ($vehicle['model'] ?? '') . ' (' . ($vehicle['plate'] ?? '') . ')';
            
            // Datos del área
            $mnt['area_name'] = $area['name'] ?? 'N/A';
            $mnt['area_color'] = $area['color'] ?? '#6c757d';
            
            // Datos del creador
            $mnt['created_by_name'] = $creator['full_name'] ?? $creator['username'] ?? 'Sistema';
            
            // Etiquetas de tipo
            $type = $mnt['type'] ?? 'preventive';
            $mnt['type_label'] = $types[$type]['label'] ?? $type;
            $mnt['type_color'] = $types[$type]['color'] ?? 'secondary';
            $mnt['type_icon'] = $types[$type]['icon'] ?? 'question-circle';
            
            // Etiquetas de estado
            $status = $mnt['status'] ?? 'scheduled';
            $mnt['status_label'] = $statuses[$status]['label'] ?? $status;
            $mnt['status_color'] = $statuses[$status]['color'] ?? 'secondary';
            $mnt['status_icon'] = $statuses[$status]['icon'] ?? 'question-circle';
            
            // Etiquetas de prioridad
            $priority = $mnt['priority'] ?? 'medium';
            $mnt['priority_label'] = $priorities[$priority]['label'] ?? $priority;
            $mnt['priority_color'] = $priorities[$priority]['color'] ?? 'secondary';
            $mnt['priority_icon'] = $priorities[$priority]['icon'] ?? 'dash';
            
            // Verificar si está vencido
            $mnt['is_overdue'] = ($status === 'scheduled' && ($mnt['scheduled_date'] ?? '') < date('Y-m-d'));
            
            // Permisos de edición
            $mnt['can_edit'] = canEditMaintenance($mnt);
            
            $enrichedMaintenances[] = $mnt;
        }
        
        jsonResponse([
            'success' => true,
            'maintenances' => $enrichedMaintenances,
            'count' => count($enrichedMaintenances)
        ]);
        break;
    
    // ==========================================
    // OBTENER MANTENIMIENTO ESPECÍFICO
    // ==========================================
    case 'get':
        $maintenanceId = $_GET['id'] ?? $input['id'] ?? '';
        
        if (empty($maintenanceId)) {
            jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
        }
        
        $maintenance = $maintenanceManager->getById($maintenanceId);
        
        if (!$maintenance) {
            jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
        }
        
        // Verificar acceso
        if (!in_array($maintenance['vehicle_id'], $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este mantenimiento'], 403);
        }
        
        // Enriquecer datos
        $vehicle = $vehicleManager->getById($maintenance['vehicle_id']);
        $area = $areaManager->getById($maintenance['area_id']);
        $creator = $authManager->getUserById($maintenance['created_by'] ?? '');
        
        $types = MaintenanceManager::getMaintenanceTypes();
        $statuses = MaintenanceManager::getMaintenanceStatuses();
        $priorities = MaintenanceManager::getMaintenancePriorities();
        
        $maintenance['vehicle'] = $vehicle;
        $maintenance['area'] = $area;
        $maintenance['created_by_user'] = $creator ? [
            'id' => $creator['id'],
            'username' => $creator['username'],
            'full_name' => $creator['full_name'] ?? ''
        ] : null;
        
        $type = $maintenance['type'] ?? 'preventive';
        $maintenance['type_label'] = $types[$type]['label'] ?? $type;
        $maintenance['type_color'] = $types[$type]['color'] ?? 'secondary';
        
        $status = $maintenance['status'] ?? 'scheduled';
        $maintenance['status_label'] = $statuses[$status]['label'] ?? $status;
        $maintenance['status_color'] = $statuses[$status]['color'] ?? 'secondary';
        
        $priority = $maintenance['priority'] ?? 'medium';
        $maintenance['priority_label'] = $priorities[$priority]['label'] ?? $priority;
        $maintenance['priority_color'] = $priorities[$priority]['color'] ?? 'secondary';
        
        $maintenance['can_edit'] = canEditMaintenance($maintenance);
        $maintenance['is_overdue'] = ($status === 'scheduled' && ($maintenance['scheduled_date'] ?? '') < date('Y-m-d'));
        
        jsonResponse([
            'success' => true,
            'maintenance' => $maintenance
        ]);
        break;
    
    // ==========================================
    // ESTADÍSTICAS
    // ==========================================
    case 'stats':
        $stats = $maintenanceManager->getStats($accessibleVehicleIds, $selectedAreaId);
        
        jsonResponse([
            'success' => true,
            'stats' => $stats
        ]);
        break;
    
    // ==========================================
    // OBTENER ÚLTIMO ODÓMETRO DE VEHÍCULO
    // ==========================================
    case 'get_odometer':
        $vehicleId = $_GET['vehicle_id'] ?? $input['vehicle_id'] ?? '';
        
        if (empty($vehicleId)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        // Verificar acceso al vehículo
        if (!in_array($vehicleId, $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este vehículo'], 403);
        }
        
        $odometerInfo = $maintenanceManager->getLastOdometerForVehicle($vehicleId);
        
        jsonResponse([
            'success' => true,
            'data' => $odometerInfo
        ]);
        break;
    
    // ==========================================
    // CREAR MANTENIMIENTO
    // ==========================================
    case 'create':
        // Verificar CSRF
        if (!isset($input['csrf_token']) || !validateCsrfToken($input['csrf_token'])) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        // Verificar permisos
        if (!canManageMaintenances()) {
            // Verificar si es editor con permiso especial
            $settings = new JsonHandler();
            $settingsData = $settings->read('settings') ?: [];
            $allowEditorMaintenance = $settingsData['allow_editor_maintenance'] ?? false;
            
            if ($userRole !== 'editor' || !$allowEditorMaintenance) {
                jsonResponse(['success' => false, 'message' => 'No tienes permiso para crear mantenimientos'], 403);
            }
        }
        
        // Verificar acceso al vehículo
        $vehicleId = $input['vehicle_id'] ?? '';
        if (!in_array($vehicleId, $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este vehículo'], 403);
        }
        
        // Crear mantenimiento
        $result = $maintenanceManager->create([
            'vehicle_id' => $vehicleId,
            'type' => $input['type'] ?? 'preventive',
            'description' => $input['description'] ?? '',
            'scheduled_date' => $input['scheduled_date'] ?? '',
            'priority' => $input['priority'] ?? 'medium',
            'estimated_duration' => $input['estimated_duration'] ?? null,
            'estimated_cost' => $input['estimated_cost'] ?? 0,
            'provider' => $input['provider'] ?? '',
            'contact' => $input['contact'] ?? '',
            'notes' => $input['notes'] ?? '',
            'status' => $input['start_immediately'] ?? false ? 'in_progress' : 'scheduled'
        ]);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // ==========================================
    // ACTUALIZAR MANTENIMIENTO
    // ==========================================
    case 'update':
        // Verificar CSRF
        if (!isset($input['csrf_token']) || !validateCsrfToken($input['csrf_token'])) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $maintenanceId = $input['id'] ?? '';
        
        if (empty($maintenanceId)) {
            jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
        }
        
        $maintenance = $maintenanceManager->getById($maintenanceId);
        
        if (!$maintenance) {
            jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
        }
        
        // Verificar permisos
        if (!canEditMaintenance($maintenance)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para editar este mantenimiento'], 403);
        }
        
        // Solo permitir editar si está programado o en progreso
        if (!in_array($maintenance['status'], ['scheduled', 'in_progress'])) {
            jsonResponse(['success' => false, 'message' => 'No se puede editar un mantenimiento ' . $maintenance['status']], 400);
        }
        
        // Preparar datos de actualización
        $updateData = [];
        
        if (isset($input['type'])) $updateData['type'] = $input['type'];
        if (isset($input['description'])) $updateData['description'] = $input['description'];
        if (isset($input['scheduled_date'])) $updateData['scheduled_date'] = $input['scheduled_date'];
        if (isset($input['priority'])) $updateData['priority'] = $input['priority'];
        if (isset($input['estimated_duration'])) $updateData['estimated_duration'] = $input['estimated_duration'];
        if (isset($input['estimated_cost'])) $updateData['estimated_cost'] = $input['estimated_cost'];
        if (isset($input['provider'])) $updateData['provider'] = $input['provider'];
        if (isset($input['contact'])) $updateData['contact'] = $input['contact'];
        if (isset($input['notes'])) $updateData['notes'] = $input['notes'];
        
        $result = $maintenanceManager->update($maintenanceId, $updateData);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // ==========================================
    // INICIAR MANTENIMIENTO
    // ==========================================
    case 'start':
        // Verificar CSRF
        if (!isset($input['csrf_token']) || !validateCsrfToken($input['csrf_token'])) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $maintenanceId = $input['id'] ?? '';
        
        if (empty($maintenanceId)) {
            jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
        }
        
        $maintenance = $maintenanceManager->getById($maintenanceId);
        
        if (!$maintenance) {
            jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
        }
        
        // Verificar permisos
        if (!canEditMaintenance($maintenance)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para iniciar este mantenimiento'], 403);
        }
        
        $result = $maintenanceManager->start($maintenanceId);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // ==========================================
    // COMPLETAR MANTENIMIENTO
    // ==========================================
    case 'complete':
        // Verificar CSRF
        if (!isset($input['csrf_token']) || !validateCsrfToken($input['csrf_token'])) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $maintenanceId = $input['id'] ?? '';
        
        if (empty($maintenanceId)) {
            jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
        }
        
        $maintenance = $maintenanceManager->getById($maintenanceId);
        
        if (!$maintenance) {
            jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
        }
        
        // Verificar permisos
        if (!canEditMaintenance($maintenance)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para completar este mantenimiento'], 403);
        }
        
        $result = $maintenanceManager->complete($maintenanceId, [
            'actual_cost' => $input['actual_cost'] ?? null,
            'odometer_end' => $input['odometer_end'] ?? null,
            'completion_notes' => $input['completion_notes'] ?? ''
        ]);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // ==========================================
    // CANCELAR MANTENIMIENTO
    // ==========================================
    case 'cancel':
        // Verificar CSRF
        if (!isset($input['csrf_token']) || !validateCsrfToken($input['csrf_token'])) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        // Solo Admin+ puede cancelar
        if (!canManageMaintenances()) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para cancelar mantenimientos'], 403);
        }
        
        $maintenanceId = $input['id'] ?? '';
        
        if (empty($maintenanceId)) {
            jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
        }
        
        $maintenance = $maintenanceManager->getById($maintenanceId);
        
        if (!$maintenance) {
            jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
        }
        
        // Verificar acceso
        if (!in_array($maintenance['vehicle_id'], $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este mantenimiento'], 403);
        }
        
        $reason = $input['reason'] ?? '';
        $result = $maintenanceManager->cancel($maintenanceId, $reason);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // ==========================================
    // ELIMINAR MANTENIMIENTO
    // ==========================================
    case 'delete':
        // Verificar CSRF
        if (!isset($input['csrf_token']) || !validateCsrfToken($input['csrf_token'])) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        // Solo Admin+ puede eliminar
        if (!canManageMaintenances()) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para eliminar mantenimientos'], 403);
        }
        
        $maintenanceId = $input['id'] ?? '';
        
        if (empty($maintenanceId)) {
            jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
        }
        
        $maintenance = $maintenanceManager->getById($maintenanceId);
        
        if (!$maintenance) {
            jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
        }
        
        // Verificar acceso
        if (!in_array($maintenance['vehicle_id'], $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este mantenimiento'], 403);
        }
        
        $result = $maintenanceManager->delete($maintenanceId);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // ==========================================
    // SUBIR ARCHIVO ADJUNTO
    // ==========================================
    case 'upload_attachment':
        // Verificar CSRF
        if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $maintenanceId = $_POST['maintenance_id'] ?? '';
        
        if (empty($maintenanceId)) {
            jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
        }
        
        $maintenance = $maintenanceManager->getById($maintenanceId);
        
        if (!$maintenance) {
            jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
        }
        
        // Verificar permisos
        if (!canEditMaintenance($maintenance)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para agregar adjuntos'], 403);
        }
        
        // Verificar límite de archivos
        $currentAttachments = $maintenance['attachments'] ?? [];
        if (count($currentAttachments) >= AttachmentValidator::MAX_FILES) {
            jsonResponse(['success' => false, 'message' => 'Límite de archivos alcanzado (máx. ' . AttachmentValidator::MAX_FILES . ')'], 400);
        }
        
        // Verificar que se recibió archivo
        if (!isset($_FILES['attachment']) || $_FILES['attachment']['error'] === UPLOAD_ERR_NO_FILE) {
            jsonResponse(['success' => false, 'message' => 'No se recibió archivo'], 400);
        }
        
        // Validar archivo
        $validation = AttachmentValidator::validate($_FILES['attachment']);
        if (!$validation['success']) {
            jsonResponse($validation, 400);
        }
        
        // Crear directorio si no existe
        $uploadDir = ROOT_PATH . '/uploads/maintenances/';
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                jsonResponse(['success' => false, 'message' => 'Error al crear directorio de uploads'], 500);
            }
        }
        
        // Crear .htaccess para seguridad
        $htaccessPath = $uploadDir . '.htaccess';
        if (!file_exists($htaccessPath)) {
            file_put_contents($htaccessPath, "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5|pl|py|jsp|asp|htm|html|shtml|sh|cgi)$\">\nOrder allow,deny\nDeny from all\n</FilesMatch>");
        }
        
        // Generar nombre único
        $originalName = pathinfo($_FILES['attachment']['name'], PATHINFO_FILENAME);
        $originalName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $originalName);
        $originalName = substr($originalName, 0, 50); // Limitar longitud
        $timestamp = time();
        $newFilename = "{$maintenanceId}_{$timestamp}_{$originalName}.{$validation['extension']}";
        $uploadPath = $uploadDir . $newFilename;
        
        // Mover archivo
        if (!move_uploaded_file($_FILES['attachment']['tmp_name'], $uploadPath)) {
            jsonResponse(['success' => false, 'message' => 'Error al guardar el archivo'], 500);
        }
        
        // Registrar en el mantenimiento
        $attachmentData = [
            'path' => 'uploads/maintenances/' . $newFilename,
            'original_name' => $_FILES['attachment']['name'],
            'type' => $validation['mime_type'],
            'size' => $_FILES['attachment']['size'],
            'uploaded_by' => $userId,
            'uploaded_at' => date('c')
        ];
        
        $result = $maintenanceManager->addAttachment($maintenanceId, $attachmentData);
        
        if ($result['success']) {
            $result['attachment'] = $attachmentData;
        }
        
        jsonResponse($result, $result['success'] ? 200 : 500);
        break;
    
    // ==========================================
    // ELIMINAR ARCHIVO ADJUNTO
    // ==========================================
    case 'remove_attachment':
        // Verificar CSRF
        if (!isset($input['csrf_token']) || !validateCsrfToken($input['csrf_token'])) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $maintenanceId = $input['maintenance_id'] ?? '';
        $attachmentPath = $input['attachment_path'] ?? '';
        
        if (empty($maintenanceId) || empty($attachmentPath)) {
            jsonResponse(['success' => false, 'message' => 'Datos incompletos'], 400);
        }
        
        $maintenance = $maintenanceManager->getById($maintenanceId);
        
        if (!$maintenance) {
            jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
        }
        
        // Solo Owner/Primary Admin/Admin pueden eliminar adjuntos
        if (!canManageMaintenances()) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para eliminar adjuntos'], 403);
        }
        
        // Verificar que el adjunto existe
        $attachments = $maintenance['attachments'] ?? [];
        $found = false;
        
        foreach ($attachments as $att) {
            $path = is_array($att) ? ($att['path'] ?? '') : $att;
            if ($path === $attachmentPath) {
                $found = true;
                break;
            }
        }
        
        if (!$found) {
            jsonResponse(['success' => false, 'message' => 'Adjunto no encontrado'], 404);
        }
        
        // Eliminar archivo físico
        $fullPath = ROOT_PATH . '/' . $attachmentPath;
        if (file_exists($fullPath)) {
            unlink($fullPath);
        }
        
        // Eliminar referencia
        $result = $maintenanceManager->removeAttachment($maintenanceId, $attachmentPath);
        
        jsonResponse($result, $result['success'] ? 200 : 500);
        break;
    
    // ==========================================
    // ACCIÓN NO VÁLIDA
    // ==========================================
    default:
        jsonResponse(['success' => false, 'message' => 'Acción no válida'], 400);
}

} catch (Exception $e) {
    // Log del error
    error_log('API Maintenances Error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    
    jsonResponse([
        'success' => false, 
        'message' => 'Error interno del servidor',
        'debug' => DEBUG_MODE ? $e->getMessage() : null
    ], 500);
}
