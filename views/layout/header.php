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

// Nombres de roles
$roleNames = [
    'owner' => 'Super Admin',
    'admin' => 'Administrador',
    'editor' => 'Editor'
];
$roleName = $roleNames[$userRole] ?? 'Usuario';
?>
<!DOCTYPE html>
<html lang="es">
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
        /* Sidebar styles */
        .sidebar {
            width: 280px;
            min-height: 100vh;
            background: linear-gradient(180deg, <?= $selectedAreaColor ?>, <?= adjustBrightness($selectedAreaColor, -30) ?>);
            position: fixed;
            left: 0;
            top: 0;
            z-index: 1000;
            transition: all 0.3s ease;
        }
        
        .sidebar-brand {
            padding: 1.5rem;
            color: white;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .sidebar-brand h4 {
            margin-bottom: 0.25rem;
        }
        
        .sidebar-brand small {
            opacity: 0.8;
            font-size: 0.75rem;
        }
        
        .sidebar-menu {
            list-style: none;
            padding: 1rem 0;
            margin: 0;
        }
        
        .sidebar-menu li {
            margin: 0.25rem 0.75rem;
        }
        
        .sidebar-menu a {
            display: flex;
            align-items: center;
            padding: 0.75rem 1rem;
            color: rgba(255, 255, 255, 0.8);
            border-radius: 0.5rem;
            transition: all 0.2s ease;
            text-decoration: none;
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
        }
        
        .sidebar-divider {
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            margin: 0.5rem 1rem;
        }
        
        .sidebar-section-title {
            color: rgba(255, 255, 255, 0.5);
            font-size: 0.75rem;
            text-transform: uppercase;
            padding: 0.5rem 1.75rem;
            margin-top: 0.5rem;
        }
        
        /* Main content */
        .main-wrapper {
            margin-left: 280px;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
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
        .sidebar-toggle {
            display: none;
        }
        
        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.show {
                transform: translateX(0);
            }
            
            .main-wrapper {
                margin-left: 0;
            }
            
            .sidebar-toggle {
                display: block;
            }
            
            .sidebar-overlay {
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, 0.5);
                z-index: 999;
                display: none;
            }
            
            .sidebar-overlay.show {
                display: block;
            }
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
                   class="d-block mt-1 text-white-50 small" style="text-decoration: none;">
                    <i class="bi bi-globe me-1"></i>Sitio Web
                </a>
            <?php endif; ?>
        </div>
        
        <ul class="sidebar-menu">
            <li>
                <a href="<?= BASE_URL ?>/dashboard.php" class="<?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            
            <li>
                <a href="<?= BASE_URL ?>/vehicles.php" class="<?= basename($_SERVER['PHP_SELF']) === 'vehicles.php' ? 'active' : '' ?>">
                    <i class="bi bi-car-front"></i>
                    <span>Vehículos</span>
                </a>
            </li>
            
            <li>
                <a href="<?= BASE_URL ?>/rentals.php" class="<?= basename($_SERVER['PHP_SELF']) === 'rentals.php' ? 'active' : '' ?>">
                    <i class="bi bi-key"></i>
                    <span>Salidas</span>
                </a>
            </li>
            
            <li>
                <a href="<?= BASE_URL ?>/maintenances.php" class="<?= basename($_SERVER['PHP_SELF']) === 'maintenances.php' ? 'active' : '' ?>">
                    <i class="bi bi-tools"></i>
                    <span>Mantenimiento</span>
                </a>
            </li>
            
            <?php if (Middleware::can('view_reports', $selectedAreaId)): ?>
            <li>
                <a href="<?= BASE_URL ?>/reports.php" class="<?= basename($_SERVER['PHP_SELF']) === 'reports.php' ? 'active' : '' ?>">
                    <i class="bi bi-graph-up"></i>
                    <span>Reportes</span>
                </a>
            </li>
            <?php endif; ?>
            
            <?php if ($isOwner): ?>
            <div class="sidebar-divider"></div>
            <div class="sidebar-section-title">Administración</div>
            
            <li>
                <a href="<?= BASE_URL ?>/areas.php" class="<?= basename($_SERVER['PHP_SELF']) === 'areas.php' ? 'active' : '' ?>">
                    <i class="bi bi-building"></i>
                    <span>Áreas</span>
                </a>
            </li>
            
            <li>
                <a href="<?= BASE_URL ?>/users.php" class="<?= basename($_SERVER['PHP_SELF']) === 'users.php' ? 'active' : '' ?>">
                    <i class="bi bi-people"></i>
                    <span>Usuarios</span>
                </a>
            </li>
            
            <li>
                <a href="<?= BASE_URL ?>/settings.php" class="<?= basename($_SERVER['PHP_SELF']) === 'settings.php' ? 'active' : '' ?>">
                    <i class="bi bi-gear"></i>
                    <span>Configuración</span>
                </a>
            </li>
            <?php endif; ?>
        </ul>
    </aside>
    
    <!-- Main Content Wrapper -->
    <div class="main-wrapper">
        <!-- Top Navbar -->
        <nav class="top-navbar d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <button class="btn btn-link sidebar-toggle me-2 text-dark" onclick="toggleSidebar()">
                    <i class="bi bi-list fs-4"></i>
                </button>
                <h5 class="mb-0 d-none d-md-block"><?= htmlspecialchars($pageTitle) ?></h5>
            </div>
            
            <div class="d-flex align-items-center">
                <!-- Selector de área rápido -->
                <?php if ($isOwner || count($userAreas) > 1): ?>
                <a href="<?= BASE_URL ?>/select-area.php" class="btn btn-outline-secondary btn-sm me-3 d-none d-md-inline-flex">
                    <i class="bi bi-building me-1"></i>
                    <span class="d-none d-lg-inline"><?= htmlspecialchars($selectedAreaName) ?></span>
                </a>
                <?php endif; ?>
                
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
