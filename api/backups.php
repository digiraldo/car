<?php
/**
 * api/backups.php - API para gestión de Backups
 * 
 * Endpoints disponibles:
 * - POST action=list      → Listar todos los backups
 * - POST action=create    → Crear nuevo backup
 * - POST action=download  → Descargar backup (retorna ruta)
 * - POST action=restore   → Restaurar backup
 * - POST action=delete    → Eliminar backup
 * - POST action=stats     → Obtener estadísticas
 * - POST action=cleanup   → Limpiar backups antiguos
 * - GET  action=logs      → Obtener historial de operaciones
 * 
 * Solo accesible para usuarios Owner.
 */

// Limpiar cualquier salida previa y establecer error reporting
ob_start();
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);

require_once __DIR__ . '/../config.php';

// Limpiar cualquier output que se haya generado durante require
ob_clean();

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

// Solo Owner puede acceder a backups
if (!Middleware::isOwner()) {
    sendJsonResponse(['success' => false, 'message' => 'Solo el propietario puede gestionar backups'], 403);
}

// Obtener acción
$action = '';
$input = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    
    if (strpos($contentType, 'application/json') !== false) {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
    } else {
        $input = $_POST;
    }
    
    $action = $input['action'] ?? '';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? '';
    $input = $_GET;
}

if (empty($action)) {
    sendJsonResponse(['success' => false, 'message' => 'Acción no especificada'], 400);
}

// Instanciar manager
$backupManager = new BackupManager();
$userId = $_SESSION['user_id'];

// Procesar acción
switch ($action) {
    
    // ========================================
    // LISTAR BACKUPS
    // ========================================
    case 'list':
        $backups = $backupManager->list();
        sendJsonResponse([
            'success' => true,
            'backups' => $backups,
            'count' => count($backups)
        ]);
        break;
    
    // ========================================
    // CREAR BACKUP
    // ========================================
    case 'create':
        // Verificar CSRF
        if (!validateCsrfToken($input['csrf_token'] ?? '')) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }
        
        $description = trim($input['description'] ?? '');
        $result = $backupManager->create($userId, $description);
        
        sendJsonResponse($result, $result['success'] ? 200 : 500);
        break;
    
    // ========================================
    // CREAR BACKUP COMPLETO (datos + uploads)
    // ========================================
    case 'create_full':
        // Verificar CSRF
        if (!validateCsrfToken($input['csrf_token'] ?? '')) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }
        
        $description = trim($input['description'] ?? '');
        $result = $backupManager->createFull($userId, $description);
        
        sendJsonResponse($result, $result['success'] ? 200 : 500);
        break;
    
    // ========================================
    // DESCARGAR BACKUP
    // ========================================
    case 'download':
        $backupFile = $input['file'] ?? '';
        
        if (empty($backupFile)) {
            sendJsonResponse(['success' => false, 'message' => 'Archivo no especificado'], 400);
        }
        
        $result = $backupManager->download($backupFile);
        
        if (!$result['success']) {
            sendJsonResponse($result, 404);
        }
        
        // Enviar el archivo
        $filePath = $result['path'];
        $filename = $result['filename'];
        
        // Limpiar cualquier salida previa
        ob_clean();
        
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');
        
        readfile($filePath);
        exit;
    
    // ========================================
    // RESTAURAR BACKUP
    // ========================================
    case 'restore':
        // Verificar CSRF
        if (!validateCsrfToken($input['csrf_token'] ?? '')) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }
        
        $backupFile = $input['file'] ?? '';
        
        if (empty($backupFile)) {
            sendJsonResponse(['success' => false, 'message' => 'Archivo no especificado'], 400);
        }
        
        $result = $backupManager->restore($backupFile, $userId);
        
        sendJsonResponse($result, $result['success'] ? 200 : 500);
        break;
    
    // ========================================
    // ELIMINAR BACKUP
    // ========================================
    case 'delete':
        // Verificar CSRF
        if (!validateCsrfToken($input['csrf_token'] ?? '')) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }
        
        $backupFile = $input['file'] ?? '';
        
        if (empty($backupFile)) {
            sendJsonResponse(['success' => false, 'message' => 'Archivo no especificado'], 400);
        }
        
        $result = $backupManager->delete($backupFile, $userId);
        
        sendJsonResponse($result, $result['success'] ? 200 : 404);
        break;
    
    // ========================================
    // ESTADÍSTICAS
    // ========================================
    case 'stats':
        $stats = $backupManager->getStats();
        sendJsonResponse([
            'success' => true,
            'stats' => $stats
        ]);
        break;
    
    // ========================================
    // LIMPIAR BACKUPS ANTIGUOS
    // ========================================
    case 'cleanup':
        // Verificar CSRF
        if (!validateCsrfToken($input['csrf_token'] ?? '')) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }
        
        $keepCount = (int)($input['keep_count'] ?? 10);
        $keepCount = max(1, min(50, $keepCount)); // Limitar entre 1 y 50
        
        $result = $backupManager->cleanup($keepCount, $userId);
        
        sendJsonResponse($result);
        break;
    
    // ========================================
    // HISTORIAL DE OPERACIONES
    // ========================================
    case 'logs':
        $type = $input['type'] ?? 'all';
        $limit = (int)($input['limit'] ?? 50);
        $limit = max(1, min(100, $limit));
        
        $logs = [];
        
        if ($type === 'backup' || $type === 'all') {
            $backupLogs = $backupManager->getBackupLog($limit);
            foreach ($backupLogs as &$log) {
                $log['log_type'] = 'backup';
            }
            $logs = array_merge($logs, $backupLogs);
        }
        
        if ($type === 'restore' || $type === 'all') {
            $restoreLogs = $backupManager->getRestoreLog($limit);
            foreach ($restoreLogs as &$log) {
                $log['log_type'] = 'restore';
            }
            $logs = array_merge($logs, $restoreLogs);
        }
        
        // Ordenar por timestamp
        usort($logs, function($a, $b) {
            return strtotime($b['timestamp']) - strtotime($a['timestamp']);
        });
        
        // Limitar resultados
        $logs = array_slice($logs, 0, $limit);
        
        sendJsonResponse([
            'success' => true,
            'logs' => $logs,
            'count' => count($logs)
        ]);
        break;
    
    // ========================================
    // SUBIR BACKUP
    // ========================================
    case 'upload':
        // Limpiar cualquier salida previa
        while (ob_get_level()) {
            ob_end_clean();
        }
        ob_start();
        
        // Verificar CSRF
        if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
            ob_clean();
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }
        
        // Verificar que se subió un archivo
        if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
            $errorMessages = [
                UPLOAD_ERR_INI_SIZE => 'El archivo excede el tamaño máximo permitido',
                UPLOAD_ERR_FORM_SIZE => 'El archivo excede el tamaño máximo del formulario',
                UPLOAD_ERR_PARTIAL => 'El archivo se subió parcialmente',
                UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo',
                UPLOAD_ERR_NO_TMP_DIR => 'Falta la carpeta temporal',
                UPLOAD_ERR_CANT_WRITE => 'Error al escribir el archivo',
                UPLOAD_ERR_EXTENSION => 'Extensión de PHP detuvo la subida'
            ];
            $errorCode = $_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE;
            $message = $errorMessages[$errorCode] ?? 'Error al subir el archivo';
            ob_clean();
            sendJsonResponse(['success' => false, 'message' => $message], 400);
        }
        
        $result = $backupManager->upload($_FILES['backup_file'], $userId);
        
        // Limpiar cualquier salida generada durante el proceso
        ob_clean();
        sendJsonResponse($result, $result['success'] ? 200 : 400);
        break;
    
    // ========================================
    // RESETEAR APLICACIÓN
    // ========================================
    case 'reset_app':
        // Verificar CSRF
        if (!validateCsrfToken($input['csrf_token'] ?? '')) {
            sendJsonResponse(['success' => false, 'message' => 'Token de seguridad inválido'], 403);
        }
        
        // Verificar confirmación
        if (($input['confirm'] ?? '') !== 'RESETEAR') {
            sendJsonResponse(['success' => false, 'message' => 'Confirmación inválida'], 400);
        }
        
        $result = $backupManager->resetApp($userId);
        sendJsonResponse($result, $result['success'] ? 200 : 500);
        break;
    
    // ========================================
    // ACCIÓN NO RECONOCIDA
    // ========================================
    default:
        sendJsonResponse([
            'success' => false,
            'message' => 'Acción no reconocida',
            'available_actions' => ['list', 'create', 'create_full', 'upload', 'download', 'restore', 'delete', 'stats', 'cleanup', 'reset_app', 'logs']
        ], 400);
}
