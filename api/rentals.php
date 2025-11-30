<?php
/**
 * CarTracker - API de Rentas
 * 
 * Endpoints:
 *   GET  ?action=list                - Lista todas las rentas
 *   GET  ?action=datatable           - Formato DataTables
 *   GET  ?id={id}                    - Obtiene una renta específica
 *   GET  ?action=active              - Lista rentas activas
 *   GET  ?action=by-vehicle&vehicle_id={id} - Lista rentas de un vehículo
 *   GET  ?action=stats               - Estadísticas generales
 *   GET  ?action=preview&id={id}&km_final={km} - Vista previa del cálculo
 *   POST ?action=checkout            - Check-out (salida)
 *   POST ?action=checkin             - Check-in (retorno)
 *   POST ?action=update              - Actualiza datos de renta
 *   POST ?action=cancel              - Cancela una renta activa
 *   POST ?action=delete              - Elimina una renta completada/cancelada
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/../config.php';

// Headers para API JSON
header('Content-Type: application/json; charset=utf-8');

// Verificar autenticación
Middleware::apiRequireAuth();

$rentalManager = new RentalManager();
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
                    'status' => $_GET['status'] ?? null,
                    'client_name' => $_GET['client_name'] ?? null,
                    'date_from' => $_GET['date_from'] ?? null,
                    'date_to' => $_GET['date_to'] ?? null
                ];
                
                $rentals = $rentalManager->getAll(array_filter($filters));
                jsonResponse(['success' => true, 'rentals' => $rentals, 'total' => count($rentals)]);
                break;
                
            case 'datatable':
                $filters = [
                    'vehicle_id' => $_GET['vehicle_id'] ?? null,
                    'status' => $_GET['status'] ?? null
                ];
                
                $rentals = $rentalManager->getAll(array_filter($filters));
                $vehicles = [];
                
                // Cargar datos de vehículos
                foreach ($rentals as &$r) {
                    if (!isset($vehicles[$r['vehicle_id']])) {
                        $vehicles[$r['vehicle_id']] = $vehicleManager->getById($r['vehicle_id']);
                    }
                    
                    $vehicle = $vehicles[$r['vehicle_id']];
                    $r['vehicle_plate'] = $vehicle ? $vehicle['plate'] : 'N/A';
                    $r['vehicle_name'] = $vehicle ? ($vehicle['brand'] . ' ' . $vehicle['model']) : 'Desconocido';
                    
                    // Formato para DataTables
                    $statusInfo = RentalManager::STATUSES[$r['status']] ?? ['name' => $r['status'], 'color' => 'secondary'];
                    $r['status_badge'] = '<span class="badge bg-' . $statusInfo['color'] . '">' . htmlspecialchars($statusInfo['name']) . '</span>';
                    
                    // Tipo de viaje
                    $tripType = $r['trip_type'] ?? 'rental';
                    $tripTypeInfo = RentalManager::TRIP_TYPES[$tripType] ?? RentalManager::TRIP_TYPES['rental'];
                    $r['trip_type_badge'] = '<span class="badge bg-' . $tripTypeInfo['color'] . '"><i class="bi bi-' . $tripTypeInfo['icon'] . ' me-1"></i>' . htmlspecialchars($tripTypeInfo['name']) . '</span>';
                    
                    $r['checkout_formatted'] = date('d/m/Y', strtotime($r['checkout_date'])) . ' ' . ($r['checkout_time'] ?? '');
                    $r['checkin_formatted'] = $r['checkin_date'] 
                        ? date('d/m/Y', strtotime($r['checkin_date'])) . ' ' . ($r['checkin_time'] ?? '')
                        : '<span class="text-muted">-</span>';
                    
                    $r['km_info'] = $r['status'] === 'completed' 
                        ? number_format($r['km_traveled'] ?? 0) . ' km'
                        : number_format($r['km_initial'] ?? 0) . ' km (inicial)';
                    
                    // Mostrar total solo si genera ingresos
                    if ($tripTypeInfo['generates_income']) {
                        $r['total_formatted'] = $r['total_amount'] !== null 
                            ? '$' . number_format($r['total_amount'], 2)
                            : '<span class="text-muted">Pendiente</span>';
                    } else {
                        $r['total_formatted'] = '<span class="text-muted">N/A</span>';
                    }
                }
                unset($r);
                
                jsonResponse([
                    'draw' => (int)($_GET['draw'] ?? 1),
                    'recordsTotal' => count($rentals),
                    'recordsFiltered' => count($rentals),
                    'data' => $rentals
                ]);
                break;
                
            case 'active':
                $rentals = $rentalManager->getActiveRentals();
                
                // Agregar datos de vehículos
                foreach ($rentals as &$r) {
                    $r['vehicle'] = $vehicleManager->getById($r['vehicle_id']);
                }
                unset($r);
                
                jsonResponse(['success' => true, 'rentals' => $rentals, 'total' => count($rentals)]);
                break;
                
            case 'by-vehicle':
                $vehicleId = $_GET['vehicle_id'] ?? '';
                if (empty($vehicleId)) {
                    jsonResponse(['success' => false, 'message' => 'ID de vehículo requerido'], 400);
                }
                
                $rentals = $rentalManager->getByVehicleId($vehicleId);
                $revenue = $rentalManager->getRevenueByVehicle($vehicleId);
                
                jsonResponse([
                    'success' => true, 
                    'rentals' => $rentals, 
                    'revenue' => $revenue,
                    'total' => count($rentals)
                ]);
                break;
                
            case 'stats':
                $stats = $rentalManager->getStatistics();
                jsonResponse(['success' => true, 'statistics' => $stats]);
                break;
                
            case 'preview':
                $id = $_GET['id'] ?? '';
                $kmFinal = (int)($_GET['km_final'] ?? 0);
                
                if (empty($id)) {
                    jsonResponse(['success' => false, 'message' => 'ID de renta requerido'], 400);
                }
                
                $preview = $rentalManager->calculatePreview($id, $kmFinal);
                jsonResponse($preview, $preview['success'] ? 200 : 400);
                break;
                
            case 'available-vehicles':
                // Obtener vehículos disponibles para renta
                $vehicles = $vehicleManager->getAll(['status' => 'available']);
                jsonResponse(['success' => true, 'vehicles' => $vehicles]);
                break;
                
            default:
                // Obtener renta por ID
                $id = $_GET['id'] ?? '';
                if (empty($id)) {
                    jsonResponse(['success' => false, 'message' => 'Acción no válida o ID requerido'], 400);
                }
                
                $rental = $rentalManager->getById($id);
                
                if (!$rental) {
                    jsonResponse(['success' => false, 'message' => 'Renta no encontrada'], 404);
                }
                
                // Agregar datos del vehículo
                $rental['vehicle'] = $vehicleManager->getById($rental['vehicle_id']);
                
                jsonResponse(['success' => true, 'rental' => $rental]);
        }
    }
    
    // POST Requests
    if ($method === 'POST') {
        // Verificar CSRF
        Middleware::requireApiCsrf();
        
        // Obtener datos del body
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }
        
        switch ($action) {
            case 'checkout':
                // Verificar permiso de checkout
                if (!hasPermission('rentals_checkout')) {
                    jsonResponse(['success' => false, 'message' => 'No tienes permisos para registrar salidas'], 403);
                }
                
                $result = $rentalManager->checkout([
                    'vehicle_id' => $input['vehicle_id'] ?? '',
                    'client_name' => $input['client_name'] ?? '',
                    'client_phone' => $input['client_phone'] ?? '',
                    'client_email' => $input['client_email'] ?? '',
                    'client_document' => $input['client_document'] ?? '',
                    'checkout_date' => $input['checkout_date'] ?? date('Y-m-d'),
                    'checkout_time' => $input['checkout_time'] ?? date('H:i'),
                    'km_initial' => $input['km_initial'] ?? null,
                    'rate_per_km' => $input['rate_per_km'] ?? null,
                    'notes' => $input['notes'] ?? ''
                ]);
                
                jsonResponse($result, $result['success'] ? 201 : 400);
                break;
                
            case 'checkin':
                // Verificar permiso de checkin
                if (!hasPermission('rentals_checkin')) {
                    jsonResponse(['success' => false, 'message' => 'No tienes permisos para registrar retornos'], 403);
                }
                
                $id = $input['id'] ?? $input['rental_id'] ?? '';
                
                if (empty($id)) {
                    jsonResponse(['success' => false, 'message' => 'ID de renta requerido'], 400);
                }
                
                $result = $rentalManager->checkin($id, [
                    'checkin_date' => $input['checkin_date'] ?? date('Y-m-d'),
                    'checkin_time' => $input['checkin_time'] ?? date('H:i'),
                    'km_final' => $input['km_final'] ?? 0,
                    'additional_charges' => $input['additional_charges'] ?? 0,
                    'additional_charges_description' => $input['additional_charges_description'] ?? '',
                    'discounts' => $input['discounts'] ?? 0,
                    'discounts_description' => $input['discounts_description'] ?? '',
                    'notes' => $input['notes'] ?? ''
                ]);
                
                jsonResponse($result, $result['success'] ? 200 : 400);
                break;
                
            case 'update':
                if (!hasPermission('rentals')) {
                    jsonResponse(['success' => false, 'message' => 'No tienes permisos para esta acción'], 403);
                }
                
                $id = $input['id'] ?? $input['rental_id'] ?? '';
                
                if (empty($id)) {
                    jsonResponse(['success' => false, 'message' => 'ID de renta requerido'], 400);
                }
                
                $result = $rentalManager->update($id, [
                    'client_name' => $input['client_name'] ?? null,
                    'client_phone' => $input['client_phone'] ?? null,
                    'client_email' => $input['client_email'] ?? null,
                    'client_document' => $input['client_document'] ?? null,
                    'notes_checkout' => $input['notes_checkout'] ?? null,
                    'rate_per_km' => isset($input['rate_per_km']) ? (float)$input['rate_per_km'] : null
                ]);
                
                jsonResponse($result, $result['success'] ? 200 : 400);
                break;
                
            case 'cancel':
                if (!hasPermission('rentals_checkin')) {
                    jsonResponse(['success' => false, 'message' => 'No tienes permisos para cancelar rentas'], 403);
                }
                
                $id = $input['id'] ?? $input['rental_id'] ?? '';
                $reason = $input['reason'] ?? '';
                
                if (empty($id)) {
                    jsonResponse(['success' => false, 'message' => 'ID de renta requerido'], 400);
                }
                
                $result = $rentalManager->cancel($id, $reason);
                jsonResponse($result, $result['success'] ? 200 : 400);
                break;
                
            case 'delete':
                if (!hasPermission('rentals')) {
                    jsonResponse(['success' => false, 'message' => 'No tienes permisos para eliminar rentas'], 403);
                }
                
                $id = $input['id'] ?? $input['rental_id'] ?? '';
                
                if (empty($id)) {
                    jsonResponse(['success' => false, 'message' => 'ID de renta requerido'], 400);
                }
                
                $result = $rentalManager->delete($id);
                jsonResponse($result, $result['success'] ? 200 : 400);
                break;
                
            default:
                jsonResponse(['success' => false, 'message' => 'Acción no válida'], 400);
        }
    }
    
    // Método no permitido
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
    
} catch (Exception $e) {
    error_log('Rental API Error: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
}
