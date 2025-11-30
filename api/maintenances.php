<?php
/**
 * CarTracker - API de Mantenimientos
 * 
 * Endpoints:
 *   GET  ?action=list                - Lista todos los mantenimientos
 *   GET  ?action=datatable           - Formato DataTables
 *   GET  ?id={id}                    - Obtiene un mantenimiento específico
 *   GET  ?action=by-vehicle&vehicle_id={id} - Lista mantenimientos de un vehículo
 *   GET  ?action=costs&vehicle_id={id}      - Costos acumulados de un vehículo
 *   GET  ?action=stats               - Estadísticas generales
 *   GET  ?action=alerts              - Alertas pendientes
 *   POST ?action=create              - Crea un mantenimiento
 *   POST ?action=update              - Actualiza un mantenimiento
 *   POST ?action=delete              - Elimina un mantenimiento
 *   POST ?action=complete            - Completa un mantenimiento
 *   POST ?action=cancel              - Cancela un mantenimiento
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/../config.php';

// Headers para API JSON
header('Content-Type: application/json; charset=utf-8');

// Verificar autenticación
Middleware::requireApiAuth();

$maintenanceManager = new MaintenanceManager();
$vehicleManager = new VehicleManager();

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

try {
    // GET Requests
    if ($method === 'GET') {
        switch ($action) {
            case 'list':
                $filters = [
                    'vehicle_id' => $_GET['vehicle_id'] ?? null,
                    'type' => $_GET['type'] ?? null,
                    'status' => $_GET['status'] ?? null,
                    'date_from' => $_GET['date_from'] ?? null,
                    'date_to' => $_GET['date_to'] ?? null
                ];
                
                $maintenances = $maintenanceManager->getAll(array_filter($filters));
                jsonResponse(['success' => true, 'maintenances' => $maintenances, 'total' => count($maintenances)]);
                break;
                
            case 'datatable':
                $filters = [
                    'vehicle_id' => $_GET['vehicle_id'] ?? null,
                    'type' => $_GET['type'] ?? null,
                    'status' => $_GET['status'] ?? null
                ];
                
                $maintenances = $maintenanceManager->getAll(array_filter($filters));
                $vehicles = [];
                
                // Cargar datos de vehículos para mostrar en la tabla
                foreach ($maintenances as &$m) {
                    if (!isset($vehicles[$m['vehicle_id']])) {
                        $vehicles[$m['vehicle_id']] = $vehicleManager->getById($m['vehicle_id']);
                    }
                    
                    $vehicle = $vehicles[$m['vehicle_id']];
                    $m['vehicle_plate'] = $vehicle ? $vehicle['plate'] : 'N/A';
                    $m['vehicle_name'] = $vehicle ? ($vehicle['brand'] . ' ' . $vehicle['model']) : 'Desconocido';
                    
                    // Formato para DataTables
                    $typeInfo = MaintenanceManager::TYPES[$m['type']] ?? ['name' => $m['type'], 'color' => 'secondary'];
                    $statusInfo = MaintenanceManager::STATUSES[$m['status']] ?? ['name' => $m['status'], 'color' => 'secondary'];
                    
                    $m['type_badge'] = '<span class="badge bg-' . $typeInfo['color'] . '">' . htmlspecialchars($typeInfo['name']) . '</span>';
                    $m['status_badge'] = '<span class="badge bg-' . $statusInfo['color'] . '">' . htmlspecialchars($statusInfo['name']) . '</span>';
                    $m['date_formatted'] = date('d/m/Y', strtotime($m['date']));
                    $m['cost_formatted'] = '$' . number_format($m['total_cost'] ?? 0, 2);
                }
                unset($m);
                
                jsonResponse([
                    'draw' => (int)($_GET['draw'] ?? 1),
                    'recordsTotal' => count($maintenances),
                    'recordsFiltered' => count($maintenances),
                    'data' => $maintenances
                ]);
                break;
                
            case 'by-vehicle':
                $vehicleId = $_GET['vehicle_id'] ?? '';
                if (empty($vehicleId)) {
                    jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
                }
                
                $maintenances = $maintenanceManager->getByVehicleId($vehicleId);
                $costs = $maintenanceManager->getTotalCostByVehicle($vehicleId);
                
                jsonResponse([
                    'success' => true, 
                    'maintenances' => $maintenances, 
                    'costs' => $costs,
                    'total' => count($maintenances)
                ]);
                break;
                
            case 'costs':
                $vehicleId = $_GET['vehicle_id'] ?? '';
                if (empty($vehicleId)) {
                    jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
                }
                
                $costs = $maintenanceManager->getTotalCostByVehicle($vehicleId);
                jsonResponse(['success' => true, 'costs' => $costs]);
                break;
                
            case 'stats':
                $stats = $maintenanceManager->getStatistics();
                jsonResponse(['success' => true, 'statistics' => $stats]);
                break;
                
            case 'alerts':
                $pendingAlerts = $maintenanceManager->getPendingAlerts();
                $mileageAlerts = $maintenanceManager->getUpcomingByMileage();
                
                jsonResponse([
                    'success' => true,
                    'pending' => $pendingAlerts,
                    'mileage' => $mileageAlerts,
                    'total_alerts' => count($pendingAlerts) + count($mileageAlerts)
                ]);
                break;
                
            default:
                // Obtener mantenimiento por ID
                $id = $_GET['id'] ?? '';
                if (empty($id)) {
                    jsonResponse(['success' => false, 'message' => 'Acción no válida o ID requerido'], 400);
                }
                
                $maintenance = $maintenanceManager->getById($id);
                
                if (!$maintenance) {
                    jsonResponse(['success' => false, 'message' => 'Mantenimiento no encontrado'], 404);
                }
                
                // Agregar datos del vehículo
                $vehicle = $vehicleManager->getById($maintenance['vehicle_id']);
                $maintenance['vehicle'] = $vehicle;
                
                jsonResponse(['success' => true, 'maintenance' => $maintenance]);
        }
    }
    
    // POST Requests
    if ($method === 'POST') {
        // Verificar permisos de edición
        if (!hasPermission('maintenance')) {
            jsonResponse(['success' => false, 'message' => 'No tienes permisos para realizar esta acción'], 403);
        }
        
        // Verificar CSRF
        Middleware::requireApiCsrf();
        
        // Obtener datos del body
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }
        
        switch ($action) {
            case 'create':
                $result = $maintenanceManager->create([
                    'vehicle_id' => $input['vehicle_id'] ?? '',
                    'type' => $input['type'] ?? 'preventive',
                    'status' => $input['status'] ?? 'pending',
                    'description' => $input['description'] ?? '',
                    'details' => $input['details'] ?? '',
                    'mileage' => $input['mileage'] ?? 0,
                    'cost' => $input['cost'] ?? 0,
                    'labor_cost' => $input['labor_cost'] ?? 0,
                    'parts_cost' => $input['parts_cost'] ?? 0,
                    'date' => $input['date'] ?? date('Y-m-d'),
                    'scheduled_date' => $input['scheduled_date'] ?? null,
                    'provider' => $input['provider'] ?? '',
                    'invoice_number' => $input['invoice_number'] ?? '',
                    'notes' => $input['notes'] ?? ''
                ]);
                
                jsonResponse($result, $result['success'] ? 201 : 400);
                break;
                
            case 'update':
                $id = $input['id'] ?? $input['maintenance_id'] ?? '';
                
                if (empty($id)) {
                    jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
                }
                
                $result = $maintenanceManager->update($id, [
                    'type' => $input['type'] ?? null,
                    'status' => $input['status'] ?? null,
                    'description' => $input['description'] ?? null,
                    'details' => $input['details'] ?? null,
                    'mileage' => isset($input['mileage']) ? (int)$input['mileage'] : null,
                    'cost' => isset($input['cost']) ? (float)$input['cost'] : null,
                    'labor_cost' => isset($input['labor_cost']) ? (float)$input['labor_cost'] : null,
                    'parts_cost' => isset($input['parts_cost']) ? (float)$input['parts_cost'] : null,
                    'date' => $input['date'] ?? null,
                    'scheduled_date' => $input['scheduled_date'] ?? null,
                    'provider' => $input['provider'] ?? null,
                    'invoice_number' => $input['invoice_number'] ?? null,
                    'notes' => $input['notes'] ?? null
                ]);
                
                jsonResponse($result, $result['success'] ? 200 : 400);
                break;
                
            case 'delete':
                $id = $input['id'] ?? $input['maintenance_id'] ?? '';
                
                if (empty($id)) {
                    jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
                }
                
                $result = $maintenanceManager->delete($id);
                jsonResponse($result, $result['success'] ? 200 : 400);
                break;
                
            case 'complete':
                $id = $input['id'] ?? $input['maintenance_id'] ?? '';
                $finalCost = isset($input['final_cost']) ? (float)$input['final_cost'] : null;
                
                if (empty($id)) {
                    jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
                }
                
                $result = $maintenanceManager->complete($id, $finalCost);
                jsonResponse($result, $result['success'] ? 200 : 400);
                break;
                
            case 'cancel':
                $id = $input['id'] ?? $input['maintenance_id'] ?? '';
                $reason = $input['reason'] ?? '';
                
                if (empty($id)) {
                    jsonResponse(['success' => false, 'message' => 'ID de mantenimiento requerido'], 400);
                }
                
                $result = $maintenanceManager->cancel($id, $reason);
                jsonResponse($result, $result['success'] ? 200 : 400);
                break;
                
            default:
                jsonResponse(['success' => false, 'message' => 'Acción no válida'], 400);
        }
    }
    
    // Método no permitido
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
    
} catch (Exception $e) {
    error_log('Maintenance API Error: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
}
