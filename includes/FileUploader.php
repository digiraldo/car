<?php
/**
 * FileUploader - Clase para gestión de subida de archivos
 * 
 * Maneja la subida y validación de imágenes de forma segura.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

class FileUploader
{
    /**
     * Directorio de uploads
     */
    private string $uploadDir;

    /**
     * Tipos MIME permitidos
     */
    private array $allowedMimeTypes;

    /**
     * Extensiones permitidas
     */
    private array $allowedExtensions;

    /**
     * Tamaño máximo en bytes
     */
    private int $maxFileSize;

    /**
     * Últimos errores
     */
    private array $errors = [];

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->uploadDir = UPLOADS_PATH;
        $this->allowedMimeTypes = ALLOWED_IMAGE_TYPES;
        $this->allowedExtensions = ALLOWED_IMAGE_EXTENSIONS;
        $this->maxFileSize = MAX_IMAGE_SIZE;

        // Crear directorio si no existe
        if (!is_dir($this->uploadDir)) {
            mkdir($this->uploadDir, 0755, true);
        }
    }

    /**
     * Sube una imagen
     * 
     * @param array $file Array de $_FILES
     * @param string $prefix Prefijo para el nombre del archivo
     * @return array Resultado con 'success', 'message' y 'filename'
     */
    public function uploadImage(array $file, string $prefix = 'img'): array
    {
        $this->errors = [];

        // Verificar errores de subida
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return [
                'success' => false,
                'message' => $this->getUploadErrorMessage($file['error'])
            ];
        }

        // Verificar tamaño
        if ($file['size'] > $this->maxFileSize) {
            return [
                'success' => false,
                'message' => 'El archivo excede el tamaño máximo permitido (' . $this->formatBytes($this->maxFileSize) . ').'
            ];
        }

        // Verificar tipo MIME
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);

        if (!in_array($mimeType, $this->allowedMimeTypes)) {
            return [
                'success' => false,
                'message' => 'Tipo de archivo no permitido. Solo se permiten: ' . implode(', ', $this->allowedExtensions)
            ];
        }

        // Verificar extensión
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, $this->allowedExtensions)) {
            return [
                'success' => false,
                'message' => 'Extensión de archivo no permitida.'
            ];
        }

        // Generar nombre único
        $filename = $this->generateFilename($prefix, $extension);
        $destination = $this->uploadDir . DIRECTORY_SEPARATOR . $filename;

        // Mover archivo
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            return [
                'success' => false,
                'message' => 'Error al guardar el archivo.'
            ];
        }

        // Redimensionar si es necesario
        $this->resizeIfNeeded($destination, $mimeType);

        return [
            'success' => true,
            'message' => 'Archivo subido correctamente.',
            'filename' => $filename,
            'path' => $destination,
            'url' => UPLOADS_URL . '/' . $filename
        ];
    }

    /**
     * Sube múltiples imágenes
     * 
     * @param array $files Array de archivos
     * @param string $prefix Prefijo para los nombres
     * @return array Resultados de cada subida
     */
    public function uploadMultipleImages(array $files, string $prefix = 'img'): array
    {
        $results = [
            'success' => true,
            'uploaded' => [],
            'failed' => []
        ];

        // Reorganizar array de archivos
        $fileCount = count($files['name']);
        
        for ($i = 0; $i < $fileCount; $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $file = [
                'name' => $files['name'][$i],
                'type' => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error' => $files['error'][$i],
                'size' => $files['size'][$i]
            ];

            $result = $this->uploadImage($file, $prefix);

            if ($result['success']) {
                $results['uploaded'][] = $result['filename'];
            } else {
                $results['failed'][] = [
                    'name' => $file['name'],
                    'error' => $result['message']
                ];
                $results['success'] = false;
            }
        }

        return $results;
    }

    /**
     * Elimina un archivo
     * 
     * @param string $filename Nombre del archivo
     * @return bool True si se eliminó
     */
    public function delete(string $filename): bool
    {
        $filepath = $this->uploadDir . DIRECTORY_SEPARATOR . $filename;
        
        if (file_exists($filepath)) {
            return unlink($filepath);
        }

        return false;
    }

    /**
     * Verifica si un archivo existe
     * 
     * @param string $filename Nombre del archivo
     * @return bool True si existe
     */
    public function exists(string $filename): bool
    {
        return file_exists($this->uploadDir . DIRECTORY_SEPARATOR . $filename);
    }

    /**
     * Obtiene la URL de un archivo
     * 
     * @param string $filename Nombre del archivo
     * @return string URL del archivo
     */
    public function getUrl(string $filename): string
    {
        return UPLOADS_URL . '/' . $filename;
    }

    /**
     * Genera un nombre de archivo único
     * 
     * @param string $prefix Prefijo
     * @param string $extension Extensión
     * @return string Nombre único
     */
    private function generateFilename(string $prefix, string $extension): string
    {
        $timestamp = date('Ymd_His');
        $random = bin2hex(random_bytes(4));
        return "{$prefix}_{$timestamp}_{$random}.{$extension}";
    }

    /**
     * Redimensiona la imagen si excede las dimensiones máximas
     * 
     * @param string $filepath Ruta del archivo
     * @param string $mimeType Tipo MIME
     */
    private function resizeIfNeeded(string $filepath, string $mimeType): void
    {
        if (!extension_loaded('gd')) {
            return;
        }

        list($width, $height) = getimagesize($filepath);
        $maxDim = MAX_IMAGE_DIMENSION;

        if ($width <= $maxDim && $height <= $maxDim) {
            return;
        }

        // Calcular nuevas dimensiones
        if ($width > $height) {
            $newWidth = $maxDim;
            $newHeight = intval($height * ($maxDim / $width));
        } else {
            $newHeight = $maxDim;
            $newWidth = intval($width * ($maxDim / $height));
        }

        // Crear imagen según tipo
        switch ($mimeType) {
            case 'image/jpeg':
                $source = imagecreatefromjpeg($filepath);
                break;
            case 'image/png':
                $source = imagecreatefrompng($filepath);
                break;
            case 'image/webp':
                $source = imagecreatefromwebp($filepath);
                break;
            default:
                return;
        }

        if (!$source) {
            return;
        }

        // Crear imagen redimensionada
        $resized = imagecreatetruecolor($newWidth, $newHeight);

        // Preservar transparencia para PNG
        if ($mimeType === 'image/png') {
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
        }

        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        // Guardar imagen
        switch ($mimeType) {
            case 'image/jpeg':
                imagejpeg($resized, $filepath, 85);
                break;
            case 'image/png':
                imagepng($resized, $filepath, 8);
                break;
            case 'image/webp':
                imagewebp($resized, $filepath, 85);
                break;
        }

        imagedestroy($source);
        imagedestroy($resized);
    }

    /**
     * Obtiene mensaje de error de subida
     * 
     * @param int $errorCode Código de error
     * @return string Mensaje de error
     */
    private function getUploadErrorMessage(int $errorCode): string
    {
        return match($errorCode) {
            UPLOAD_ERR_INI_SIZE => 'El archivo excede el tamaño máximo permitido por el servidor.',
            UPLOAD_ERR_FORM_SIZE => 'El archivo excede el tamaño máximo permitido por el formulario.',
            UPLOAD_ERR_PARTIAL => 'El archivo se subió parcialmente.',
            UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo.',
            UPLOAD_ERR_NO_TMP_DIR => 'Falta la carpeta temporal.',
            UPLOAD_ERR_CANT_WRITE => 'Error al escribir el archivo en disco.',
            UPLOAD_ERR_EXTENSION => 'Una extensión de PHP detuvo la subida.',
            default => 'Error desconocido al subir el archivo.'
        };
    }

    /**
     * Formatea bytes a formato legible
     * 
     * @param int $bytes Bytes
     * @return string Formato legible
     */
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        
        return round($bytes, 2) . ' ' . $units[$i];
    }

    /**
     * Obtiene los errores
     * 
     * @return array Errores
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
