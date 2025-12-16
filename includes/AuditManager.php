<?php
/**
 * AuditManager.php - Gestor de Auditoría del Sistema
 * 
 * Registra y consulta operaciones sensibles del sistema.
 * Solo Owner puede consultar los logs.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

class AuditManager
{
    private string $auditLogFile;
    
    // Tipos de operaciones auditables
    public const OPERATION_RENTAL_CREATE = 'rental_create';
    public const OPERATION_RENTAL_UPDATE = 'rental_update';
    public const OPERATION_RENTAL_DELETE = 'rental_delete';
    public const OPERATION_RENTAL_CHECKIN = 'rental_checkin';
    
    public const OPERATION_MAINTENANCE_CREATE = 'maintenance_create';
    public const OPERATION_MAINTENANCE_UPDATE = 'maintenance_update';
    public const OPERATION_MAINTENANCE_DELETE = 'maintenance_delete';
    
    public const OPERATION_BACKUP_CREATE = 'backup_create';
    public const OPERATION_BACKUP_RESTORE = 'backup_restore';
    public const OPERATION_BACKUP_DELETE = 'backup_delete';
    
    public const OPERATION_USER_CREATE = 'user_create';
    public const OPERATION_USER_UPDATE = 'user_update';
    public const OPERATION_USER_DELETE = 'user_delete';
    public const OPERATION_USER_ACTIVATE = 'user_activate';
    public const OPERATION_USER_DEACTIVATE = 'user_deactivate';
    
    public const OPERATION_LOGIN_SUCCESS = 'login_success';
    public const OPERATION_LOGIN_FAILED = 'login_failed';
    public const OPERATION_LOGOUT = 'logout';
    
    /**
     * Constructor
     */
    public function __construct()
    {
        $this->auditLogFile = ROOT_PATH . '/data/audit_log.json';
        
        // Crear archivo de auditoría si no existe
        $this->ensureAuditLogFile();
    }
    
    /**
     * Asegurar que el archivo de auditoría exista
     */
    private function ensureAuditLogFile(): void
    {
        if (!file_exists($this->auditLogFile)) {
            $initialStructure = [
                'logs' => [],
                'metadata' => [
                    'created_at' => date('c'),
                    'last_entry' => null,
                    'total_entries' => 0
                ]
            ];
            file_put_contents($this->auditLogFile, json_encode($initialStructure, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
    }
    
    /**
     * Leer datos del archivo de auditoría
     * @return array
     */
    private function readData(): array
    {
        $content = file_get_contents($this->auditLogFile);
        if ($content === false) {
            return ['logs' => [], 'metadata' => []];
        }
        $data = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['logs' => [], 'metadata' => []];
        }
        return $data;
    }
    
    /**
     * Escribir datos al archivo de auditoría
     * @param array $data
     * @return bool
     */
    private function writeData(array $data): bool
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        return file_put_contents($this->auditLogFile, $json) !== false;
    }
    
    /**
     * Registrar una operación en el log de auditoría
     * 
     * @param string $operation Tipo de operación (usar constantes de clase)
     * @param string $userId ID del usuario que realiza la operación
     * @param array $details Detalles adicionales de la operación
     * @param string|null $targetId ID del recurso afectado (opcional)
     * @return bool
     */
    public function log(string $operation, string $userId, array $details = [], ?string $targetId = null): bool
    {
        try {
            $data = $this->readData();
            
            if (!isset($data['logs'])) {
                $data['logs'] = [];
            }
            
            $logEntry = [
                'id' => 'audit_' . uniqid(),
                'timestamp' => date('c'),
                'operation' => $operation,
                'user_id' => $userId,
                'target_id' => $targetId,
                'ip_address' => $this->getClientIp(),
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
                'details' => $details
            ];
            
            // Agregar al inicio del array para tener los más recientes primero
            array_unshift($data['logs'], $logEntry);
            
            // Actualizar metadatos
            $data['metadata']['last_entry'] = $logEntry['timestamp'];
            $data['metadata']['total_entries'] = count($data['logs']);
            
            // Limitar el tamaño del log (mantener últimos 10,000 registros)
            if (count($data['logs']) > 10000) {
                $data['logs'] = array_slice($data['logs'], 0, 10000);
            }
            
            return $this->writeData($data);
            
        } catch (Exception $e) {
            error_log('AuditManager Error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Obtener la IP del cliente
     * 
     * @return string
     */
    private function getClientIp(): string
    {
        $ipKeys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
        
        foreach ($ipKeys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                // Si hay múltiples IPs, tomar la primera
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                // Validar que sea una IP válida
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        
        return 'Unknown';
    }
    
    /**
     * Obtener logs de auditoría con filtros y paginación
     * 
     * @param array $filters Filtros opcionales (operation, user_id, date_from, date_to, target_id)
     * @param int $page Número de página (1-indexed)
     * @param int $perPage Registros por página
     * @return array
     */
    public function getLogs(array $filters = [], int $page = 1, int $perPage = 50): array
    {
        try {
            $data = $this->readData();
            $logs = $data['logs'] ?? [];
            
            // Aplicar filtros
            $filteredLogs = array_filter($logs, function($log) use ($filters) {
                // Filtro por operación
                if (!empty($filters['operation']) && $log['operation'] !== $filters['operation']) {
                    return false;
                }
                
                // Filtro por usuario
                if (!empty($filters['user_id']) && $log['user_id'] !== $filters['user_id']) {
                    return false;
                }
                
                // Filtro por recurso objetivo
                if (!empty($filters['target_id']) && $log['target_id'] !== $filters['target_id']) {
                    return false;
                }
                
                // Filtro por fecha desde
                if (!empty($filters['date_from'])) {
                    $logDate = strtotime($log['timestamp']);
                    $fromDate = strtotime($filters['date_from']);
                    if ($logDate < $fromDate) {
                        return false;
                    }
                }
                
                // Filtro por fecha hasta
                if (!empty($filters['date_to'])) {
                    $logDate = strtotime($log['timestamp']);
                    $toDate = strtotime($filters['date_to'] . ' 23:59:59');
                    if ($logDate > $toDate) {
                        return false;
                    }
                }
                
                // Filtro por IP
                if (!empty($filters['ip_address']) && $log['ip_address'] !== $filters['ip_address']) {
                    return false;
                }
                
                return true;
            });
            
            // Re-indexar array después de filtrar
            $filteredLogs = array_values($filteredLogs);
            $totalFiltered = count($filteredLogs);
            
            // Calcular paginación
            $totalPages = ceil($totalFiltered / $perPage);
            $offset = ($page - 1) * $perPage;
            
            // Obtener página actual
            $pagedLogs = array_slice($filteredLogs, $offset, $perPage);
            
            return [
                'success' => true,
                'logs' => $pagedLogs,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total_items' => $totalFiltered,
                    'total_pages' => $totalPages,
                    'has_more' => $page < $totalPages
                ],
                'metadata' => $data['metadata'] ?? []
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener logs: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Obtener resumen de operaciones por tipo
     * 
     * @param string|null $dateFrom Fecha desde (opcional)
     * @param string|null $dateTo Fecha hasta (opcional)
     * @return array
     */
    public function getSummary(?string $dateFrom = null, ?string $dateTo = null): array
    {
        try {
            $data = $this->readData();
            $logs = $data['logs'] ?? [];
            
            // Filtrar por rango de fechas si se especifica
            if ($dateFrom || $dateTo) {
                $logs = array_filter($logs, function($log) use ($dateFrom, $dateTo) {
                    $logDate = strtotime($log['timestamp']);
                    
                    if ($dateFrom && $logDate < strtotime($dateFrom)) {
                        return false;
                    }
                    if ($dateTo && $logDate > strtotime($dateTo . ' 23:59:59')) {
                        return false;
                    }
                    
                    return true;
                });
            }
            
            // Contar por tipo de operación
            $operationCounts = [];
            $userActivity = [];
            $ipActivity = [];
            
            foreach ($logs as $log) {
                // Por operación
                $op = $log['operation'];
                $operationCounts[$op] = ($operationCounts[$op] ?? 0) + 1;
                
                // Por usuario
                $userId = $log['user_id'];
                $userActivity[$userId] = ($userActivity[$userId] ?? 0) + 1;
                
                // Por IP
                $ip = $log['ip_address'];
                $ipActivity[$ip] = ($ipActivity[$ip] ?? 0) + 1;
            }
            
            // Ordenar por cantidad descendente
            arsort($operationCounts);
            arsort($userActivity);
            arsort($ipActivity);
            
            return [
                'success' => true,
                'summary' => [
                    'total_logs' => count($logs),
                    'date_range' => [
                        'from' => $dateFrom,
                        'to' => $dateTo
                    ],
                    'by_operation' => $operationCounts,
                    'by_user' => array_slice($userActivity, 0, 10, true), // Top 10
                    'by_ip' => array_slice($ipActivity, 0, 10, true) // Top 10
                ]
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener resumen: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Obtener tipos de operación disponibles con descripciones
     * 
     * @return array
     */
    public function getOperationTypes(): array
    {
        return [
            self::OPERATION_RENTAL_CREATE => 'Crear renta/viaje',
            self::OPERATION_RENTAL_UPDATE => 'Actualizar renta/viaje',
            self::OPERATION_RENTAL_DELETE => 'Eliminar renta/viaje',
            self::OPERATION_RENTAL_CHECKIN => 'Check-in de renta/viaje',
            
            self::OPERATION_MAINTENANCE_CREATE => 'Crear mantenimiento',
            self::OPERATION_MAINTENANCE_UPDATE => 'Actualizar mantenimiento',
            self::OPERATION_MAINTENANCE_DELETE => 'Eliminar mantenimiento',
            
            self::OPERATION_BACKUP_CREATE => 'Crear backup',
            self::OPERATION_BACKUP_RESTORE => 'Restaurar backup',
            self::OPERATION_BACKUP_DELETE => 'Eliminar backup',
            
            self::OPERATION_USER_CREATE => 'Crear usuario',
            self::OPERATION_USER_UPDATE => 'Actualizar usuario',
            self::OPERATION_USER_DELETE => 'Eliminar usuario',
            self::OPERATION_USER_ACTIVATE => 'Activar usuario',
            self::OPERATION_USER_DEACTIVATE => 'Desactivar usuario',
            
            self::OPERATION_LOGIN_SUCCESS => 'Inicio de sesión exitoso',
            self::OPERATION_LOGIN_FAILED => 'Intento de inicio de sesión fallido',
            self::OPERATION_LOGOUT => 'Cierre de sesión'
        ];
    }
    
    /**
     * Limpiar logs antiguos (mantener solo los últimos N días)
     * 
     * @param int $daysToKeep Días a mantener
     * @return array
     */
    public function cleanOldLogs(int $daysToKeep = 90): array
    {
        try {
            $data = $this->readData();
            $logs = $data['logs'] ?? [];
            
            $cutoffDate = strtotime("-{$daysToKeep} days");
            $originalCount = count($logs);
            
            $logs = array_filter($logs, function($log) use ($cutoffDate) {
                return strtotime($log['timestamp']) >= $cutoffDate;
            });
            
            $logs = array_values($logs);
            $removedCount = $originalCount - count($logs);
            
            $data['logs'] = $logs;
            $data['metadata']['total_entries'] = count($logs);
            $data['metadata']['last_cleanup'] = date('c');
            
            $this->writeData($data);
            
            return [
                'success' => true,
                'message' => "Limpieza completada: {$removedCount} registros eliminados",
                'removed_count' => $removedCount,
                'remaining_count' => count($logs)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al limpiar logs: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Exportar logs a CSV
     * 
     * @param array $filters Filtros opcionales
     * @return string|false CSV content o false en error
     */
    public function exportToCsv(array $filters = [])
    {
        try {
            $result = $this->getLogs($filters, 1, 10000); // Máximo 10,000 registros
            
            if (!$result['success']) {
                return false;
            }
            
            $logs = $result['logs'];
            
            if (empty($logs)) {
                return false;
            }
            
            $output = fopen('php://temp', 'r+');
            
            // Encabezados
            fputcsv($output, ['ID', 'Fecha/Hora', 'Operación', 'Usuario ID', 'Recurso ID', 'IP', 'User Agent', 'Detalles']);
            
            // Datos
            foreach ($logs as $log) {
                fputcsv($output, [
                    $log['id'],
                    $log['timestamp'],
                    $log['operation'],
                    $log['user_id'],
                    $log['target_id'] ?? '',
                    $log['ip_address'],
                    $log['user_agent'] ?? '',
                    json_encode($log['details'] ?? [], JSON_UNESCAPED_UNICODE)
                ]);
            }
            
            rewind($output);
            $csv = stream_get_contents($output);
            fclose($output);
            
            return $csv;
            
        } catch (Exception $e) {
            return false;
        }
    }
}
