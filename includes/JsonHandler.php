<?php
/**
 * JsonHandler - Clase para gestión segura de archivos JSON
 * 
 * Esta clase proporciona métodos para leer y escribir archivos JSON
 * de forma segura, incluyendo bloqueo de archivos y validación.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

class JsonHandler
{
    /**
     * Directorio base donde se almacenan los archivos JSON
     */
    private string $dataDir;

    /**
     * Últimos errores ocurridos
     */
    private array $errors = [];

    /**
     * Constructor
     * 
     * @param string|null $dataDir Directorio de datos (opcional)
     */
    public function __construct(?string $dataDir = null)
    {
        $this->dataDir = $dataDir ?? dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
        
        // Crear directorio si no existe
        if (!is_dir($this->dataDir)) {
            mkdir($this->dataDir, 0755, true);
        }
    }

    /**
     * Lee y decodifica un archivo JSON
     * 
     * @param string $filename Nombre del archivo (con o sin extensión .json)
     * @param bool $assoc Retornar como array asociativo (default: true)
     * @return array|object|null Datos decodificados o null en caso de error
     */
    public function read(string $filename, bool $assoc = true): array|object|null
    {
        $this->errors = [];
        $filePath = $this->getFilePath($filename);

        // Verificar si el archivo existe
        if (!file_exists($filePath)) {
            $this->errors[] = "El archivo '{$filename}' no existe.";
            return $assoc ? [] : null;
        }

        // Abrir archivo con bloqueo compartido para lectura
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            $this->errors[] = "No se pudo abrir el archivo '{$filename}'.";
            return null;
        }

        // Aplicar bloqueo compartido (lectura)
        if (!flock($handle, LOCK_SH)) {
            $this->errors[] = "No se pudo obtener bloqueo de lectura para '{$filename}'.";
            fclose($handle);
            return null;
        }

        // Leer contenido
        $content = '';
        while (!feof($handle)) {
            $content .= fread($handle, 8192);
        }

        // Liberar bloqueo y cerrar
        flock($handle, LOCK_UN);
        fclose($handle);

        // Manejar archivo vacío
        if (empty(trim($content))) {
            return $assoc ? [] : null;
        }

        // Decodificar JSON
        $data = json_decode($content, $assoc);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->errors[] = "Error al decodificar JSON: " . json_last_error_msg();
            return null;
        }

        return $data;
    }

    /**
     * Escribe datos en un archivo JSON
     * 
     * @param string $filename Nombre del archivo
     * @param array|object $data Datos a escribir
     * @param int $flags Flags para json_encode (default: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
     * @return bool True si se escribió correctamente, false en caso contrario
     */
    public function write(string $filename, array|object $data, int $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE): bool
    {
        $this->errors = [];
        $filePath = $this->getFilePath($filename);

        // Codificar datos a JSON
        $jsonContent = json_encode($data, $flags);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->errors[] = "Error al codificar JSON: " . json_last_error_msg();
            return false;
        }

        // Abrir archivo para escritura (crear si no existe)
        $handle = fopen($filePath, 'c');
        if ($handle === false) {
            $this->errors[] = "No se pudo abrir/crear el archivo '{$filename}'.";
            return false;
        }

        // Aplicar bloqueo exclusivo para escritura
        if (!flock($handle, LOCK_EX)) {
            $this->errors[] = "No se pudo obtener bloqueo de escritura para '{$filename}'.";
            fclose($handle);
            return false;
        }

        // Truncar y escribir
        ftruncate($handle, 0);
        rewind($handle);
        $bytesWritten = fwrite($handle, $jsonContent);

        // Liberar bloqueo y cerrar
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        if ($bytesWritten === false) {
            $this->errors[] = "Error al escribir en el archivo '{$filename}'.";
            return false;
        }

        return true;
    }

    /**
     * Agrega un elemento a un array JSON existente
     * 
     * @param string $filename Nombre del archivo
     * @param array $item Elemento a agregar
     * @param string|null $key Clave del array donde agregar (null para array raíz)
     * @return bool True si se agregó correctamente
     */
    public function append(string $filename, array $item, ?string $key = null): bool
    {
        $data = $this->read($filename);
        
        if ($data === null) {
            $data = [];
        }

        if ($key !== null) {
            if (!isset($data[$key]) || !is_array($data[$key])) {
                $data[$key] = [];
            }
            $data[$key][] = $item;
        } else {
            $data[] = $item;
        }

        return $this->write($filename, $data);
    }

    /**
     * Actualiza un elemento en un array JSON por ID
     * 
     * @param string $filename Nombre del archivo
     * @param string $id ID del elemento a actualizar
     * @param array $newData Nuevos datos (se mezclan con los existentes)
     * @param string $idField Nombre del campo ID (default: 'id')
     * @return bool True si se actualizó correctamente
     */
    public function update(string $filename, string $id, array $newData, string $idField = 'id'): bool
    {
        $data = $this->read($filename);

        if ($data === null || empty($data)) {
            $this->errors[] = "No hay datos para actualizar.";
            return false;
        }

        $found = false;
        foreach ($data as &$item) {
            if (isset($item[$idField]) && $item[$idField] === $id) {
                $item = array_merge($item, $newData);
                $item['updated_at'] = date('Y-m-d H:i:s');
                $found = true;
                break;
            }
        }
        unset($item);

        if (!$found) {
            $this->errors[] = "Elemento con {$idField}='{$id}' no encontrado.";
            return false;
        }

        return $this->write($filename, $data);
    }

    /**
     * Elimina un elemento de un array JSON por ID
     * 
     * @param string $filename Nombre del archivo
     * @param string $id ID del elemento a eliminar
     * @param string $idField Nombre del campo ID (default: 'id')
     * @return bool True si se eliminó correctamente
     */
    public function delete(string $filename, string $id, string $idField = 'id'): bool
    {
        $data = $this->read($filename);

        if ($data === null || empty($data)) {
            $this->errors[] = "No hay datos para eliminar.";
            return false;
        }

        $originalCount = count($data);
        $data = array_values(array_filter($data, function($item) use ($id, $idField) {
            return !isset($item[$idField]) || $item[$idField] !== $id;
        }));

        if (count($data) === $originalCount) {
            $this->errors[] = "Elemento con {$idField}='{$id}' no encontrado.";
            return false;
        }

        return $this->write($filename, $data);
    }

    /**
     * Busca un elemento por ID
     * 
     * @param string $filename Nombre del archivo
     * @param string $id ID del elemento a buscar
     * @param string $idField Nombre del campo ID (default: 'id')
     * @return array|null Elemento encontrado o null
     */
    public function findById(string $filename, string $id, string $idField = 'id'): ?array
    {
        $data = $this->read($filename);

        if ($data === null || empty($data)) {
            return null;
        }

        foreach ($data as $item) {
            if (isset($item[$idField]) && $item[$idField] === $id) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Busca elementos por criterios
     * 
     * @param string $filename Nombre del archivo
     * @param array $criteria Criterios de búsqueda (campo => valor)
     * @return array Elementos encontrados
     */
    public function findBy(string $filename, array $criteria): array
    {
        $data = $this->read($filename);

        if ($data === null || empty($data)) {
            return [];
        }

        return array_values(array_filter($data, function($item) use ($criteria) {
            foreach ($criteria as $field => $value) {
                if (!isset($item[$field]) || $item[$field] !== $value) {
                    return false;
                }
            }
            return true;
        }));
    }

    /**
     * Genera un ID único
     * 
     * @param string $prefix Prefijo para el ID (default: '')
     * @return string ID único generado
     */
    public function generateId(string $prefix = ''): string
    {
        return $prefix . uniqid() . bin2hex(random_bytes(4));
    }

    /**
     * Verifica si un archivo JSON existe
     * 
     * @param string $filename Nombre del archivo
     * @return bool True si existe
     */
    public function exists(string $filename): bool
    {
        return file_exists($this->getFilePath($filename));
    }

    /**
     * Crea un archivo JSON vacío si no existe
     * 
     * @param string $filename Nombre del archivo
     * @param array $initialData Datos iniciales (default: array vacío)
     * @return bool True si se creó o ya existía
     */
    public function createIfNotExists(string $filename, array $initialData = []): bool
    {
        if ($this->exists($filename)) {
            return true;
        }

        return $this->write($filename, $initialData);
    }

    /**
     * Realiza backup de un archivo JSON
     * 
     * @param string $filename Nombre del archivo
     * @param string|null $backupDir Directorio de backup (default: data/backups)
     * @return string|false Ruta del backup o false en error
     */
    public function backup(string $filename, ?string $backupDir = null): string|false
    {
        $filePath = $this->getFilePath($filename);
        
        if (!file_exists($filePath)) {
            $this->errors[] = "El archivo '{$filename}' no existe para backup.";
            return false;
        }

        $backupDir = $backupDir ?? $this->dataDir . DIRECTORY_SEPARATOR . 'backups';
        
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }

        $timestamp = date('Y-m-d_His');
        $backupFilename = pathinfo($filename, PATHINFO_FILENAME) . "_{$timestamp}.json";
        $backupPath = $backupDir . DIRECTORY_SEPARATOR . $backupFilename;

        if (copy($filePath, $backupPath)) {
            return $backupPath;
        }

        $this->errors[] = "Error al crear backup de '{$filename}'.";
        return false;
    }

    /**
     * Obtiene los últimos errores
     * 
     * @return array Array de errores
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Obtiene el último error
     * 
     * @return string|null Último error o null
     */
    public function getLastError(): ?string
    {
        return end($this->errors) ?: null;
    }

    /**
     * Obtiene la ruta completa del archivo
     * 
     * @param string $filename Nombre del archivo
     * @return string Ruta completa
     */
    private function getFilePath(string $filename): string
    {
        // Agregar extensión .json si no la tiene
        if (pathinfo($filename, PATHINFO_EXTENSION) !== 'json') {
            $filename .= '.json';
        }

        return $this->dataDir . DIRECTORY_SEPARATOR . $filename;
    }

    /**
     * Cuenta el número de elementos en un archivo JSON
     * 
     * @param string $filename Nombre del archivo
     * @return int Número de elementos
     */
    public function count(string $filename): int
    {
        $data = $this->read($filename);
        return is_array($data) ? count($data) : 0;
    }
}
