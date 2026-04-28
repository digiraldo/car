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
     * Obtener lista dinámica de archivos JSON en data/ para backup.
     * Esto evita omisiones cuando se agregan nuevos archivos de datos.
     *
     * @return array
     */
    private function getDataFilesToBackup(): array
    {
        if (!is_dir($this->dataDir)) {
            return [];
        }

        $files = glob($this->dataDir . '/*.json') ?: [];
        $result = array_map('basename', $files);
        sort($result);

        return $result;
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
            
            // Copiar archivos JSON (lista dinámica)
            $copiedFiles = [];
            foreach ($this->getDataFilesToBackup() as $file) {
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
     * Crear un backup completo del sistema (datos + uploads)
     * 
     * @param string $userId ID del usuario que crea el backup
     * @param string $description Descripción opcional del backup
     * @return array Resultado de la operación
     */
    public function createFull(string $userId, string $description = ''): array
    {
        try {
            // Generar nombre único para el backup
            $timestamp = date('Y-m-d_His');
            $backupId = 'fullbackup_' . uniqid();
            $backupName = "{$timestamp}_{$backupId}";
            $backupPath = $this->backupDir . '/' . $backupName;
            
            // Crear directorio temporal para el backup
            if (!mkdir($backupPath, 0755, true)) {
                return ['success' => false, 'message' => 'No se pudo crear el directorio de backup'];
            }
            
            // Crear subdirectorios
            mkdir($backupPath . '/data', 0755, true);
            mkdir($backupPath . '/uploads', 0755, true);
            
            $copiedFiles = [];
            $totalSize = 0;
            
            // 1. Copiar archivos JSON de data/ (lista dinámica)
            foreach ($this->getDataFilesToBackup() as $file) {
                $sourcePath = $this->dataDir . '/' . $file;
                $destPath = $backupPath . '/data/' . $file;
                
                if (file_exists($sourcePath)) {
                    if (copy($sourcePath, $destPath)) {
                        $copiedFiles['data'][] = $file;
                        $totalSize += filesize($sourcePath);
                    }
                }
            }
            
            // 2. Copiar todo el directorio uploads/
            $uploadsDir = ROOT_PATH . '/uploads';
            $uploadsCopied = $this->copyDirectoryRecursive($uploadsDir, $backupPath . '/uploads');
            $copiedFiles['uploads'] = $uploadsCopied['files'];
            $totalSize += $uploadsCopied['size'];
            
            // Calcular totales
            $totalFiles = count($copiedFiles['data'] ?? []) + count($copiedFiles['uploads'] ?? []);
            
            // Crear archivo de metadatos
            $metadata = [
                'id' => $backupId,
                'name' => $backupName,
                'type' => 'full',
                'description' => $description,
                'created_at' => date('c'),
                'created_by' => $userId,
                'files' => $copiedFiles,
                'file_count' => $totalFiles,
                'data_files_count' => count($copiedFiles['data'] ?? []),
                'uploads_files_count' => count($copiedFiles['uploads'] ?? []),
                'total_size' => $totalSize,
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
            $this->logBackup('create_full', $backupId, $userId, $description);
            
            // Registrar en auditoría
            $this->auditManager->log(
                AuditManager::OPERATION_BACKUP_CREATE,
                $userId,
                [
                    'backup_name' => $backupName,
                    'backup_type' => 'full',
                    'description' => $description,
                    'data_files_count' => count($copiedFiles['data'] ?? []),
                    'uploads_files_count' => count($copiedFiles['uploads'] ?? []),
                    'total_files_count' => $totalFiles,
                    'total_size' => $totalSize
                ],
                $backupId
            );
            
            // Formatear tamaño
            $sizeFormatted = $this->formatSize($totalSize);
            
            return [
                'success' => true,
                'message' => 'Backup completo creado exitosamente',
                'backup' => [
                    'id' => $backupId,
                    'name' => $backupName,
                    'type' => 'full',
                    'file' => $backupName . '.zip',
                    'files_count' => $totalFiles,
                    'data_files_count' => count($copiedFiles['data'] ?? []),
                    'uploads_files_count' => count($copiedFiles['uploads'] ?? []),
                    'size_formatted' => $sizeFormatted,
                    'created_at' => $metadata['created_at']
                ]
            ];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Error al crear backup completo: ' . $e->getMessage()];
        }
    }
    
    /**
     * Copiar directorio recursivamente
     * 
     * @param string $source Directorio fuente
     * @param string $dest Directorio destino
     * @return array Lista de archivos copiados y tamaño total
     */
    private function copyDirectoryRecursive(string $source, string $dest): array
    {
        $files = [];
        $totalSize = 0;
        
        if (!is_dir($source)) {
            return ['files' => $files, 'size' => $totalSize];
        }
        
        if (!is_dir($dest)) {
            mkdir($dest, 0755, true);
        }
        
        $dir = opendir($source);
        while (($file = readdir($dir)) !== false) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            
            $sourcePath = $source . '/' . $file;
            $destPath = $dest . '/' . $file;
            
            if (is_dir($sourcePath)) {
                $subResult = $this->copyDirectoryRecursive($sourcePath, $destPath);
                $files = array_merge($files, $subResult['files']);
                $totalSize += $subResult['size'];
            } else {
                if (copy($sourcePath, $destPath)) {
                    $relativePath = str_replace(ROOT_PATH . '/uploads/', '', $sourcePath);
                    $files[] = $relativePath;
                    $totalSize += filesize($sourcePath);
                }
            }
        }
        closedir($dir);
        
        return ['files' => $files, 'size' => $totalSize];
    }
    
    /**
     * Formatear tamaño en bytes a formato legible
     * 
     * @param int $bytes Tamaño en bytes
     * @return string Tamaño formateado
     */
    private function formatSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        return round($bytes / pow(1024, $pow), 2) . ' ' . $units[$pow];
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
                // Normalizar el path para usar / en lugar de \
                $relativePath = str_replace('\\', '/', substr($filePath, strlen($sourceDir) + 1));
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
            
            // Determinar tipo de backup
            $backupType = $metadata['type'] ?? 'data';
            if (strpos($backupName, 'fullbackup_') !== false) {
                $backupType = 'full';
            }
            
            $backups[] = [
                'id' => $metadata['id'] ?? $backupName,
                'name' => $backupName,
                'type' => $backupType,
                'file' => basename($zipFile),
                'size' => filesize($zipFile),
                'size_formatted' => $this->formatBytes(filesize($zipFile)),
                'created_at' => $metadata['created_at'] ?? date('c', filemtime($zipFile)),
                'created_by' => $metadata['created_by'] ?? null,
                'description' => $metadata['description'] ?? '',
                'file_count' => $metadata['file_count'] ?? 0,
                'data_files_count' => $metadata['data_files_count'] ?? ($backupType === 'data' ? ($metadata['file_count'] ?? 0) : 0),
                'uploads_files_count' => $metadata['uploads_files_count'] ?? 0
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
            
            // Obtener metadatos para saber si es backup completo
            $metadata = $this->getBackupMetadata($zipPath);
            $isFullBackup = ($metadata['type'] ?? '') === 'full' || strpos($backupFile, 'fullbackup_') !== false;
            
            // Crear backup de seguridad antes de restaurar
            if ($isFullBackup) {
                $this->createFull($userId, 'Backup completo automático antes de restauración');
            } else {
                $this->create($userId, 'Backup automático antes de restauración');
            }
            
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                return ['success' => false, 'message' => 'No se pudo abrir el archivo de backup'];
            }
            
            $restoredFiles = [];
            $restoredUploads = [];
            
            // Debugear estructura del ZIP
            $zipStructure = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $zipStructure[] = $zip->getNameIndex($i);
            }
            
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $filename = $zip->getNameIndex($i);
                
                // Normalizar separadores de ruta
                $filename = str_replace('\\', '/', $filename);
                
                // Backup completo: estructura data/ y uploads/
                if ($isFullBackup) {
                    if (strpos($filename, 'data/') === 0) {
                        // Archivos JSON de data/
                        $relativeName = substr($filename, 5); // Remover 'data/'
                        
                        // Ignorar directorios vacíos y metadata
                        if (empty($relativeName) || substr($filename, -1) === '/' || $relativeName === 'metadata.json') {
                            continue;
                        }
                        
                        $content = $zip->getFromIndex($i);
                        if ($content !== false) {
                            $destPath = $this->dataDir . '/' . $relativeName;
                            $destDir = dirname($destPath);
                            if (!is_dir($destDir)) {
                                mkdir($destDir, 0755, true);
                            }
                            if (file_put_contents($destPath, $content) !== false) {
                                $restoredFiles[] = $relativeName;
                            }
                        }
                    } elseif (strpos($filename, 'uploads/') === 0) {
                        // Archivos de uploads/
                        $relativeName = substr($filename, 8); // Remover 'uploads/'
                        
                        // Ignorar directorios vacíos
                        if (empty($relativeName) || substr($filename, -1) === '/') {
                            continue;
                        }
                        
                        $content = $zip->getFromIndex($i);
                        if ($content !== false) {
                            $destPath = ROOT_PATH . '/uploads/' . $relativeName;
                            $destDir = dirname($destPath);
                            if (!is_dir($destDir)) {
                                mkdir($destDir, 0755, true);
                            }
                            if (file_put_contents($destPath, $content) !== false) {
                                $restoredUploads[] = $relativeName;
                            }
                        }
                    }
                } else {
                    // Backup tradicional: solo archivos JSON en raíz
                    if (pathinfo($filename, PATHINFO_EXTENSION) === 'json' && $filename !== 'metadata.json' && strpos($filename, '/') === false) {
                        $content = $zip->getFromIndex($i);
                        if ($content !== false) {
                            $destPath = $this->dataDir . '/' . $filename;
                            if (file_put_contents($destPath, $content) !== false) {
                                $restoredFiles[] = $filename;
                            }
                        }
                    }
                }
            }
            
            $zip->close();
            
            // Registrar restauración
            $this->logRestore($backupFile, $userId, array_merge($restoredFiles, $restoredUploads));
            
            // Registrar en auditoría (operación crítica)
            $this->auditManager->log(
                AuditManager::OPERATION_BACKUP_RESTORE,
                $userId,
                [
                    'backup_file' => $backupFile,
                    'backup_type' => $isFullBackup ? 'full' : 'data',
                    'restored_data_files' => $restoredFiles,
                    'restored_uploads_files' => $restoredUploads,
                    'data_files_count' => count($restoredFiles),
                    'uploads_files_count' => count($restoredUploads)
                ],
                $backupFile
            );
            
            $message = $isFullBackup 
                ? 'Backup completo restaurado exitosamente (' . count($restoredFiles) . ' datos, ' . count($restoredUploads) . ' archivos)'
                : 'Backup restaurado exitosamente';
            
            return [
                'success' => true,
                'message' => $message,
                'backup_type' => $isFullBackup ? 'full' : 'data',
                'restored_files' => $restoredFiles,
                'restored_uploads' => $restoredUploads,
                'files_count' => count($restoredFiles),
                'uploads_count' => count($restoredUploads)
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
    
    /**
     * Subir un backup desde archivo
     * 
     * @param array $file Datos del archivo subido ($_FILES)
     * @param string $userId ID del usuario que sube
     * @return array Resultado de la operación
     */
    public function upload(array $file, string $userId): array
    {
        try {
            // Validar extensión
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if ($extension !== 'zip') {
                return ['success' => false, 'message' => 'Solo se permiten archivos ZIP'];
            }
            
            // Validar que es un ZIP válido
            $zip = new ZipArchive();
            if ($zip->open($file['tmp_name']) !== true) {
                return ['success' => false, 'message' => 'El archivo no es un ZIP válido'];
            }
            
            // Verificar que contiene metadata.json (es un backup del sistema)
            $hasMetadata = $zip->locateName('metadata.json') !== false;
            $hasDataFolder = $zip->locateName('data/') !== false;
            
            // También verificar backups antiguos que tienen archivos JSON en raíz
            $hasJsonFiles = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (pathinfo($name, PATHINFO_EXTENSION) === 'json') {
                    $hasJsonFiles = true;
                    break;
                }
            }
            
            $zip->close();
            
            if (!$hasMetadata && !$hasDataFolder && !$hasJsonFiles) {
                return ['success' => false, 'message' => 'El archivo no parece ser un backup válido del sistema'];
            }
            
            // Crear directorio de backups si no existe
            if (!is_dir($this->backupDir)) {
                mkdir($this->backupDir, 0755, true);
            }
            
            // Generar nombre único para evitar conflictos
            $originalName = pathinfo($file['name'], PATHINFO_FILENAME);
            $newFilename = $originalName . '_uploaded_' . date('Ymd_His') . '.zip';
            $destPath = $this->backupDir . '/' . $newFilename;
            
            // Mover archivo
            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                return ['success' => false, 'message' => 'Error al guardar el archivo'];
            }
            
            // Registrar en log
            @$this->logBackup('upload', $newFilename, $userId, 'Backup subido: ' . $file['name']);
            
            // Registrar en auditoría (silenciar errores)
            try {
                @$this->auditManager->log(
                    AuditManager::OPERATION_BACKUP_CREATE,
                    $userId,
                    [
                        'action' => 'upload',
                        'original_name' => $file['name'],
                        'saved_as' => $newFilename,
                        'size' => @filesize($destPath)
                    ],
                    $newFilename
                );
            } catch (Exception $e) {
                // Ignorar errores de auditoría para no afectar la respuesta
            }
            
            return [
                'success' => true,
                'message' => 'Backup subido exitosamente',
                'filename' => $newFilename
            ];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Error al procesar el backup: ' . $e->getMessage()];
        }
    }
    
    /**
     * Resetear la aplicación (eliminar datos excepto usuarios y áreas)
     * 
     * @param string $userId ID del usuario que realiza el reset
     * @return array Resultado de la operación
     */
    public function resetApp(string $userId): array
    {
        try {
            $deletedFiles = [];
            $deletedDirs = [];
            $errors = [];
            
            // Archivos y directorios a PRESERVAR
            $preserveFiles = [
                'data/users.json',
                'data/areas.json'
            ];
            
            $preserveDirs = [
                'uploads/profiles',
                'uploads/areas'
            ];
            
            // Archivos que empiezan con punto (ocultos) se preservan automáticamente
            
            // 1. Limpiar directorio data/ (excepto users.json, areas.json y archivos ocultos)
            $dataDir = ROOT_PATH . '/data';
            if (is_dir($dataDir)) {
                $files = scandir($dataDir);
                foreach ($files as $file) {
                    if ($file === '.' || $file === '..') continue;
                    if (strpos($file, '.') === 0) continue; // Archivos ocultos
                    
                    $fullPath = $dataDir . '/' . $file;
                    $relativePath = 'data/' . $file;
                    
                    if (in_array($relativePath, $preserveFiles)) continue;
                    
                    if (is_file($fullPath)) {
                        if (unlink($fullPath)) {
                            $deletedFiles[] = $relativePath;
                        } else {
                            $errors[] = "No se pudo eliminar: $relativePath";
                        }
                    }
                }
            }
            
            // 2. Limpiar directorio uploads/ (excepto profiles/, areas/ y archivos ocultos)
            $uploadsDir = ROOT_PATH . '/uploads';
            if (is_dir($uploadsDir)) {
                $this->cleanDirectory($uploadsDir, $preserveDirs, $deletedFiles, $deletedDirs, $errors, 'uploads');
            }
            
            // 3. Limpiar directorio backups/ (excepto archivos ocultos)
            $backupsDir = ROOT_PATH . '/backups';
            if (is_dir($backupsDir)) {
                $files = scandir($backupsDir);
                foreach ($files as $file) {
                    if ($file === '.' || $file === '..') continue;
                    if (strpos($file, '.') === 0) continue; // Archivos ocultos
                    
                    $fullPath = $backupsDir . '/' . $file;
                    
                    if (is_file($fullPath)) {
                        if (unlink($fullPath)) {
                            $deletedFiles[] = 'backups/' . $file;
                        } else {
                            $errors[] = "No se pudo eliminar: backups/$file";
                        }
                    }
                }
            }
            
            // Registrar en auditoría
            $this->auditManager->log(
                'system_reset',
                $userId,
                [
                    'deleted_files_count' => count($deletedFiles),
                    'deleted_dirs_count' => count($deletedDirs),
                    'preserved' => array_merge($preserveFiles, $preserveDirs),
                    'errors_count' => count($errors)
                ],
                'system'
            );
            
            return [
                'success' => true,
                'message' => 'Aplicación reseteada exitosamente',
                'deleted_files' => count($deletedFiles),
                'deleted_dirs' => count($deletedDirs),
                'errors' => $errors
            ];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Error al resetear: ' . $e->getMessage()];
        }
    }
    
    /**
     * Limpiar directorio recursivamente respetando exclusiones
     * 
     * @param string $dir Directorio a limpiar
     * @param array $preserveDirs Directorios a preservar
     * @param array &$deletedFiles Lista de archivos eliminados
     * @param array &$deletedDirs Lista de directorios eliminados
     * @param array &$errors Lista de errores
     * @param string $basePath Path base para rutas relativas
     */
    private function cleanDirectory(string $dir, array $preserveDirs, array &$deletedFiles, array &$deletedDirs, array &$errors, string $basePath = ''): void
    {
        if (!is_dir($dir)) return;
        
        $items = scandir($dir);
        
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            if (strpos($item, '.') === 0) continue; // Archivos ocultos
            
            $fullPath = $dir . '/' . $item;
            $relativePath = $basePath . '/' . $item;
            
            if (is_dir($fullPath)) {
                // Verificar si este directorio debe preservarse
                $shouldPreserve = false;
                foreach ($preserveDirs as $preserve) {
                    if (strpos($relativePath, $preserve) === 0 || $relativePath === $preserve) {
                        $shouldPreserve = true;
                        break;
                    }
                }
                
                if ($shouldPreserve) continue;
                
                // Limpiar recursivamente
                $this->cleanDirectory($fullPath, $preserveDirs, $deletedFiles, $deletedDirs, $errors, $relativePath);
                
                // Intentar eliminar directorio vacío
                $remaining = array_diff(scandir($fullPath), ['.', '..']);
                // Filtrar archivos ocultos
                $remaining = array_filter($remaining, function($f) { return strpos($f, '.') !== 0; });
                
                if (empty($remaining)) {
                    if (@rmdir($fullPath)) {
                        $deletedDirs[] = $relativePath;
                    }
                }
            } else {
                if (unlink($fullPath)) {
                    $deletedFiles[] = $relativePath;
                } else {
                    $errors[] = "No se pudo eliminar: $relativePath";
                }
            }
        }
    }
}
