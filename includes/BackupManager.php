<?php
/**
 * CarTracker - Backup Manager
 * 
 * Gestiona la creación, listado y restauración de backups del sistema.
 * Solo accesible para usuarios con rol Owner.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

class BackupManager
{
    private string $dataPath;
    private string $uploadsPath;
    private string $backupsPath;
    
    public function __construct()
    {
        $this->dataPath = DATA_PATH;
        $this->uploadsPath = UPLOADS_PATH;
        $this->backupsPath = DATA_PATH . '/backups';
        
        // Crear carpeta de backups si no existe
        if (!is_dir($this->backupsPath)) {
            mkdir($this->backupsPath, 0755, true);
        }
    }
    
    /**
     * Crear un backup completo del sistema
     * 
     * @param string $description Descripción opcional del backup
     * @return array Resultado de la operación
     */
    public function createBackup(string $description = ''): array
    {
        try {
            $timestamp = date('Y-m-d_His');
            $backupName = "backup_{$timestamp}";
            $zipPath = $this->backupsPath . "/{$backupName}.zip";
            
            $zip = new ZipArchive();
            
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new Exception('No se pudo crear el archivo ZIP');
            }
            
            // Agregar archivos JSON de datos
            $dataFiles = ['users.json', 'vehicles.json', 'maintenances.json', 'rentals.json', 'settings.json'];
            foreach ($dataFiles as $file) {
                $filePath = $this->dataPath . '/' . $file;
                if (file_exists($filePath)) {
                    $zip->addFile($filePath, 'data/' . $file);
                }
            }
            
            // Agregar carpeta de uploads
            $this->addFolderToZip($zip, $this->uploadsPath, 'uploads');
            
            // Agregar metadatos del backup
            $metadata = [
                'created_at' => date('Y-m-d H:i:s'),
                'timestamp' => $timestamp,
                'description' => $description,
                'created_by' => $_SESSION['user']['username'] ?? 'system',
                'version' => APP_INFO['version'] ?? '1.0.0',
                'files' => [
                    'data' => $dataFiles,
                    'uploads_count' => $this->countFiles($this->uploadsPath)
                ],
                'php_version' => PHP_VERSION,
                'server' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'
            ];
            
            $zip->addFromString('backup_info.json', json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            
            $zip->close();
            
            // Verificar que el archivo se creó correctamente
            if (!file_exists($zipPath)) {
                throw new Exception('Error al crear el archivo de backup');
            }
            
            // Registrar el backup en el log
            $this->logBackup('create', $backupName, $description);
            
            // Limpiar backups antiguos (mantener solo los últimos 10)
            $this->cleanOldBackups(10);
            
            return [
                'success' => true,
                'message' => 'Backup creado exitosamente',
                'filename' => $backupName . '.zip',
                'size' => filesize($zipPath),
                'path' => $zipPath
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al crear backup: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Obtener lista de backups disponibles
     * 
     * @return array Lista de backups
     */
    public function listBackups(): array
    {
        $backups = [];
        
        if (!is_dir($this->backupsPath)) {
            return $backups;
        }
        
        $files = glob($this->backupsPath . '/backup_*.zip');
        
        foreach ($files as $file) {
            $filename = basename($file);
            $backupName = pathinfo($filename, PATHINFO_FILENAME);
            
            // Intentar leer metadatos del backup
            $metadata = $this->getBackupMetadata($file);
            
            $backups[] = [
                'filename' => $filename,
                'name' => $backupName,
                'size' => filesize($file),
                'size_formatted' => $this->formatFileSize(filesize($file)),
                'created_at' => $metadata['created_at'] ?? date('Y-m-d H:i:s', filemtime($file)),
                'description' => $metadata['description'] ?? '',
                'created_by' => $metadata['created_by'] ?? 'Unknown',
                'version' => $metadata['version'] ?? 'N/A'
            ];
        }
        
        // Ordenar por fecha de creación (más reciente primero)
        usort($backups, fn($a, $b) => strtotime($b['created_at']) <=> strtotime($a['created_at']));
        
        return $backups;
    }
    
    /**
     * Descargar un backup
     * 
     * @param string $filename Nombre del archivo de backup
     * @return void
     */
    public function downloadBackup(string $filename): void
    {
        // Validar nombre del archivo
        if (!preg_match('/^backup_[\d_-]+\.zip$/', $filename)) {
            throw new Exception('Nombre de archivo inválido');
        }
        
        $filePath = $this->backupsPath . '/' . $filename;
        
        if (!file_exists($filePath)) {
            throw new Exception('Archivo de backup no encontrado');
        }
        
        // Headers para descarga
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');
        
        // Enviar archivo
        readfile($filePath);
        exit;
    }
    
    /**
     * Eliminar un backup
     * 
     * @param string $filename Nombre del archivo
     * @return array Resultado
     */
    public function deleteBackup(string $filename): array
    {
        // Validar nombre del archivo
        if (!preg_match('/^backup_[\d_-]+\.zip$/', $filename)) {
            return ['success' => false, 'message' => 'Nombre de archivo inválido'];
        }
        
        $filePath = $this->backupsPath . '/' . $filename;
        
        if (!file_exists($filePath)) {
            return ['success' => false, 'message' => 'Archivo no encontrado'];
        }
        
        if (unlink($filePath)) {
            $this->logBackup('delete', $filename);
            return ['success' => true, 'message' => 'Backup eliminado correctamente'];
        }
        
        return ['success' => false, 'message' => 'Error al eliminar el backup'];
    }
    
    /**
     * Restaurar un backup (solo datos JSON)
     * 
     * @param string $filename Nombre del archivo
     * @param bool $includeUploads Incluir archivos de uploads
     * @return array Resultado
     */
    public function restoreBackup(string $filename, bool $includeUploads = false): array
    {
        // Validar nombre del archivo
        if (!preg_match('/^backup_[\d_-]+\.zip$/', $filename)) {
            return ['success' => false, 'message' => 'Nombre de archivo inválido'];
        }
        
        $filePath = $this->backupsPath . '/' . $filename;
        
        if (!file_exists($filePath)) {
            return ['success' => false, 'message' => 'Archivo de backup no encontrado'];
        }
        
        try {
            $zip = new ZipArchive();
            
            if ($zip->open($filePath) !== true) {
                throw new Exception('No se pudo abrir el archivo ZIP');
            }
            
            // Crear backup temporal antes de restaurar
            $this->createBackup('Auto-backup antes de restauración');
            
            // Restaurar archivos de datos
            $dataFiles = ['users.json', 'vehicles.json', 'maintenances.json', 'rentals.json', 'settings.json'];
            $restoredFiles = [];
            
            foreach ($dataFiles as $file) {
                $content = $zip->getFromName('data/' . $file);
                if ($content !== false) {
                    // Validar que es JSON válido
                    $decoded = json_decode($content, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        file_put_contents($this->dataPath . '/' . $file, $content);
                        $restoredFiles[] = $file;
                    }
                }
            }
            
            // Restaurar uploads si se solicita
            if ($includeUploads) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if (strpos($name, 'uploads/') === 0 && substr($name, -1) !== '/') {
                        $destPath = dirname($this->uploadsPath . '/' . substr($name, 8));
                        if (!is_dir($destPath)) {
                            mkdir($destPath, 0755, true);
                        }
                        $zip->extractTo(dirname($this->uploadsPath), $name);
                    }
                }
            }
            
            $zip->close();
            
            $this->logBackup('restore', $filename);
            
            return [
                'success' => true,
                'message' => 'Backup restaurado exitosamente',
                'restored_files' => $restoredFiles
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al restaurar backup: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Obtener metadatos de un backup
     */
    private function getBackupMetadata(string $zipPath): array
    {
        $zip = new ZipArchive();
        
        if ($zip->open($zipPath) !== true) {
            return [];
        }
        
        $content = $zip->getFromName('backup_info.json');
        $zip->close();
        
        if ($content === false) {
            return [];
        }
        
        return json_decode($content, true) ?? [];
    }
    
    /**
     * Agregar carpeta completa al ZIP
     */
    private function addFolderToZip(ZipArchive $zip, string $folder, string $zipPath): void
    {
        if (!is_dir($folder)) {
            return;
        }
        
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        
        foreach ($files as $file) {
            if (!$file->isDir()) {
                $filePath = $file->getRealPath();
                $relativePath = $zipPath . '/' . substr($filePath, strlen($folder) + 1);
                $zip->addFile($filePath, str_replace('\\', '/', $relativePath));
            }
        }
    }
    
    /**
     * Contar archivos en una carpeta
     */
    private function countFiles(string $folder): int
    {
        if (!is_dir($folder)) {
            return 0;
        }
        
        $count = 0;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        
        foreach ($files as $file) {
            if (!$file->isDir()) {
                $count++;
            }
        }
        
        return $count;
    }
    
    /**
     * Limpiar backups antiguos
     */
    private function cleanOldBackups(int $keep = 10): void
    {
        $backups = $this->listBackups();
        
        if (count($backups) <= $keep) {
            return;
        }
        
        // Eliminar los backups más antiguos
        $toDelete = array_slice($backups, $keep);
        
        foreach ($toDelete as $backup) {
            @unlink($this->backupsPath . '/' . $backup['filename']);
        }
    }
    
    /**
     * Registrar operación de backup en log
     */
    private function logBackup(string $action, string $filename, string $description = ''): void
    {
        $logFile = $this->backupsPath . '/backup_log.json';
        $logs = [];
        
        if (file_exists($logFile)) {
            $logs = json_decode(file_get_contents($logFile), true) ?? [];
        }
        
        $logs[] = [
            'action' => $action,
            'filename' => $filename,
            'description' => $description,
            'user' => $_SESSION['user']['username'] ?? 'system',
            'timestamp' => date('Y-m-d H:i:s'),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ];
        
        // Mantener solo los últimos 100 registros
        $logs = array_slice($logs, -100);
        
        file_put_contents($logFile, json_encode($logs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
    
    /**
     * Formatear tamaño de archivo
     */
    public function formatFileSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $index = 0;
        
        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }
        
        return round($bytes, 2) . ' ' . $units[$index];
    }
    
    /**
     * Obtener espacio usado por backups
     */
    public function getBackupsSize(): array
    {
        $totalSize = 0;
        $count = 0;
        
        $files = glob($this->backupsPath . '/backup_*.zip');
        
        foreach ($files as $file) {
            $totalSize += filesize($file);
            $count++;
        }
        
        return [
            'count' => $count,
            'total_bytes' => $totalSize,
            'total_formatted' => $this->formatFileSize($totalSize)
        ];
    }
    
    /**
     * Obtener información del sistema para diagnóstico
     */
    public function getSystemInfo(): array
    {
        return [
            'php_version' => PHP_VERSION,
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'document_root' => $_SERVER['DOCUMENT_ROOT'] ?? 'Unknown',
            'data_path' => $this->dataPath,
            'uploads_path' => $this->uploadsPath,
            'backups_path' => $this->backupsPath,
            'zip_available' => class_exists('ZipArchive'),
            'data_writable' => is_writable($this->dataPath),
            'uploads_writable' => is_writable($this->uploadsPath),
            'backups_writable' => is_writable($this->backupsPath),
            'disk_free_space' => $this->formatFileSize(disk_free_space($this->dataPath)),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size')
        ];
    }
}
