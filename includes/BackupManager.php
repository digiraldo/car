<?php
/**
 * BackupManager.php - Gestor de Backups del Sistema
 * 
 * Maneja la creación, restauración y gestión de backups de datos JSON.
 * Solo accesible para usuarios Owner.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

class BackupManager
{
    private string $backupDir;
    private string $dataDir;
    private JsonHandler $jsonHandler;
    private ?AuditManager $auditManager = null;
    private array $filesToBackup = [
        'areas.json',
        'users.json',
        'vehicles.json',
        'rentals.json',
        'maintenances.json',
        'settings.json',
        'trip_config.json'
    ];
    
    /**
     * Constructor
     */
    public function __construct()
    {
        $this->backupDir = ROOT_PATH . '/backups';
        $this->dataDir = ROOT_PATH . '/data';
        $this->jsonHandler = new JsonHandler();
        $this->auditManager = new AuditManager();
        
        // Crear directorio de backups si no existe
        $this->ensureBackupDirectory();
    }
    
    /**
     * Asegurar que el directorio de backups exista y esté protegido
     */
    private function ensureBackupDirectory(): void
    {
        if (!is_dir($this->backupDir)) {
            mkdir($this->backupDir, 0755, true);
        }
        
        // Crear .htaccess para proteger el directorio
        $htaccessPath = $this->backupDir . '/.htaccess';
        if (!file_exists($htaccessPath)) {
            file_put_contents($htaccessPath, "Order deny,allow\nDeny from all\n");
        }
        
        // Crear .gitignore para excluir backups del repositorio
        $gitignorePath = $this->backupDir . '/.gitignore';
        if (!file_exists($gitignorePath)) {
            file_put_contents($gitignorePath, "*\n!.htaccess\n!.gitignore\n");
        }
    }
    
    /**
     * Crear un nuevo backup
     * 
     * @param string $userId ID del usuario que crea el backup
     * @param string $description Descripción opcional del backup
     * @return array Resultado de la operación
     */
    public function create(string $userId, string $description = ''): array
    {
        try {
            // Generar nombre único para el backup
            $timestamp = date('Y-m-d_His');
            $backupId = 'backup_' . uniqid();
            $backupName = "{$timestamp}_{$backupId}";
            $backupPath = $this->backupDir . '/' . $backupName;
            
            // Crear directorio temporal para el backup
            if (!mkdir($backupPath, 0755, true)) {
                return ['success' => false, 'message' => 'No se pudo crear el directorio de backup'];
            }
            
            // Copiar archivos JSON
            $copiedFiles = [];
            foreach ($this->filesToBackup as $file) {
                $sourcePath = $this->dataDir . '/' . $file;
                $destPath = $backupPath . '/' . $file;
                
                if (file_exists($sourcePath)) {
                    if (copy($sourcePath, $destPath)) {
                        $copiedFiles[] = $file;
                    }
                }
            }
            
            // Crear archivo de metadatos
            $metadata = [
                'id' => $backupId,
                'name' => $backupName,
                'description' => $description,
                'created_at' => date('c'),
                'created_by' => $userId,
                'files' => $copiedFiles,
                'file_count' => count($copiedFiles),
                'php_version' => PHP_VERSION,
                'system_version' => defined('SYSTEM_VERSION') ? SYSTEM_VERSION : '1.0.0'
            ];
            
            file_put_contents($backupPath . '/metadata.json', json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            
            // Crear archivo ZIP
            $zipPath = $this->backupDir . '/' . $backupName . '.zip';
            $zipCreated = $this->createZip($backupPath, $zipPath);
            
            // Eliminar directorio temporal si el ZIP se creó correctamente
            if ($zipCreated) {
                $this->deleteDirectory($backupPath);
            }
            
            // Registrar en log de backups
            $this->logBackup('create', $backupId, $userId, $description);
            
            // Registrar en auditoría
            $this->auditManager->log(
                AuditManager::OPERATION_BACKUP_CREATE,
                $userId,
                [
                    'backup_name' => $backupName,
                    'description' => $description,
                    'files_count' => count($copiedFiles),
                    'files' => $copiedFiles
                ],
                $backupId
            );
            
            return [
                'success' => true,
                'message' => 'Backup creado exitosamente',
                'backup' => [
                    'id' => $backupId,
                    'name' => $backupName,
                    'file' => $backupName . '.zip',
                    'files_count' => count($copiedFiles),
                    'created_at' => $metadata['created_at']
                ]
            ];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Error al crear backup: ' . $e->getMessage()];
        }
    }
    
    /**
     * Crear archivo ZIP del backup
     * 
     * @param string $sourceDir Directorio fuente
     * @param string $zipPath Ruta del archivo ZIP
     * @return bool
     */
    private function createZip(string $sourceDir, string $zipPath): bool
    {
        if (!class_exists('ZipArchive')) {
            return false;
        }
        
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return false;
        }
        
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        
        foreach ($files as $file) {
            if (!$file->isDir()) {
                $filePath = $file->getRealPath();
                $relativePath = substr($filePath, strlen($sourceDir) + 1);
                $zip->addFile($filePath, $relativePath);
            }
        }
        
        return $zip->close();
    }
    
    /**
     * Eliminar directorio recursivamente
     * 
     * @param string $dir Ruta del directorio
     */
    private function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) return;
        
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->deleteDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }
    
    /**
     * Listar todos los backups disponibles
     * 
     * @return array Lista de backups
     */
    public function list(): array
    {
        $backups = [];
        
        if (!is_dir($this->backupDir)) {
            return $backups;
        }
        
        $files = glob($this->backupDir . '/*.zip');
        
        foreach ($files as $zipFile) {
            $backupName = basename($zipFile, '.zip');
            $metadata = $this->getBackupMetadata($zipFile);
            
            $backups[] = [
                'id' => $metadata['id'] ?? $backupName,
                'name' => $backupName,
                'file' => basename($zipFile),
                'size' => filesize($zipFile),
                'size_formatted' => $this->formatBytes(filesize($zipFile)),
                'created_at' => $metadata['created_at'] ?? date('c', filemtime($zipFile)),
                'created_by' => $metadata['created_by'] ?? null,
                'description' => $metadata['description'] ?? '',
                'file_count' => $metadata['file_count'] ?? 0
            ];
        }
        
        // Ordenar por fecha de creación (más reciente primero)
        usort($backups, function($a, $b) {
            return strtotime($b['created_at']) - strtotime($a['created_at']);
        });
        
        return $backups;
    }
    
    /**
     * Obtener metadatos de un backup desde el ZIP
     * 
     * @param string $zipPath Ruta del archivo ZIP
     * @return array Metadatos del backup
     */
    private function getBackupMetadata(string $zipPath): array
    {
        if (!class_exists('ZipArchive')) {
            return [];
        }
        
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return [];
        }
        
        $metadataContent = $zip->getFromName('metadata.json');
        $zip->close();
        
        if (!$metadataContent) {
            return [];
        }
        
        return json_decode($metadataContent, true) ?: [];
    }
    
    /**
     * Formatear bytes a unidades legibles
     * 
     * @param int $bytes
     * @return string
     */
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, 2) . ' ' . $units[$pow];
    }
    
    /**
     * Descargar un backup
     * 
     * @param string $backupFile Nombre del archivo de backup
     * @return array Resultado con la ruta o error
     */
    public function download(string $backupFile): array
    {
        // Sanitizar nombre del archivo
        $backupFile = basename($backupFile);
        $filePath = $this->backupDir . '/' . $backupFile;
        
        if (!file_exists($filePath)) {
            return ['success' => false, 'message' => 'Archivo de backup no encontrado'];
        }
        
        if (pathinfo($filePath, PATHINFO_EXTENSION) !== 'zip') {
            return ['success' => false, 'message' => 'Archivo no válido'];
        }
        
        return [
            'success' => true,
            'path' => $filePath,
            'filename' => $backupFile,
            'size' => filesize($filePath)
        ];
    }
    
    /**
     * Restaurar un backup
     * 
     * @param string $backupFile Nombre del archivo de backup
     * @param string $userId ID del usuario que restaura
     * @return array Resultado de la operación
     */
    public function restore(string $backupFile, string $userId): array
    {
        try {
            // Sanitizar nombre del archivo
            $backupFile = basename($backupFile);
            $zipPath = $this->backupDir . '/' . $backupFile;
            
            if (!file_exists($zipPath)) {
                return ['success' => false, 'message' => 'Archivo de backup no encontrado'];
            }
            
            if (!class_exists('ZipArchive')) {
                return ['success' => false, 'message' => 'La extensión ZipArchive no está disponible'];
            }
            
            // Crear backup de seguridad antes de restaurar
            $this->create($userId, 'Backup automático antes de restauración');
            
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                return ['success' => false, 'message' => 'No se pudo abrir el archivo de backup'];
            }
            
            // Extraer archivos
            $restoredFiles = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $filename = $zip->getNameIndex($i);
                
                // Solo restaurar archivos JSON (no metadata.json)
                if (pathinfo($filename, PATHINFO_EXTENSION) === 'json' && $filename !== 'metadata.json') {
                    $content = $zip->getFromIndex($i);
                    if ($content !== false) {
                        $destPath = $this->dataDir . '/' . $filename;
                        if (file_put_contents($destPath, $content) !== false) {
                            $restoredFiles[] = $filename;
                        }
                    }
                }
            }
            
            $zip->close();
            
            // Registrar restauración
            $this->logRestore($backupFile, $userId, $restoredFiles);
            
            // Registrar en auditoría (operación crítica)
            $this->auditManager->log(
                AuditManager::OPERATION_BACKUP_RESTORE,
                $userId,
                [
                    'backup_file' => $backupFile,
                    'restored_files' => $restoredFiles,
                    'files_count' => count($restoredFiles)
                ],
                $backupFile
            );
            
            return [
                'success' => true,
                'message' => 'Backup restaurado exitosamente',
                'restored_files' => $restoredFiles,
                'files_count' => count($restoredFiles)
            ];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Error al restaurar backup: ' . $e->getMessage()];
        }
    }
    
    /**
     * Eliminar un backup
     * 
     * @param string $backupFile Nombre del archivo de backup
     * @param string $userId ID del usuario que elimina
     * @return array Resultado de la operación
     */
    public function delete(string $backupFile, string $userId): array
    {
        // Sanitizar nombre del archivo
        $backupFile = basename($backupFile);
        $filePath = $this->backupDir . '/' . $backupFile;
        
        if (!file_exists($filePath)) {
            return ['success' => false, 'message' => 'Archivo de backup no encontrado'];
        }
        
        if (pathinfo($filePath, PATHINFO_EXTENSION) !== 'zip') {
            return ['success' => false, 'message' => 'Archivo no válido'];
        }
        
        // Obtener tamaño antes de eliminar para el log
        $fileSize = filesize($filePath);
        
        if (!unlink($filePath)) {
            return ['success' => false, 'message' => 'No se pudo eliminar el archivo'];
        }
        
        // Registrar eliminación
        $this->logBackup('delete', $backupFile, $userId, 'Backup eliminado');
        
        // Registrar en auditoría
        $this->auditManager->log(
            AuditManager::OPERATION_BACKUP_DELETE,
            $userId,
            [
                'backup_file' => $backupFile,
                'file_size' => $fileSize
            ],
            $backupFile
        );
        
        return [
            'success' => true,
            'message' => 'Backup eliminado exitosamente'
        ];
    }
    
    /**
     * Registrar operación de backup en el log
     * 
     * @param string $action Acción realizada
     * @param string $backupId ID del backup
     * @param string $userId ID del usuario
     * @param string $description Descripción
     */
    private function logBackup(string $action, string $backupId, string $userId, string $description): void
    {
        $logFile = $this->dataDir . '/backup_log.json';
        $logs = file_exists($logFile) ? json_decode(file_get_contents($logFile), true) : [];
        
        if (!is_array($logs)) {
            $logs = [];
        }
        
        $logs[] = [
            'id' => 'log_' . uniqid(),
            'action' => $action,
            'backup_id' => $backupId,
            'user_id' => $userId,
            'description' => $description,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'timestamp' => date('c')
        ];
        
        // Mantener solo los últimos 100 registros
        if (count($logs) > 100) {
            $logs = array_slice($logs, -100);
        }
        
        file_put_contents($logFile, json_encode($logs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
    
    /**
     * Registrar restauración en el log
     * 
     * @param string $backupFile Archivo restaurado
     * @param string $userId ID del usuario
     * @param array $restoredFiles Archivos restaurados
     */
    private function logRestore(string $backupFile, string $userId, array $restoredFiles): void
    {
        $logFile = $this->dataDir . '/restore_log.json';
        $logs = file_exists($logFile) ? json_decode(file_get_contents($logFile), true) : [];
        
        if (!is_array($logs)) {
            $logs = [];
        }
        
        $logs[] = [
            'id' => 'restore_' . uniqid(),
            'backup_file' => $backupFile,
            'user_id' => $userId,
            'restored_files' => $restoredFiles,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'timestamp' => date('c')
        ];
        
        file_put_contents($logFile, json_encode($logs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
    
    /**
     * Obtener historial de backups
     * 
     * @param int $limit Límite de registros
     * @return array Historial de backups
     */
    public function getBackupLog(int $limit = 50): array
    {
        $logFile = $this->dataDir . '/backup_log.json';
        
        if (!file_exists($logFile)) {
            return [];
        }
        
        $logs = json_decode(file_get_contents($logFile), true) ?: [];
        
        // Ordenar por fecha (más reciente primero)
        usort($logs, function($a, $b) {
            return strtotime($b['timestamp']) - strtotime($a['timestamp']);
        });
        
        return array_slice($logs, 0, $limit);
    }
    
    /**
     * Obtener historial de restauraciones
     * 
     * @param int $limit Límite de registros
     * @return array Historial de restauraciones
     */
    public function getRestoreLog(int $limit = 50): array
    {
        $logFile = $this->dataDir . '/restore_log.json';
        
        if (!file_exists($logFile)) {
            return [];
        }
        
        $logs = json_decode(file_get_contents($logFile), true) ?: [];
        
        // Ordenar por fecha (más reciente primero)
        usort($logs, function($a, $b) {
            return strtotime($b['timestamp']) - strtotime($a['timestamp']);
        });
        
        return array_slice($logs, 0, $limit);
    }
    
    /**
     * Obtener estadísticas de backups
     * 
     * @return array Estadísticas
     */
    public function getStats(): array
    {
        $backups = $this->list();
        $totalSize = 0;
        
        foreach ($backups as $backup) {
            $totalSize += $backup['size'];
        }
        
        return [
            'total_backups' => count($backups),
            'total_size' => $totalSize,
            'total_size_formatted' => $this->formatBytes($totalSize),
            'latest_backup' => !empty($backups) ? $backups[0] : null,
            'oldest_backup' => !empty($backups) ? end($backups) : null
        ];
    }
    
    /**
     * Limpiar backups antiguos (mantener solo los últimos N)
     * 
     * @param int $keepCount Cantidad de backups a mantener
     * @param string $userId ID del usuario que realiza la limpieza
     * @return array Resultado de la operación
     */
    public function cleanup(int $keepCount, string $userId): array
    {
        $backups = $this->list();
        
        if (count($backups) <= $keepCount) {
            return [
                'success' => true,
                'message' => 'No hay backups para eliminar',
                'deleted_count' => 0
            ];
        }
        
        // Eliminar los backups más antiguos
        $toDelete = array_slice($backups, $keepCount);
        $deletedCount = 0;
        
        foreach ($toDelete as $backup) {
            $result = $this->delete($backup['file'], $userId);
            if ($result['success']) {
                $deletedCount++;
            }
        }
        
        return [
            'success' => true,
            'message' => "Se eliminaron {$deletedCount} backups antiguos",
            'deleted_count' => $deletedCount
        ];
    }
}
