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
            
            // Si no hay sesión activa, mostrar opción de login rápido
            if (!isset($_SESSION['user_id'])) {
                $qrLoginMode = true;
                $mode = 'qr_login';
            }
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
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title><?= $pageTitle ?> - <?= APP_NAME ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    
    <style>
        :root {
            --primary-color: #667eea;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
        }
        
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
        }
        
        .mobile-container {
            max-width: 500px;
            margin: 0 auto;
            padding: 1rem;
            padding-bottom: 100px;
        }
        
        .vehicle-card {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .vehicle-photo {
            width: 80px;
            height: 80px;
            border-radius: 0.75rem;
            object-fit: cover;
            background: rgba(255, 255, 255, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .vehicle-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 0.75rem;
        }
        
        .plate-badge {
            background: linear-gradient(135deg, #667eea, #764ba2);
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            font-size: 1.25rem;
            font-weight: bold;
            letter-spacing: 2px;
        }
        
        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            font-size: 0.875rem;
            font-weight: 600;
        }
        
        .form-section {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 1rem;
            padding: 1.25rem;
            margin-bottom: 1rem;
        }
        
        .form-section-title {
            color: var(--primary-color);
            font-size: 0.875rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .form-control, .form-select {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 0.75rem;
            padding: 0.75rem 1rem;
            font-size: 1rem;
        }
        
        .form-control:focus, .form-select:focus {
            background: rgba(255, 255, 255, 0.1);
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.25);
        }
        
        .btn-action {
            width: 100%;
            padding: 1rem;
            font-size: 1.125rem;
            font-weight: 600;
            border-radius: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
        }
        
        .btn-checkout {
            background: linear-gradient(135deg, #28a745, #20c997);
            border: none;
            color: white;
        }
        
        .btn-checkout:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(40, 167, 69, 0.4);
        }
        
        .btn-checkin {
            background: linear-gradient(135deg, #667eea, #764ba2);
            border: none;
            color: white;
        }
        
        .btn-checkin:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
        }
        
        .trip-info {
            background: rgba(102, 126, 234, 0.1);
            border: 1px solid rgba(102, 126, 234, 0.3);
            border-radius: 1rem;
            padding: 1rem;
            margin-bottom: 1rem;
        }
        
        .trip-info-item {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .trip-info-item:last-child {
            border-bottom: none;
        }
        
        .trip-info-label {
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.875rem;
        }
        
        .trip-info-value {
            font-weight: 600;
        }
        
        .nav-header {
            background: rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(10px);
            padding: 1rem;
            position: sticky;
            top: 0;
            z-index: 100;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .btn-back {
            background: rgba(255, 255, 255, 0.1);
            border: none;
            border-radius: 0.5rem;
            padding: 0.5rem 0.75rem;
            color: white;
        }
        
        .error-container {
            text-align: center;
            padding: 3rem 1rem;
        }
        
        .error-icon {
            font-size: 4rem;
            color: var(--danger-color);
            margin-bottom: 1rem;
        }
        
        /* Loading overlay */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.8);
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
            width: 50px;
            height: 50px;
            border: 3px solid rgba(255, 255, 255, 0.1);
            border-top-color: var(--primary-color);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        /* Success animation */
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
        
        /* Fuel level visual */
        .fuel-level-visual {
            display: flex;
            gap: 2px;
            margin-top: 0.5rem;
        }
        
        .fuel-bar {
            height: 8px;
            flex: 1;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 2px;
            transition: background 0.3s;
        }
        
        .fuel-bar.active {
            background: var(--success-color);
        }
        
        .fuel-bar.active.low {
            background: var(--danger-color);
        }
        
        .fuel-bar.active.medium {
            background: var(--warning-color);
        }
    </style>
</head>
<body>
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-content">
            <div class="loading-spinner mx-auto mb-3"></div>
            <p class="text-white mb-0" id="loadingText">Procesando...</p>
        </div>
    </div>

    <!-- Navigation Header -->
    <div class="nav-header">
        <?php if ($qrLoginMode): ?>
        <div style="width: 40px;"></div>
        <?php else: ?>
        <a href="<?= BASE_URL ?>/dashboard.php" class="btn btn-back">
            <i class="bi bi-arrow-left"></i>
        </a>
        <?php endif; ?>
        <h5 class="mb-0 text-white">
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
        <div style="width: 40px;"></div>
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

        <?php if ($mode === 'checkout'): ?>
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
                </div>
                
                <div class="btn-group w-100" role="group">
                    <?php foreach ($tripTypes as $value => $label): ?>
                    <input type="radio" class="btn-check" name="trip_type" id="trip_<?= $value ?>" 
                           value="<?= $value ?>" <?= $value === 'rental' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-primary" for="trip_<?= $value ?>">
                        <?= $label ?>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Destino y Propósito -->
            <div class="form-section" id="destinationSection">
                <div class="form-section-title">
                    <i class="bi bi-geo-alt"></i>
                    Destino y Propósito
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
            
            <!-- Usuario / Responsable -->
            <div class="form-section">
                <div class="form-section-title">
                    <i class="bi bi-person"></i>
                    Responsable
                </div>
                
                <div class="mb-3">
                    <label for="responsible_name" class="form-label text-white-50 small">
                        Nombre del Responsable <span class="text-danger">*</span>
                    </label>
                    <input type="text" class="form-control" id="responsible_name" name="responsible_name" 
                           required placeholder="Nombre completo">
                </div>
                
                <div class="mb-3">
                    <label for="responsible_phone" class="form-label text-white-50 small">
                        Teléfono (opcional)
                    </label>
                    <input type="tel" class="form-control" id="responsible_phone" name="responsible_phone" 
                           placeholder="Número de contacto">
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
                <span class="trip-info-value"><?= htmlspecialchars($tripTypes[$activeRental['trip_type'] ?? 'rental'] ?? 'Renta') ?></span>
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
            
            <!-- Gastos -->
            <?php if (!empty($vehicleExpenses)): ?>
            <div class="form-section">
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
        
        // Trip type handling - set defaults for rental type
        function setupTripTypeHandling() {
            const tripTypeRadios = document.querySelectorAll('input[name="trip_type"]');
            const destinationSection = document.getElementById('destinationSection');
            const destinationSelect = document.getElementById('destination');
            const purposeSelect = document.getElementById('purpose');
            
            tripTypeRadios.forEach(radio => {
                radio.addEventListener('change', function() {
                    if (this.value === 'rental') {
                        // Set default values for rental
                        if (destinationSelect) {
                            // Check if "Renta" exists in options
                            const rentaOption = Array.from(destinationSelect.options).find(opt => opt.value.toLowerCase() === 'renta');
                            destinationSelect.value = rentaOption ? rentaOption.value : '';
                        }
                        if (purposeSelect) {
                            // Check if "Rentado" exists in options
                            const rentadoOption = Array.from(purposeSelect.options).find(opt => opt.value.toLowerCase() === 'rentado');
                            purposeSelect.value = rentadoOption ? rentadoOption.value : '';
                        }
                    } else {
                        // Clear for other types
                        if (destinationSelect) destinationSelect.value = '';
                        if (purposeSelect) purposeSelect.value = '';
                    }
                });
            });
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
                
                // Get actual destination and purpose values
                let destination = formData.get('destination');
                let purpose = formData.get('purpose');
                
                if (destination === '__custom__') {
                    destination = formData.get('destination_custom');
                }
                if (purpose === '__custom__') {
                    purpose = formData.get('purpose_custom');
                }
                
                const data = {
                    action: 'checkout',
                    csrf_token: formData.get('csrf_token'),
                    vehicle_id: formData.get('vehicle_id'),
                    area_id: formData.get('area_id'),
                    trip_type: formData.get('trip_type'),
                    destination: destination,
                    purpose: purpose,
                    departure_odometer: formData.get('departure_odometer'),
                    departure_fuel: formData.get('departure_fuel'),
                    departure_condition: formData.get('departure_condition'),
                    responsible_name: formData.get('responsible_name'),
                    responsible_phone: formData.get('responsible_phone'),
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
            checkinForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                
                showLoading('Registrando entrada...');
                
                const formData = new FormData(this);
                
                // Collect expenses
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
                
                const data = {
                    action: 'checkin',
                    csrf_token: formData.get('csrf_token'),
                    rental_id: formData.get('rental_id'),
                    vehicle_id: formData.get('vehicle_id'),
                    return_odometer: formData.get('return_odometer'),
                    return_fuel: formData.get('return_fuel'),
                    return_condition: formData.get('return_condition'),
                    return_notes: formData.get('return_notes'),
                    expenses: expenses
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
        
        // Initialize on DOM ready
        document.addEventListener('DOMContentLoaded', function() {
            updateFuelVisual('departure_fuel', 'fuelVisual');
            updateFuelVisual('return_fuel', 'fuelVisualReturn');
            setupCustomFields();
            setupTripTypeHandling();
            setupExpenseCalculation();
        });
    </script>
</body>
</html>
