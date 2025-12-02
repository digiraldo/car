<?php
/**
 * QRGenerator.php - Generador de Códigos QR
 * 
 * Genera códigos QR utilizando la API de Google Charts (sin dependencias externas)
 * o alternativamente usando un servicio local si está disponible.
 */

class QRGenerator
{
    // Tamaño por defecto del QR en píxeles
    const DEFAULT_SIZE = 200;
    
    // Nivel de corrección de errores (L, M, Q, H)
    const ERROR_CORRECTION = 'M';
    
    /**
     * Generar URL de imagen QR usando Google Charts API
     * @param string $data Datos a codificar
     * @param int $size Tamaño en píxeles
     * @return string URL de la imagen QR
     */
    public static function generateQRUrl(string $data, int $size = self::DEFAULT_SIZE): string
    {
        $encodedData = urlencode($data);
        
        // Usar API de QR Server (gratuita y sin límites razonables)
        return "https://api.qrserver.com/v1/create-qr-code/?size={$size}x{$size}&data={$encodedData}&ecc=" . self::ERROR_CORRECTION;
    }
    
    /**
     * Generar código QR para acceso de conductor a vehículo
     * @param string $vehicleId ID del vehículo
     * @param string $token Token de seguridad
     * @return array Información del QR generado
     */
    public static function generateVehicleQR(string $vehicleId, string $token): array
    {
        // Construir URL de acceso del conductor
        $accessUrl = BASE_URL . "/driver-checkout.php?v={$vehicleId}&token={$token}";
        
        // Generar URL del QR
        $qrImageUrl = self::generateQRUrl($accessUrl);
        
        return [
            'access_url' => $accessUrl,
            'qr_image_url' => $qrImageUrl,
            'token' => $token,
            'vehicle_id' => $vehicleId,
            'generated_at' => date('c')
        ];
    }
    
    /**
     * Generar token único para QR
     * @return string Token hexadecimal de 32 caracteres
     */
    public static function generateToken(): string
    {
        return bin2hex(random_bytes(16));
    }
    
    /**
     * Validar formato de token QR
     * @param string $token Token a validar
     * @return bool True si es válido
     */
    public static function isValidTokenFormat(string $token): bool
    {
        // Token debe ser hexadecimal de 32 caracteres
        return preg_match('/^[a-f0-9]{32}$/i', $token) === 1;
    }
    
    /**
     * Generar datos para impresión de QR
     * Devuelve HTML con el QR y datos del vehículo
     * @param array $vehicle Datos del vehículo
     * @param string $token Token del QR
     * @return string HTML para imprimir
     */
    public static function generatePrintableQR(array $vehicle, string $token): string
    {
        $accessUrl = BASE_URL . "/driver-checkout.php?v={$vehicle['id']}&token={$token}";
        $qrImageUrl = self::generateQRUrl($accessUrl, 250);
        
        $plateDisplay = htmlspecialchars($vehicle['plate'] ?? 'N/A');
        $brandModel = htmlspecialchars(($vehicle['brand'] ?? '') . ' ' . ($vehicle['model'] ?? ''));
        
        return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>QR Vehículo {$plateDisplay}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            background: #f5f5f5;
        }
        .qr-card {
            background: white;
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            text-align: center;
            max-width: 350px;
        }
        .qr-image {
            margin: 20px 0;
        }
        .qr-image img {
            border: 3px solid #333;
            border-radius: 8px;
        }
        .vehicle-plate {
            font-size: 28px;
            font-weight: bold;
            color: #333;
            margin: 10px 0;
            padding: 8px 16px;
            background: #f0f0f0;
            border-radius: 8px;
            display: inline-block;
        }
        .vehicle-info {
            color: #666;
            font-size: 14px;
            margin: 5px 0;
        }
        .instructions {
            margin-top: 20px;
            padding: 15px;
            background: #e3f2fd;
            border-radius: 8px;
            font-size: 12px;
            color: #1565c0;
        }
        @media print {
            body { background: white; }
            .qr-card { box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="qr-card">
        <h2 style="margin: 0; color: #198754;">🚗 CarTracker</h2>
        <p class="vehicle-info">Escanea para registrar salida</p>
        
        <div class="qr-image">
            <img src="{$qrImageUrl}" alt="QR Code" width="250" height="250">
        </div>
        
        <div class="vehicle-plate">{$plateDisplay}</div>
        <p class="vehicle-info">{$brandModel}</p>
        
        <div class="instructions">
            <strong>Instrucciones:</strong><br>
            1. Escanea el código QR con tu celular<br>
            2. Inicia sesión con tu usuario<br>
            3. Registra tu salida o retorno
        </div>
    </div>
</body>
</html>
HTML;
    }
}
