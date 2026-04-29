<?php
/**
 * api/rentals.php - API REST para Gestión de Rentas/Salidas
 * 
 * Endpoints disponibles:
 * - GET  ?action=list          → Lista rentas según permisos
 * - GET  ?action=get&id=xxx    → Obtener renta específica
 * - GET  ?action=stats         → Estadísticas de rentas
 * - POST action=create         → Crear nueva salida
 * - POST action=update         → Actualizar renta en progreso
 * - POST action=checkin        → Registrar retorno de vehículo
 * - POST action=cancel         → Cancelar renta activa
 * - POST action=delete         → Eliminar renta (soft delete)
 */

// Para APIs, SIEMPRE desactivar display_errors para evitar HTML en respuestas JSON
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

// Capturar errores PHP y convertirlos a JSON
set_error_handler(function($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {

require_once __DIR__ . '/../config.php';

// Headers para API JSON
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Solo permitir métodos GET y POST
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'])) {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

// Verificar autenticación
Middleware::apiRequireAuth();

class RentalAttachmentValidator {
    public const ALLOWED_TYPES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    ];

    public const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx'];
    public const MAX_SIZE = 5 * 1024 * 1024;
    public const MAX_FILES = 10;

    public static function validate(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errorMessages = [
                UPLOAD_ERR_INI_SIZE => 'El archivo excede el tamaño máximo permitido por el servidor',
                UPLOAD_ERR_FORM_SIZE => 'El archivo excede el tamaño máximo permitido',
                UPLOAD_ERR_PARTIAL => 'El archivo se subió parcialmente',
                UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo',
                UPLOAD_ERR_NO_TMP_DIR => 'Error de configuración del servidor',
                UPLOAD_ERR_CANT_WRITE => 'Error al escribir el archivo',
                UPLOAD_ERR_EXTENSION => 'Extensión bloqueada por el servidor'
            ];
            return ['success' => false, 'message' => $errorMessages[$file['error'] ?? UPLOAD_ERR_NO_FILE] ?? 'Error al subir archivo'];
        }

        if (($file['size'] ?? 0) > self::MAX_SIZE) {
            return ['success' => false, 'message' => 'El archivo excede el tamaño máximo (5 MB)'];
        }

        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return ['success' => false, 'message' => 'Tipo de archivo no permitido. Permitidos: ' . implode(', ', self::ALLOWED_EXTENSIONS)];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);
        if (!in_array($mimeType, self::ALLOWED_TYPES, true)) {
            return ['success' => false, 'message' => 'El contenido del archivo no coincide con su extensión'];
        }

        return ['success' => true, 'mime_type' => $mimeType, 'extension' => $ext];
    }
}

// Nota: jsonResponse() ya está definida en config.php

// Instancias necesarias
$rentalManager = new RentalManager();
$vehicleManager = new VehicleManager();
$areaManager = new AreaManager();
$authManager = new AuthManager();

// Obtener acción
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Para POST, leer body JSON
$input = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawBody = file_get_contents('php://input');
    $input = json_decode($rawBody, true) ?? [];
    
    if (empty($input)) {
        $input = $_POST;
    }
    
    $action = $input['action'] ?? $action;
}

// Obtener contexto del usuario
$isOwner = Middleware::isOwner();
$userId = $_SESSION['user_id'] ?? '';
$selectedAreaId = $_SESSION['selected_area_id'] ?? null;
$selectedVehicleId = $_SESSION['selected_vehicle_id'] ?? null;

// Obtener IDs de vehículos accesibles
$accessibleVehicleIds = Middleware::getUserVehicleIds();

// Switch de acciones
switch ($action) {
    
    // ==========================================
    // LISTAR RENTAS
    // ==========================================
    case 'list':
        // Filtrar rentas según contexto
        if ($selectedVehicleId && in_array($selectedVehicleId, $accessibleVehicleIds)) {
            $rentals = $rentalManager->getByVehicle($selectedVehicleId);
        } elseif ($selectedAreaId) {
            $areaVehicles = $areaManager->getVehicleIds($selectedAreaId);
            $rentals = $rentalManager->getByVehicleIds($areaVehicles);
        } else {
            $rentals = $rentalManager->getByVehicleIds($accessibleVehicleIds);
        }
        
        // Enriquecer con datos de vehículo y área
        $statuses = RentalManager::getRentalStatuses();
        $enrichedRentals = [];
        
        foreach ($rentals as $rental) {
            $vehicle = $vehicleManager->getById($rental['vehicle_id']);
            $area = $areaManager->getById($rental['area_id']);
            $creator = $authManager->getUserById($rental['created_by'] ?? '');
            
            $rental['vehicle_plate'] = $vehicle['plate'] ?? 'N/A';
            $rental['vehicle_brand'] = $vehicle['brand'] ?? '';
            $rental['vehicle_model'] = $vehicle['model'] ?? '';
            $rental['vehicle_info'] = ($vehicle['brand'] ?? '') . ' ' . ($vehicle['model'] ?? '') . ' (' . ($vehicle['plate'] ?? '') . ')';
            $rental['area_name'] = $area['name'] ?? 'N/A';
            $rental['area_color'] = $area['color'] ?? '#6c757d';
            $rental['created_by_name'] = $creator['full_name'] ?? $creator['username'] ?? 'Sistema';
            
            // Información de estado
            $status = $rental['status'] ?? 'in_progress';
            $rental['status_label'] = $statuses[$status]['label'] ?? $status;
            $rental['status_color'] = $statuses[$status]['color'] ?? 'secondary';
            $rental['status_icon'] = $statuses[$status]['icon'] ?? 'question-circle';
            
            // Cálculos
            if ($rental['return_odometer'] && $rental['departure_odometer']) {
                $rental['km_traveled'] = $rental['return_odometer'] - $rental['departure_odometer'];
            } else {
                $rental['km_traveled'] = null;
            }
            
            $enrichedRentals[] = $rental;
        }
        
        jsonResponse([
            'success' => true,
            'rentals' => $enrichedRentals,
            'count' => count($enrichedRentals)
        ]);
        break;
    
    // ==========================================
    // OBTENER RENTA ESPECÍFICA
    // ==========================================
    case 'get':
        $rentalId = $_GET['id'] ?? $input['id'] ?? '';
        
        if (empty($rentalId)) {
            jsonResponse(['success' => false, 'message' => 'ID de renta requerido'], 400);
        }
        
        $rental = $rentalManager->getById($rentalId);
        
        if (!$rental) {
            jsonResponse(['success' => false, 'message' => 'Renta no encontrada'], 404);
        }
        
        // Verificar acceso al vehículo
        if (!in_array($rental['vehicle_id'], $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta renta'], 403);
        }
        
        // Enriquecer con datos adicionales
        $vehicle = $vehicleManager->getById($rental['vehicle_id']);
        $area = $areaManager->getById($rental['area_id']);
        $statuses = RentalManager::getRentalStatuses();
        $status = $rental['status'] ?? 'in_progress';
        
        $rental['vehicle_info'] = $vehicle;
        $rental['area_info'] = $area;
        $rental['status_label'] = $statuses[$status]['label'] ?? $status;
        $rental['status_color'] = $statuses[$status]['color'] ?? 'secondary';
        
        jsonResponse([
            'success' => true,
            'rental' => $rental
        ]);
        break;
    
    // ==========================================
    // ESTADÍSTICAS DE RENTAS
    // ==========================================
    case 'stats':
        $stats = $rentalManager->getStats($accessibleVehicleIds);
        
        jsonResponse([
            'success' => true,
            'stats' => $stats
        ]);
        break;
    
    // ==========================================
    // CREAR NUEVA SALIDA (checkout es alias de create para compatibilidad con driver-checkout.php)
    // ==========================================
    case 'checkout':
    case 'create':
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        // Validar campos requeridos
        $vehicleId = $input['vehicle_id'] ?? '';
        if (empty($vehicleId)) {
            jsonResponse(['success' => false, 'message' => 'Vehículo requerido'], 400);
        }
        
        // Verificar acceso al vehículo
        if (!in_array($vehicleId, $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este vehículo'], 403);
        }
        
        // Obtener vehículo para tomar su área
        $vehicle = $vehicleManager->getById($vehicleId);
        if (!$vehicle) {
            jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
        }
        
        // Determinar tipo de salida (normalizar legacy 'other' a 'errand')
        $tripType = $input['trip_type'] ?? 'rental';
        if ($tripType === 'other') {
            $tripType = 'errand';
        }
        
        // Preparar datos base (acepta múltiples nombres de campos para compatibilidad)
        $rentalData = [
            'vehicle_id' => $vehicleId,
            'area_id' => $vehicle['area_id'],
            'created_by' => $userId,
            'trip_type' => $tripType,
            'departure_datetime' => $input['departure_datetime'] ?? date('c'),
            'departure_odometer' => $input['departure_odometer'] ?? $vehicle['mileage'] ?? 0,
            'fuel_start' => $input['fuel_start'] ?? $input['departure_fuel'] ?? 'full',
            'vehicle_condition_start' => $input['vehicle_condition_start'] ?? $input['departure_condition'] ?? 'good',
            'notes' => $input['notes_checkout'] ?? $input['notes'] ?? ''
        ];
        
        // Agregar datos según tipo de salida
        if ($tripType === 'rental') {
            // Datos de cliente para rentas
            $rentalData['client'] = $input['client'] ?? [
                'name' => $input['client_name'] ?? '',
                'phone' => $input['client_phone'] ?? '',
                'email' => $input['client_email'] ?? '',
                'document' => $input['client_document'] ?? ''
            ];
            $rentalData['rate_per_km'] = $input['rate_per_km'] ?? 0;
            $rentalData['assigned_to'] = $rentalData['client']['name'] ?? '';
        } elseif ($tripType === 'maintenance') {
            // Datos de mantenimiento/reparación
            $rentalData['maintenance'] = $input['maintenance'] ?? [
                'subtype' => $input['maintenance_subtype'] ?? 'corrective',
                'priority' => $input['maintenance_priority'] ?? 'medium',
                'description' => $input['maintenance_description'] ?? '',
                'provider' => $input['maintenance_provider'] ?? '',
                'contact' => $input['maintenance_contact'] ?? '',
                'estimated_cost' => $input['maintenance_estimated_cost'] ?? 0,
                'next_service_interval_km_min' => $input['maintenance_next_service_interval_min_km'] ?? null,
                'next_service_interval_km_max' => $input['maintenance_next_service_interval_max_km'] ?? null
            ];
            $rentalData['internal'] = [
                'responsible' => $rentalData['maintenance']['provider'] ?? 'Taller',
                'destination' => $rentalData['maintenance']['provider'] ?? 'Taller/Servicio',
                'purpose' => 'Mantenimiento',
                'description' => $rentalData['maintenance']['description'] ?? ''
            ];
            $rentalData['assigned_to'] = $rentalData['maintenance']['provider'] ?? 'Taller';
        } else {
            // Datos internos para diligencias
            $rentalData['internal'] = $input['internal'] ?? [
                'responsible' => $input['responsible_name'] ?? $input['assigned_to'] ?? '',
                'destination' => $input['destination'] ?? '',
                'purpose' => $input['purpose'] ?? '',
                'description' => $input['trip_description'] ?? ''
            ];
            $rentalData['assigned_to'] = $rentalData['internal']['responsible'] ?? '';
        }
        
        $result = $rentalManager->create($rentalData);
        
        jsonResponse($result, $result['success'] ? 201 : 400);
        break;
    
    // ==========================================
    // ACTUALIZAR RENTA
    // ==========================================
    case 'update':
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $rentalId = $input['id'] ?? '';
        if (empty($rentalId)) {
            jsonResponse(['success' => false, 'message' => 'ID de renta requerido'], 400);
        }
        
        // Verificar que la renta existe y tiene acceso
        $rental = $rentalManager->getById($rentalId);
        if (!$rental) {
            jsonResponse(['success' => false, 'message' => 'Renta no encontrada'], 404);
        }
        
        if (!in_array($rental['vehicle_id'], $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta renta'], 403);
        }
        
        // Verificar permisos: Editor solo puede editar sus propias rentas en progreso
        $contextualRole = Middleware::getUserRoleInSelectedArea();
        if ($contextualRole === 'editor' && $rental['created_by'] !== $userId) {
            jsonResponse(['success' => false, 'message' => 'Solo puedes editar tus propias salidas'], 403);
        }
        // Editor tampoco puede editar salidas que ya no están en progreso
        if ($contextualRole === 'editor' && $rental['status'] !== 'in_progress') {
            jsonResponse(['success' => false, 'message' => 'No tienes permisos para editar salidas cerradas'], 403);
        }

        // Owner y Primary Admin pueden editar cualquier salida independiente del estado
        $bypassStatusCheck = $isOwner || $contextualRole === 'primary_admin';

        $result = $rentalManager->update($rentalId, $input, $bypassStatusCheck);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // ==========================================
    // REGISTRAR RETORNO (CHECK-IN)
    // ==========================================
    case 'checkin':
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        // Acepta id o rental_id para compatibilidad
        $rentalId = $input['id'] ?? $input['rental_id'] ?? '';
        if (empty($rentalId)) {
            jsonResponse(['success' => false, 'message' => 'ID de renta requerido'], 400);
        }
        
        // Verificar que la renta existe
        $rental = $rentalManager->getById($rentalId);
        if (!$rental) {
            jsonResponse(['success' => false, 'message' => 'Renta no encontrada'], 404);
        }
        
        if (!in_array($rental['vehicle_id'], $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta renta'], 403);
        }
        
        // Verificar permisos: Editor o Driver solo pueden cerrar sus propias rentas
        $contextualRole = Middleware::getUserRoleInSelectedArea();
        $isDriver = Middleware::isDriver();
        if (($contextualRole === 'editor' || $isDriver) && $rental['created_by'] !== $userId) {
            jsonResponse(['success' => false, 'message' => 'Solo puedes cerrar tus propias salidas'], 403);
        }
        
        // Preparar datos de check-in (acepta múltiples nombres para compatibilidad)
        $checkinData = [
            'return_datetime' => $input['return_datetime'] ?? date('c'),
            'return_odometer' => $input['return_odometer'] ?? null,
            'fuel_end' => $input['fuel_end'] ?? $input['return_fuel'] ?? null,
            'vehicle_condition_end' => $input['vehicle_condition_end'] ?? $input['return_condition'] ?? 'good',
            'return_notes' => $input['return_notes'] ?? '',
            'needs_maintenance' => $input['needs_maintenance'] ?? false
        ];
        
        // Datos de costos según tipo de salida
        $tripType = $rental['trip_type'] ?? $input['trip_type'] ?? 'rental';
        if ($tripType === 'other') {
            $tripType = 'errand';
        }
        
        if ($tripType === 'rental') {
            $checkinData['rate_per_km'] = $input['rate_per_km'] ?? $rental['financials']['rate_per_km'] ?? 0;
            $checkinData['additional_charges'] = $input['additional_charges'] ?? 0;
            $checkinData['additional_charges_desc'] = $input['additional_charges_desc'] ?? '';
            $checkinData['discounts'] = $input['discounts'] ?? 0;
            $checkinData['discounts_desc'] = $input['discounts_desc'] ?? '';
        } elseif ($tripType === 'maintenance') {
            $checkinData['actual_cost'] = $input['actual_cost'] ?? $input['maintenance_actual_cost'] ?? 0;
            $checkinData['completion_notes'] = $input['completion_notes'] ?? $input['maintenance_completion_notes'] ?? '';
            $checkinData['maintenance_next_service_interval_min_km'] = $input['maintenance_next_service_interval_min_km'] ?? null;
            $checkinData['maintenance_next_service_interval_max_km'] = $input['maintenance_next_service_interval_max_km'] ?? null;
        } else {
            // Gastos de vehículo para diligencias
            $checkinData['expenses'] = $input['expenses'] ?? [];
        }
        
        $result = $rentalManager->checkin($rentalId, $checkinData);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // ==========================================
    // CANCELAR RENTA
    // ==========================================
    case 'cancel':
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        $rentalId = $input['id'] ?? '';
        if (empty($rentalId)) {
            jsonResponse(['success' => false, 'message' => 'ID de renta requerido'], 400);
        }
        
        // Verificar que la renta existe
        $rental = $rentalManager->getById($rentalId);
        if (!$rental) {
            jsonResponse(['success' => false, 'message' => 'Renta no encontrada'], 404);
        }
        
        if (!in_array($rental['vehicle_id'], $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta renta'], 403);
        }
        
        // Solo Owner, Primary Admin o Admin pueden cancelar
        $contextualRole = Middleware::getUserRoleInSelectedArea();
        if (!$isOwner && !in_array($contextualRole, ['primary_admin', 'admin'])) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para cancelar rentas'], 403);
        }
        
        $reason = $input['reason'] ?? '';
        $result = $rentalManager->cancel($rentalId, $reason);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // ==========================================
    // ELIMINAR RENTA
    // ==========================================
    case 'delete':
        // Validar CSRF
        $csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }
        
        // Solo Owner o Primary Admin pueden eliminar
        $contextualRole = Middleware::getUserRoleInSelectedArea();
        if (!$isOwner && $contextualRole !== 'primary_admin') {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para eliminar rentas'], 403);
        }
        
        $rentalId = $input['id'] ?? '';
        if (empty($rentalId)) {
            jsonResponse(['success' => false, 'message' => 'ID de renta requerido'], 400);
        }
        
        // Verificar que la renta existe
        $rental = $rentalManager->getById($rentalId);
        if (!$rental) {
            jsonResponse(['success' => false, 'message' => 'Renta no encontrada'], 404);
        }
        
        if (!in_array($rental['vehicle_id'], $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta renta'], 403);
        }
        
        $result = $rentalManager->delete($rentalId);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;

    // ==========================================
    // SUBIR ADJUNTO A MANTENIMIENTO UNIFICADO
    // ==========================================
    case 'upload_maintenance_attachment':
        $csrfToken = $input['csrf_token'] ?? $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }

        $maintenanceId = $input['maintenance_id'] ?? $_POST['maintenance_id'] ?? '';
        if (empty($maintenanceId)) {
            jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
        }

        $rental = $rentalManager->getById($maintenanceId);
        if (!$rental || (($rental['trip_type'] ?? '') !== 'maintenance')) {
            jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
        }

        if (!in_array($rental['vehicle_id'], $accessibleVehicleIds, true)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este mantenimiento'], 403);
        }

        $contextualRole = Middleware::getUserRoleInSelectedArea();
        if (!$isOwner && !in_array($contextualRole, ['primary_admin', 'admin'], true)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para agregar adjuntos'], 403);
        }

        $currentAttachments = $rental['maintenance']['attachments'] ?? [];
        if (!is_array($currentAttachments)) {
            $currentAttachments = [];
        }
        if (count($currentAttachments) >= RentalAttachmentValidator::MAX_FILES) {
            jsonResponse(['success' => false, 'message' => 'Límite de archivos alcanzado (máx. ' . RentalAttachmentValidator::MAX_FILES . ')'], 400);
        }

        if (!isset($_FILES['attachment']) || ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            jsonResponse(['success' => false, 'message' => 'No se recibió archivo'], 400);
        }

        $validation = RentalAttachmentValidator::validate($_FILES['attachment']);
        if (!$validation['success']) {
            jsonResponse($validation, 400);
        }

        $uploadDir = ROOT_PATH . '/uploads/maintenances/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
            jsonResponse(['success' => false, 'message' => 'Error al crear directorio de uploads'], 500);
        }

        $htaccessPath = $uploadDir . '.htaccess';
        if (!file_exists($htaccessPath)) {
            file_put_contents($htaccessPath, "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5|pl|py|jsp|asp|htm|html|shtml|sh|cgi)$\">\nOrder allow,deny\nDeny from all\n</FilesMatch>");
        }

        $originalName = pathinfo($_FILES['attachment']['name'], PATHINFO_FILENAME);
        $originalName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $originalName);
        $originalName = substr($originalName, 0, 50);
        $timestamp = time();
        $newFilename = "{$maintenanceId}_{$timestamp}_{$originalName}.{$validation['extension']}";
        $uploadPath = $uploadDir . $newFilename;

        if (!move_uploaded_file($_FILES['attachment']['tmp_name'], $uploadPath)) {
            jsonResponse(['success' => false, 'message' => 'Error al guardar el archivo'], 500);
        }

        $attachmentData = [
            'path' => 'uploads/maintenances/' . $newFilename,
            'original_name' => $_FILES['attachment']['name'],
            'type' => $validation['mime_type'],
            'size' => $_FILES['attachment']['size'],
            'uploaded_by' => $userId,
            'uploaded_at' => date('c')
        ];

        $result = $rentalManager->addMaintenanceAttachment($maintenanceId, $attachmentData);
        if ($result['success']) {
            $result['attachment'] = $attachmentData;
        }

        jsonResponse($result, $result['success'] ? 200 : 500);
        break;

    // ==========================================
    // ELIMINAR ADJUNTO DE MANTENIMIENTO UNIFICADO
    // ==========================================
    case 'remove_maintenance_attachment':
        $csrfToken = $input['csrf_token'] ?? $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!validateCsrfToken($csrfToken)) {
            jsonResponse(['success' => false, 'message' => 'Token CSRF inválido'], 403);
        }

        $maintenanceId = $input['maintenance_id'] ?? $_POST['maintenance_id'] ?? '';
        $attachmentPath = $input['attachment_path'] ?? $_POST['attachment_path'] ?? '';

        if (empty($maintenanceId) || empty($attachmentPath)) {
            jsonResponse(['success' => false, 'message' => 'Datos incompletos'], 400);
        }

        $rental = $rentalManager->getById($maintenanceId);
        if (!$rental || (($rental['trip_type'] ?? '') !== 'maintenance')) {
            jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
        }

        if (!in_array($rental['vehicle_id'], $accessibleVehicleIds, true)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este mantenimiento'], 403);
        }

        $contextualRole = Middleware::getUserRoleInSelectedArea();
        if (!$isOwner && !in_array($contextualRole, ['primary_admin', 'admin'], true)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para eliminar adjuntos'], 403);
        }

        $fullPath = ROOT_PATH . '/' . ltrim($attachmentPath, '/');
        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }

        $result = $rentalManager->removeMaintenanceAttachment($maintenanceId, $attachmentPath);
        jsonResponse($result, $result['success'] ? 200 : 500);
        break;
    
    // ==========================================
    // OBTENER VEHÍCULOS DISPONIBLES PARA SALIDA
    // ==========================================
    case 'available_vehicles':
        $vehicles = [];
        
        foreach ($accessibleVehicleIds as $vehicleId) {
            $vehicle = $vehicleManager->getById($vehicleId);
            if ($vehicle && $vehicle['status'] === 'available') {
                $area = $areaManager->getById($vehicle['area_id']);
                $vehicles[] = [
                    'id' => $vehicle['id'],
                    'plate' => $vehicle['plate'],
                    'brand' => $vehicle['brand'],
                    'model' => $vehicle['model'],
                    'year' => $vehicle['year'],
                    'mileage' => $vehicle['mileage'],
                    'area_id' => $vehicle['area_id'],
                    'area_name' => $area['name'] ?? 'N/A',
                    'area_color' => $area['color'] ?? '#6c757d',
                    'info' => "{$vehicle['brand']} {$vehicle['model']} ({$vehicle['plate']})"
                ];
            }
        }
        
        jsonResponse([
            'success' => true,
            'vehicles' => $vehicles
        ]);
        break;
    
    // ==========================================
    // ACCIÓN NO VÁLIDA
    // ==========================================
    default:
        jsonResponse(['success' => false, 'message' => 'Acción no válida'], 400);
}

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => 'Error interno del servidor: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
