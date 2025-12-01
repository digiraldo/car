<?php
/**
 * JsonHandler.php - Manejador de archivos JSON
 * 
 * Clase para operaciones CRUD sobre archivos JSON
 * que actúan como base de datos del sistema.
 */

class JsonHandler
{
    private string $dataPath;
    
    /**
     * Constructor
     */
    public function __construct()
    {
        $this->dataPath = DATA_PATH;
        $this->ensureDataDirectory();
    }
    
    /**
     * Asegurar que el directorio data existe
     */
    private function ensureDataDirectory(): void
    {
        if (!is_dir($this->dataPath)) {
            mkdir($this->dataPath, 0755, true);
        }
    }
    
    /**
     * Obtener la ruta completa del archivo
     * @param string $filename Nombre del archivo (sin extensión)
     * @return string Ruta completa
     */
    private function getFilePath(string $filename): string
    {
        return $this->dataPath . '/' . $filename . '.json';
    }
    
    /**
     * Leer datos de un archivo JSON
     * @param string $filename Nombre del archivo (sin extensión)
     * @return array|null Datos o null si no existe
     */
    public function read(string $filename): ?array
    {
        $filePath = $this->getFilePath($filename);
        
        if (!file_exists($filePath)) {
            return null;
        }
        
        $content = file_get_contents($filePath);
        
        if ($content === false) {
            return null;
        }
        
        $data = json_decode($content, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log("Error al decodificar JSON de {$filename}: " . json_last_error_msg());
            return null;
        }
        
        return $data;
    }
    
    /**
     * Escribir datos a un archivo JSON
     * @param string $filename Nombre del archivo (sin extensión)
     * @param array $data Datos a escribir
     * @return bool True si se escribió correctamente
     */
    public function write(string $filename, array $data): bool
    {
        $filePath = $this->getFilePath($filename);
        
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        
        if ($json === false) {
            error_log("Error al codificar JSON para {$filename}: " . json_last_error_msg());
            return false;
        }
        
        // Escribir con bloqueo exclusivo para evitar condiciones de carrera
        $result = file_put_contents($filePath, $json, LOCK_EX);
        
        return $result !== false;
    }
    
    /**
     * Verificar si un archivo JSON existe y tiene datos
     * @param string $filename Nombre del archivo (sin extensión)
     * @return bool
     */
    public function exists(string $filename): bool
    {
        $data = $this->read($filename);
        return $data !== null && !empty($data);
    }
    
    /**
     * Verificar si un archivo JSON existe (aunque esté vacío)
     * @param string $filename Nombre del archivo (sin extensión)
     * @return bool
     */
    public function fileExists(string $filename): bool
    {
        return file_exists($this->getFilePath($filename));
    }
    
    /**
     * Crear archivo JSON vacío si no existe
     * @param string $filename Nombre del archivo (sin extensión)
     * @return bool
     */
    public function createIfNotExists(string $filename): bool
    {
        if (!$this->fileExists($filename)) {
            return $this->write($filename, []);
        }
        return true;
    }
    
    /**
     * Agregar un elemento a un archivo JSON (array)
     * @param string $filename Nombre del archivo
     * @param array $item Elemento a agregar
     * @return bool
     */
    public function append(string $filename, array $item): bool
    {
        $data = $this->read($filename) ?? [];
        $data[] = $item;
        return $this->write($filename, $data);
    }
    
    /**
     * Buscar un elemento por ID
     * @param string $filename Nombre del archivo
     * @param string $id ID a buscar
     * @param string $idField Nombre del campo ID (default: 'id')
     * @return array|null Elemento encontrado o null
     */
    public function findById(string $filename, string $id, string $idField = 'id'): ?array
    {
        $data = $this->read($filename) ?? [];
        
        foreach ($data as $item) {
            if (isset($item[$idField]) && $item[$idField] === $id) {
                return $item;
            }
        }
        
        return null;
    }
    
    /**
     * Buscar elementos por un campo específico
     * @param string $filename Nombre del archivo
     * @param string $field Campo a buscar
     * @param mixed $value Valor a buscar
     * @return array Elementos encontrados
     */
    public function findBy(string $filename, string $field, $value): array
    {
        $data = $this->read($filename) ?? [];
        
        return array_filter($data, function($item) use ($field, $value) {
            return isset($item[$field]) && $item[$field] === $value;
        });
    }
    
    /**
     * Actualizar un elemento por ID
     * @param string $filename Nombre del archivo
     * @param string $id ID del elemento
     * @param array $updates Campos a actualizar
     * @param string $idField Nombre del campo ID
     * @return bool
     */
    public function update(string $filename, string $id, array $updates, string $idField = 'id'): bool
    {
        $data = $this->read($filename) ?? [];
        $found = false;
        
        foreach ($data as &$item) {
            if (isset($item[$idField]) && $item[$idField] === $id) {
                $item = array_merge($item, $updates);
                $found = true;
                break;
            }
        }
        
        if ($found) {
            return $this->write($filename, $data);
        }
        
        return false;
    }
    
    /**
     * Eliminar un elemento por ID
     * @param string $filename Nombre del archivo
     * @param string $id ID del elemento
     * @param string $idField Nombre del campo ID
     * @return bool
     */
    public function delete(string $filename, string $id, string $idField = 'id'): bool
    {
        $data = $this->read($filename) ?? [];
        $initialCount = count($data);
        
        $data = array_values(array_filter($data, function($item) use ($id, $idField) {
            return !isset($item[$idField]) || $item[$idField] !== $id;
        }));
        
        if (count($data) < $initialCount) {
            return $this->write($filename, $data);
        }
        
        return false;
    }
    
    /**
     * Contar elementos en un archivo
     * @param string $filename Nombre del archivo
     * @return int
     */
    public function count(string $filename): int
    {
        $data = $this->read($filename) ?? [];
        return count($data);
    }
    
    /**
     * Hacer backup de un archivo
     * @param string $filename Nombre del archivo
     * @return bool
     */
    public function backup(string $filename): bool
    {
        $sourcePath = $this->getFilePath($filename);
        
        if (!file_exists($sourcePath)) {
            return false;
        }
        
        $backupDir = $this->dataPath . '/backups';
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        
        $timestamp = date('Y-m-d_H-i-s');
        $backupPath = $backupDir . '/' . $filename . '_' . $timestamp . '.json';
        
        return copy($sourcePath, $backupPath);
    }
}
