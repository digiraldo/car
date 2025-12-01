<?php
/**
 * api/session.php - API para gestionar la sesión del usuario
 * 
 * Endpoints:
 * - set_area: Seleccionar área de trabajo
 * - set_vehicle: Seleccionar vehículo específico
 * - get_context: Obtener contexto actual de sesión
 * - get_area_vehicles: Obtener vehículos del área seleccionada
 * - clear_selection: Limpiar selección de área/vehículo
 */

require_once __DIR__ . '/../config.php';

// Verificar autenticación
Middleware::apiRequireAuth();

// Obtener input
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    
    /**
     * Seleccionar área de trabajo
     * POST: { action: 'set_area', area_id: 'xxx' }
     */
    case 'set_area':
        Middleware::requireCsrf($input);
        $areaId = trim($input['area_id'] ?? '');
        
        if (empty($areaId)) {
            // Limpiar selección
            $_SESSION['selected_area_id'] = null;
            $_SESSION['selected_vehicle_id'] = null;
            jsonResponse(['success' => true, 'message' => 'Selección de área limpiada']);
        }
        
        // Verificar que el usuario tiene acceso al área
        if (!Middleware::requireAreaAccess($areaId)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta área'], 403);
        }
        
        $_SESSION['selected_area_id'] = $areaId;
        $_SESSION['selected_vehicle_id'] = null; // Limpiar vehículo seleccionado
        
        // Obtener datos del área para respuesta
        $areaManager = new AreaManager();
        $area = $areaManager->getById($areaId);
        
        jsonResponse([
            'success' => true, 
            'message' => 'Área seleccionada correctamente',
            'area' => [
                'id' => $area['id'],
                'name' => $area['name'],
                'color' => $area['color'],
                'vehicles_count' => count($area['vehicles'] ?? [])
            ]
        ]);
        break;
    
    /**
     * Seleccionar vehículo específico
     * POST: { action: 'set_vehicle', vehicle_id: 'xxx' }
     */
    case 'set_vehicle':
        Middleware::requireCsrf($input);
        $vehicleId = trim($input['vehicle_id'] ?? '');
        
        if (empty($vehicleId)) {
            // Limpiar selección de vehículo
            $_SESSION['selected_vehicle_id'] = null;
            jsonResponse(['success' => true, 'message' => 'Selección de vehículo limpiada']);
        }
        
        // Verificar que el usuario tiene acceso al vehículo
        if (!Middleware::requireVehicleAccess($vehicleId)) {
            jsonResponse(['success' => false, 'message' => 'No tienes acceso a este vehículo'], 403);
        }
        
        // Si no hay área seleccionada, seleccionar automáticamente la del vehículo
        if (!isset($_SESSION['selected_area_id'])) {
            $areaManager = new AreaManager();
            $area = $areaManager->getAreaByVehicle($vehicleId);
            if ($area) {
                $_SESSION['selected_area_id'] = $area['id'];
            }
        }
        
        $_SESSION['selected_vehicle_id'] = $vehicleId;
        
        jsonResponse(['success' => true, 'message' => 'Vehículo seleccionado correctamente']);
        break;
    
    /**
     * Obtener contexto actual de sesión
     * GET: ?action=get_context
     */
    case 'get_context':
        $selectedAreaId = $_SESSION['selected_area_id'] ?? null;
        $selectedVehicleId = $_SESSION['selected_vehicle_id'] ?? null;
        
        $context = [
            'user_id' => $_SESSION['user_id'],
            'username' => $_SESSION['username'] ?? null,
            'user_role' => $_SESSION['user_role'],
            'full_name' => $_SESSION['full_name'] ?? null,
            'profile_image' => $_SESSION['profile_image'] ?? null,
            'selected_area_id' => $selectedAreaId,
            'selected_area' => null,
            'selected_vehicle_id' => $selectedVehicleId,
            'is_owner' => Middleware::isOwner(),
            'accessible_areas_count' => count(Middleware::getUserAreas())
        ];
        
        // Agregar datos del área seleccionada
        if ($selectedAreaId) {
            $areaManager = new AreaManager();
            $area = $areaManager->getById($selectedAreaId);
            if ($area) {
                $context['selected_area'] = [
                    'id' => $area['id'],
                    'name' => $area['name'],
                    'color' => $area['color'],
                    'vehicles_count' => count($area['vehicles'] ?? [])
                ];
            }
        }
        
        jsonResponse(['success' => true, 'context' => $context]);
        break;
    
    /**
     * Obtener vehículos del área seleccionada (o todas las áreas accesibles)
     * GET: ?action=get_area_vehicles&area_id=xxx (opcional)
     */
    case 'get_area_vehicles':
        $areaId = $input['area_id'] ?? $_GET['area_id'] ?? $_SESSION['selected_area_id'] ?? null;
        
        $vehicleIds = [];
        
        if ($areaId) {
            // Verificar acceso al área
            if (!Middleware::requireAreaAccess($areaId)) {
                jsonResponse(['success' => false, 'message' => 'No tienes acceso a esta área'], 403);
            }
            
            $areaManager = new AreaManager();
            $vehicleIds = $areaManager->getVehicleIds($areaId);
        } else {
            // Obtener todos los vehículos accesibles
            $vehicleIds = Middleware::getUserVehicleIds();
        }
        
        jsonResponse([
            'success' => true,
            'vehicle_ids' => $vehicleIds,
            'count' => count($vehicleIds)
        ]);
        break;
    
    /**
     * Obtener áreas accesibles del usuario
     * GET: ?action=get_user_areas
     */
    case 'get_user_areas':
        $requiredRole = $input['required_role'] ?? $_GET['required_role'] ?? 'editor';
        $areas = Middleware::getUserAreas($requiredRole);
        
        // Simplificar datos para respuesta
        $areasData = array_map(function($area) {
            return [
                'id' => $area['id'],
                'name' => $area['name'],
                'description' => $area['description'] ?? '',
                'color' => $area['color'] ?? '#667eea',
                'vehicles_count' => count($area['vehicles'] ?? []),
                'users_count' => count($area['admins'] ?? []) + count($area['editors'] ?? [])
            ];
        }, $areas);
        
        jsonResponse([
            'success' => true,
            'areas' => $areasData,
            'count' => count($areasData),
            'selected_area_id' => $_SESSION['selected_area_id'] ?? null
        ]);
        break;
    
    /**
     * Limpiar selección de área y vehículo
     * POST: { action: 'clear_selection' }
     */
    case 'clear_selection':
        Middleware::requireCsrf($input);
        $_SESSION['selected_area_id'] = null;
        $_SESSION['selected_vehicle_id'] = null;
        
        jsonResponse(['success' => true, 'message' => 'Selección limpiada']);
        break;
    
    /**
     * Verificar permisos para una acción
     * GET: ?action=check_permission&permission=xxx&area_id=xxx (opcional)
     */
    case 'check_permission':
        $permission = $input['permission'] ?? $_GET['permission'] ?? '';
        $areaId = $input['area_id'] ?? $_GET['area_id'] ?? null;
        
        if (empty($permission)) {
            jsonResponse(['success' => false, 'message' => 'Permiso no especificado'], 400);
        }
        
        $hasPermission = Middleware::can($permission, $areaId);
        
        jsonResponse([
            'success' => true,
            'permission' => $permission,
            'has_permission' => $hasPermission
        ]);
        break;
    
    /**
     * Acción no válida
     */
    default:
        jsonResponse(['success' => false, 'message' => 'Acción no válida'], 400);
}
