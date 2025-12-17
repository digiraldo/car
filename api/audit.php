<?php
/**
 * api/audit.php - API para consulta de Logs de Auditoría
 * 
 * Endpoints disponibles:
 * - POST action=list       → Listar logs con filtros y paginación
 * - POST action=summary    → Obtener resumen de operaciones
 * - POST action=types      → Obtener tipos de operación disponibles
 * - POST action=export     → Exportar logs a CSV
 * - POST action=cleanup    → Limpiar logs antiguos
 * 
 * Solo accesible para usuarios Owner.
 */

// Desactivar display de errores para evitar HTML en la respuesta JSON
ini_set('display_errors', 0);
error_reporting(E_ALL);

// Limpiar cualquier salida previa
ob_start();

// Manejador de errores personalizado para capturar errores como JSON
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (ob_get_level()) ob_clean();
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false, 
        'message' => 'Error interno del servidor',
        'debug' => "Error: $errstr en $errfile línea $errline"
    ]);
    exit;
});

require_once __DIR__ . '/../config.php';

// Limpiar cualquier output que se haya generado durante require
if (ob_get_level()) ob_clean();

// Headers para API
header('Content-Type: application/json; charset=utf-8');

/**
 * Responder con JSON (versión local con limpieza de buffer)
 */
function sendJsonResponse(array $data, int $code = 200): void
{
    // Limpiar cualquier salida previa
    if (ob_get_level()) {
        ob_clean();
    }
    
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Verificar autenticación
if (!isset($_SESSION['user_id'])) {
    sendJsonResponse(['success' => false, 'message' => 'No autenticado'], 401);
}

// Verificar que sea Owner (solo Owner puede ver logs de auditoría)
// Usar Middleware::isOwner() para verificación correcta del rol base
if (!Middleware::isOwner()) {
    sendJsonResponse(['success' => false, 'message' => 'Acceso denegado. Solo el propietario puede acceder a los logs de auditoría.'], 403);
}

// Obtener acción
$action = $_POST['action'] ?? $_GET['action'] ?? null;

if (!$action) {
    sendJsonResponse(['success' => false, 'message' => 'Acción no especificada'], 400);
}

// Instanciar AuditManager
$auditManager = new AuditManager();

// Procesar acciones
switch ($action) {
    case 'list':
        handleList($auditManager);
        break;
        
    case 'summary':
        handleSummary($auditManager);
        break;
        
    case 'types':
        handleTypes($auditManager);
        break;
        
    case 'export':
        handleExport($auditManager);
        break;
        
    case 'cleanup':
        handleCleanup($auditManager);
        break;
        
    default:
        sendJsonResponse(['success' => false, 'message' => 'Acción no válida'], 400);
}

/**
 * Listar logs con filtros y paginación
 */
function handleList(AuditManager $auditManager): void
{
    // Obtener parámetros de filtro
    $filters = [];
    
    if (!empty($_POST['operation'])) {
        $filters['operation'] = $_POST['operation'];
    }
    
    if (!empty($_POST['user_id'])) {
        $filters['user_id'] = $_POST['user_id'];
    }
    
    if (!empty($_POST['target_id'])) {
        $filters['target_id'] = $_POST['target_id'];
    }
    
    if (!empty($_POST['date_from'])) {
        $filters['date_from'] = $_POST['date_from'];
    }
    
    if (!empty($_POST['date_to'])) {
        $filters['date_to'] = $_POST['date_to'];
    }
    
    if (!empty($_POST['ip_address'])) {
        $filters['ip_address'] = $_POST['ip_address'];
    }
    
    // Paginación
    $page = intval($_POST['page'] ?? 1);
    $perPage = intval($_POST['per_page'] ?? 50);
    
    // Limitar per_page entre 10 y 100
    $perPage = max(10, min(100, $perPage));
    
    // Obtener logs
    $result = $auditManager->getLogs($filters, $page, $perPage);
    
    // Enriquecer logs con información de usuarios y vehículos
    if ($result['success'] && !empty($result['logs'])) {
        $authManager = new AuthManager();
        $vehicleManager = new VehicleManager();
        $users = [];
        $vehicles = [];
        
        foreach ($result['logs'] as &$log) {
            $userId = $log['user_id'];
            
            // Cachear usuarios para evitar múltiples consultas
            if (!isset($users[$userId])) {
                $user = $authManager->getUserById($userId);
                $users[$userId] = $user ? [
                    'name' => $user['full_name'] ?? $user['username'],
                    'username' => $user['username'],
                    'role' => $user['role']
                ] : [
                    'name' => 'Usuario desconocido',
                    'username' => $userId,
                    'role' => 'unknown'
                ];
            }
            
            $log['user_info'] = $users[$userId];
            
            // Enriquecer con información del vehículo si existe vehicle_id en details
            if (!empty($log['details']['vehicle_id'])) {
                $vehicleId = $log['details']['vehicle_id'];
                
                // Cachear vehículos para evitar múltiples consultas
                if (!isset($vehicles[$vehicleId])) {
                    $vehicle = $vehicleManager->getById($vehicleId);
                    $vehicles[$vehicleId] = $vehicle ? [
                        'plate' => $vehicle['plate'] ?? null,
                        'brand' => $vehicle['brand'] ?? null,
                        'model' => $vehicle['model'] ?? null
                    ] : null;
                }
                
                // Agregar info del vehículo a los details si no existe
                if ($vehicles[$vehicleId]) {
                    if (empty($log['details']['plate'])) {
                        $log['details']['plate'] = $vehicles[$vehicleId]['plate'];
                    }
                    if (empty($log['details']['vehicle_brand'])) {
                        $log['details']['vehicle_brand'] = $vehicles[$vehicleId]['brand'];
                    }
                    if (empty($log['details']['vehicle_model'])) {
                        $log['details']['vehicle_model'] = $vehicles[$vehicleId]['model'];
                    }
                }
            }
        }
    }
    
    sendJsonResponse($result);
}

/**
 * Obtener resumen de operaciones
 */
function handleSummary(AuditManager $auditManager): void
{
    $dateFrom = $_POST['date_from'] ?? null;
    $dateTo = $_POST['date_to'] ?? null;
    
    $result = $auditManager->getSummary($dateFrom, $dateTo);
    
    // Enriquecer con nombres de usuarios si hay resumen por usuario
    if ($result['success'] && !empty($result['summary']['by_user'])) {
        $authManager = new AuthManager();
        $enrichedUsers = [];
        
        foreach ($result['summary']['by_user'] as $userId => $count) {
            $user = $authManager->getUserById($userId);
            $userName = $user ? ($user['full_name'] ?? $user['username']) : 'Usuario desconocido';
            $enrichedUsers[$userName . ' (' . $userId . ')'] = $count;
        }
        
        $result['summary']['by_user'] = $enrichedUsers;
    }
    
    // Agregar descripciones de operaciones
    if ($result['success'] && !empty($result['summary']['by_operation'])) {
        $operationTypes = $auditManager->getOperationTypes();
        $enrichedOperations = [];
        
        foreach ($result['summary']['by_operation'] as $operation => $count) {
            $description = $operationTypes[$operation] ?? $operation;
            $enrichedOperations[$description] = $count;
        }
        
        $result['summary']['by_operation_described'] = $enrichedOperations;
    }
    
    sendJsonResponse($result);
}

/**
 * Obtener tipos de operación disponibles
 */
function handleTypes(AuditManager $auditManager): void
{
    $types = $auditManager->getOperationTypes();
    
    // Agrupar por categoría
    $grouped = [
        'Rentas/Viajes' => [],
        'Mantenimientos' => [],
        'Backups' => [],
        'Usuarios' => [],
        'Sesiones' => []
    ];
    
    foreach ($types as $key => $description) {
        if (strpos($key, 'rental_') === 0) {
            $grouped['Rentas/Viajes'][$key] = $description;
        } elseif (strpos($key, 'maintenance_') === 0) {
            $grouped['Mantenimientos'][$key] = $description;
        } elseif (strpos($key, 'backup_') === 0) {
            $grouped['Backups'][$key] = $description;
        } elseif (strpos($key, 'user_') === 0) {
            $grouped['Usuarios'][$key] = $description;
        } else {
            $grouped['Sesiones'][$key] = $description;
        }
    }
    
    sendJsonResponse([
        'success' => true,
        'types' => $types,
        'grouped' => $grouped
    ]);
}

/**
 * Exportar logs a CSV
 */
function handleExport(AuditManager $auditManager): void
{
    // Obtener filtros
    $filters = [];
    
    if (!empty($_POST['operation'])) {
        $filters['operation'] = $_POST['operation'];
    }
    
    if (!empty($_POST['user_id'])) {
        $filters['user_id'] = $_POST['user_id'];
    }
    
    if (!empty($_POST['date_from'])) {
        $filters['date_from'] = $_POST['date_from'];
    }
    
    if (!empty($_POST['date_to'])) {
        $filters['date_to'] = $_POST['date_to'];
    }
    
    $csv = $auditManager->exportToCsv($filters);
    
    if ($csv === false) {
        sendJsonResponse(['success' => false, 'message' => 'No hay datos para exportar o error al generar CSV']);
    }
    
    // Limpiar buffer y enviar CSV
    if (ob_get_level()) {
        ob_clean();
    }
    
    // Headers para descarga CSV
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="audit_log_' . date('Y-m-d_His') . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    // BOM para Excel reconozca UTF-8
    echo "\xEF\xBB\xBF";
    echo $csv;
    exit;
}

/**
 * Limpiar logs antiguos
 */
function handleCleanup(AuditManager $auditManager): void
{
    // Días a mantener (por defecto 90)
    $daysToKeep = intval($_POST['days_to_keep'] ?? 90);
    
    // Mínimo 30 días, máximo 365
    $daysToKeep = max(30, min(365, $daysToKeep));
    
    $result = $auditManager->cleanOldLogs($daysToKeep);
    
    // Registrar la limpieza como operación de auditoría
    if ($result['success']) {
        $auditManager->log(
            'audit_cleanup',
            $_SESSION['user_id'],
            [
                'days_kept' => $daysToKeep,
                'removed_count' => $result['removed_count'],
                'remaining_count' => $result['remaining_count']
            ]
        );
    }
    
    sendJsonResponse($result);
}
