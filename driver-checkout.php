<?php
/**
 * driver-checkout.php - Página Móvil para Conductores
 * 
 * Esta página permite a los conductores:
 * - Registrar salidas de vehículos (checkout)
 * - Registrar entradas de vehículos (checkin)
 * - Ver el estado del vehículo asignado
 * 
 * Acceso:
 * - Por QR: driver-checkout.php?v=XXX&token=YYY
 * - Por sesión: El conductor ve su vehículo asignado
 */
require_once __DIR__ . '/config.php';

// Instanciar managers antes de verificar autenticación para validar QR
$vehicleManager = new VehicleManager();
$rentalManager = new RentalManager();
$areaManager = new AreaManager();
$tripConfigManager = new TripConfigManager();
$authManager = new AuthManager();

// Variables de control
$vehicleId = $_GET['v'] ?? $_GET['vehicle_id'] ?? null;
$qrToken = $_GET['token'] ?? null;
$vehicle = null;
$error = null;
$mode = 'select'; // 'select', 'checkout', 'checkin', 'in_use', 'qr_login'
$qrLoginMode = false;
$driverFromQR = null;
$autoLoggedIn = false;

// Si viene con token QR, validar antes de requerir autenticación
if ($vehicleId && $qrToken) {
    $vehicle = $vehicleManager->getById($vehicleId);
    
    if (!$vehicle) {
        $error = 'Vehículo no encontrado';
    } elseif (empty($vehicle['qr_token']) || $vehicle['qr_token'] !== $qrToken) {
        $error = 'Código QR inválido o expirado. Por favor, solicita un nuevo código QR al administrador.';
        $vehicle = null;
    } else {
        // QR válido - verificar si hay conductor asignado
        if (!empty($vehicle['assigned_driver_id'])) {
            $driverFromQR = $authManager->getUserById($vehicle['assigned_driver_id']);
            
            // Si no hay sesión activa pero hay conductor asignado, hacer auto-login
            if (!isset($_SESSION['user_id']) && $driverFromQR) {
                // Auto-login del conductor asignado
                $_SESSION['user_id'] = $driverFromQR['id'];
                $_SESSION['username'] = $driverFromQR['username'];
                $_SESSION['role'] = $driverFromQR['role'] ?? 'driver';
                $_SESSION['full_name'] = $driverFromQR['full_name'] ?? $driverFromQR['username'];
                $autoLoggedIn = true;
            }
        }
        
        // Si no hay sesión activa y no hay conductor asignado, mostrar login manual
        if (!isset($_SESSION['user_id'])) {
            $qrLoginMode = true;
            $mode = 'qr_login';
        }
    }
}

// Requerir autenticación si no es modo QR login
if (!$qrLoginMode) {
    Middleware::requireAuth();
}

// Obtener contexto del usuario (solo si está autenticado)
$userRole = isset($_SESSION['user_id']) ? Middleware::getUserRole() : null;
$userId = isset($_SESSION['user_id']) ? Middleware::getUserId() : null;
$isDriver = isset($_SESSION['user_id']) ? Middleware::isDriver() : false;
$isOwner = isset($_SESSION['user_id']) ? Middleware::isOwner() : false;
$isAdmin = $userRole ? in_array($userRole, ['admin', 'primary_admin']) : false;

// Si ya está autenticado y tiene QR válido
if ($vehicle && $userId && !$error) {
    // Verificar permisos
    if ($isDriver && !empty($vehicle['assigned_driver_id']) && $vehicle['assigned_driver_id'] !== $userId) {
        $error = 'Este vehículo está asignado a otro conductor.';
    }
}

// Si no hay vehículo aún y el usuario está autenticado, buscar por asignación
if (!$vehicle && $userId && !$error) {
    if ($isDriver) {
        $driverVehicle = Middleware::getDriverVehicle();
        if ($driverVehicle) {
            $vehicle = $driverVehicle;
        }
    }
}

// Determinar el modo de operación (solo si no es modo QR login)
if (!$qrLoginMode && $vehicle && !$error) {
    // Verificar si hay una renta activa
    $activeRental = $rentalManager->getActiveRental($vehicle['id']);
    
    if ($activeRental) {
        // Verificar si la renta es del usuario actual (o admin/owner puede ver cualquiera)
        if ($activeRental['created_by'] === $userId || $isOwner || $isAdmin) {
            $mode = 'checkin';
        } else {
            $mode = 'in_use';
            $error = 'Este vehículo está en uso por otro usuario';
        }
    } elseif ($vehicle['status'] === 'available') {
        $mode = 'checkout';
    } elseif ($vehicle['status'] === 'rented') {
        // Vehículo rentado pero sin renta activa del usuario actual
        $mode = 'in_use';
    } elseif ($vehicle['status'] === 'maintenance') {
        $error = 'Este vehículo está en mantenimiento';
        $mode = 'select';
    } elseif ($vehicle['status'] === 'unavailable') {
        $error = 'Este vehículo no está disponible';
        $mode = 'select';
    } else {
        $mode = 'checkout';
    }
}

// Obtener área del vehículo
$area = null;
if ($vehicle && !empty($vehicle['area_id'])) {
    $area = $areaManager->getById($vehicle['area_id']);
}

// Obtener configuración de salidas
$tripDestinations = $tripConfigManager->getDestinations();
$tripPurposes = $tripConfigManager->getPurposes();
$vehicleExpenses = $tripConfigManager->getVehicleExpenses();
$allowCustomDestination = $tripConfigManager->allowCustomDestination();
$allowCustomPurpose = $tripConfigManager->allowCustomPurpose();

// Niveles de combustible
$fuelLevels = RentalManager::getFuelLevels();

// Condiciones del vehículo
$vehicleConditions = [
    'excellent' => 'Excelente',
    'good' => 'Bueno',
    'fair' => 'Regular',
    'poor' => 'Malo'
];

// Tipos de salida
$tripTypes = RentalManager::getTripTypes();

$pageTitle = 'Checkout de Vehículo';

// Detectar preferencia de tema
$prefersDark = true; // Por defecto oscuro para móvil
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="theme-color" content="#1a1a2e">
    <title><?= $pageTitle ?> - <?= APP_NAME ?></title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="<?= BASE_URL ?>/favicon.ico">
    <link rel="apple-touch-icon" href="<?= BASE_URL ?>/favicon.ico">
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    
    <style>
        /* ========== CSS Variables para Modo Oscuro/Claro ========== */
        :root {
            --primary-color: #667eea;
            --primary-gradient: linear-gradient(135deg, #667eea, #764ba2);
            --success-color: #28a745;
            --success-gradient: linear-gradient(135deg, #28a745, #20c997);
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #17a2b8;
        }
        
        /* Modo Oscuro (por defecto) */
        [data-bs-theme="dark"] {
            --bg-gradient: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            --card-bg: rgba(255, 255, 255, 0.05);
            --card-border: rgba(255, 255, 255, 0.1);
            --text-primary: #ffffff;
            --text-secondary: rgba(255, 255, 255, 0.7);
            --text-muted: rgba(255, 255, 255, 0.5);
            --input-bg: rgba(255, 255, 255, 0.05);
            --input-border: rgba(255, 255, 255, 0.2);
            --input-focus-bg: rgba(255, 255, 255, 0.1);
            --header-bg: rgba(0, 0, 0, 0.3);
            --loading-bg: rgba(0, 0, 0, 0.85);
            --shadow-color: rgba(0, 0, 0, 0.3);
            --trip-info-bg: rgba(102, 126, 234, 0.1);
            --trip-info-border: rgba(102, 126, 234, 0.3);
        }
        
        /* Modo Claro */
        [data-bs-theme="light"] {
            --bg-gradient: linear-gradient(135deg, #f5f7fa 0%, #e4e9f2 100%);
            --card-bg: rgba(255, 255, 255, 0.9);
            --card-border: rgba(0, 0, 0, 0.1);
            --text-primary: #1a1a2e;
            --text-secondary: rgba(0, 0, 0, 0.7);
            --text-muted: rgba(0, 0, 0, 0.5);
            --input-bg: rgba(255, 255, 255, 0.9);
            --input-border: rgba(0, 0, 0, 0.15);
            --input-focus-bg: rgba(255, 255, 255, 1);
            --header-bg: rgba(255, 255, 255, 0.9);
            --loading-bg: rgba(255, 255, 255, 0.95);
            --shadow-color: rgba(0, 0, 0, 0.1);
            --trip-info-bg: rgba(102, 126, 234, 0.08);
            --trip-info-border: rgba(102, 126, 234, 0.2);
        }
        
        /* ========== Estilos Base ========== */
        * {
            box-sizing: border-box;
        }
        
        body {
            min-height: 100vh;
            background: var(--bg-gradient);
            color: var(--text-primary);
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            transition: background 0.3s ease, color 0.3s ease;
        }
        
        /* ========== Container Principal ========== */
        .mobile-container {
            max-width: 500px;
            margin: 0 auto;
            padding: 1rem;
            padding-bottom: 120px;
        }
        
        /* ========== Vehicle Card ========== */
        .vehicle-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 1.25rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 8px 32px var(--shadow-color);
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
        }
        
        .vehicle-photo {
            width: 85px;
            height: 85px;
            border-radius: 1rem;
            object-fit: cover;
            background: var(--input-bg);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 15px var(--shadow-color);
            overflow: hidden;
        }
        
        .vehicle-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .plate-badge {
            background: var(--primary-gradient);
            padding: 0.5rem 1.25rem;
            border-radius: 0.75rem;
            font-size: 1.1rem;
            font-weight: bold;
            letter-spacing: 2px;
            color: white;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
            display: inline-block;
        }
        
        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            font-size: 0.875rem;
            font-weight: 600;
        }
        
        /* ========== Form Sections ========== */
        .form-section {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 1.25rem;
            padding: 1.5rem;
            margin-bottom: 1.25rem;
            box-shadow: 0 4px 20px var(--shadow-color);
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
        }
        
        .form-section:hover {
            box-shadow: 0 6px 25px var(--shadow-color);
        }
        
        .form-section-title {
            color: var(--primary-color);
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .form-section-title i {
            font-size: 1rem;
        }
        
        /* ========== Form Controls ========== */
        .form-control, .form-select {
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            border-radius: 0.875rem;
            padding: 0.875rem 1rem;
            font-size: 1rem;
            color: var(--text-primary);
            transition: all 0.2s ease;
        }
        
        /* Fix para select en modo oscuro/claro */
        .form-select {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23667eea' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 0.75rem center;
            background-size: 16px 12px;
            padding-right: 2.5rem;
            appearance: none;
        }
        
        .form-select option {
            background: var(--card-bg);
            color: var(--text-primary);
            padding: 0.5rem;
        }
        
        [data-bs-theme="dark"] .form-select option {
            background: #1a1a2e;
            color: #ffffff;
        }
        
        [data-bs-theme="light"] .form-select option {
            background: #ffffff;
            color: #1a1a2e;
        }
        
        .form-control::placeholder {
            color: var(--text-muted);
        }
        
        .form-control:focus, .form-select:focus {
            background: var(--input-focus-bg);
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.2);
            color: var(--text-primary);
        }
        
        .form-label {
            color: var(--text-secondary);
            font-size: 0.875rem;
            font-weight: 500;
            margin-bottom: 0.5rem;
        }
        
        .input-group-text {
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            color: var(--text-secondary);
        }
        
        /* ========== Action Buttons ========== */
        .btn-action {
            width: 100%;
            padding: 1.125rem;
            font-size: 1.125rem;
            font-weight: 700;
            border-radius: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .btn-checkout {
            background: var(--success-gradient);
            border: none;
            color: white;
            box-shadow: 0 4px 20px rgba(40, 167, 69, 0.3);
        }
        
        .btn-checkout:hover, .btn-checkout:active {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(40, 167, 69, 0.5);
            color: white;
        }
        
        .btn-checkin {
            background: var(--primary-gradient);
            border: none;
            color: white;
            box-shadow: 0 4px 20px rgba(102, 126, 234, 0.3);
        }
        
        .btn-checkin:hover, .btn-checkin:active {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(102, 126, 234, 0.5);
            color: white;
        }
        
        /* ========== Trip Info ========== */
        .trip-info {
            background: var(--trip-info-bg);
            border: 1px solid var(--trip-info-border);
            border-radius: 1.25rem;
            padding: 1.25rem;
            margin-bottom: 1.25rem;
        }
        
        .trip-info-item {
            display: flex;
            justify-content: space-between;
            padding: 0.625rem 0;
            border-bottom: 1px solid var(--card-border);
        }
        
        .trip-info-item:last-child {
            border-bottom: none;
        }
        
        .trip-info-label {
            color: var(--text-secondary);
            font-size: 0.875rem;
        }
        
        .trip-info-value {
            font-weight: 600;
            color: var(--text-primary);
        }
        
        /* ========== Navigation Header ========== */
        .nav-header {
            background: var(--header-bg);
            backdrop-filter: blur(20px);
            padding: 1rem 1.25rem;
            position: sticky;
            top: 0;
            z-index: 100;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid var(--card-border);
        }
        
        .nav-header h5 {
            color: var(--text-primary);
        }
        
        .btn-back {
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            border-radius: 0.75rem;
            padding: 0.625rem 0.875rem;
            color: var(--text-primary);
            transition: all 0.2s ease;
        }
        
        .btn-back:hover {
            background: var(--input-focus-bg);
            color: var(--primary-color);
        }
        
        /* ========== Theme Toggle ========== */
        .btn-theme-toggle {
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            border-radius: 0.75rem;
            padding: 0.625rem 0.875rem;
            color: var(--text-primary);
            transition: all 0.2s ease;
        }
        
        .btn-theme-toggle:hover {
            background: var(--input-focus-bg);
            color: var(--warning-color);
        }
        
        /* ========== Help Button ========== */
        .btn-help {
            background: transparent;
            border: none;
            color: var(--text-muted);
            padding: 0.25rem;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.2s ease;
            margin-left: 0.5rem;
        }
        
        .btn-help:hover {
            color: var(--primary-color);
            transform: scale(1.1);
        }
        
        /* ========== Error Container ========== */
        .error-container {
            text-align: center;
            padding: 3rem 1rem;
        }
        
        .error-icon {
            font-size: 4.5rem;
            color: var(--danger-color);
            margin-bottom: 1rem;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.7; transform: scale(1.05); }
        }
        
        /* ========== Loading Overlay ========== */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--loading-bg);
            backdrop-filter: blur(10px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }
        
        .loading-overlay.active {
            opacity: 1;
            visibility: visible;
        }
        
        .loading-content {
            text-align: center;
        }
        
        .loading-spinner {
            width: 60px;
            height: 60px;
            border: 4px solid var(--card-border);
            border-top-color: var(--primary-color);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            margin: 0 auto 1rem;
        }
        
        .loading-text {
            color: var(--text-primary);
            font-weight: 500;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        /* ========== Success Animation ========== */
        .success-animation {
            display: none;
        }
        
        .success-animation.show {
            display: block;
            animation: successPop 0.5s ease;
        }
        
        @keyframes successPop {
            0% { transform: scale(0); opacity: 0; }
            50% { transform: scale(1.2); }
            100% { transform: scale(1); opacity: 1; }
        }
        
        /* ========== Fuel Level Visual ========== */
        .fuel-level-visual {
            display: flex;
            gap: 3px;
            margin-top: 0.75rem;
            padding: 0.5rem;
            background: var(--input-bg);
            border-radius: 0.5rem;
        }
        
        .fuel-bar {
            height: 10px;
            flex: 1;
            background: var(--card-border);
            border-radius: 3px;
            transition: all 0.3s ease;
        }
        
        .fuel-bar.active {
            background: var(--success-color);
            box-shadow: 0 0 8px rgba(40, 167, 69, 0.4);
        }
        
        .fuel-bar.active.low {
            background: var(--danger-color);
            box-shadow: 0 0 8px rgba(220, 53, 69, 0.4);
        }
        
        .fuel-bar.active.medium {
            background: var(--warning-color);
            box-shadow: 0 0 8px rgba(255, 193, 7, 0.4);
        }
        
        /* ========== Trip Type Cards ========== */
        .trip-type-cards {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 0.75rem;
        }
        
        .trip-type-card {
            background: var(--input-bg);
            border: 2px solid var(--input-border);
            border-radius: 1rem;
            padding: 1rem 0.5rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.5rem;
        }
        
        .trip-type-card i {
            font-size: 1.5rem;
            color: var(--text-secondary);
            transition: all 0.3s ease;
        }
        
        .trip-type-card span {
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--text-secondary);
            transition: all 0.3s ease;
        }
        
        .btn-check:checked + .trip-type-card {
            background: var(--primary-gradient);
            border-color: var(--primary-color);
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
        }
        
        .btn-check:checked + .trip-type-card i,
        .btn-check:checked + .trip-type-card span {
            color: white;
        }
        
        /* ========== QR Login Card ========== */
        .qr-login-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 1.5rem;
            padding: 2rem;
            text-align: center;
            box-shadow: 0 8px 32px var(--shadow-color);
        }
        
        .qr-icon {
            font-size: 4rem;
            color: var(--primary-color);
            margin-bottom: 1rem;
            animation: float 3s ease-in-out infinite;
        }
        
        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-10px); }
        }
        
        /* ========== Alerts ========== */
        .alert {
            border-radius: 1rem;
            border: none;
            padding: 1rem 1.25rem;
        }
        
        /* ========== Help Modal ========== */
        .help-modal .modal-content {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 1.25rem;
            backdrop-filter: blur(20px);
        }
        
        .help-modal .modal-header {
            border-bottom: 1px solid var(--card-border);
            color: var(--text-primary);
        }
        
        .help-modal .modal-body {
            color: var(--text-secondary);
        }
        
        .help-modal .btn-close {
            filter: var(--bs-btn-close-white-filter);
        }
        
        [data-bs-theme="light"] .help-modal .btn-close {
            filter: none;
        }
        
        /* ========== Responsive ========== */
        @media (max-width: 400px) {
            .trip-type-cards {
                grid-template-columns: repeat(3, 1fr);
                gap: 0.5rem;
            }
            
            .trip-type-card {
                padding: 0.75rem 0.25rem;
            }
            
            .trip-type-card i {
                font-size: 1.25rem;
            }
            
            .trip-type-card span {
                font-size: 0.7rem;
            }
        }
        
        /* ========== Muted Text Utility ========== */
        .text-white-50, .text-muted {
            color: var(--text-muted) !important;
        }
    </style>
</head>
<body>
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-content">
            <div class="loading-spinner"></div>
            <p class="loading-text" id="loadingText">Procesando...</p>
        </div>
    </div>

    <!-- Help Modal -->
    <div class="modal fade help-modal" id="helpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-question-circle me-2"></i>Ayuda</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body" id="helpContent">
                    <!-- Contenido dinámico de ayuda -->
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Header -->
    <div class="nav-header">
        <?php if ($qrLoginMode): ?>
        <button type="button" class="btn btn-theme-toggle" id="themeToggle" title="Cambiar tema">
            <i class="bi bi-sun-fill"></i>
        </button>
        <?php else: ?>
        <a href="<?= BASE_URL ?>/dashboard.php" class="btn btn-back" title="Volver al dashboard">
            <i class="bi bi-arrow-left"></i>
        </a>
        <?php endif; ?>
        <h5 class="mb-0">
            <i class="bi bi-<?= $qrLoginMode ? 'qr-code' : 'car-front' ?> me-2"></i>
            <?php if ($qrLoginMode): ?>
                Acceso por QR
            <?php elseif ($mode === 'checkout'): ?>
                Registrar Salida
            <?php elseif ($mode === 'checkin'): ?>
                Registrar Entrada
            <?php else: ?>
                Checkout
            <?php endif; ?>
        </h5>
        <button type="button" class="btn btn-theme-toggle" id="<?= $qrLoginMode ? 'helpBtn' : 'themeToggle' ?>" 
                title="<?= $qrLoginMode ? 'Ayuda' : 'Cambiar tema' ?>">
            <i class="bi bi-<?= $qrLoginMode ? 'question-circle' : 'sun-fill' ?>"></i>
        </button>
    </div>

    <div class="mobile-container">
        <?php if ($qrLoginMode && $vehicle): ?>
        <!-- QR Login Mode - Mostrar vehículo y opción de login -->
        <div class="text-center mb-4">
            <div class="vehicle-card">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="vehicle-photo">
                        <?php if (!empty($vehicle['photos'][0])): ?>
                        <img src="<?= BASE_URL ?>/<?= htmlspecialchars($vehicle['photos'][0]) ?>" alt="Vehículo">
                        <?php else: ?>
                        <i class="bi bi-car-front fs-2 text-white-50"></i>
                        <?php endif; ?>
                    </div>
                    <div class="text-start">
                        <h5 class="mb-1"><?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model']) ?></h5>
                        <span class="plate-badge"><?= htmlspecialchars($vehicle['plate']) ?></span>
                    </div>
                </div>
                
                <?php if ($driverFromQR): ?>
                <div class="alert alert-warning mb-0">
                    <i class="bi bi-person-badge me-2"></i>
                    <strong>Conductor asignado:</strong><br>
                    <?= htmlspecialchars($driverFromQR['full_name'] ?? $driverFromQR['username']) ?>
                    <br>
                    <small class="text-muted">@<?= htmlspecialchars($driverFromQR['username']) ?></small>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="form-section">
                <div class="form-section-title">
                    <i class="bi bi-key"></i>
                    Iniciar Sesión
                </div>
                
                <p class="text-white-50 small mb-4">
                    Ingresa tus credenciales para registrar una salida o entrada del vehículo.
                </p>
                
                <form id="qrLoginForm" method="POST" action="<?= BASE_URL ?>/login.php">
                    <input type="hidden" name="action" value="login">
                    <input type="hidden" name="redirect" value="<?= BASE_URL ?>/driver-checkout.php?v=<?= htmlspecialchars($vehicleId) ?>&token=<?= htmlspecialchars($qrToken) ?>">
                    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                    
                    <div class="mb-3">
                        <label class="form-label small text-white-50">Usuario</label>
                        <input type="text" class="form-control" name="username" 
                               value="<?= $driverFromQR ? htmlspecialchars($driverFromQR['username']) : '' ?>"
                               placeholder="Tu nombre de usuario" required autofocus>
                    </div>
                    
                    <div class="mb-4">
                        <label class="form-label small text-white-50">Contraseña</label>
                        <input type="password" class="form-control" name="password" 
                               placeholder="Tu contraseña" required>
                    </div>
                    
                    <button type="submit" class="btn btn-primary btn-action">
                        <i class="bi bi-box-arrow-in-right me-2"></i>
                        Iniciar Sesión
                    </button>
                </form>
            </div>
            
            <a href="<?= BASE_URL ?>/login.php" class="btn btn-outline-light mt-3">
                <i class="bi bi-arrow-left me-2"></i>
                Ir a Login Normal
            </a>
        </div>
        
        <?php elseif ($error && !$vehicle): ?>
        <!-- Error State -->
        <div class="error-container">
            <i class="bi bi-exclamation-triangle error-icon"></i>
            <h4 class="text-white mb-3">Error</h4>
            <p class="text-white-50 mb-4"><?= htmlspecialchars($error) ?></p>
            <a href="<?= BASE_URL ?>/dashboard.php" class="btn btn-outline-light">
                <i class="bi bi-house me-2"></i>Ir al Dashboard
            </a>
        </div>
        
        <?php elseif (!$vehicle && $isDriver): ?>
        <!-- No vehicle assigned -->
        <div class="error-container">
            <i class="bi bi-car-front error-icon" style="color: var(--warning-color);"></i>
            <h4 class="text-white mb-3">Sin vehículo asignado</h4>
            <p class="text-white-50 mb-4">
                No tienes un vehículo asignado actualmente. 
                Contacta a tu administrador para que te asigne un vehículo.
            </p>
            <a href="<?= BASE_URL ?>/dashboard.php" class="btn btn-outline-light">
                <i class="bi bi-house me-2"></i>Ir al Dashboard
            </a>
        </div>
        
        <?php elseif (!$vehicle): ?>
        <!-- No vehicle selected and not driver -->
        <div class="error-container">
            <i class="bi bi-qr-code-scan error-icon" style="color: var(--primary-color);"></i>
            <h4 class="text-white mb-3">Escanear Código QR</h4>
            <p class="text-white-50 mb-4">
                Escanea el código QR del vehículo para registrar una salida o entrada.
            </p>
            <a href="<?= BASE_URL ?>/vehicles.php" class="btn btn-outline-light">
                <i class="bi bi-car-front me-2"></i>Ver Vehículos
            </a>
        </div>
        
        <?php else: ?>
        <!-- Vehicle Card -->
        <div class="vehicle-card">
            <div class="d-flex align-items-center mb-3">
                <div class="vehicle-photo me-3">
                    <?php if (!empty($vehicle['photos'][0])): ?>
                        <img src="<?= BASE_URL ?>/<?= htmlspecialchars($vehicle['photos'][0]) ?>" alt="Vehículo">
                    <?php else: ?>
                        <i class="bi bi-car-front text-white fs-1"></i>
                    <?php endif; ?>
                </div>
                <div class="flex-grow-1">
                    <h5 class="mb-1 text-white">
                        <?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model']) ?>
                    </h5>
                    <p class="mb-0 text-white-50 small">
                        <?= htmlspecialchars($vehicle['year'] ?? '') ?> • <?= htmlspecialchars($vehicle['color'] ?? '') ?>
                    </p>
                </div>
            </div>
            
            <div class="d-flex justify-content-between align-items-center">
                <span class="plate-badge"><?= htmlspecialchars($vehicle['plate']) ?></span>
                <?php
                $statusColors = [
                    'available' => 'success',
                    'rented' => 'warning',
                    'maintenance' => 'danger',
                    'unavailable' => 'secondary'
                ];
                $statusLabels = [
                    'available' => 'Disponible',
                    'rented' => 'En Uso',
                    'maintenance' => 'Mantenimiento',
                    'unavailable' => 'No Disponible'
                ];
                $status = $vehicle['status'] ?? 'available';
                ?>
                <span class="badge bg-<?= $statusColors[$status] ?? 'secondary' ?> status-badge">
                    <?= $statusLabels[$status] ?? $status ?>
                </span>
            </div>
            
            <?php if ($area): ?>
            <div class="mt-3 pt-3 border-top border-secondary">
                <small class="text-white-50">Área:</small>
                <span class="badge ms-2" style="background-color: <?= htmlspecialchars($area['color'] ?? '#667eea') ?>;">
                    <?= htmlspecialchars($area['name']) ?>
                </span>
            </div>
            <?php endif; ?>
            
            <div class="mt-2">
                <small class="text-white-50">Kilometraje actual:</small>
                <span class="text-white ms-2 fw-bold"><?= number_format($vehicle['mileage'] ?? 0) ?> km</span>
            </div>
        </div>

        <?php if ($error): ?>
        <!-- Error Message -->
        <div class="alert alert-danger mb-4">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <?= htmlspecialchars($error) ?>
        </div>
        
        <a href="<?= BASE_URL ?>/dashboard.php" class="btn btn-outline-light w-100 mb-3">
            <i class="bi bi-house me-2"></i>Ir al Dashboard
        </a>
        
        <?php elseif ($mode === 'checkout'): ?>
        <!-- Checkout Form -->
        <form id="checkoutForm">
            <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
            <input type="hidden" name="vehicle_id" value="<?= htmlspecialchars($vehicle['id']) ?>">
            <input type="hidden" name="area_id" value="<?= htmlspecialchars($vehicle['area_id'] ?? '') ?>">
            
            <!-- Tipo de Salida -->
            <div class="form-section">
                <div class="form-section-title">
                    <i class="bi bi-tag"></i>
                    Tipo de Salida
                    <button type="button" class="btn-help" onclick="showHelp('tripType')" title="Ayuda">
                        <i class="bi bi-question-circle"></i>
                    </button>
                </div>
                
                <div class="trip-type-cards">
                    <?php foreach ($tripTypes as $value => $typeInfo): ?>
                    <input type="radio" class="btn-check" name="trip_type" id="trip_<?= $value ?>" 
                           value="<?= $value ?>" <?= $value === 'errand' ? 'checked' : '' ?>>
                    <label class="trip-type-card" for="trip_<?= $value ?>">
                        <i class="bi bi-<?= $typeInfo['icon'] ?>"></i>
                        <span><?= $typeInfo['label'] ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Destino y Propósito -->
            <div class="form-section" id="destinationSection">
                <div class="form-section-title">
                    <i class="bi bi-geo-alt"></i>
                    Destino y Propósito
                    <button type="button" class="btn-help" onclick="showHelp('destination')" title="Ayuda">
                        <i class="bi bi-question-circle"></i>
                    </button>
                </div>
                
                <div class="mb-3">
                    <label for="destination" class="form-label text-white-50 small">Destino</label>
                    <select class="form-select" id="destination" name="destination" required>
                        <option value="">Seleccionar destino...</option>
                        <?php foreach ($tripDestinations as $dest): ?>
                        <option value="<?= htmlspecialchars($dest) ?>"><?= htmlspecialchars($dest) ?></option>
                        <?php endforeach; ?>
                        <?php if ($allowCustomDestination): ?>
                        <option value="__custom__">-- Otro (especificar) --</option>
                        <?php endif; ?>
                    </select>
                    <input type="text" class="form-control mt-2 d-none" id="destination_custom" 
                           name="destination_custom" placeholder="Especificar destino...">
                </div>
                
                <div class="mb-3">
                    <label for="purpose" class="form-label text-white-50 small">Propósito</label>
                    <select class="form-select" id="purpose" name="purpose" required>
                        <option value="">Seleccionar propósito...</option>
                        <?php foreach ($tripPurposes as $purp): ?>
                        <option value="<?= htmlspecialchars($purp) ?>"><?= htmlspecialchars($purp) ?></option>
                        <?php endforeach; ?>
                        <?php if ($allowCustomPurpose): ?>
                        <option value="__custom__">-- Otro (especificar) --</option>
                        <?php endif; ?>
                    </select>
                    <input type="text" class="form-control mt-2 d-none" id="purpose_custom" 
                           name="purpose_custom" placeholder="Especificar propósito...">
                </div>
            </div>
            
            <!-- Datos de Salida -->
            <div class="form-section">
                <div class="form-section-title">
                    <i class="bi bi-speedometer2"></i>
                    Datos de Salida
                    <button type="button" class="btn-help" onclick="showHelp('departure')" title="Ayuda">
                        <i class="bi bi-question-circle"></i>
                    </button>
                </div>
                
                <div class="mb-3">
                    <label for="departure_odometer" class="form-label text-white-50 small">
                        Kilometraje de Salida <span class="text-danger">*</span>
                    </label>
                    <div class="input-group">
                        <input type="number" class="form-control" id="departure_odometer" 
                               name="departure_odometer" required min="<?= $vehicle['mileage'] ?? 0 ?>"
                               value="<?= $vehicle['mileage'] ?? 0 ?>">
                        <span class="input-group-text">km</span>
                    </div>
                    <small class="text-white-50">Mínimo: <?= number_format($vehicle['mileage'] ?? 0) ?> km</small>
                </div>
                
                <div class="mb-3">
                    <label for="departure_fuel" class="form-label text-white-50 small">
                        Nivel de Combustible <span class="text-danger">*</span>
                    </label>
                    <select class="form-select" id="departure_fuel" name="departure_fuel" required>
                        <?php foreach ($fuelLevels as $value => $label): ?>
                        <option value="<?= $value ?>"><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="fuel-level-visual" id="fuelVisual">
                        <?php for ($i = 0; $i < 8; $i++): ?>
                        <div class="fuel-bar" data-index="<?= $i ?>"></div>
                        <?php endfor; ?>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="departure_condition" class="form-label text-white-50 small">
                        Condición del Vehículo
                    </label>
                    <select class="form-select" id="departure_condition" name="departure_condition">
                        <?php foreach ($vehicleConditions as $value => $label): ?>
                        <option value="<?= $value ?>" <?= $value === 'good' ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <!-- Sección Responsable (OCULTA - valores automáticos) -->
            <div class="form-section" id="responsibleSection" style="display: none;">
                <div class="form-section-title">
                    <i class="bi bi-person"></i>
                    <span>Responsable</span>
                    <button type="button" class="btn-help" onclick="showHelp('responsible')" title="Ayuda">
                        <i class="bi bi-question-circle"></i>
                    </button>
                </div>
                
                <div class="mb-3">
                    <label for="responsible_name" class="form-label small">
                        Nombre del Responsable <span class="text-danger">*</span>
                    </label>
                    <?php 
                    $defaultResponsible = 'Conductor';
                    if ($userId) {
                        $currentUser = $authManager->getUserById($userId);
                        $defaultResponsible = $currentUser['full_name'] ?? $currentUser['username'] ?? 'Conductor';
                    }
                    ?>
                    <input type="text" class="form-control" id="responsible_name" name="responsible_name" 
                           placeholder="Nombre completo" value="<?= htmlspecialchars($defaultResponsible) ?>">
                </div>
                
                <div class="mb-0">
                    <label for="responsible_phone" class="form-label small">
                        Teléfono de Contacto
                    </label>
                    <input type="tel" class="form-control" id="responsible_phone" name="responsible_phone" 
                           placeholder="Número de teléfono">
                </div>
            </div>
            
            <!-- Sección Cliente (solo para RENTA) -->
            <div class="form-section" id="clientSection" style="display: none;">
                <div class="form-section-title">
                    <i class="bi bi-person-badge"></i>
                    <span>Cliente</span>
                    <button type="button" class="btn-help" onclick="showHelp('cliente')" title="Ayuda">
                        <i class="bi bi-question-circle"></i>
                    </button>
                </div>
                
                <div class="mb-3">
                    <label for="client_name" class="form-label small">
                        Nombre del Cliente <span class="text-danger">*</span>
                    </label>
                    <input type="text" class="form-control" id="client_name" name="client_name" 
                           placeholder="Nombre completo del cliente" value="">
                </div>
                
                <div class="mb-0">
                    <label for="client_phone" class="form-label small">
                        Teléfono de Contacto
                    </label>
                    <input type="tel" class="form-control" id="client_phone" name="client_phone" 
                           placeholder="Número de teléfono del cliente">
                </div>
            </div>
            
            <!-- Notas -->
            <div class="form-section">
                <div class="form-section-title">
                    <i class="bi bi-journal-text"></i>
                    Notas (Opcional)
                </div>
                
                <textarea class="form-control" id="notes" name="notes" rows="3" 
                          placeholder="Observaciones adicionales..."></textarea>
            </div>
            
            <!-- Submit Button -->
            <button type="submit" class="btn btn-action btn-checkout mt-3">
                <i class="bi bi-box-arrow-right"></i>
                Registrar Salida
            </button>
        </form>
        
        <?php elseif ($mode === 'checkin'): ?>
        <!-- Current Trip Info -->
        <div class="trip-info">
            <h6 class="text-primary mb-3">
                <i class="bi bi-info-circle me-2"></i>Información del Viaje Activo
            </h6>
            
            <div class="trip-info-item">
                <span class="trip-info-label">Tipo:</span>
                <span class="trip-info-value"><?= htmlspecialchars($tripTypes[$activeRental['trip_type'] ?? 'rental']['label'] ?? 'Renta') ?></span>
            </div>
            <div class="trip-info-item">
                <span class="trip-info-label">Destino:</span>
                <span class="trip-info-value"><?= htmlspecialchars($activeRental['destination'] ?? 'N/A') ?></span>
            </div>
            <div class="trip-info-item">
                <span class="trip-info-label">Propósito:</span>
                <span class="trip-info-value"><?= htmlspecialchars($activeRental['purpose'] ?? 'N/A') ?></span>
            </div>
            <div class="trip-info-item">
                <span class="trip-info-label">Salida:</span>
                <span class="trip-info-value"><?= formatDate($activeRental['departure_datetime'], 'd/m/Y H:i') ?></span>
            </div>
            <div class="trip-info-item">
                <span class="trip-info-label">Km Salida:</span>
                <span class="trip-info-value"><?= number_format($activeRental['departure_odometer'] ?? 0) ?> km</span>
            </div>
            <div class="trip-info-item">
                <span class="trip-info-label">Responsable:</span>
                <span class="trip-info-value"><?= htmlspecialchars($activeRental['responsible_name'] ?? 'N/A') ?></span>
            </div>
        </div>

        <!-- Checkin Form -->
        <form id="checkinForm">
            <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
            <input type="hidden" name="rental_id" value="<?= htmlspecialchars($activeRental['id']) ?>">
            <input type="hidden" name="vehicle_id" value="<?= htmlspecialchars($vehicle['id']) ?>">
            
            <!-- Datos de Entrada -->
            <div class="form-section">
                <div class="form-section-title">
                    <i class="bi bi-speedometer2"></i>
                    Datos de Entrada
                    <button type="button" class="btn-help" onclick="showHelp('return')" title="Ayuda">
                        <i class="bi bi-question-circle"></i>
                    </button>
                </div>
                
                <div class="mb-3">
                    <label for="return_odometer" class="form-label text-white-50 small">
                        Kilometraje de Entrada <span class="text-danger">*</span>
                    </label>
                    <div class="input-group">
                        <input type="number" class="form-control" id="return_odometer" 
                               name="return_odometer" required 
                               min="<?= $activeRental['departure_odometer'] ?? 0 ?>">
                        <span class="input-group-text">km</span>
                    </div>
                    <small class="text-white-50">Mínimo: <?= number_format($activeRental['departure_odometer'] ?? 0) ?> km</small>
                </div>
                
                <div class="mb-3">
                    <label for="return_fuel" class="form-label text-white-50 small">
                        Nivel de Combustible <span class="text-danger">*</span>
                    </label>
                    <select class="form-select" id="return_fuel" name="return_fuel" required>
                        <?php foreach ($fuelLevels as $value => $label): ?>
                        <option value="<?= $value ?>"><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="fuel-level-visual" id="fuelVisualReturn">
                        <?php for ($i = 0; $i < 8; $i++): ?>
                        <div class="fuel-bar" data-index="<?= $i ?>"></div>
                        <?php endfor; ?>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="return_condition" class="form-label text-white-50 small">
                        Condición del Vehículo
                    </label>
                    <select class="form-select" id="return_condition" name="return_condition">
                        <?php foreach ($vehicleConditions as $value => $label): ?>
                        <option value="<?= $value ?>" <?= $value === 'good' ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <?php 
            // Determinar tipo de salida activa
            $activeTripType = $activeRental['trip_type'] ?? 'rental';
            $departureKm = $activeRental['departure']['odometer'] ?? $activeRental['departure_odometer'] ?? 0;
            $ratePerKm = $activeRental['financials']['rate_per_km'] ?? 0;
            ?>
            
            <!-- Sección de Cálculo de Costos (Solo para tipo RENTA) -->
            <?php if ($activeTripType === 'rental'): ?>
            <div class="form-section" id="rentalCostsSection">
                <input type="hidden" name="trip_type" value="rental">
                <input type="hidden" name="rate_per_km" id="rate_per_km_hidden" value="<?= $ratePerKm ?>">
                <input type="hidden" name="departure_km" id="departure_km_hidden" value="<?= $departureKm ?>">
                
                <div class="form-section-title">
                    <i class="bi bi-calculator"></i>
                    Cálculo de Costos
                </div>
                
                <div class="row g-3 mb-3">
                    <div class="col-4 text-center">
                        <label class="form-label text-white-50 small d-block">Km Recorridos</label>
                        <div class="fs-4 fw-bold text-primary" id="kmTraveledDisplay">0</div>
                    </div>
                    <div class="col-4 text-center">
                        <label class="form-label text-white-50 small d-block">Tarifa/Km</label>
                        <div class="fs-5" id="rateDisplay">$<?= number_format($ratePerKm, 2) ?></div>
                    </div>
                    <div class="col-4 text-center">
                        <label class="form-label text-white-50 small d-block">Costo Renta</label>
                        <div class="fs-4 fw-bold text-success" id="rentalCostDisplay">$0.00</div>
                    </div>
                </div>
                
                <hr class="border-secondary">
                
                <div class="mb-3">
                    <label for="additional_charges" class="form-label text-white-50 small">
                        <i class="bi bi-plus-circle text-success me-1"></i>Aportes Adicionales (+)
                    </label>
                    <div class="input-group">
                        <span class="input-group-text">$</span>
                        <input type="number" class="form-control" id="additional_charges" 
                               name="additional_charges" step="0.01" min="0" value="0">
                    </div>
                    <input type="text" class="form-control form-control-sm mt-1" 
                           name="additional_charges_desc" placeholder="Descripción (gasolina, peajes, etc.)">
                </div>
                
                <div class="mb-3">
                    <label for="discounts" class="form-label text-white-50 small">
                        <i class="bi bi-dash-circle text-danger me-1"></i>Gastos a Reembolsar (-)
                    </label>
                    <div class="input-group">
                        <span class="input-group-text">$</span>
                        <input type="number" class="form-control" id="discounts" 
                               name="discounts" step="0.01" min="0" value="0">
                    </div>
                    <input type="text" class="form-control form-control-sm mt-1" 
                           name="discounts_desc" placeholder="Descripción (descuento, reembolso, etc.)">
                </div>
                
                <hr class="border-secondary">
                
                <div class="d-flex justify-content-between align-items-center">
                    <span class="fs-5 text-white">TOTAL A PAGAR:</span>
                    <span class="fs-3 fw-bold text-success" id="totalAmountDisplay">$0.00</span>
                </div>
            </div>
            
            <?php else: ?>
            <!-- Gastos del Viaje (Solo para tipo DILIGENCIA u OTRO) -->
            <?php if (!empty($vehicleExpenses)): ?>
            <div class="form-section" id="expensesSection">
                <input type="hidden" name="trip_type" value="<?= htmlspecialchars($activeTripType) ?>">
                
                <div class="form-section-title">
                    <i class="bi bi-currency-dollar"></i>
                    Gastos del Viaje
                </div>
                
                <?php foreach ($vehicleExpenses as $expense): ?>
                <div class="mb-3">
                    <label class="form-label text-white-50 small"><?= htmlspecialchars($expense) ?></label>
                    <div class="input-group">
                        <span class="input-group-text">$</span>
                        <input type="number" class="form-control expense-input" 
                               name="expenses[<?= htmlspecialchars($expense) ?>]" 
                               min="0" step="0.01" value="0">
                    </div>
                </div>
                <?php endforeach; ?>
                
                <div class="mb-3">
                    <label class="form-label text-white fw-bold">Total Gastos</label>
                    <div class="input-group">
                        <span class="input-group-text">$</span>
                        <input type="text" class="form-control fw-bold" id="totalExpenses" readonly value="0.00">
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <?php endif; ?>
            
            <!-- Notas de Retorno -->
            <div class="form-section">
                <div class="form-section-title">
                    <i class="bi bi-journal-text"></i>
                    Notas de Entrada (Opcional)
                </div>
                
                <textarea class="form-control" id="return_notes" name="return_notes" rows="3" 
                          placeholder="Observaciones al entregar el vehículo..."></textarea>
            </div>
            
            <!-- Submit Button -->
            <button type="submit" class="btn btn-action btn-checkin mt-3">
                <i class="bi bi-box-arrow-in-left"></i>
                Registrar Entrada
            </button>
        </form>
        
        <?php elseif ($mode === 'in_use'): ?>
        <!-- Vehicle in use by another user -->
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <strong>Vehículo en uso</strong>
            <p class="mb-0 mt-2">Este vehículo está actualmente en uso por otro usuario.</p>
        </div>
        
        <a href="<?= BASE_URL ?>/dashboard.php" class="btn btn-outline-light w-100">
            <i class="bi bi-house me-2"></i>Ir al Dashboard
        </a>
        <?php endif; ?>
        
        <?php endif; ?>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        const baseUrl = '<?= BASE_URL ?>';
        const csrfToken = '<?= generateCsrfToken() ?>';
        
        // Loading overlay functions
        function showLoading(text = 'Procesando...') {
            document.getElementById('loadingText').textContent = text;
            document.getElementById('loadingOverlay').classList.add('active');
        }
        
        function hideLoading() {
            document.getElementById('loadingOverlay').classList.remove('active');
        }
        
        // Show alert
        function showAlert(type, message) {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type === 'error' ? 'danger' : type} alert-dismissible fade show position-fixed`;
            alertDiv.style.cssText = 'top: 80px; left: 50%; transform: translateX(-50%); z-index: 9999; min-width: 300px; max-width: 90%;';
            alertDiv.innerHTML = `
                <i class="bi bi-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            document.body.appendChild(alertDiv);
            
            setTimeout(() => alertDiv.remove(), 5000);
        }
        
        // Fuel level visualization
        function updateFuelVisual(selectId, visualId) {
            const select = document.getElementById(selectId);
            const visual = document.getElementById(visualId);
            
            if (!select || !visual) return;
            
            select.addEventListener('change', function() {
                const value = this.value;
                const bars = visual.querySelectorAll('.fuel-bar');
                
                const levelMap = {
                    'full': 8, '3/4': 6, '1/2': 4, '1/4': 2, 'empty': 0
                };
                
                const activeBars = levelMap[value] || 0;
                
                bars.forEach((bar, index) => {
                    bar.classList.remove('active', 'low', 'medium');
                    if (index < activeBars) {
                        bar.classList.add('active');
                        if (activeBars <= 2) bar.classList.add('low');
                        else if (activeBars <= 4) bar.classList.add('medium');
                    }
                });
            });
            
            // Trigger initial update
            select.dispatchEvent(new Event('change'));
        }
        
        // Custom destination/purpose toggle
        function setupCustomFields() {
            const destinationSelect = document.getElementById('destination');
            const destinationCustom = document.getElementById('destination_custom');
            const purposeSelect = document.getElementById('purpose');
            const purposeCustom = document.getElementById('purpose_custom');
            
            if (destinationSelect && destinationCustom) {
                destinationSelect.addEventListener('change', function() {
                    if (this.value === '__custom__') {
                        destinationCustom.classList.remove('d-none');
                        destinationCustom.required = true;
                    } else {
                        destinationCustom.classList.add('d-none');
                        destinationCustom.required = false;
                        destinationCustom.value = '';
                    }
                });
            }
            
            if (purposeSelect && purposeCustom) {
                purposeSelect.addEventListener('change', function() {
                    if (this.value === '__custom__') {
                        purposeCustom.classList.remove('d-none');
                        purposeCustom.required = true;
                    } else {
                        purposeCustom.classList.add('d-none');
                        purposeCustom.required = false;
                        purposeCustom.value = '';
                    }
                });
            }
        }
        
        // Trip type handling - mostrar/ocultar secciones según tipo
        function setupTripTypeHandling() {
            const tripTypeRadios = document.querySelectorAll('input[name="trip_type"]');
            const destinationSection = document.getElementById('destinationSection');
            const responsibleSection = document.getElementById('responsibleSection');
            const clientSection = document.getElementById('clientSection');
            const destinationSelect = document.getElementById('destination');
            const purposeSelect = document.getElementById('purpose');
            const responsibleName = document.getElementById('responsible_name');
            const responsiblePhone = document.getElementById('responsible_phone');
            const clientName = document.getElementById('client_name');
            const clientPhone = document.getElementById('client_phone');
            
            // Función para actualizar la UI según el tipo seleccionado
            function updateFormByTripType(tripType) {
                if (tripType === 'rental') {
                    // RENTA: Ocultar Destino/Propósito y Responsable, Mostrar Cliente
                    if (destinationSection) {
                        destinationSection.style.display = 'none';
                        // Establecer valores predeterminados
                        if (destinationSelect) {
                            const rentaOption = Array.from(destinationSelect.options).find(opt => 
                                opt.value.toLowerCase() === 'renta' || opt.text.toLowerCase() === 'renta'
                            );
                            destinationSelect.value = rentaOption ? rentaOption.value : 'Renta';
                            destinationSelect.required = false;
                        }
                        if (purposeSelect) {
                            const rentadoOption = Array.from(purposeSelect.options).find(opt => 
                                opt.value.toLowerCase() === 'rentado' || opt.text.toLowerCase() === 'rentado'
                            );
                            purposeSelect.value = rentadoOption ? rentadoOption.value : 'Rentado';
                            purposeSelect.required = false;
                        }
                    }
                    // Ocultar Responsable con valores por defecto
                    if (responsibleSection) {
                        responsibleSection.style.display = 'none';
                        if (responsibleName) {
                            responsibleName.value = 'Conductor';
                            responsibleName.required = false;
                        }
                        if (responsiblePhone) {
                            responsiblePhone.value = '';
                        }
                    }
                    // Mostrar Cliente
                    if (clientSection) {
                        clientSection.style.display = 'block';
                        if (clientName) {
                            clientName.required = true;
                            clientName.value = '';
                        }
                    }
                } else {
                    // DILIGENCIA u OTRO: Mostrar Destino/Propósito, Ocultar Responsable y Cliente
                    if (destinationSection) {
                        destinationSection.style.display = 'block';
                        if (destinationSelect) {
                            destinationSelect.value = '';
                            destinationSelect.required = true;
                        }
                        if (purposeSelect) {
                            purposeSelect.value = '';
                            purposeSelect.required = true;
                        }
                    }
                    // Ocultar Responsable con valores por defecto
                    if (responsibleSection) {
                        responsibleSection.style.display = 'none';
                        if (responsibleName) {
                            responsibleName.value = 'Conductor';
                            responsibleName.required = false;
                        }
                        if (responsiblePhone) {
                            responsiblePhone.value = '';
                        }
                    }
                    // Ocultar Cliente con valores por defecto
                    if (clientSection) {
                        clientSection.style.display = 'none';
                        if (clientName) {
                            clientName.value = 'Conductor';
                            clientName.required = false;
                        }
                        if (clientPhone) {
                            clientPhone.value = '';
                        }
                    }
                }
            }
            
            // Escuchar cambios en los radio buttons
            tripTypeRadios.forEach(radio => {
                radio.addEventListener('change', function() {
                    updateFormByTripType(this.value);
                });
            });
            
            // Aplicar estado inicial según el tipo seleccionado
            const checkedRadio = document.querySelector('input[name="trip_type"]:checked');
            if (checkedRadio) {
                updateFormByTripType(checkedRadio.value);
            }
        }
        
        // Calculate total expenses
        function setupExpenseCalculation() {
            const expenseInputs = document.querySelectorAll('.expense-input');
            const totalInput = document.getElementById('totalExpenses');
            
            if (!totalInput) return;
            
            expenseInputs.forEach(input => {
                input.addEventListener('input', function() {
                    let total = 0;
                    expenseInputs.forEach(inp => {
                        total += parseFloat(inp.value) || 0;
                    });
                    totalInput.value = total.toFixed(2);
                });
            });
        }
        
        // Checkout form submission
        const checkoutForm = document.getElementById('checkoutForm');
        if (checkoutForm) {
            checkoutForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                
                showLoading('Registrando salida...');
                
                const formData = new FormData(this);
                
                // Get actual destination and purpose values based on trip type
                const tripType = formData.get('trip_type');
                let destination = formData.get('destination');
                let purpose = formData.get('purpose');
                let responsibleName = formData.get('responsible_name') || 'Conductor';
                let responsiblePhone = formData.get('responsible_phone') || '';
                let clientName = formData.get('client_name') || '';
                let clientPhone = formData.get('client_phone') || '';
                
                // Configurar valores según tipo de salida
                if (tripType === 'rental') {
                    // RENTA: Usar valores por defecto para destino/propósito y responsable
                    destination = destination || 'Renta';
                    purpose = purpose || 'Rentado';
                    responsibleName = 'Conductor';
                    responsiblePhone = '';
                } else {
                    // DILIGENCIA u OTRO: Procesar destino/propósito custom
                    if (destination === '__custom__') {
                        destination = formData.get('destination_custom');
                    }
                    if (purpose === '__custom__') {
                        purpose = formData.get('purpose_custom');
                    }
                    // Cliente toma valores por defecto
                    clientName = 'Conductor';
                    clientPhone = '';
                }
                
                const data = {
                    action: 'checkout',
                    csrf_token: formData.get('csrf_token'),
                    vehicle_id: formData.get('vehicle_id'),
                    area_id: formData.get('area_id'),
                    trip_type: tripType,
                    destination: destination,
                    purpose: purpose,
                    departure_odometer: formData.get('departure_odometer'),
                    departure_fuel: formData.get('departure_fuel'),
                    departure_condition: formData.get('departure_condition'),
                    responsible_name: responsibleName,
                    responsible_phone: responsiblePhone,
                    client_name: clientName,
                    client_phone: clientPhone,
                    notes: formData.get('notes')
                };
                
                try {
                    const response = await fetch(`${baseUrl}/api/rentals.php`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify(data)
                    });
                    
                    const result = await response.json();
                    hideLoading();
                    
                    if (result.success) {
                        showAlert('success', 'Salida registrada exitosamente');
                        setTimeout(() => {
                            location.reload();
                        }, 1500);
                    } else {
                        showAlert('error', result.message || 'Error al registrar la salida');
                    }
                } catch (error) {
                    hideLoading();
                    console.error('Error:', error);
                    showAlert('error', 'Error de conexión');
                }
            });
        }
        
        // Checkin form submission
        const checkinForm = document.getElementById('checkinForm');
        if (checkinForm) {
            // Configurar cálculos de costos para rentas
            setupRentalCostCalculation();
            
            checkinForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                
                showLoading('Registrando entrada...');
                
                const formData = new FormData(this);
                const tripType = formData.get('trip_type') || 'rental';
                
                // Datos base
                const data = {
                    action: 'checkin',
                    csrf_token: formData.get('csrf_token'),
                    id: formData.get('rental_id'),
                    rental_id: formData.get('rental_id'),
                    vehicle_id: formData.get('vehicle_id'),
                    return_odometer: formData.get('return_odometer'),
                    fuel_end: formData.get('return_fuel'),
                    vehicle_condition_end: formData.get('return_condition'),
                    return_notes: formData.get('return_notes'),
                    trip_type: tripType
                };
                
                // Datos específicos según tipo
                if (tripType === 'rental') {
                    // Datos de renta
                    data.rate_per_km = formData.get('rate_per_km') || 0;
                    data.additional_charges = parseFloat(formData.get('additional_charges')) || 0;
                    data.additional_charges_desc = formData.get('additional_charges_desc') || '';
                    data.discounts = parseFloat(formData.get('discounts')) || 0;
                    data.discounts_desc = formData.get('discounts_desc') || '';
                } else {
                    // Gastos de vehículo para diligencia/otro
                    const expenses = {};
                    const expenseInputs = this.querySelectorAll('.expense-input');
                    expenseInputs.forEach(input => {
                        const name = input.name.match(/expenses\[(.+)\]/);
                        if (name && name[1]) {
                            const value = parseFloat(input.value) || 0;
                            if (value > 0) {
                                expenses[name[1]] = value;
                            }
                        }
                    });
                    data.expenses = expenses;
                }
                
                try {
                    const response = await fetch(`${baseUrl}/api/rentals.php`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify(data)
                    });
                    
                    const result = await response.json();
                    hideLoading();
                    
                    if (result.success) {
                        showAlert('success', 'Entrada registrada exitosamente');
                        setTimeout(() => {
                            location.reload();
                        }, 1500);
                    } else {
                        showAlert('error', result.message || 'Error al registrar la entrada');
                    }
                } catch (error) {
                    hideLoading();
                    console.error('Error:', error);
                    showAlert('error', 'Error de conexión');
                }
            });
        }
        
        // ========== Cálculo de Costos de Renta ==========
        function setupRentalCostCalculation() {
            const returnOdometer = document.getElementById('return_odometer');
            const additionalCharges = document.getElementById('additional_charges');
            const discounts = document.getElementById('discounts');
            const departureKmHidden = document.getElementById('departure_km_hidden');
            const ratePerKmHidden = document.getElementById('rate_per_km_hidden');
            
            // Si no existen los elementos de renta, salir
            if (!departureKmHidden || !ratePerKmHidden) return;
            
            const departureKm = parseFloat(departureKmHidden.value) || 0;
            const ratePerKm = parseFloat(ratePerKmHidden.value) || 0;
            
            function updateRentalCosts() {
                const returnKm = parseFloat(returnOdometer?.value) || 0;
                const kmTraveled = Math.max(0, returnKm - departureKm);
                const rentalCost = kmTraveled * ratePerKm;
                const additionalAmount = parseFloat(additionalCharges?.value) || 0;
                const discountAmount = parseFloat(discounts?.value) || 0;
                const total = rentalCost + additionalAmount - discountAmount;
                
                // Actualizar displays
                const kmDisplay = document.getElementById('kmTraveledDisplay');
                const rentalCostDisplay = document.getElementById('rentalCostDisplay');
                const totalDisplay = document.getElementById('totalAmountDisplay');
                
                if (kmDisplay) kmDisplay.textContent = kmTraveled.toLocaleString();
                if (rentalCostDisplay) rentalCostDisplay.textContent = `$${rentalCost.toFixed(2)}`;
                if (totalDisplay) totalDisplay.textContent = `$${total.toFixed(2)}`;
            }
            
            // Agregar listeners
            if (returnOdometer) returnOdometer.addEventListener('input', updateRentalCosts);
            if (additionalCharges) additionalCharges.addEventListener('input', updateRentalCosts);
            if (discounts) discounts.addEventListener('input', updateRentalCosts);
            
            // Calcular inicial
            updateRentalCosts();
        }
        
        // Initialize on DOM ready
        document.addEventListener('DOMContentLoaded', function() {
            updateFuelVisual('departure_fuel', 'fuelVisual');
            updateFuelVisual('return_fuel', 'fuelVisualReturn');
            setupCustomFields();
            setupTripTypeHandling();
            setupExpenseCalculation();
            setupRentalCostCalculation();
            initThemeToggle();
        });
        
        // ========== Theme Toggle ==========
        function initThemeToggle() {
            const themeToggle = document.getElementById('themeToggle');
            if (!themeToggle) return;
            
            // Check saved preference or system preference
            const savedTheme = localStorage.getItem('driver-checkout-theme');
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            const initialTheme = savedTheme || (prefersDark ? 'dark' : 'light');
            
            document.documentElement.setAttribute('data-bs-theme', initialTheme);
            updateThemeIcon(initialTheme);
            updateMetaThemeColor(initialTheme);
            
            themeToggle.addEventListener('click', function() {
                const currentTheme = document.documentElement.getAttribute('data-bs-theme');
                const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
                
                document.documentElement.setAttribute('data-bs-theme', newTheme);
                localStorage.setItem('driver-checkout-theme', newTheme);
                updateThemeIcon(newTheme);
                updateMetaThemeColor(newTheme);
            });
        }
        
        function updateThemeIcon(theme) {
            const themeToggle = document.getElementById('themeToggle');
            if (!themeToggle) return;
            
            const icon = themeToggle.querySelector('i');
            if (icon) {
                icon.className = theme === 'dark' ? 'bi bi-sun-fill' : 'bi bi-moon-fill';
            }
        }
        
        function updateMetaThemeColor(theme) {
            const metaTheme = document.querySelector('meta[name="theme-color"]');
            if (metaTheme) {
                metaTheme.content = theme === 'dark' ? '#1a1a2e' : '#f5f7fa';
            }
        }
        
        // ========== Help System ==========
        const helpContent = {
            tripType: {
                title: 'Tipo de Salida',
                content: `
                    <p><strong>Selecciona el tipo de salida según el uso del vehículo:</strong></p>
                    <ul class="mb-0">
                        <li><strong>Renta:</strong> Cuando el vehículo se entrega a un cliente para alquiler.</li>
                        <li><strong>Diligencia:</strong> Para mandados o gestiones de la empresa.</li>
                        <li><strong>Otro:</strong> Cualquier otro uso no especificado.</li>
                    </ul>
                `
            },
            destination: {
                title: 'Destino y Propósito',
                content: `
                    <p><strong>Indica hacia dónde se dirige el vehículo:</strong></p>
                    <ul class="mb-0">
                        <li><strong>Destino:</strong> Lugar o zona a donde se llevará el vehículo.</li>
                        <li><strong>Propósito:</strong> La razón o motivo de la salida.</li>
                        <li>Si no encuentras la opción correcta, selecciona "Otro" para escribir manualmente.</li>
                    </ul>
                `
            },
            departure: {
                title: 'Datos de Salida',
                content: `
                    <p><strong>Registra el estado del vehículo al salir:</strong></p>
                    <ul class="mb-0">
                        <li><strong>Kilometraje:</strong> Los kilómetros actuales del odómetro. No puede ser menor al último registro.</li>
                        <li><strong>Combustible:</strong> El nivel actual del tanque de gasolina.</li>
                        <li><strong>Condición:</strong> El estado general del vehículo (carrocería, interior, etc.).</li>
                    </ul>
                `
            },
            responsible: {
                title: 'Responsable',
                content: `
                    <p><strong>Información del conductor responsable:</strong></p>
                    <ul class="mb-0">
                        <li>Ingresa tu nombre completo como responsable del vehículo durante este viaje.</li>
                        <li>Este dato se usa para el seguimiento y control del vehículo.</li>
                    </ul>
                `
            },
            cliente: {
                title: 'Cliente',
                content: `
                    <p><strong>Información del cliente responsable:</strong></p>
                    <ul class="mb-0">
                        <li>Ingresa el nombre completo del responsable del vehículo durante esta renta.</li>
                        <li>Este dato se usa para el seguimiento y control del vehículo.</li>
                        <li><em>"Nombre y teléfono del cliente que rentará el vehículo."</em></li>
                    </ul>
                `
            },
            return: {
                title: 'Datos de Entrada',
                content: `
                    <p><strong>Registra el estado del vehículo al regresar:</strong></p>
                    <ul class="mb-0">
                        <li><strong>Kilometraje:</strong> Los kilómetros actuales. Debe ser mayor o igual al kilometraje de salida.</li>
                        <li><strong>Combustible:</strong> El nivel actual del tanque.</li>
                        <li><strong>Condición:</strong> Reporta cualquier daño o problema encontrado.</li>
                        <li><strong>Gastos:</strong> Registra los gastos realizados durante el viaje.</li>
                    </ul>
                `
            },
            general: {
                title: 'Ayuda General',
                content: `
                    <p><strong>Bienvenido al sistema de Checkout de Vehículos</strong></p>
                    <p>Este sistema te permite registrar las salidas y entradas de vehículos de manera rápida y sencilla.</p>
                    <hr>
                    <p><strong>¿Cómo funciona?</strong></p>
                    <ol class="mb-0">
                        <li>Al sacar un vehículo, completa el formulario de <strong>Salida</strong> con el tipo, destino, kilometraje y combustible.</li>
                        <li>Al regresar, completa el formulario de <strong>Entrada</strong> con el nuevo kilometraje, combustible y cualquier gasto realizado.</li>
                    </ol>
                    <hr>
                    <p class="mb-0"><small>¿Necesitas más ayuda? Contacta al administrador del sistema.</small></p>
                `
            }
        };
        
        function showHelp(section) {
            const help = helpContent[section] || helpContent.general;
            const helpModal = document.getElementById('helpModal');
            const helpContentDiv = document.getElementById('helpContent');
            
            if (helpModal && helpContentDiv) {
                helpContentDiv.innerHTML = help.content;
                helpModal.querySelector('.modal-title').innerHTML = `<i class="bi bi-question-circle me-2"></i>${help.title}`;
                
                const modal = new bootstrap.Modal(helpModal);
                modal.show();
            }
        }
        
        // Help button in header for QR mode
        const helpBtn = document.getElementById('helpBtn');
        if (helpBtn) {
            helpBtn.addEventListener('click', function() {
                showHelp('general');
            });
        }
    </script>
</body>
</html>