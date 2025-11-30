<?php
/**
 * Layout Header - CarTracker
 * 
 * Incluir al inicio de cada página protegida.
 * 
 * @package CarTracker
 * @version 1.0.0
 */

// Verificar que config.php esté cargado
if (!defined('CARTRACKER')) {
    require_once __DIR__ . '/../config.php';
}

// Obtener usuario actual
$currentUser = $_SESSION['user'] ?? null;
$currentRole = $currentUser['role'] ?? '';
$currentPage = basename($_SERVER['PHP_SELF'], '.php');

// Obtener mensajes flash
$flashMessages = getFlashMessages();

// Cargar configuración del sistema para colores
$_jsonHandler = new JsonHandler();
$_sysSettings = $_jsonHandler->read('settings');

// Paleta de colores
$_colorPalettes = [
    'purple' => ['primary' => '#667eea', 'secondary' => '#764ba2'],
    'blue' => ['primary' => '#0061f2', 'secondary' => '#00b4db'],
    'green' => ['primary' => '#00b09b', 'secondary' => '#96c93d'],
    'red' => ['primary' => '#eb3349', 'secondary' => '#f45c43'],
    'orange' => ['primary' => '#f7971e', 'secondary' => '#ffd200'],
    'teal' => ['primary' => '#11998e', 'secondary' => '#38ef7d'],
    'pink' => ['primary' => '#ec008c', 'secondary' => '#fc6767'],
    'dark' => ['primary' => '#434343', 'secondary' => '#000000'],
    'indigo' => ['primary' => '#4b6cb7', 'secondary' => '#182848'],
    'cyan' => ['primary' => '#00d2ff', 'secondary' => '#3a7bd5'],
];

$_selectedPalette = $_sysSettings['appearance']['color_palette'] ?? 'purple';
$_primaryColor = $_colorPalettes[$_selectedPalette]['primary'] ?? '#667eea';
$_secondaryColor = $_colorPalettes[$_selectedPalette]['secondary'] ?? '#764ba2';
$_companyName = $_sysSettings['company']['name'] ?? APP_INFO['name'];
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= APP_INFO['description'] ?>">
    <title><?= $pageTitle ?? 'Dashboard' ?> - <?= $_companyName ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <!-- DataTables Bootstrap 5 -->
    <link href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <!-- DataTables Responsive -->
    <link href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css" rel="stylesheet">
    
    <style>
        :root {
            --sidebar-width: 260px;
            --sidebar-collapsed-width: 70px;
            --header-height: 60px;
            --primary-color: <?= $_primaryColor ?>;
            --secondary-color: <?= $_secondaryColor ?>;
            --primary-gradient: linear-gradient(135deg, <?= $_primaryColor ?> 0%, <?= $_secondaryColor ?> 100%);
        }
        
        /* Sidebar */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: var(--sidebar-width);
            height: 100vh;
            background: var(--primary-gradient);
            z-index: 1000;
            transition: all 0.3s ease;
            overflow-y: auto;
            overflow-x: hidden;
        }
        
        .sidebar.collapsed {
            width: var(--sidebar-collapsed-width);
        }
        
        .sidebar-brand {
            padding: 1.25rem;
            display: flex;
            align-items: center;
            color: white;
            text-decoration: none;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .sidebar-brand i {
            font-size: 2rem;
            margin-right: 0.75rem;
        }
        
        .sidebar.collapsed .sidebar-brand span {
            display: none;
        }
        
        .sidebar-nav {
            padding: 1rem 0;
        }
        
        .nav-section {
            padding: 0.5rem 1.25rem;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: rgba(255,255,255,0.5);
            margin-top: 0.5rem;
        }
        
        .sidebar.collapsed .nav-section {
            display: none;
        }
        
        .sidebar-link {
            display: flex;
            align-items: center;
            padding: 0.75rem 1.25rem;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.2s;
            border-left: 3px solid transparent;
        }
        
        .sidebar-link:hover {
            background: rgba(255,255,255,0.1);
            color: white;
        }
        
        .sidebar-link.active {
            background: rgba(255,255,255,0.15);
            color: white;
            border-left-color: white;
        }
        
        .sidebar-link i {
            font-size: 1.25rem;
            margin-right: 0.75rem;
            width: 24px;
            text-align: center;
        }
        
        .sidebar.collapsed .sidebar-link span {
            display: none;
        }
        
        .sidebar.collapsed .sidebar-link {
            justify-content: center;
            padding: 0.75rem;
        }
        
        .sidebar.collapsed .sidebar-link i {
            margin-right: 0;
        }
        
        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            transition: margin-left 0.3s ease;
            min-height: 100vh;
            background: #f8f9fa;
        }
        
        .sidebar.collapsed ~ .main-content {
            margin-left: var(--sidebar-collapsed-width);
        }
        
        [data-bs-theme="dark"] .main-content {
            background: #1a1d21;
        }
        
        /* Top Header */
        .top-header {
            height: var(--header-height);
            background: white;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            align-items: center;
            padding: 0 1.5rem;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        [data-bs-theme="dark"] .top-header {
            background: #212529;
            border-bottom-color: #373b3e;
        }
        
        .toggle-sidebar {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: #6c757d;
            cursor: pointer;
            padding: 0.5rem;
            margin-right: 1rem;
        }
        
        .toggle-sidebar:hover {
            color: var(--primary-color);
        }
        
        .user-dropdown .dropdown-toggle {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .user-dropdown .dropdown-toggle::after {
            display: none;
        }
        
        .user-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: var(--primary-gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
        }
        
        /* Page Content */
        .page-content {
            padding: 1.5rem;
        }
        
        .page-header {
            margin-bottom: 1.5rem;
        }
        
        .page-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin: 0;
        }
        
        /* Cards */
        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }
        
        [data-bs-theme="dark"] .card {
            background: #212529;
        }
        
        .stat-card {
            border-left: 4px solid;
        }
        
        .stat-card.primary { border-left-color: var(--primary-color); }
        .stat-card.success { border-left-color: #28a745; }
        .stat-card.warning { border-left-color: #ffc107; }
        .stat-card.danger { border-left-color: #dc3545; }
        .stat-card.info { border-left-color: #17a2b8; }
        
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .stat-icon.primary { background: rgba(102, 126, 234, 0.15); color: var(--primary-color); }
        .stat-icon.success { background: rgba(40, 167, 69, 0.15); color: #28a745; }
        .stat-icon.warning { background: rgba(255, 193, 7, 0.15); color: #ffc107; }
        .stat-icon.danger { background: rgba(220, 53, 69, 0.15); color: #dc3545; }
        .stat-icon.info { background: rgba(23, 162, 184, 0.15); color: #17a2b8; }
        
        /* Responsive */
        @media (max-width: 991.98px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.show {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .sidebar-backdrop {
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0,0,0,0.5);
                z-index: 999;
                display: none;
            }
            
            .sidebar-backdrop.show {
                display: block;
            }
        }
        
        /* Utilities */
        .text-gradient {
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .badge-role {
            font-size: 0.7rem;
            padding: 0.35em 0.65em;
        }
    </style>
    
    <?php if (isset($extraStyles)): ?>
        <?= $extraStyles ?>
    <?php endif; ?>
</head>
<body>
    <!-- Sidebar Backdrop (mobile) -->
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
    
    <!-- Sidebar -->
    <nav class="sidebar" id="sidebar">
        <a href="<?= BASE_URL ?>/dashboard.php" class="sidebar-brand">
            <i class="bi bi-car-front"></i>
            <span><?= htmlspecialchars($_companyName) ?></span>
        </a>
        
        <div class="sidebar-nav">
            <div class="nav-section">Principal</div>
            
            <a href="<?= BASE_URL ?>/dashboard.php" class="sidebar-link <?= $currentPage === 'dashboard' ? 'active' : '' ?>">
                <i class="bi bi-speedometer2"></i>
                <span>Dashboard</span>
            </a>
            
            <?php if (hasPermission('vehicles_view')): ?>
            <a href="<?= BASE_URL ?>/vehicles.php" class="sidebar-link <?= $currentPage === 'vehicles' ? 'active' : '' ?>">
                <i class="bi bi-truck"></i>
                <span>Vehículos</span>
            </a>
            <?php endif; ?>
            
            <?php if (hasPermission('rentals')): ?>
            <div class="nav-section">Operaciones</div>
            
            <a href="<?= BASE_URL ?>/rentals.php" class="sidebar-link <?= $currentPage === 'rentals' ? 'active' : '' ?>">
                <i class="bi bi-key"></i>
                <span>Rentas</span>
            </a>
            <?php endif; ?>
            
            <?php if (hasPermission('maintenances_view')): ?>
            <a href="<?= BASE_URL ?>/maintenances.php" class="sidebar-link <?= $currentPage === 'maintenances' ? 'active' : '' ?>">
                <i class="bi bi-tools"></i>
                <span>Mantenimientos</span>
            </a>
            <?php endif; ?>
            
            <?php if (hasPermission('reports')): ?>
            <div class="nav-section">Reportes</div>
            
            <a href="<?= BASE_URL ?>/reports.php" class="sidebar-link <?= $currentPage === 'reports' ? 'active' : '' ?>">
                <i class="bi bi-graph-up"></i>
                <span>Reportes</span>
            </a>
            <?php endif; ?>
            
            <?php if (hasPermission('users')): ?>
            <div class="nav-section">Administración</div>
            
            <a href="<?= BASE_URL ?>/users.php" class="sidebar-link <?= $currentPage === 'users' ? 'active' : '' ?>">
                <i class="bi bi-people"></i>
                <span>Usuarios</span>
            </a>
            <?php endif; ?>
            
            <?php if (hasPermission('backups')): ?>
            <a href="<?= BASE_URL ?>/backups.php" class="sidebar-link <?= $currentPage === 'backups' ? 'active' : '' ?>">
                <i class="bi bi-cloud-download"></i>
                <span>Backups</span>
            </a>
            <?php endif; ?>
            
            <?php if (hasPermission('settings')): ?>
            <a href="<?= BASE_URL ?>/settings.php" class="sidebar-link <?= $currentPage === 'settings' ? 'active' : '' ?>">
                <i class="bi bi-gear"></i>
                <span>Configuración</span>
            </a>
            <?php endif; ?>
        </div>
    </nav>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Header -->
        <header class="top-header">
            <button type="button" class="toggle-sidebar" id="toggleSidebar">
                <i class="bi bi-list"></i>
            </button>
            
            <div class="ms-auto d-flex align-items-center gap-3">
                <!-- Theme Toggle -->
                <button type="button" class="btn btn-link text-secondary p-0" id="themeToggle" title="Cambiar tema">
                    <i class="bi bi-moon-fill fs-5" id="themeIcon"></i>
                </button>
                
                <!-- Notifications -->
                <div class="dropdown">
                    <button type="button" class="btn btn-link text-secondary p-0 position-relative" data-bs-toggle="dropdown">
                        <i class="bi bi-bell fs-5"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end" style="min-width: 300px;">
                        <h6 class="dropdown-header">Notificaciones</h6>
                        <div class="text-center py-3 text-muted">
                            <small>No hay notificaciones</small>
                        </div>
                    </div>
                </div>
                
                <!-- User Dropdown -->
                <div class="dropdown user-dropdown">
                    <button type="button" class="btn btn-link text-decoration-none text-dark p-0" data-bs-toggle="dropdown">
                        <div class="user-avatar">
                            <?= strtoupper(substr($currentUser['name'] ?? 'U', 0, 1)) ?>
                        </div>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <div class="px-3 py-2">
                            <div class="fw-semibold"><?= htmlspecialchars($currentUser['name'] ?? '') ?></div>
                            <small class="text-muted"><?= htmlspecialchars($currentUser['email'] ?? '') ?></small>
                            <div class="mt-1">
                                <span class="badge bg-<?= ROLES[$currentRole]['level'] >= 100 ? 'danger' : (ROLES[$currentRole]['level'] >= 50 ? 'warning' : 'secondary') ?> badge-role">
                                    <?= ROLES[$currentRole]['name'] ?? 'Usuario' ?>
                                </span>
                            </div>
                        </div>
                        <div class="dropdown-divider"></div>
                        <a href="<?= BASE_URL ?>/profile.php" class="dropdown-item">
                            <i class="bi bi-person me-2"></i>Mi Perfil
                        </a>
                        <div class="dropdown-divider"></div>
                        <a href="<?= BASE_URL ?>/logout.php" class="dropdown-item text-danger">
                            <i class="bi bi-box-arrow-right me-2"></i>Cerrar Sesión
                        </a>
                    </div>
                </div>
            </div>
        </header>
        
        <!-- Page Content -->
        <main class="page-content">
            <!-- Flash Messages -->
            <?php foreach ($flashMessages as $msg): ?>
                <div class="alert alert-<?= $msg['type'] === 'error' ? 'danger' : $msg['type'] ?> alert-dismissible fade show" role="alert">
                    <i class="bi bi-<?= $msg['type'] === 'success' ? 'check-circle' : ($msg['type'] === 'error' ? 'exclamation-circle' : 'info-circle') ?> me-2"></i>
                    <?= htmlspecialchars($msg['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endforeach; ?>
