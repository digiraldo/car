<?php
/**
 * api/reports.php - API de Reportes
 * 
 * Endpoints para generar y exportar reportes.
 * 
 * Acciones soportadas:
 * - preview: Vista previa del reporte (HTML/JSON)
 * - export_csv: Exportar a CSV
 * - export_pdf: Preparar datos para PDF (impresión)
 * 
 * Fase 13 del PRD.
 */
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');

// Verificar autenticación
if (!Middleware::isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'No autenticado']);
    exit;
}

// Solo Owner y Primary Admin pueden acceder
$userRole = Middleware::getUserRole();
if (!in_array($userRole, ['owner', 'primary_admin', 'admin'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acceso denegado. Solo Owner y Primary Admin pueden generar reportes.']);
    exit;
}

// Obtener datos de la solicitud
$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? $_GET['action'] ?? '';
$filters = $input['filters'] ?? [];

// Validar acción
if (!in_array($action, ['preview', 'export_csv', 'export_pdf', 'get_types'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Acción no válida']);
    exit;
}

try {
    $reportManager = new ReportManager();
    $userId = Middleware::getUserId();
    $isOwner = Middleware::isOwner();
    
    switch ($action) {
        case 'get_types':
            // Obtener tipos de reportes disponibles
            echo json_encode([
                'success' => true,
                'types' => ReportManager::getReportTypes()
            ]);
            break;
            
        case 'preview':
            // Validar filtros requeridos
            $reportType = $filters['report_type'] ?? 'rentals';
            
            // Verificar permisos de área para Primary Admin
            if (!$isOwner && !empty($filters['area_ids'])) {
                $userAreaIds = array_column(Middleware::getUserAreas(), 'id');
                $filters['area_ids'] = array_intersect($filters['area_ids'], $userAreaIds);
            }
            
            // Si Primary Admin no especifica áreas, usar solo las suyas
            if (!$isOwner && empty($filters['area_ids'])) {
                $filters['area_ids'] = array_column(Middleware::getUserAreas(), 'id');
            }
            
            // Generar reporte
            $report = $reportManager->generateReport($reportType, $filters);
            
            echo json_encode([
                'success' => true,
                'report' => $report
            ]);
            break;
            
        case 'export_csv':
            $reportType = $filters['report_type'] ?? 'rentals';
            
            // Aplicar mismas restricciones de área
            if (!$isOwner && !empty($filters['area_ids'])) {
                $userAreaIds = array_column(Middleware::getUserAreas(), 'id');
                $filters['area_ids'] = array_intersect($filters['area_ids'], $userAreaIds);
            }
            
            if (!$isOwner && empty($filters['area_ids'])) {
                $filters['area_ids'] = array_column(Middleware::getUserAreas(), 'id');
            }
            
            // Generar reporte
            $report = $reportManager->generateReport($reportType, $filters);
            
            // Convertir a CSV
            $csv = $reportManager->exportToCsv($report);
            
            // Registrar exportación
            $reportManager->logExport($userId, $reportType, 'csv');
            
            echo json_encode([
                'success' => true,
                'csv' => $csv,
                'filename' => "reporte_{$reportType}_" . date('Y-m-d') . ".csv"
            ]);
            break;
            
        case 'export_pdf':
            $reportType = $filters['report_type'] ?? 'rentals';
            
            // Aplicar mismas restricciones de área
            if (!$isOwner && !empty($filters['area_ids'])) {
                $userAreaIds = array_column(Middleware::getUserAreas(), 'id');
                $filters['area_ids'] = array_intersect($filters['area_ids'], $userAreaIds);
            }
            
            if (!$isOwner && empty($filters['area_ids'])) {
                $filters['area_ids'] = array_column(Middleware::getUserAreas(), 'id');
            }
            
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
            echo json_encode(['success' => false, 'message' => 'Acción no soportada']);
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error al generar el reporte: ' . $e->getMessage()
    ]);
}
