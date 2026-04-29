<?php
/**
 * header.php - Encabezado y navegación del sistema
 * 
 * Incluye el sidebar, navbar y configuración de estilos.
 * Utiliza el sistema RBAC (Middleware) para verificar permisos.
 */

// Asegurar que las variables necesarias existan
$pageTitle = $pageTitle ?? 'CarTracker';
$userRole = Middleware::getUserRole() ?? 'editor';
$isOwner = Middleware::isOwner();
$userName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Usuario';
$userProfileImage = $_SESSION['profile_image'] ?? null;
$userInitial = strtoupper(substr($_SESSION['username'] ?? 'U', 0, 1));

// Obtener área seleccionada usando Middleware
$selectedArea = Middleware::getSelectedArea();
$selectedAreaId = $_SESSION['selected_area_id'] ?? null;
$selectedAreaName = $selectedArea ? $selectedArea['name'] : 'Todas las áreas';
$selectedAreaColor = $selectedArea ? ($selectedArea['color'] ?? '#667eea') : '#667eea';

// Obtener áreas del usuario para el menú
$userAreas = Middleware::getUserAreas();

// Obtener el rol contextual del usuario en el área actual
$contextualRole = Middleware::getCurrentAreaRole() ?? $userRole;

// Cargar todos los vehículos para el selector (si hay área seleccionada)
$allVehicles = [];
$occupiedVehicles = [];
$occupiedCount = 0;
$maintenanceMileageAlertsDue = [];
$maintenanceMileageAlertsOverdue = [];
$maintenanceMileageAlertsProgrammed = [];
if ($selectedAreaId) {
    $jsonHandler = new JsonHandler();
    $allVehicles = $jsonHandler->read('vehicles') ?? [];
    
    // Filtrar vehículos del área que están ocupados
    $areaVehicleIds = $selectedArea['vehicles'] ?? [];
    foreach ($allVehicles as $v) {
        if (in_array($v['id'], $areaVehicleIds) && in_array($v['status'] ?? '', ['rented', 'maintenance', 'unavailable'])) {
            $occupiedVehicles[] = $v;
            $occupiedCount++;
        }
    }
} else {
    // Para owner sin área seleccionada, cargar todos los vehículos ocupados
    $jsonHandler = new JsonHandler();
    $allVehicles = $jsonHandler->read('vehicles') ?? [];
    foreach ($allVehicles as $v) {
        if (in_array($v['status'] ?? '', ['rented', 'maintenance', 'unavailable'])) {
            $occupiedVehicles[] = $v;
            $occupiedCount++;
        }
    }
}

// Alertas de mantenimiento por kilometraje (sistema unificado en rentals)
$vehicleMileageMap = [];
foreach ($allVehicles as $v) {
    $vehicleMileageMap[$v['id']] = [
        'plate' => $v['plate'] ?? 'Sin placa',
        'brand' => $v['brand'] ?? '',
        'model' => $v['model'] ?? '',
        'mileage' => (int)($v['mileage'] ?? 0)
    ];
}

$rentalsData = $jsonHandler->read('rentals') ?? [];
foreach ($rentalsData as $r) {
    if (($r['trip_type'] ?? '') !== 'maintenance' || ($r['status'] ?? '') !== 'returned') {
        continue;
    }

    $vehicleId = $r['vehicle_id'] ?? '';
    if (!isset($vehicleMileageMap[$vehicleId])) {
        continue;
    }

    $currentMileage = $vehicleMileageMap[$vehicleId]['mileage'];
    $dueMin = $r['maintenance']['next_service_due_odometer_min'] ?? null;
    $dueMax = $r['maintenance']['next_service_due_odometer_max'] ?? null;

    if ($dueMin !== null) {
        $dueMin = (int)$dueMin;
    }
    if ($dueMax !== null) {
        $dueMax = (int)$dueMax;
    }

    if ($dueMin === null && $dueMax === null) {
        continue;
    }

    $alertItem = [
        'vehicle_id' => $vehicleId,
        'plate' => $vehicleMileageMap[$vehicleId]['plate'],
        'vehicle_name' => trim($vehicleMileageMap[$vehicleId]['brand'] . ' ' . $vehicleMileageMap[$vehicleId]['model']),
        'current_mileage' => $currentMileage,
        'due_min' => $dueMin,
        'due_max' => $dueMax
    ];

    if ($dueMax !== null && $currentMileage >= $dueMax) {
        $maintenanceMileageAlertsOverdue[$vehicleId] = $alertItem;
        continue;
    }

    if ($dueMin !== null && $currentMileage >= $dueMin) {
        $maintenanceMileageAlertsDue[$vehicleId] = $alertItem;
        continue;
    }

    $maintenanceMileageAlertsProgrammed[$vehicleId] = $alertItem;
}

$maintenanceMileageAlertsDue = array_values($maintenanceMileageAlertsDue);
$maintenanceMileageAlertsOverdue = array_values($maintenanceMileageAlertsOverdue);
$maintenanceMileageAlertsProgrammed = array_values($maintenanceMileageAlertsProgrammed);

// Sincronizar notificaciones persistentes y cargar notificaciones del usuario.
$notificationManager = new NotificationManager();
$currentUserId = (string)($_SESSION['user_id'] ?? '');
$notificationManager->syncVehicleNotifications(
    $occupiedVehicles,
    $maintenanceMileageAlertsDue,
    $maintenanceMileageAlertsOverdue,
    $selectedAreaId,
    $maintenanceMileageAlertsProgrammed
);

$headerNotifications = $notificationManager->listForUser($currentUserId, 12, false);
$notificationsCount = $notificationManager->countUnreadForUser($currentUserId);

// Nombres de roles (incluir primary_admin)
$roleNames = [
    'owner' => 'Super Admin',
    'primary_admin' => 'Admin Principal',
    'admin' => 'Administrador',
    'editor' => 'Editor'
];
$roleName = $roleNames[$contextualRole] ?? 'Usuario';
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="<?= $_COOKIE['theme'] ?? 'light' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= generateCsrfToken() ?>">
    <title><?= htmlspecialchars($pageTitle) ?> - <?= APP_NAME ?></title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="<?= BASE_URL ?>/favicon.ico">
    <link rel="shortcut icon" type="image/x-icon" href="<?= BASE_URL ?>/favicon.ico">
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    
    <style>
        :root {
            --sidebar-width: 280px;
            --sidebar-collapsed-width: 70px;
            --sidebar-transition: all 0.3s ease;
        }
        
        /* Sidebar styles */
        .sidebar {
            width: var(--sidebar-width);
            height: 100vh;
            background: linear-gradient(180deg, <?= $selectedAreaColor ?>, <?= adjustBrightness($selectedAreaColor, -30) ?>);
            position: fixed;
            left: 0;
            top: 0;
            z-index: 1000;
            transition: var(--sidebar-transition);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        
        /* Sidebar colapsado */
        .sidebar.collapsed {
            width: var(--sidebar-collapsed-width);
        }
        
        .sidebar.collapsed .sidebar-brand h4,
        .sidebar.collapsed .sidebar-brand small,
        .sidebar.collapsed .sidebar-brand .website-link,
        .sidebar.collapsed .sidebar-menu span,
        .sidebar.collapsed .sidebar-section-title,
        .sidebar.collapsed .sidebar-divider {
            opacity: 0;
            visibility: hidden;
            width: 0;
            height: 0;
            overflow: hidden;
        }
        
        .sidebar.collapsed .sidebar-brand {
            padding: 1rem 0.5rem;
        }
        
        .sidebar.collapsed .sidebar-brand img,
        .sidebar.collapsed .sidebar-brand i.bi-car-front {
            width: 50px !important;
            height: 50px !important;
            font-size: 1.5rem;
        }
        
        .sidebar.collapsed .sidebar-menu li {
            margin: 0.25rem 0.5rem;
        }
        
        .sidebar.collapsed .sidebar-menu a {
            justify-content: center;
            padding: 0.75rem;
        }
        
        .sidebar.collapsed .sidebar-menu i {
            margin-right: 0;
            font-size: 1.25rem;
        }
        
        .sidebar.collapsed .sidebar-toggle-btn {
            justify-content: center;
        }
        
        .sidebar.collapsed .sidebar-toggle-btn span {
            display: none;
        }
        
        .sidebar.collapsed .sidebar-toggle-btn i {
            transform: rotate(180deg);
        }
        
        /* Tooltips para modo colapsado */
        .sidebar.collapsed .sidebar-menu a {
            position: relative;
        }
        
        .sidebar.collapsed .sidebar-menu a::after {
            content: attr(data-tooltip);
            position: absolute;
            left: calc(100% + 10px);
            top: 50%;
            transform: translateY(-50%);
            background: #333;
            color: white;
            padding: 0.5rem 0.75rem;
            border-radius: 0.375rem;
            font-size: 0.875rem;
            white-space: nowrap;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.2s, visibility 0.2s;
            z-index: 1001;
        }
        
        .sidebar.collapsed .sidebar-menu a:hover::after {
            opacity: 1;
            visibility: visible;
        }
        
        .sidebar-brand {
            padding: 1.5rem;
            color: white;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            flex-shrink: 0;
            transition: var(--sidebar-transition);
        }
        
        .sidebar-brand h4 {
            margin-bottom: 0.25rem;
            transition: var(--sidebar-transition);
        }
        
        .sidebar-brand small {
            opacity: 0.8;
            font-size: 0.75rem;
            transition: var(--sidebar-transition);
        }
        
        /* Contenedor scrollable del menú */
        .sidebar-menu-container {
            flex: 1;
            overflow-y: auto;
            overflow-x: hidden;
            scrollbar-width: thin;
            scrollbar-color: rgba(255,255,255,0.3) transparent;
        }
        
        .sidebar-menu-container::-webkit-scrollbar {
            width: 6px;
        }
        
        .sidebar-menu-container::-webkit-scrollbar-track {
            background: transparent;
        }
        
        .sidebar-menu-container::-webkit-scrollbar-thumb {
            background-color: rgba(255,255,255,0.3);
            border-radius: 3px;
        }
        
        .sidebar-menu-container::-webkit-scrollbar-thumb:hover {
            background-color: rgba(255,255,255,0.5);
        }
        
        .sidebar-menu {
            list-style: none;
            padding: 1rem 0;
            margin: 0;
        }
        
        .sidebar-menu li {
            margin: 0.25rem 0.75rem;
            transition: var(--sidebar-transition);
        }
        
        .sidebar-menu a {
            display: flex;
            align-items: center;
            padding: 0.75rem 1rem;
            color: rgba(255, 255, 255, 0.8);
            border-radius: 0.5rem;
            transition: all 0.2s ease;
            text-decoration: none;
            white-space: nowrap;
        }
        
        .sidebar-menu a:hover,
        .sidebar-menu a.active {
            background-color: rgba(255, 255, 255, 0.15);
            color: white;
        }
        
        .sidebar-menu a.active {
            background-color: rgba(255, 255, 255, 0.2);
        }
        
        .sidebar-menu i {
            width: 24px;
            margin-right: 0.75rem;
            text-align: center;
            font-size: 1.1rem;
            flex-shrink: 0;
            transition: var(--sidebar-transition);
        }
        
        .sidebar-menu span {
            transition: var(--sidebar-transition);
        }
        
        .sidebar-divider {
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            margin: 0.5rem 1rem;
            transition: var(--sidebar-transition);
        }
        
        .sidebar-section-title {
            color: rgba(255, 255, 255, 0.5);
            font-size: 0.75rem;
            text-transform: uppercase;
            padding: 0.5rem 1.75rem;
            margin-top: 0.5rem;
            transition: var(--sidebar-transition);
            white-space: nowrap;
        }
        
        /* Botón de toggle del sidebar (parte inferior) */
        .sidebar-footer {
            padding: 0.75rem;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            flex-shrink: 0;
        }
        
        .sidebar-toggle-btn {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            width: 100%;
            padding: 0.75rem 1rem;
            background: rgba(255, 255, 255, 0.1);
            border: none;
            border-radius: 0.5rem;
            color: rgba(255, 255, 255, 0.8);
            cursor: pointer;
            transition: all 0.2s ease;
        }
        
        .sidebar-toggle-btn:hover {
            background: rgba(255, 255, 255, 0.2);
            color: white;
        }
        
        .sidebar-toggle-btn i {
            font-size: 1.1rem;
            margin-right: 0.75rem;
            transition: transform 0.3s ease;
        }
        
        /* Main content */
        .main-wrapper {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            transition: var(--sidebar-transition);
        }
        
        body.sidebar-collapsed .main-wrapper {
            margin-left: var(--sidebar-collapsed-width);
        }
        
        /* Top navbar */
        .top-navbar {
            background: white;
            padding: 1rem 1.5rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .user-dropdown .dropdown-toggle::after {
            display: none;
        }
        
        /* Mobile menu toggle */
        .sidebar-toggle-mobile {
            display: none;
        }
        
        /* Overlay mobile */
        .sidebar-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 999;
            display: none;
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .sidebar-overlay.show {
            display: block;
            opacity: 1;
        }
        
        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
                width: var(--sidebar-width) !important;
            }
            
            .sidebar.show {
                transform: translateX(0);
            }
            
            .sidebar.collapsed {
                width: var(--sidebar-width) !important;
            }
            
            .main-wrapper {
                margin-left: 0 !important;
            }
            
            body.sidebar-collapsed .main-wrapper {
                margin-left: 0 !important;
            }
            
            .sidebar-toggle-mobile {
                display: block;
            }
            
            .sidebar-footer {
                display: none;
            }
        }
        
        /* =====================================================
           TEMA OSCURO / DARK MODE - Bootstrap 5.3
           ===================================================== */
        
        /* Top navbar en modo oscuro */
        [data-bs-theme="dark"] .top-navbar {
            background: var(--bs-body-bg);
            border-bottom: 1px solid var(--bs-border-color);
        }
        
        [data-bs-theme="dark"] .top-navbar .btn-link {
            color: var(--bs-body-color) !important;
        }
        
        [data-bs-theme="dark"] .top-navbar .text-dark {
            color: var(--bs-body-color) !important;
        }
        
        /* Botón de tema */
        .theme-toggle-btn {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
        }
        
        .theme-toggle-btn:hover {
            background: var(--bs-tertiary-bg);
        }
        
        .theme-toggle-btn .bi-sun-fill {
            color: #ffc107;
        }
        
        .theme-toggle-btn .bi-moon-fill {
            color: #6c757d;
        }
        
        /* Transición suave al cambiar de tema */
        html.theme-transition,
        html.theme-transition *,
        html.theme-transition *::before,
        html.theme-transition *::after {
            transition: background-color 0.3s ease, color 0.3s ease, border-color 0.3s ease, box-shadow 0.3s ease !important;
        }
        
        /* Cards en modo oscuro */
        [data-bs-theme="dark"] .card {
            border-color: var(--bs-border-color);
        }
        
        /* Footer en modo oscuro */
        [data-bs-theme="dark"] footer {
            border-top: 1px solid var(--bs-border-color);
        }
        
        /* DataTables en modo oscuro */
        [data-bs-theme="dark"] .dataTables_wrapper .dataTables_paginate .paginate_button {
            color: var(--bs-body-color) !important;
        }
        
        [data-bs-theme="dark"] table.dataTable tbody tr {
            background-color: var(--bs-body-bg);
        }
        
        [data-bs-theme="dark"] table.dataTable tbody tr:hover {
            background-color: var(--bs-tertiary-bg);
        }
        
        /* User dropdown en modo oscuro */
        [data-bs-theme="dark"] .user-dropdown .dropdown-toggle {
            color: var(--bs-body-color);
        }
        
        [data-bs-theme="dark"] .user-dropdown .text-muted {
            color: var(--bs-secondary-color) !important;
        }
        
        /* Avatar inicial en modo oscuro */
        [data-bs-theme="dark"] .avatar-initial {
            border: 2px solid var(--bs-border-color);
        }
        
        /* Icono del tema en modo oscuro */
        [data-bs-theme="dark"] .theme-toggle-btn .bi-moon-fill {
            color: #a0cfff;
        }
        
        /* Main wrapper en modo oscuro */
        [data-bs-theme="dark"] .main-wrapper {
            background-color: var(--bs-body-bg);
        }
        
        /* Chevron del dropdown */
        [data-bs-theme="dark"] .bi-chevron-down {
            color: var(--bs-secondary-color) !important;
        }
        
        /* =====================================================
           SELECTOR DE ÁREA/VEHÍCULO - Header Dropdown
           ===================================================== */
        
        .area-selector-menu {
            padding: 0.5rem 0;
        }
        
        .area-selector-menu .dropdown-header {
            font-weight: 600;
            color: var(--bs-secondary-color);
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 0.5rem 1rem;
            margin-top: 0.25rem;
        }
        
        .area-selector-menu .dropdown-item {
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
        }
        
        .area-selector-menu .dropdown-item:hover,
        .area-selector-menu .dropdown-item:focus {
            background-color: var(--bs-tertiary-bg);
        }
        
        .area-selector-menu .dropdown-item.active {
            background-color: var(--bs-primary);
            color: white;
        }
        
        .area-selector-menu .dropdown-item.active .text-muted,
        .area-selector-menu .dropdown-item.active .badge {
            color: rgba(255, 255, 255, 0.8) !important;
        }
        
        .area-selector-menu .area-color-dot,
        .area-selector-menu .status-dot {
            flex-shrink: 0;
        }
        
        /* Indicador de área actual en el botón */
        #areaSelectorDropdown .area-indicator {
            display: inline-block;
            flex-shrink: 0;
        }
        
        #areaSelectorDropdown .selector-text {
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        /* Modo oscuro para el selector */
        [data-bs-theme="dark"] .area-selector-menu {
            background-color: var(--bs-body-bg);
            border-color: var(--bs-border-color);
        }
        
        [data-bs-theme="dark"] .area-selector-menu .dropdown-header {
            color: var(--bs-secondary-color);
        }
        
        [data-bs-theme="dark"] .area-selector-menu .dropdown-divider {
            border-color: var(--bs-border-color);
        }
        
        [data-bs-theme="dark"] #areaSelectorDropdown {
            border-color: var(--bs-border-color);
            color: var(--bs-body-color);
        }
        
        [data-bs-theme="dark"] #areaSelectorDropdown:hover {
            background-color: var(--bs-tertiary-bg);
        }
        
        /* =====================================================
           NOTIFICACIÓN DE VEHÍCULOS OCUPADOS
           ===================================================== */
        
        .occupied-notification {
            position: relative;
        }
        
        .occupied-notification .badge-count {
            position: absolute;
            top: -5px;
            right: -5px;
            font-size: 0.65rem;
            min-width: 18px;
            height: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            animation: pulse-badge 2s infinite;
        }
        
        @keyframes pulse-badge {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }
        
        .occupied-dropdown-menu {
            min-width: 350px;
            max-height: 400px;
            overflow-y: auto;
        }
        
        .occupied-dropdown-menu .vehicle-item {
            padding: 0.75rem 1rem;
            border-bottom: 1px solid var(--bs-border-color);
            transition: background-color 0.2s;
        }
        
        .occupied-dropdown-menu .vehicle-item:hover {
            background-color: var(--bs-tertiary-bg);
        }
        
        .occupied-dropdown-menu .vehicle-item:last-child {
            border-bottom: none;
        }
        
        .status-badge-rented {
            background: linear-gradient(135deg, #ffc107, #fd7e14);
            color: #000;
        }
        
        .status-badge-maintenance {
            background: linear-gradient(135deg, #17a2b8, #138496);
            color: #fff;
        }
        
        .status-badge-unavailable {
            background: linear-gradient(135deg, #6c757d, #495057);
            color: #fff;
        }
        
        [data-bs-theme="dark"] .occupied-dropdown-menu {
            background-color: var(--bs-body-bg);
            border-color: var(--bs-border-color);
        }
        
        [data-bs-theme="dark"] .occupied-dropdown-menu .vehicle-item {
            border-color: var(--bs-border-color);
        }
    </style>
</head>
<body>
    <!-- Sidebar Overlay (mobile) -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
    
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <?php 
            // Mostrar logo del área si existe, sino el icono predeterminado
            $areaLogo = $selectedArea ? ($selectedArea['logo'] ?? null) : null;
            if ($areaLogo && file_exists(ROOT_PATH . '/' . $areaLogo)): 
            ?>
                <img src="<?= BASE_URL ?>/<?= htmlspecialchars($areaLogo) ?>" 
                     alt="<?= htmlspecialchars($selectedAreaName) ?>" 
                     class="rounded-circle mb-2"
                     width="80" height="80"
                     style="object-fit: cover; border: 3px solid rgba(255,255,255,0.3);">
            <?php else: ?>
                <i class="bi bi-car-front fs-1 mb-2 d-block"></i>
            <?php endif; ?>
            <h4><?= APP_NAME ?></h4>
            <small><?= htmlspecialchars($selectedAreaName) ?></small>
            <?php if ($selectedArea && !empty($selectedArea['website'])): ?>
                <a href="<?= htmlspecialchars($selectedArea['website']) ?>" target="_blank" 
                   class="d-block mt-1 text-white-50 small website-link" style="text-decoration: none;">
                    <i class="bi bi-globe me-1"></i>Sitio Web
                </a>
            <?php endif; ?>
        </div>
        
        <!-- Contenedor scrollable del menú -->
        <div class="sidebar-menu-container">
            <ul class="sidebar-menu">
                <li>
                    <a href="<?= BASE_URL ?>/dashboard.php" class="<?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>" data-tooltip="Dashboard">
                        <i class="bi bi-speedometer2"></i>
                        <span>Dashboard</span>
                    </a>
                </li>

                <li>
                    <a href="<?= BASE_URL ?>/notifications.php" class="<?= basename($_SERVER['PHP_SELF']) === 'notifications.php' ? 'active' : '' ?>" data-tooltip="Notificaciones">
                        <i class="bi bi-bell"></i>
                        <span>Notificaciones</span>
                    </a>
                </li>
                
                <li>
                    <a href="<?= BASE_URL ?>/vehicles.php" class="<?= basename($_SERVER['PHP_SELF']) === 'vehicles.php' ? 'active' : '' ?>" data-tooltip="Vehículos">
                        <i class="bi bi-car-front"></i>
                        <span>Vehículos</span>
                    </a>
                </li>
                
                <li>
                    <a href="<?= BASE_URL ?>/rentals.php" class="<?= basename($_SERVER['PHP_SELF']) === 'rentals.php' ? 'active' : '' ?>" data-tooltip="Salidas">
                        <i class="bi bi-key"></i>
                        <span>Salidas</span>
                    </a>
                </li>
                
                <li>
                    <a href="<?= BASE_URL ?>/maintenances.php" class="<?= basename($_SERVER['PHP_SELF']) === 'maintenances.php' ? 'active' : '' ?>" data-tooltip="Mantenimiento">
                        <i class="bi bi-tools"></i>
                        <span>Mantenimiento</span>
                    </a>
                </li>
                
                <?php if (Middleware::can('view_reports', $selectedAreaId)): ?>
                <li>
                    <a href="<?= BASE_URL ?>/reports.php" class="<?= basename($_SERVER['PHP_SELF']) === 'reports.php' ? 'active' : '' ?>" data-tooltip="Reportes">
                        <i class="bi bi-graph-up"></i>
                        <span>Reportes</span>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php 
                // Verificar si el usuario puede gestionar usuarios según su rol contextual
                // Owner: siempre puede
                // Primary Admin: puede en sus áreas
                // Admin: puede en sus áreas (solo crear Editor)
                // Editor: NO puede
                $canManageUsers = Middleware::canManageUsers();
                ?>
                
                <?php if ($isOwner || $canManageUsers): ?>
                <div class="sidebar-divider"></div>
                <div class="sidebar-section-title">Administración</div>
                
                <?php if ($isOwner): ?>
                <li>
                    <a href="<?= BASE_URL ?>/areas.php" class="<?= basename($_SERVER['PHP_SELF']) === 'areas.php' ? 'active' : '' ?>" data-tooltip="Áreas">
                        <i class="bi bi-building"></i>
                        <span>Áreas</span>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if ($canManageUsers): ?>
                <li>
                    <a href="<?= BASE_URL ?>/users.php" class="<?= basename($_SERVER['PHP_SELF']) === 'users.php' ? 'active' : '' ?>" data-tooltip="Usuarios">
                        <i class="bi bi-people"></i>
                        <span>Usuarios</span>
                    </a>
                </li>
                <?php endif; ?>

                <?php if ($isOwner): ?>
                <li>
                    <a href="<?= BASE_URL ?>/editorjson.php" class="<?= basename($_SERVER['PHP_SELF']) === 'editorjson.php' ? 'active' : '' ?>" data-tooltip="Editor JSON">
                        <i class="bi bi-filetype-json"></i>
                        <span>Editor JSON</span>
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if ($isOwner || $contextualRole === 'primary_admin'): ?>
                <li>
                    <a href="<?= BASE_URL ?>/settings.php" class="<?= basename($_SERVER['PHP_SELF']) === 'settings.php' ? 'active' : '' ?>" data-tooltip="Configuración">
                        <i class="bi bi-gear"></i>
                        <span>Configuración</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php endif; ?>
            </ul>
        </div>
        
        <!-- Botón para colapsar/expandir sidebar (desktop) -->
        <div class="sidebar-footer">
            <button class="sidebar-toggle-btn" onclick="toggleSidebarCollapse()" title="Colapsar menú">
                <i class="bi bi-chevron-double-left"></i>
                <span>Colapsar menú</span>
            </button>
        </div>
    </aside>
    
    <!-- Main Content Wrapper -->
    <div class="main-wrapper">
        <!-- Top Navbar -->
        <nav class="top-navbar d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <button class="btn btn-link sidebar-toggle-mobile me-2 text-dark" onclick="toggleSidebarMobile()">
                    <i class="bi bi-list fs-4"></i>
                </button>
                <h5 class="mb-0 d-none d-md-block"><?= htmlspecialchars($pageTitle) ?></h5>
            </div>
            
            <div class="d-flex align-items-center">
                <!-- Botón toggle tema claro/oscuro -->
                <button class="btn btn-link theme-toggle-btn me-2" onclick="toggleTheme()" title="Cambiar tema">
                    <i class="bi bi-sun-fill" id="themeIconLight"></i>
                    <i class="bi bi-moon-fill d-none" id="themeIconDark"></i>
                </button>
                
                <!-- Selector de área/vehículo rápido (Dropdown) -->
                <?php if ($isOwner || count($userAreas) > 1): ?>
                <div class="dropdown me-2 d-none d-md-block" id="areaVehicleSelector">
                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle d-flex align-items-center" 
                            type="button" 
                            id="areaSelectorDropdown" 
                            data-bs-toggle="dropdown" 
                            data-bs-auto-close="outside"
                            aria-expanded="false">
                        <span class="area-indicator me-2" style="width: 10px; height: 10px; border-radius: 50%; background-color: <?= htmlspecialchars($selectedAreaColor) ?>;"></span>
                        <span class="selector-text">
                            <span class="area-name"><?= htmlspecialchars($selectedAreaName) ?></span>
                            <?php 
                            $selectedVehicle = null;
                            if (!empty($_SESSION['selected_vehicle_id'])) {
                                foreach ($allVehicles ?? [] as $v) {
                                    if ($v['id'] === $_SESSION['selected_vehicle_id']) {
                                        $selectedVehicle = $v;
                                        break;
                                    }
                                }
                            }
                            if ($selectedVehicle): ?>
                            <small class="text-muted ms-1">/ <?= htmlspecialchars($selectedVehicle['plate'] ?? 'Vehículo') ?></small>
                            <?php endif; ?>
                        </span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end area-selector-menu" style="min-width: 320px; max-height: 400px; overflow-y: auto;">
                        <!-- Cabecera: Áreas -->
                        <h6 class="dropdown-header">
                            <i class="bi bi-building me-1"></i>Seleccionar Área
                        </h6>
                        
                        <?php if ($isOwner): ?>
                        <a class="dropdown-item <?= empty($selectedAreaId) ? 'active' : '' ?>" href="#" onclick="selectAreaQuick(null); return false;">
                            <i class="bi bi-grid-3x3-gap me-2 text-muted"></i>
                            <span>Todas las áreas</span>
                        </a>
                        <div class="dropdown-divider"></div>
                        <?php endif; ?>
                        
                        <?php foreach ($userAreas as $area): ?>
                        <a class="dropdown-item d-flex align-items-center <?= ($selectedAreaId === $area['id']) ? 'active' : '' ?>" 
                           href="#" 
                           onclick="selectAreaQuick('<?= htmlspecialchars($area['id']) ?>'); return false;">
                            <span class="area-color-dot me-2" style="width: 10px; height: 10px; border-radius: 50%; background-color: <?= htmlspecialchars($area['color'] ?? '#667eea') ?>;"></span>
                            <span class="flex-grow-1"><?= htmlspecialchars($area['name']) ?></span>
                            <span class="badge bg-secondary ms-2"><?= count($area['vehicles'] ?? []) ?></span>
                        </a>
                        <?php endforeach; ?>
                        
                        <?php if ($selectedAreaId && $selectedArea && !empty($selectedArea['vehicles'])): ?>
                        <div class="dropdown-divider"></div>
                        
                        <!-- Cabecera: Vehículos del área -->
                        <h6 class="dropdown-header">
                            <i class="bi bi-car-front me-1"></i>Filtrar por Vehículo
                        </h6>
                        
                        <a class="dropdown-item <?= empty($_SESSION['selected_vehicle_id']) ? 'active' : '' ?>" href="#" onclick="selectVehicleQuick(null); return false;">
                            <i class="bi bi-collection me-2 text-muted"></i>
                            <span>Todos los vehículos</span>
                        </a>
                        
                        <?php 
                        // Cargar datos de vehículos si no están disponibles
                        if (!isset($allVehicles)) {
                            $jsonHandler = new JsonHandler();
                            $allVehicles = $jsonHandler->read('vehicles') ?? [];
                        }
                        
                        foreach ($selectedArea['vehicles'] as $vehicleId): 
                            $vehicle = null;
                            foreach ($allVehicles as $v) {
                                if ($v['id'] === $vehicleId) {
                                    $vehicle = $v;
                                    break;
                                }
                            }
                            if ($vehicle):
                                $statusColors = ['available' => 'success', 'rented' => 'warning', 'maintenance' => 'danger'];
                                $statusColor = $statusColors[$vehicle['status'] ?? 'available'] ?? 'secondary';
                        ?>
                        <a class="dropdown-item d-flex align-items-center <?= ($_SESSION['selected_vehicle_id'] ?? '') === $vehicleId ? 'active' : '' ?>" 
                           href="#" 
                           onclick="selectVehicleQuick('<?= htmlspecialchars($vehicleId) ?>'); return false;">
                            <span class="status-dot me-2" style="width: 8px; height: 8px; border-radius: 50%; background-color: var(--bs-<?= $statusColor ?>);"></span>
                            <span class="flex-grow-1">
                                <strong><?= htmlspecialchars($vehicle['plate'] ?? 'Sin placa') ?></strong>
                                <small class="text-muted d-block"><?= htmlspecialchars(($vehicle['brand'] ?? '') . ' ' . ($vehicle['model'] ?? '')) ?></small>
                            </span>
                        </a>
                        <?php 
                            endif;
                        endforeach; 
                        ?>
                        <?php endif; ?>
                        
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item text-center" href="<?= BASE_URL ?>/select-area.php">
                            <i class="bi bi-gear me-1"></i>Gestionar selección
                        </a>
                    </div>
                </div>
                
                <!-- Versión móvil: Solo icono -->
                <a href="<?= BASE_URL ?>/select-area.php" class="btn btn-outline-secondary btn-sm me-2 d-md-none">
                    <i class="bi bi-building"></i>
                </a>
                <?php endif; ?>
                
                <!-- Notificaciones persistentes -->
                <div class="dropdown me-2 occupied-notification">
                    <a class="nav-link position-relative p-2" 
                       href="#" 
                       role="button"
                       id="occupiedDropdown" 
                       data-bs-toggle="dropdown"
                       aria-expanded="false"
                       title="Notificaciones">
                        <i class="bi bi-bell-fill fs-5 text-warning"></i>
                        <?php if ($notificationsCount > 0): ?>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                            <?= $notificationsCount ?>
                            <span class="visually-hidden">notificaciones</span>
                        </span>
                        <?php endif; ?>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end occupied-dropdown-menu" aria-labelledby="occupiedDropdown">
                        <h6 class="dropdown-header bg-warning bg-opacity-25">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            Notificaciones (<?= $notificationsCount ?> sin leer)
                        </h6>
                        <?php if (empty($headerNotifications)): ?>
                        <div class="px-3 py-4 text-center text-muted">
                            <i class="bi bi-bell-slash fs-4 d-block mb-2"></i>
                            Sin notificaciones activas
                        </div>
                        <?php else: ?>
                        <?php foreach ($headerNotifications as $notification): 
                            $severity = $notification['severity'] ?? 'info';
                            $severityMap = [
                                'danger' => ['badge' => 'bg-danger', 'border' => 'danger'],
                                'warning' => ['badge' => 'bg-warning text-dark', 'border' => 'warning'],
                                'info' => ['badge' => 'bg-info text-dark', 'border' => 'info']
                            ];
                            $severityInfo = $severityMap[$severity] ?? $severityMap['info'];
                            $createdAt = !empty($notification['created_at']) ? date('d/m H:i', strtotime($notification['created_at'])) : '';
                        ?>
                        <div class="vehicle-item border-start border-4 border-<?= $severityInfo['border'] ?> <?= !empty($notification['is_read']) ? 'opacity-75' : '' ?>">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="flex-grow-1 pe-2">
                                    <div class="d-flex align-items-center mb-1">
                                        <span class="badge <?= $severityInfo['badge'] ?> me-2"><?= htmlspecialchars($notification['title'] ?? 'Notificación') ?></span>
                                        <?php if (empty($notification['is_read'])): ?>
                                        <span class="badge bg-primary rounded-pill">Nueva</span>
                                        <?php endif; ?>
                                    </div>
                                    <small class="text-muted d-block"><?= htmlspecialchars($notification['message'] ?? '') ?></small>
                                    <?php if ($createdAt !== ''): ?>
                                    <small class="text-muted d-block mt-1"><i class="bi bi-clock me-1"></i><?= $createdAt ?></small>
                                    <?php endif; ?>
                                </div>
                                <div class="btn-group btn-group-sm ms-1" role="group" aria-label="Acciones notificación">
                                    <?php if (!empty($notification['url'])): ?>
                                    <a href="<?= htmlspecialchars($notification['url']) ?>" class="btn btn-outline-secondary" title="Ver"><i class="bi bi-eye"></i></a>
                                    <?php endif; ?>
                                    <?php if (empty($notification['is_read'])): ?>
                                    <button type="button" class="btn btn-outline-success js-notification-mark-read" data-id="<?= htmlspecialchars($notification['id']) ?>" title="Marcar leída">
                                        <i class="bi bi-check2"></i>
                                    </button>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-outline-danger js-notification-delete" data-id="<?= htmlspecialchars($notification['id']) ?>" title="Eliminar">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>

                        <div class="dropdown-divider"></div>
                        <div class="px-3 py-2 d-flex gap-2">
                            <a href="<?= BASE_URL ?>/notifications.php" class="btn btn-sm btn-outline-dark w-100">
                                <i class="bi bi-list me-1"></i>Ver centro
                            </a>
                        </div>
                        <div class="px-3 pb-2 d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-outline-primary w-100 js-notification-mark-all-read">
                                <i class="bi bi-check2-all me-1"></i>Marcar todas
                            </button>
                            <?php if ($isOwner): ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary js-notification-cleanup" title="Limpiar antiguas">
                                <i class="bi bi-trash3"></i>
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <script>
                (function() {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const endpoint = '<?= BASE_URL ?>/api/notifications.php';

                    async function sendNotificationAction(payload) {
                        const response = await fetch(endpoint, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload)
                        });

                        return response.json();
                    }

                    document.querySelectorAll('.js-notification-mark-read').forEach((btn) => {
                        btn.addEventListener('click', async function(event) {
                            event.preventDefault();
                            const id = this.getAttribute('data-id');
                            if (!id) return;

                            const result = await sendNotificationAction({
                                action: 'mark_read',
                                notification_id: id,
                                csrf_token: csrfToken
                            });

                            if (result.success) {
                                window.location.reload();
                            }
                        });
                    });

                    document.querySelectorAll('.js-notification-delete').forEach((btn) => {
                        btn.addEventListener('click', async function(event) {
                            event.preventDefault();
                            const id = this.getAttribute('data-id');
                            if (!id) return;

                            const result = await sendNotificationAction({
                                action: 'delete',
                                notification_id: id,
                                csrf_token: csrfToken
                            });

                            if (result.success) {
                                window.location.reload();
                            }
                        });
                    });

                    const markAllButton = document.querySelector('.js-notification-mark-all-read');
                    if (markAllButton) {
                        markAllButton.addEventListener('click', async function(event) {
                            event.preventDefault();
                            const result = await sendNotificationAction({
                                action: 'mark_all_read',
                                csrf_token: csrfToken
                            });

                            if (result.success) {
                                window.location.reload();
                            }
                        });
                    }

                    const cleanupButton = document.querySelector('.js-notification-cleanup');
                    if (cleanupButton) {
                        cleanupButton.addEventListener('click', async function(event) {
                            event.preventDefault();
                            const result = await sendNotificationAction({
                                action: 'cleanup',
                                inactive_days: 45,
                                csrf_token: csrfToken
                            });

                            if (result.success) {
                                window.location.reload();
                            }
                        });
                    }
                })();
                </script>
                
                <!-- User dropdown -->
                <div class="dropdown user-dropdown">
                    <button class="btn btn-link dropdown-toggle d-flex align-items-center text-decoration-none" 
                            type="button" id="userDropdown" data-bs-toggle="dropdown">
                        <?php if ($userProfileImage && file_exists(ROOT_PATH . '/' . $userProfileImage)): ?>
                        <img src="<?= BASE_URL ?>/<?= $userProfileImage ?>" 
                             alt="<?= htmlspecialchars($userName) ?>" 
                             class="rounded-circle me-2" 
                             width="36" height="36"
                             style="object-fit: cover;">
                        <?php else: ?>
                        <div class="avatar-initial rounded-circle me-2 d-flex align-items-center justify-content-center"
                             style="width: 36px; height: 36px; background: <?= $selectedAreaColor ?>; color: white; font-weight: bold; font-size: 0.9rem;">
                            <?= $userInitial ?>
                        </div>
                        <?php endif; ?>
                        <div class="text-start d-none d-md-block">
                            <div class="text-dark fw-medium" style="line-height: 1.2;"><?= htmlspecialchars($userName) ?></div>
                            <small class="text-muted"><?= $roleName ?></small>
                        </div>
                        <i class="bi bi-chevron-down ms-2 text-muted"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a class="dropdown-item" href="<?= BASE_URL ?>/profile.php">
                                <i class="bi bi-person me-2"></i>Mi Perfil
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item text-danger" href="<?= BASE_URL ?>/logout.php">
                                <i class="bi bi-box-arrow-right me-2"></i>Cerrar Sesión
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
        
        <!-- Flash Messages -->
        <?php $flashMessages = getFlashMessages(); ?>
        <?php if (!empty($flashMessages)): ?>
        <div class="container-fluid mt-3">
            <?php foreach ($flashMessages as $flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : $flash['type'] ?> alert-dismissible fade show" role="alert">
                <?php 
                $icons = ['success' => 'check-circle', 'error' => 'exclamation-triangle', 'warning' => 'exclamation-circle', 'info' => 'info-circle'];
                $icon = $icons[$flash['type']] ?? 'info-circle';
                ?>
                <i class="bi bi-<?= $icon ?> me-2"></i>
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        
        <!-- Main Content -->
        <main class="flex-grow-1">

<?php
/**
 * Función auxiliar para ajustar brillo de color
 */
function adjustBrightness($hex, $steps) {
    $hex = ltrim($hex, '#');
    
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    
    $r = max(0, min(255, $r + $steps));
    $g = max(0, min(255, $g + $steps));
    $b = max(0, min(255, $b + $steps));
    
    return sprintf("#%02x%02x%02x", $r, $g, $b);
}
?>
