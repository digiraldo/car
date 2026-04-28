<?php
/**
 * api/vehicles.php - API REST para Gestión de Vehículos
 * 
 * Endpoints disponibles:
 * - list: Listar vehículos (filtrados por área/permisos)
 * - get: Obtener un vehículo por ID
 * - create: Crear nuevo vehículo
 * - update: Actualizar vehículo existente
 * - delete: Eliminar vehículo
 * - change_status: Cambiar estado del vehículo
 * - upload_photo: Subir foto del vehículo
 * - remove_photo: Eliminar foto del vehículo
 * - stats: Obtener estadísticas
 * - search: Buscar vehículos
 * - types: Obtener tipos de vehículos
 */
require_once __DIR__ . '/../config.php';

// Verificar autenticación
Middleware::apiRequireAuth();

// Obtener acción (puede venir de JSON, GET o POST para FormData)
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? $_GET['action'] ?? $_POST['action'] ?? '';

// Instanciar managers
$vehicleManager = new VehicleManager();
$areaManager = new AreaManager();
$rentalManager = new RentalManager();

// Obtener contexto del usuario
$userId = Middleware::getUserId();
$userRole = Middleware::getUserRole();
$isOwner = Middleware::isOwner();
$selectedAreaId = $_SESSION['selected_area_id'] ?? null;

// Obtener IDs de vehículos accesibles para el usuario
$accessibleVehicleIds = Middleware::getUserVehicleIds();

switch ($action) {
    // =========================================================================
    // LISTAR VEHÍCULOS
    // =========================================================================
    case 'list':
        $areaId = $input['area_id'] ?? $_GET['area_id'] ?? $selectedAreaId;
        $status = $input['status'] ?? $_GET['status'] ?? null;
        
        // Obtener todos los vehículos
        $vehicles = $vehicleManager->getAll();
        
        // Filtrar por área si es especificada o por áreas accesibles
        if ($areaId) {
            // Verificar acceso al área
            if (!$isOwner && !Middleware::requireAreaAccess($areaId)) {
                jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta área'], 403);
            }
            $vehicles = array_filter($vehicles, fn($v) => ($v['area_id'] ?? '') === $areaId);
        } else if (!$isOwner) {
            // Filtrar por vehículos accesibles
            $vehicles = array_filter($vehicles, fn($v) => in_array($v['id'] ?? '', $accessibleVehicleIds));
        }
        
        // Filtrar por estado si es especificado
        if ($status) {
            $vehicles = array_filter($vehicles, fn($v) => ($v['status'] ?? '') === $status);
        }
        
        $vehicles = array_values($vehicles);
        
        // Añadir información del área a cada vehículo
        foreach ($vehicles as &$vehicle) {
            if (!empty($vehicle['area_id'])) {
                $area = $areaManager->getById($vehicle['area_id']);
                $vehicle['area_name'] = $area ? $area['name'] : 'Área desconocida';
                $vehicle['area_color'] = $area ? ($area['color'] ?? '#667eea') : '#667eea';
            } else {
                $vehicle['area_name'] = 'Sin asignar';
                $vehicle['area_color'] = '#6c757d';
            }
        }
        
        jsonResponse([
            'success' => true,
            'vehicles' => $vehicles,
            'total' => count($vehicles)
        ]);
        break;
    
    // =========================================================================
    // OBTENER UN VEHÍCULO
    // =========================================================================
    case 'get':
        $id = $input['id'] ?? $_GET['id'] ?? '';
        
        if (empty($id)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        $vehicle = $vehicleManager->getById($id);
        
        if (!$vehicle) {
            jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
        }
        
        // Verificar acceso
        if (!$isOwner && !in_array($id, $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este vehículo'], 403);
        }
        
        // Añadir información del área
        if (!empty($vehicle['area_id'])) {
            $area = $areaManager->getById($vehicle['area_id']);
            $vehicle['area_name'] = $area ? $area['name'] : 'Área desconocida';
            $vehicle['area_color'] = $area ? ($area['color'] ?? '#667eea') : '#667eea';
        } else {
            $vehicle['area_name'] = 'Sin asignar';
            $vehicle['area_color'] = '#6c757d';
        }
        
        // Añadir información del conductor asignado
        if (!empty($vehicle['assigned_driver_id'])) {
            $authManager = new AuthManager();
            $driver = $authManager->getUserById($vehicle['assigned_driver_id']);
            if ($driver) {
                $vehicle['assigned_driver'] = [
                    'id' => $driver['id'],
                    'username' => $driver['username'],
                    'full_name' => $driver['full_name'] ?? $driver['username'],
                    'email' => $driver['email'] ?? '',
                    'phone' => $driver['phone'] ?? ''
                ];
            }
        }

        // Añadir historial unificado de operaciones (renta, diligencia, mantenimiento)
        $operations = $rentalManager->getByVehicle($id);
        $vehicle['operations'] = array_map(function($op) {
            $tripType = $op['trip_type'] ?? 'rental';
            if ($tripType === 'other') {
                $tripType = 'errand';
            }

            $departureOdometer = (int)($op['departure']['odometer'] ?? $op['departure_odometer'] ?? 0);
            $returnOdometer = isset($op['return']['odometer'])
                ? (int)$op['return']['odometer']
                : (isset($op['return_odometer']) ? (int)$op['return_odometer'] : null);
            $kmTraveled = $returnOdometer !== null ? max(0, $returnOdometer - $departureOdometer) : null;

            return [
                'id' => $op['id'] ?? '',
                'trip_type' => $tripType,
                'status' => $op['status'] ?? 'in_progress',
                'assigned_to' => $op['assigned_to'] ?? '',
                'destination' => $op['internal']['destination'] ?? $op['destination'] ?? '',
                'purpose' => $op['internal']['purpose'] ?? $op['purpose'] ?? '',
                'departure_datetime' => $op['departure']['datetime'] ?? $op['departure_datetime'] ?? null,
                'return_datetime' => $op['return']['datetime'] ?? $op['return_datetime'] ?? null,
                'departure_odometer' => $departureOdometer,
                'return_odometer' => $returnOdometer,
                'km_traveled' => $kmTraveled,
                'total_cost' => $op['financials']['total_cost'] ?? $op['total_expenses'] ?? ($op['maintenance']['actual_cost'] ?? null),
                'maintenance_subtype' => $op['maintenance']['subtype'] ?? null,
                'maintenance_description' => $op['maintenance']['description'] ?? null,
                'created_at' => $op['created_at'] ?? null
            ];
        }, $operations);

        usort($vehicle['operations'], function($a, $b) {
            $aDate = strtotime($a['departure_datetime'] ?? $a['created_at'] ?? '1970-01-01');
            $bDate = strtotime($b['departure_datetime'] ?? $b['created_at'] ?? '1970-01-01');
            return $bDate <=> $aDate;
        });
        
        jsonResponse([
            'success' => true,
            'vehicle' => $vehicle
        ]);
        break;
    
    // =========================================================================
    // CREAR VEHÍCULO
    // =========================================================================
    case 'create':
        // Verificar CSRF
        Middleware::requireCsrf($input);
        
        // Solo Owner o Admin de área pueden crear vehículos
        $areaId = $input['area_id'] ?? $selectedAreaId;
        
        if (!$isOwner) {
            if (!$areaId) {
                jsonResponse(['success' => false, 'message' => 'Debes especificar un área para el vehículo'], 400);
            }
            
            if (!Middleware::isAreaAdmin($areaId)) {
                jsonResponse(['success' => false, 'message' => 'No tienes permisos para crear vehículos en esta área'], 403);
            }
        }
        
        // Preparar datos
        $data = [
            'plate' => $input['plate'] ?? '',
            'brand' => $input['brand'] ?? '',
            'model' => $input['model'] ?? '',
            'year' => $input['year'] ?? date('Y'),
            'color' => $input['color'] ?? '',
            'type' => $input['type'] ?? 'sedan',
            'vin' => $input['vin'] ?? '',
            'mileage' => $input['mileage'] ?? 0,
            'rate_per_km' => $input['rate_per_km'] ?? 0,
            'fuel_type' => $input['fuel_type'] ?? 'gasoline',
            'transmission' => $input['transmission'] ?? 'manual',
            'area_id' => $areaId,
            'notes' => $input['notes'] ?? ''
        ];
        
        $result = $vehicleManager->create($data);
        
        jsonResponse($result, $result['success'] ? 201 : 400);
        break;
    
    // =========================================================================
    // ACTUALIZAR VEHÍCULO
    // =========================================================================
    case 'update':
        // Verificar CSRF
        Middleware::requireCsrf($input);
        
        $id = $input['id'] ?? '';
        
        if (empty($id)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        $vehicle = $vehicleManager->getById($id);
        
        if (!$vehicle) {
            jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
        }
        
        // Verificar permisos (Owner o Admin del área del vehículo)
        if (!$isOwner) {
            $vehicleAreaId = $vehicle['area_id'] ?? null;
            if (!$vehicleAreaId || !Middleware::isAreaAdmin($vehicleAreaId)) {
                jsonResponse(['success' => false, 'message' => 'No tienes permisos para editar este vehículo'], 403);
            }
        }
        
        // Preparar datos para actualización
        $data = [];
        
        if (isset($input['plate'])) $data['plate'] = $input['plate'];
        if (isset($input['brand'])) $data['brand'] = $input['brand'];
        if (isset($input['model'])) $data['model'] = $input['model'];
        if (isset($input['year'])) $data['year'] = $input['year'];
        if (isset($input['color'])) $data['color'] = $input['color'];
        if (isset($input['type'])) $data['type'] = $input['type'];
        if (isset($input['vin'])) $data['vin'] = $input['vin'];
        if (isset($input['mileage'])) $data['mileage'] = $input['mileage'];
        if (isset($input['rate_per_km'])) $data['rate_per_km'] = $input['rate_per_km'];
        if (isset($input['fuel_type'])) $data['fuel_type'] = $input['fuel_type'];
        if (isset($input['transmission'])) $data['transmission'] = $input['transmission'];
        if (isset($input['notes'])) $data['notes'] = $input['notes'];
        
        // Cambio de área (solo Owner o si tiene acceso a ambas áreas)
        if (array_key_exists('area_id', $input)) {
            $newAreaId = $input['area_id'];
            if (!$isOwner && $newAreaId && !Middleware::isAreaAdmin($newAreaId)) {
                jsonResponse(['success' => false, 'message' => 'No tienes permisos para asignar a esta área'], 403);
            }
            $data['area_id'] = $newAreaId;
        }
        
        $result = $vehicleManager->update($id, $data);
        
        jsonResponse($result);
        break;
    
    // =========================================================================
    // ELIMINAR VEHÍCULO
    // =========================================================================
    case 'delete':
        // Verificar CSRF
        Middleware::requireCsrf($input);
        
        $id = $input['id'] ?? '';
        
        if (empty($id)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        $vehicle = $vehicleManager->getById($id);
        
        if (!$vehicle) {
            jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
        }
        
        // Verificar permisos
        if (!$isOwner) {
            $vehicleAreaId = $vehicle['area_id'] ?? null;
            if (!$vehicleAreaId || !Middleware::isAreaAdmin($vehicleAreaId)) {
                jsonResponse(['success' => false, 'message' => 'No tienes permisos para eliminar este vehículo'], 403);
            }
        }
        
        $result = $vehicleManager->delete($id);
        
        jsonResponse($result);
        break;
    
    // =========================================================================
    // CAMBIAR ESTADO DEL VEHÍCULO
    // =========================================================================
    case 'change_status':
        // Verificar CSRF
        Middleware::requireCsrf($input);
        
        $id = $input['id'] ?? '';
        $status = $input['status'] ?? '';
        
        if (empty($id) || empty($status)) {
            jsonResponse(['success' => false, 'message' => 'ID y estado son requeridos'], 400);
        }
        
        $vehicle = $vehicleManager->getById($id);
        
        if (!$vehicle) {
            jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
        }
        
        // Verificar acceso (Editor puede cambiar estado, Admin puede todo)
        if (!$isOwner && !Middleware::requireVehicleAccess($id, 'editor')) {
            jsonResponse(['success' => false, 'message' => 'No tienes permisos para modificar este vehículo'], 403);
        }
        
        $result = $vehicleManager->changeStatus($id, $status);
        
        jsonResponse($result);
        break;
    
    // =========================================================================
    // SUBIR FOTO
    // =========================================================================
    case 'upload_photo':
        // Verificar CSRF (desde $_POST porque es FormData, no JSON)
        Middleware::requireCsrf($_POST);
        
        $id = $_POST['id'] ?? '';
        
        if (empty($id)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        $vehicle = $vehicleManager->getById($id);
        
        if (!$vehicle) {
            jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
        }
        
        // Verificar permisos
        if (!$isOwner && !Middleware::requireVehicleAccess($id, 'admin')) {
            jsonResponse(['success' => false, 'message' => 'No tienes permisos para modificar este vehículo'], 403);
        }
        
        if (!isset($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            jsonResponse(['success' => false, 'message' => 'Error al subir la foto'], 400);
        }
        
        $file = $_FILES['photo'];
        $fileType = mime_content_type($file['tmp_name']);
        $fileSize = $file['size'];
        
        // Validar tipo de archivo
        if (!in_array($fileType, ALLOWED_IMAGE_TYPES)) {
            jsonResponse(['success' => false, 'message' => 'Tipo de archivo no permitido. Use JPG, PNG, GIF o WebP'], 400);
        }
        
        // Validar tamaño
        if ($fileSize > MAX_UPLOAD_SIZE) {
            jsonResponse(['success' => false, 'message' => 'El archivo es muy grande. Máximo 2MB'], 400);
        }
        
        // Crear directorio si no existe
        $uploadDir = UPLOADS_PATH . '/vehicles';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Generar nombre único
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = $id . '_' . uniqid() . '.' . $extension;
        $destination = $uploadDir . '/' . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $destination)) {
            $photoPath = 'uploads/vehicles/' . $filename;
            $result = $vehicleManager->addPhoto($id, $photoPath);
            
            if ($result['success']) {
                $result['photo'] = $photoPath;
            }
            
            jsonResponse($result);
        }
        
        jsonResponse(['success' => false, 'message' => 'Error al guardar la foto'], 500);
        break;
    
    // =========================================================================
    // ELIMINAR FOTO
    // =========================================================================
    case 'remove_photo':
        // Verificar CSRF
        Middleware::requireCsrf($input);
        
        $id = $input['id'] ?? '';
        $photo = $input['photo_path'] ?? $input['photo'] ?? '';
        
        if (empty($id) || empty($photo)) {
            jsonResponse(['success' => false, 'message' => 'ID y ruta de foto son requeridos'], 400);
        }
        
        $vehicle = $vehicleManager->getById($id);
        
        if (!$vehicle) {
            jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
        }
        
        // Verificar permisos
        if (!$isOwner && !Middleware::requireVehicleAccess($id, 'admin')) {
            jsonResponse(['success' => false, 'message' => 'No tienes permisos para modificar este vehículo'], 403);
        }
        
        $result = $vehicleManager->removePhoto($id, $photo);
        
        jsonResponse($result);
        break;
    
    // =========================================================================
    // ESTADÍSTICAS
    // =========================================================================
    case 'stats':
        $areaId = $input['area_id'] ?? $_GET['area_id'] ?? $selectedAreaId;
        
        // Determinar qué vehículos incluir
        if ($areaId) {
            if (!$isOwner && !Middleware::requireAreaAccess($areaId)) {
                jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta área'], 403);
            }
            $vehicleIds = $areaManager->getVehicleIds($areaId);
        } else if (!$isOwner) {
            $vehicleIds = $accessibleVehicleIds;
        } else {
            $vehicleIds = null; // Owner ve todo
        }
        
        $stats = $vehicleManager->getStats($vehicleIds);
        
        jsonResponse([
            'success' => true,
            'stats' => $stats
        ]);
        break;
    
    // =========================================================================
    // BUSCAR
    // =========================================================================
    case 'search':
        $query = $input['query'] ?? $_GET['query'] ?? '';
        
        if (empty($query)) {
            jsonResponse(['success' => false, 'message' => 'Término de búsqueda requerido'], 400);
        }
        
        // Buscar en vehículos accesibles
        $vehicleIds = $isOwner ? null : $accessibleVehicleIds;
        $vehicles = $vehicleManager->search($query, $vehicleIds);
        
        // Añadir información del área
        foreach ($vehicles as &$vehicle) {
            if (!empty($vehicle['area_id'])) {
                $area = $areaManager->getById($vehicle['area_id']);
                $vehicle['area_name'] = $area ? $area['name'] : 'Área desconocida';
                $vehicle['area_color'] = $area ? ($area['color'] ?? '#667eea') : '#667eea';
            } else {
                $vehicle['area_name'] = 'Sin asignar';
                $vehicle['area_color'] = '#6c757d';
            }
        }
        
        jsonResponse([
            'success' => true,
            'vehicles' => $vehicles,
            'total' => count($vehicles)
        ]);
        break;
    
    // =========================================================================
    // OBTENER TIPOS Y OPCIONES
    // =========================================================================
    case 'types':
        jsonResponse([
            'success' => true,
            'types' => VehicleManager::getVehicleTypes(),
            'fuel_types' => VehicleManager::getFuelTypes(),
            'transmission_types' => VehicleManager::getTransmissionTypes(),
            'statuses' => VehicleManager::getVehicleStatuses()
        ]);
        break;
    
    // =========================================================================
    // OBTENER ÁREAS DISPONIBLES PARA ASIGNACIÓN
    // =========================================================================
    case 'available_areas':
        $areas = $isOwner ? $areaManager->getAll(true) : Middleware::getUserAdminAreas();
        
        $areasSimple = array_map(function($area) {
            return [
                'id' => $area['id'],
                'name' => $area['name'],
                'color' => $area['color'] ?? '#667eea',
                'vehicles_count' => count($area['vehicles'] ?? [])
            ];
        }, $areas);
        
        jsonResponse([
            'success' => true,
            'areas' => array_values($areasSimple)
        ]);
        break;
    
    // =========================================================================
    // ACTUALIZAR KILOMETRAJE
    // =========================================================================
    case 'update_mileage':
        // Verificar CSRF
        Middleware::requireCsrf($input);
        
        $id = $input['id'] ?? '';
        $mileage = $input['mileage'] ?? 0;
        
        if (empty($id)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        if (!is_numeric($mileage) || $mileage < 0) {
            jsonResponse(['success' => false, 'message' => 'Kilometraje inválido'], 400);
        }
        
        // Verificar acceso
        if (!$isOwner && !Middleware::requireVehicleAccess($id, 'editor')) {
            jsonResponse(['success' => false, 'message' => 'No tienes permisos para modificar este vehículo'], 403);
        }
        
        $result = $vehicleManager->updateMileage($id, (int)$mileage);
        
        jsonResponse($result);
        break;
    
    // =========================================================================
    // MARCAR VEHÍCULO COMO NO DISPONIBLE (DAR DE BAJA)
    // =========================================================================
    case 'mark_unavailable':
        // Verificar CSRF
        Middleware::requireCsrf($input);
        
        $id = $input['id'] ?? '';
        $reason = $input['reason'] ?? '';
        $notes = $input['notes'] ?? '';
        $finalMileage = isset($input['final_mileage']) ? (int)$input['final_mileage'] : null;
        
        if (empty($id)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        if (empty($reason)) {
            jsonResponse(['success' => false, 'message' => 'Motivo de baja requerido'], 400);
        }
        
        $vehicle = $vehicleManager->getById($id);
        
        if (!$vehicle) {
            jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
        }
        
        // Solo Owner o Admin del área pueden dar de baja
        if (!$isOwner) {
            $vehicleAreaId = $vehicle['area_id'] ?? null;
            if (!$vehicleAreaId || !Middleware::isAreaAdmin($vehicleAreaId)) {
                jsonResponse(['success' => false, 'message' => 'No tienes permisos para dar de baja este vehículo'], 403);
            }
        }
        
        $result = $vehicleManager->markUnavailable($id, $reason, $notes, $finalMileage, $userId);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // =========================================================================
    // RESTAURAR VEHÍCULO DADO DE BAJA
    // =========================================================================
    case 'restore':
        // Solo Owner puede restaurar vehículos
        if (!$isOwner) {
            jsonResponse(['success' => false, 'message' => 'Solo el propietario puede restaurar vehículos dados de baja'], 403);
        }
        
        // Verificar CSRF
        Middleware::requireCsrf($input);
        
        $id = $input['id'] ?? '';
        
        if (empty($id)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        $vehicle = $vehicleManager->getById($id);
        
        if (!$vehicle) {
            jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
        }
        
        if ($vehicle['status'] !== 'unavailable') {
            jsonResponse(['success' => false, 'message' => 'El vehículo no está dado de baja'], 400);
        }
        
        $result = $vehicleManager->restore($id);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // =========================================================================
    // TRANSFERIR VEHÍCULO A OTRA ÁREA
    // =========================================================================
    case 'transfer':
        // Solo Owner puede transferir vehículos entre áreas
        if (!$isOwner) {
            jsonResponse(['success' => false, 'message' => 'Solo el propietario puede transferir vehículos entre áreas'], 403);
        }
        
        // Verificar CSRF
        Middleware::requireCsrf($input);
        
        $id = $input['id'] ?? '';
        $targetAreaId = $input['target_area_id'] ?? '';
        $reason = $input['reason'] ?? '';
        
        if (empty($id)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        if (empty($targetAreaId)) {
            jsonResponse(['success' => false, 'message' => 'Área destino requerida'], 400);
        }
        
        $vehicle = $vehicleManager->getById($id);
        
        if (!$vehicle) {
            jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
        }
        
        $targetArea = $areaManager->getById($targetAreaId);
        
        if (!$targetArea) {
            jsonResponse(['success' => false, 'message' => 'Área destino no encontrada'], 404);
        }
        
        $result = $vehicleManager->transfer($id, $targetAreaId, $reason, $userId);
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // =========================================================================
    // OBTENER MOTIVOS DE BAJA DISPONIBLES
    // =========================================================================
    case 'unavailable_reasons':
        jsonResponse([
            'success' => true,
            'reasons' => VehicleManager::getUnavailableReasons()
        ]);
        break;
    
    // =========================================================================
    // ASIGNAR CONDUCTOR A VEHÍCULO
    // =========================================================================
    case 'assign_driver':
        // Solo Owner y Admin pueden asignar conductores
        if (!$isOwner && !Middleware::isAreaAdmin($selectedAreaId)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para asignar conductores'], 403);
        }
        
        Middleware::requireCsrf($input);
        
        $vehicleId = $input['vehicle_id'] ?? '';
        $driverId = $input['driver_id'] ?? '';
        
        if (empty($vehicleId)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        if (empty($driverId)) {
            jsonResponse(['success' => false, 'message' => 'ID de conductor requerido'], 400);
        }
        
        // Verificar acceso al vehículo
        if (!$isOwner && !in_array($vehicleId, $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este vehículo'], 403);
        }
        
        $result = $vehicleManager->assignDriver($vehicleId, $driverId);
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // =========================================================================
    // DESASIGNAR CONDUCTOR DE VEHÍCULO
    // =========================================================================
    case 'unassign_driver':
        // Solo Owner y Admin pueden desasignar conductores
        if (!$isOwner && !Middleware::isAreaAdmin($selectedAreaId)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para desasignar conductores'], 403);
        }
        
        Middleware::requireCsrf($input);
        
        $vehicleId = $input['vehicle_id'] ?? '';
        
        if (empty($vehicleId)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        // Verificar acceso al vehículo
        if (!$isOwner && !in_array($vehicleId, $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este vehículo'], 403);
        }
        
        $result = $vehicleManager->unassignDriver($vehicleId);
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // =========================================================================
    // GENERAR CÓDIGO QR PARA VEHÍCULO
    // =========================================================================
    case 'generate_qr':
        // Todos los roles pueden ver el QR de los vehículos a los que tienen acceso
        // Solo requerir CSRF para POST, GET es solo lectura
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Middleware::requireCsrf($input);
        }
        
        $vehicleId = $input['vehicle_id'] ?? $_GET['vehicle_id'] ?? '';
        
        if (empty($vehicleId)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        // Verificar acceso al vehículo
        if (!$isOwner && !in_array($vehicleId, $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este vehículo'], 403);
        }
        
        $result = $vehicleManager->generateQRToken($vehicleId);
        
        if ($result['success']) {
            // Agregar URL de imagen QR
            $result['qr_image_url'] = QRGenerator::generateQRUrl($result['url']);
        }
        
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // =========================================================================
    // INVALIDAR CÓDIGO QR DE VEHÍCULO
    // =========================================================================
    case 'invalidate_qr':
        // Solo Owner y Admin pueden invalidar QR
        if (!$isOwner && !Middleware::isAreaAdmin($selectedAreaId)) {
            jsonResponse(['success' => false, 'message' => 'No tienes permiso para invalidar códigos QR'], 403);
        }
        
        Middleware::requireCsrf($input);
        
        $vehicleId = $input['vehicle_id'] ?? '';
        
        if (empty($vehicleId)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        $result = $vehicleManager->invalidateQRToken($vehicleId);
        jsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // =========================================================================
    // OBTENER INFORMACIÓN QR DE VEHÍCULO
    // =========================================================================
    case 'get_qr_info':
        $vehicleId = $input['vehicle_id'] ?? $_GET['vehicle_id'] ?? '';
        
        if (empty($vehicleId)) {
            jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
        }
        
        // Verificar acceso al vehículo
        if (!$isOwner && !in_array($vehicleId, $accessibleVehicleIds)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este vehículo'], 403);
        }
        
        $vehicle = $vehicleManager->getById($vehicleId);
        
        if (!$vehicle) {
            jsonResponse(['success' => false, 'message' => 'Vehículo no encontrado'], 404);
        }
        
        $hasQR = !empty($vehicle['qr_token']);
        $qrInfo = [
            'has_qr' => $hasQR,
            'qr_generated_at' => $vehicle['qr_generated_at'] ?? null
        ];
        
        if ($hasQR) {
            $accessUrl = BASE_URL . "/driver-checkout.php?v={$vehicleId}&token={$vehicle['qr_token']}";
            $qrInfo['qr_image_url'] = QRGenerator::generateQRUrl($accessUrl);
            $qrInfo['access_url'] = $accessUrl;
        }
        
        // Agregar info del conductor asignado
        $driver = $vehicleManager->getAssignedDriver($vehicleId);
        $qrInfo['assigned_driver'] = $driver ? [
            'id' => $driver['id'],
            'username' => $driver['username'],
            'full_name' => $driver['full_name'] ?? ''
        ] : null;
        
        jsonResponse([
            'success' => true,
            'qr_info' => $qrInfo
        ]);
        break;
    
    // =========================================================================
    // OBTENER CONDUCTORES DISPONIBLES PARA ASIGNAR
    // =========================================================================
    case 'available_drivers':
        $areaId = $input['area_id'] ?? $_GET['area_id'] ?? $selectedAreaId;
        
        // Obtener usuarios con rol driver del área
        $authManager = new AuthManager();
        $allUsers = $authManager->getAllUsers(true);
        
        $drivers = array_filter($allUsers, function($user) use ($areaId) {
            // Solo usuarios con rol driver
            if ($user['role'] !== 'driver') {
                return false;
            }
            // Verificar que el usuario pertenece al área (si se especifica)
            if ($areaId && isset($user['area_id']) && $user['area_id'] !== $areaId) {
                return false;
            }
            return $user['active'] ?? true;
        });
        
        // Formatear respuesta
        $driverList = array_map(function($driver) use ($vehicleManager) {
            $assignedVehicle = $vehicleManager->getVehicleByDriver($driver['id']);
            return [
                'id' => $driver['id'],
                'username' => $driver['username'],
                'full_name' => $driver['full_name'] ?? '',
                'assigned_vehicle' => $assignedVehicle ? [
                    'id' => $assignedVehicle['id'],
                    'plate' => $assignedVehicle['plate']
                ] : null
            ];
        }, array_values($drivers));
        
        jsonResponse([
            'success' => true,
            'drivers' => $driverList
        ]);
        break;
    
    // =========================================================================
    // ACCIÓN NO VÁLIDA
    // =========================================================================
    default:
        jsonResponse(['success' => false, 'message' => 'Acción no válida'], 400);
}
