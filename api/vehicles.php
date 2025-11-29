<?php
/**
 * API de Vehículos - CarTracker
 * 
 * Endpoints:
 * - GET    /api/vehicles.php                    - Listar vehículos
 * - GET    /api/vehicles.php?id={id}            - Obtener vehículo
 * - POST   /api/vehicles.php?action=create      - Crear vehículo
 * - POST   /api/vehicles.php?action=update      - Actualizar vehículo
 * - POST   /api/vehicles.php?action=delete      - Eliminar vehículo
 * - POST   /api/vehicles.php?action=upload-photo - Subir foto
 * - POST   /api/vehicles.php?action=delete-photo - Eliminar foto
 * - POST   /api/vehicles.php?action=change-status - Cambiar estado
 * - GET    /api/vehicles.php?action=statistics   - Obtener estadísticas
 * - GET    /api/vehicles.php?action=datatable    - Datos para DataTables
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/../config.php';

// Headers para API
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Verificar autenticación
$auth = Middleware::apiRequireAuth();

// Instanciar VehicleManager
$vehicleManager = new VehicleManager();

// Obtener acción
$action = $_GET['action'] ?? '';

// Método GET
if (Middleware::isGet()) {
    switch ($action) {
        case 'statistics':
            // Estadísticas de la flota
            Middleware::apiRequirePermission('reports');
            $stats = $vehicleManager->getStatistics();
            jsonResponse([
                'success' => true,
                'statistics' => $stats
            ]);
            break;
            
        case 'datatable':
            // Datos para DataTables (server-side processing)
            handleDataTable($vehicleManager);
            break;
            
        case 'available':
            // Solo vehículos disponibles
            jsonResponse([
                'success' => true,
                'vehicles' => $vehicleManager->getAvailable()
            ]);
            break;
            
        default:
            // Obtener vehículo específico por ID
            if (isset($_GET['id'])) {
                $vehicle = $vehicleManager->getById($_GET['id']);
                
                if ($vehicle) {
                    jsonResponse([
                        'success' => true,
                        'vehicle' => $vehicle
                    ]);
                } else {
                    jsonResponse([
                        'success' => false,
                        'message' => 'Vehículo no encontrado.'
                    ], 404);
                }
            }
            
            // Búsqueda
            if (isset($_GET['search'])) {
                $vehicles = $vehicleManager->search($_GET['search']);
                jsonResponse([
                    'success' => true,
                    'vehicles' => $vehicles,
                    'total' => count($vehicles)
                ]);
            }
            
            // Filtros
            $filters = [];
            if (isset($_GET['status'])) $filters['status'] = $_GET['status'];
            if (isset($_GET['brand'])) $filters['brand'] = $_GET['brand'];
            if (isset($_GET['fuel_type'])) $filters['fuel_type'] = $_GET['fuel_type'];
            
            // Listar todos los vehículos
            $vehicles = $vehicleManager->getAll($filters);
            jsonResponse([
                'success' => true,
                'vehicles' => $vehicles,
                'total' => count($vehicles)
            ]);
    }
}

// Método POST
if (Middleware::isPost()) {
    switch ($action) {
        case 'create':
            Middleware::apiRequirePermission('vehicles');
            handleCreate($vehicleManager);
            break;
            
        case 'update':
            Middleware::apiRequirePermission('vehicles');
            handleUpdate($vehicleManager);
            break;
            
        case 'delete':
            Middleware::apiRequirePermission('vehicles');
            handleDelete($vehicleManager);
            break;
            
        case 'upload-photo':
            Middleware::apiRequirePermission('vehicles');
            handleUploadPhoto($vehicleManager);
            break;
            
        case 'delete-photo':
            Middleware::apiRequirePermission('vehicles');
            handleDeletePhoto($vehicleManager);
            break;
            
        case 'change-status':
            Middleware::apiRequirePermission('vehicles');
            handleChangeStatus($vehicleManager);
            break;
            
        case 'update-mileage':
            Middleware::apiRequirePermission('vehicles');
            handleUpdateMileage($vehicleManager);
            break;
            
        default:
            jsonResponse([
                'success' => false,
                'message' => 'Acción no válida.'
            ], 400);
    }
}

/**
 * Maneja la creación de vehículo
 */
function handleCreate(VehicleManager $vehicleManager): void
{
    $input = getInputData();
    $result = $vehicleManager->create($input);
    jsonResponse($result, $result['success'] ? 201 : 400);
}

/**
 * Maneja la actualización de vehículo
 */
function handleUpdate(VehicleManager $vehicleManager): void
{
    $input = getInputData();
    $id = $input['id'] ?? $_GET['id'] ?? '';
    
    if (empty($id)) {
        jsonResponse([
            'success' => false,
            'message' => 'ID de vehículo requerido.'
        ], 400);
    }
    
    $result = $vehicleManager->update($id, $input);
    jsonResponse($result, $result['success'] ? 200 : 400);
}

/**
 * Maneja la eliminación de vehículo
 */
function handleDelete(VehicleManager $vehicleManager): void
{
    $input = getInputData();
    $id = $input['id'] ?? $_GET['id'] ?? '';
    
    if (empty($id)) {
        jsonResponse([
            'success' => false,
            'message' => 'ID de vehículo requerido.'
        ], 400);
    }
    
    $result = $vehicleManager->delete($id);
    jsonResponse($result, $result['success'] ? 200 : 400);
}

/**
 * Maneja la subida de fotos
 */
function handleUploadPhoto(VehicleManager $vehicleManager): void
{
    $id = $_POST['vehicle_id'] ?? $_GET['id'] ?? '';
    
    if (empty($id)) {
        jsonResponse([
            'success' => false,
            'message' => 'ID de vehículo requerido.'
        ], 400);
    }
    
    // Verificar que el vehículo existe
    $vehicle = $vehicleManager->getById($id);
    if (!$vehicle) {
        jsonResponse([
            'success' => false,
            'message' => 'Vehículo no encontrado.'
        ], 404);
    }
    
    // Verificar que se subió un archivo
    if (!isset($_FILES['photo']) || $_FILES['photo']['error'] === UPLOAD_ERR_NO_FILE) {
        jsonResponse([
            'success' => false,
            'message' => 'No se seleccionó ningún archivo.'
        ], 400);
    }
    
    // Subir imagen
    $uploader = new FileUploader();
    $result = $uploader->uploadImage($_FILES['photo'], 'veh_' . substr($id, 4, 8));
    
    if (!$result['success']) {
        jsonResponse($result, 400);
    }
    
    // Agregar foto al vehículo
    $addResult = $vehicleManager->addPhoto($id, $result['filename']);
    
    if (!$addResult['success']) {
        // Si falla, eliminar el archivo subido
        $uploader->delete($result['filename']);
        jsonResponse($addResult, 400);
    }
    
    jsonResponse([
        'success' => true,
        'message' => 'Foto subida correctamente.',
        'filename' => $result['filename'],
        'url' => $result['url']
    ]);
}

/**
 * Maneja la eliminación de fotos
 */
function handleDeletePhoto(VehicleManager $vehicleManager): void
{
    $input = getInputData();
    $id = $input['vehicle_id'] ?? $_GET['id'] ?? '';
    $filename = $input['filename'] ?? '';
    
    if (empty($id) || empty($filename)) {
        jsonResponse([
            'success' => false,
            'message' => 'ID de vehículo y nombre de archivo requeridos.'
        ], 400);
    }
    
    $result = $vehicleManager->removePhoto($id, $filename);
    jsonResponse($result, $result['success'] ? 200 : 400);
}

/**
 * Maneja el cambio de estado
 */
function handleChangeStatus(VehicleManager $vehicleManager): void
{
    $input = getInputData();
    $id = $input['id'] ?? $_GET['id'] ?? '';
    $status = $input['status'] ?? '';
    
    if (empty($id) || empty($status)) {
        jsonResponse([
            'success' => false,
            'message' => 'ID de vehículo y estado requeridos.'
        ], 400);
    }
    
    $result = $vehicleManager->changeStatus($id, $status);
    jsonResponse($result, $result['success'] ? 200 : 400);
}

/**
 * Maneja la actualización de kilometraje
 */
function handleUpdateMileage(VehicleManager $vehicleManager): void
{
    $input = getInputData();
    $id = $input['id'] ?? $_GET['id'] ?? '';
    $mileage = floatval($input['mileage'] ?? 0);
    
    if (empty($id)) {
        jsonResponse([
            'success' => false,
            'message' => 'ID de vehículo requerido.'
        ], 400);
    }
    
    $result = $vehicleManager->updateMileage($id, $mileage);
    jsonResponse($result, $result['success'] ? 200 : 400);
}

/**
 * Maneja datos para DataTables (server-side)
 */
function handleDataTable(VehicleManager $vehicleManager): void
{
    $draw = intval($_GET['draw'] ?? 1);
    $start = intval($_GET['start'] ?? 0);
    $length = intval($_GET['length'] ?? 10);
    $searchValue = $_GET['search']['value'] ?? '';
    
    // Obtener todos los vehículos
    $allVehicles = $vehicleManager->getAll();
    $totalRecords = count($allVehicles);
    
    // Filtrar por búsqueda
    if (!empty($searchValue)) {
        $allVehicles = array_filter($allVehicles, function($v) use ($searchValue) {
            $search = strtolower($searchValue);
            return str_contains(strtolower($v['plate'] ?? ''), $search) ||
                   str_contains(strtolower($v['brand'] ?? ''), $search) ||
                   str_contains(strtolower($v['model'] ?? ''), $search) ||
                   str_contains(strtolower($v['color'] ?? ''), $search);
        });
        $allVehicles = array_values($allVehicles);
    }
    
    $filteredRecords = count($allVehicles);
    
    // Ordenar
    $orderColumn = intval($_GET['order'][0]['column'] ?? 0);
    $orderDir = $_GET['order'][0]['dir'] ?? 'asc';
    
    $columns = ['plate', 'brand', 'model', 'year', 'mileage', 'status', 'rate_per_km'];
    $orderField = $columns[$orderColumn] ?? 'plate';
    
    usort($allVehicles, function($a, $b) use ($orderField, $orderDir) {
        $valA = $a[$orderField] ?? '';
        $valB = $b[$orderField] ?? '';
        
        if (is_numeric($valA) && is_numeric($valB)) {
            $result = $valA - $valB;
        } else {
            $result = strcasecmp($valA, $valB);
        }
        
        return $orderDir === 'asc' ? $result : -$result;
    });
    
    // Paginar
    $vehicles = array_slice($allVehicles, $start, $length);
    
    // Formatear datos para DataTables
    $data = array_map(function($v) {
        $statusInfo = VEHICLE_STATES[$v['status'] ?? 'available'] ?? ['name' => 'N/A', 'color' => 'secondary'];
        
        return [
            'id' => $v['id'],
            'plate' => $v['plate'],
            'brand' => $v['brand'],
            'model' => $v['model'],
            'year' => $v['year'],
            'color' => $v['color'],
            'mileage' => number_format($v['mileage'] ?? 0, 0, '.', ','),
            'status' => $v['status'],
            'status_badge' => '<span class="badge bg-' . $statusInfo['color'] . '">' . $statusInfo['name'] . '</span>',
            'rate_per_km' => '$' . number_format($v['rate_per_km'] ?? 0, 2),
            'photos' => $v['photos'] ?? [],
            'photo_count' => count($v['photos'] ?? [])
        ];
    }, $vehicles);
    
    jsonResponse([
        'draw' => $draw,
        'recordsTotal' => $totalRecords,
        'recordsFiltered' => $filteredRecords,
        'data' => $data
    ]);
}

/**
 * Obtiene los datos de entrada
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
