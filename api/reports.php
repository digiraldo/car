<?php
/**
 * api/reports.php - API de Reportes
 * 
 * Endpoints para generar y exportar reportes.
 * 
 * Acciones soportadas:
 * - get_types: Obtener tipos de reportes disponibles
 * - preview: Vista previa del reporte (HTML/JSON)
 * - export_csv: Exportar a CSV
 * - export_pdf: Preparar datos para PDF (impresión)
 * 
 * Fase 13 del PRD.
 */
require_once __DIR__ . '/../config.php';

// Verificar autenticación via API
Middleware::apiRequireAuth();

// Configurar respuesta JSON
header('Content-Type: application/json; charset=utf-8');

// Obtener contexto del usuario
$userRole = Middleware::getUserRole();
$userId = Middleware::getUserId();
$isOwner = Middleware::isOwner();

// Solo Owner, Primary Admin y Admin pueden acceder a reportes
$allowedRoles = ['owner', 'primary_admin', 'admin'];
if (!in_array($userRole, $allowedRoles)) {
    http_response_code(403);
    echo json_encode([
        'success' => false, 
        'message' => 'Acceso denegado. Solo Owner, Primary Admin y Admin pueden generar reportes.'
    ]);
    exit;
}

// Obtener datos de la solicitud
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? $_GET['action'] ?? '';
$filters = $input['filters'] ?? [];

// Validar acción
$validActions = ['preview', 'export_csv', 'export_pdf', 'get_types'];
if (empty($action) || !in_array($action, $validActions)) {
    http_response_code(400);
    echo json_encode([
        'success' => false, 
        'message' => 'Acción no válida. Acciones permitidas: ' . implode(', ', $validActions)
    ]);
    exit;
}

/**
 * Función auxiliar para aplicar restricciones de área
 */
function applyAreaRestrictions(array &$filters, bool $isOwner): void
{
    if ($isOwner) {
        // Owner puede ver todo
        return;
    }
    
    // Obtener áreas del usuario
    $userAreas = Middleware::getUserAreas();
    $userAreaIds = array_column($userAreas, 'id');
    
    if (empty($userAreaIds)) {
        // Si no tiene áreas asignadas, usar array vacío
        $filters['area_ids'] = [];
        return;
    }
    
    // Si especificó áreas, filtrar solo las que tiene acceso
    if (!empty($filters['area_ids'])) {
        $filters['area_ids'] = array_values(array_intersect($filters['area_ids'], $userAreaIds));
    } else {
        // Si no especificó, usar todas sus áreas
        $filters['area_ids'] = $userAreaIds;
    }
}

try {
    // Inicializar ReportManager
    $reportManager = new ReportManager();
    
    switch ($action) {
        case 'get_types':
            // Obtener tipos de reportes disponibles
            echo json_encode([
                'success' => true,
                'types' => ReportManager::getReportTypes()
            ]);
            break;
            
        case 'preview':
            // Validar tipo de reporte
            $reportType = $filters['report_type'] ?? 'rentals';
            $validTypes = array_keys(ReportManager::getReportTypes());
            
            if (!in_array($reportType, $validTypes)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Tipo de reporte no válido: ' . $reportType
                ]);
                break;
            }
            
            // Aplicar restricciones de área según rol
            applyAreaRestrictions($filters, $isOwner);
            
            // Generar reporte
            $report = $reportManager->generateReport($reportType, $filters);
            
            echo json_encode([
                'success' => true,
                'report' => $report
            ]);
            break;
            
        case 'export_csv':
            $reportType = $filters['report_type'] ?? 'rentals';
            $validTypes = array_keys(ReportManager::getReportTypes());
            
            if (!in_array($reportType, $validTypes)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Tipo de reporte no válido: ' . $reportType
                ]);
                break;
            }
            
            // Aplicar restricciones de área
            applyAreaRestrictions($filters, $isOwner);
            
            // Generar reporte
            $report = $reportManager->generateReport($reportType, $filters);
            
            // Convertir a CSV
            $csv = $reportManager->exportToCsv($report);
            
            // Registrar exportación
            $reportManager->logExport($userId, $reportType, 'csv');
            
            // Generar nombre de archivo
            $startDate = $filters['start_date'] ?? date('Y-m-01');
            $endDate = $filters['end_date'] ?? date('Y-m-d');
            $filename = "reporte_{$reportType}_{$startDate}_a_{$endDate}.csv";
            
            echo json_encode([
                'success' => true,
                'csv' => $csv,
                'filename' => $filename
            ]);
            break;
            
        case 'export_pdf':
            $reportType = $filters['report_type'] ?? 'rentals';
            $validTypes = array_keys(ReportManager::getReportTypes());
            
            if (!in_array($reportType, $validTypes)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Tipo de reporte no válido: ' . $reportType
                ]);
                break;
            }
            
            // Aplicar restricciones de área
            applyAreaRestrictions($filters, $isOwner);
            
            // Generar reporte
            $report = $reportManager->generateReport($reportType, $filters);
            
            // Registrar exportación
            $reportManager->logExport($userId, $reportType, 'pdf');
            
            // Para PDF, devolvemos los datos formateados para impresión
            echo json_encode([
                'success' => true,
                'report' => $report,
                'print_ready' => true
            ]);
            break;
            
        default:
            http_response_code(400);
            echo json_encode([
                'success' => false, 
                'message' => 'Acción no soportada: ' . $action
            ]);
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error al generar el reporte: ' . $e->getMessage(),
        'debug' => DEBUG_MODE ? [
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ] : null
    ]);
}
