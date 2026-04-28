<?php
/**
 * users.php - Gestión de Usuarios
 * 
 * Página para administrar los usuarios del sistema.
 * 
 * Jerarquía de Permisos:
 * - Owner: acceso total, puede crear Primary Admin, Admin, Editor
 * - Primary Admin: puede crear Admin y Editor en sus áreas
 * - Admin: puede crear solo Editor en sus áreas
 * - Editor: NO puede acceder a esta página
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación
Middleware::requireAuth();

// Verificar si puede acceder a gestión de usuarios según rol contextual
$isOwner = Middleware::isOwner();
$canManageUsers = Middleware::canManageUsers();
$canCreateUsers = Middleware::canCreateUsers();
$contextualRole = Middleware::getUserRoleInSelectedArea();
$allowedRolesToCreate = Middleware::getAllowedRolesToCreate();

// Editor NO puede acceder
if (!$canManageUsers) {
    setFlashMessage('error', 'No tienes permisos para gestionar usuarios');
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$pageTitle = 'Gestión de Usuarios';

// Obtener usuarios según permisos
$authManager = new AuthManager();
$areaManager = new AreaManager();

// Obtener el área seleccionada actualmente
$selectedAreaId = $_SESSION['selected_area_id'] ?? null;
$selectedArea = $selectedAreaId ? $areaManager->getById($selectedAreaId) : null;

// Obtener usuarios y áreas según permisos
if ($isOwner) {
    // Owner ve todos los usuarios
    $users = $authManager->getAllUsers(true);
    $areas = $areaManager->getAll();
    $areasForAssignment = $areas; // Puede asignar a cualquier área
} else {
    // Primary Admin o Admin: obtener solo el área actual
    $areas = $areaManager->getAll();
    
    // Solo puede asignar al área donde tiene permisos
    if ($selectedAreaId) {
        $currentArea = $areaManager->getById($selectedAreaId);
        $areasForAssignment = $currentArea ? [$currentArea] : [];
    } else {
        $areasForAssignment = [];
    }
    
    // Filtrar usuarios: solo los que pertenecen al área actual
    $allUsers = $authManager->getAllUsers(true);
    $users = [];
    $currentUserId = $_SESSION['user_id'] ?? null;
    
    foreach ($allUsers as $user) {
        // NO mostrar owners a nadie que no sea owner
        if ($user['role'] === 'owner') {
            continue;
        }
        
        // Si es Admin, no mostrar Primary Admins ni otros Admins
        if ($contextualRole === 'admin') {
            // Admin solo puede ver Editors y a sí mismo
            if ($selectedAreaId) {
                $area = $areaManager->getById($selectedAreaId);
                // Incluir a sí mismo siempre
                if ($user['id'] === $currentUserId) {
                    $users[] = $user;
                } elseif ($area && in_array($user['id'], $area['editors'] ?? [])) {
                    $users[] = $user;
                }
            }
        } else {
            // Primary Admin puede ver Admin, Editor de su área y a sí mismo
            if ($selectedAreaId) {
                $area = $areaManager->getById($selectedAreaId);
                // Incluir a sí mismo siempre
                if ($user['id'] === $currentUserId) {
                    $users[] = $user;
                } elseif ($area && (
                    in_array($user['id'], $area['admins'] ?? []) ||
                    in_array($user['id'], $area['editors'] ?? [])
                )) {
                    $users[] = $user;
                }
            }
        }
    }
}

// Crear mapa de áreas por usuario (incluir primary_admins)
$userAreasMap = [];
foreach ($areas as $area) {
    // Primary Admins
    foreach ($area['primary_admins'] ?? [] as $userId) {
        if (!isset($userAreasMap[$userId])) {
            $userAreasMap[$userId] = [];
        }
        $userAreasMap[$userId][] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'primary_admin', 'color' => $area['color']];
    }
    // Admins
    foreach ($area['admins'] ?? [] as $userId) {
        if (!isset($userAreasMap[$userId])) {
            $userAreasMap[$userId] = [];
        }
        $userAreasMap[$userId][] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'admin', 'color' => $area['color']];
    }
    // Editors
    foreach ($area['editors'] ?? [] as $userId) {
        if (!isset($userAreasMap[$userId])) {
            $userAreasMap[$userId] = [];
        }
        $userAreasMap[$userId][] = ['id' => $area['id'], 'name' => $area['name'], 'role' => 'editor', 'color' => $area['color']];
    }
}

// Crear arrays para JavaScript
$areasForJs = array_map(function($area) {
    return [
        'id' => $area['id'],
        'name' => $area['name'],
        'color' => $area['color']
    ];
}, $areas);

$areasForAssignmentJs = array_map(function($area) {
    return [
        'id' => $area['id'],
        'name' => $area['name'],
        'color' => $area['color']
    ];
}, $areasForAssignment);

require_once ROOT_PATH . '/views/layout/header.php';
?>

<div class="container-fluid">
    <!-- Encabezado -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">
                <i class="bi bi-people me-2"></i>Gestión de Usuarios
            </h1>
            <p class="text-muted mb-0">
                <?php if ($isOwner): ?>
                    Administra todos los usuarios y sus permisos en el sistema
                <?php else: ?>
                    Administra los usuarios de tus áreas asignadas
                <?php endif; ?>
            </p>
        </div>
        <?php if ($canCreateUsers): ?>
        <button type="button" class="btn btn-primary" onclick="openCreateModal()">
            <i class="bi bi-person-plus me-1"></i>Nuevo Usuario
        </button>
        <?php endif; ?>
    </div>
    
    <!-- Alertas -->
    <?php $flashMessages = getFlashMessages(); ?>
    <?php foreach ($flashMessages as $flashMessage): ?>
    <div class="alert alert-<?= $flashMessage['type'] === 'error' ? 'danger' : $flashMessage['type'] ?> alert-dismissible fade show">
        <i class="bi bi-<?= $flashMessage['type'] === 'success' ? 'check-circle' : 'exclamation-triangle' ?> me-2"></i>
        <?= htmlspecialchars($flashMessage['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endforeach; ?>
    
    <!-- Filtros -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body py-3">
            <div class="row g-3 align-items-center">
                <div class="col-md-4">
                    <div class="input-group">
                        <span class="input-group-text bg-transparent border-end-0">
                            <i class="bi bi-search"></i>
                        </span>
                        <input type="text" class="form-control border-start-0" id="searchInput" 
                               placeholder="Buscar por nombre, usuario o email...">
                    </div>
                </div>
                <div class="col-md-3">
                    <select class="form-select" id="filterRole">
                        <option value="">Todos los roles</option>
                        <?php if ($isOwner): ?>
                        <option value="owner">Super Admin</option>
                        <option value="primary_admin">Admin Principal</option>
                        <?php endif; ?>
                        <option value="admin">Administrador</option>
                        <option value="editor">Editor</option>
                        <option value="driver">Conductor</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <select class="form-select" id="filterStatus">
                        <option value="">Todos los estados</option>
                        <option value="active">Activos</option>
                        <option value="inactive">Inactivos</option>
                    </select>
                </div>
                <div class="col-md-2 text-end">
                    <span class="badge bg-secondary" id="userCount"><?= count($users) ?> usuarios</span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Tabla de Usuarios -->
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="usersTable">
                    <thead>
                        <tr>
                            <th data-bs-toggle="tooltip" title="Nombre completo, usuario y correo electrónico">Usuario</th>
                            <th data-bs-toggle="tooltip" title="Rol(es) contextual(es) del usuario en las áreas asignadas">Rol</th>
                            <th data-bs-toggle="tooltip" title="Áreas donde el usuario tiene permisos asignados">Áreas Asignadas</th>
                            <th data-bs-toggle="tooltip" title="Estado de la cuenta: Activo o Inactivo">Estado</th>
                            <th data-bs-toggle="tooltip" title="Fecha y hora del último inicio de sesión">Último Acceso</th>
                            <th class="text-end" data-bs-toggle="tooltip" title="Ver perfil, editar, cambiar contraseña o desactivar">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                        <tr class="user-row" 
                            data-username="<?= strtolower($user['username']) ?>"
                            data-fullname="<?= strtolower($user['full_name'] ?? '') ?>"
                            data-email="<?= strtolower($user['email']) ?>"
                            data-role="<?= $user['role'] ?>"
                            data-active="<?= ($user['active'] ?? true) ? 'active' : 'inactive' ?>">
                            <td>
                                <div class="d-flex align-items-center">
                                    <!-- Avatar -->
                                    <?php if (!empty($user['profile_image']) && file_exists(ROOT_PATH . '/' . $user['profile_image'])): ?>
                                        <img src="<?= BASE_URL ?>/<?= htmlspecialchars($user['profile_image']) ?>?t=<?= time() ?>" 
                                             alt="<?= htmlspecialchars($user['full_name'] ?? $user['username']) ?>" 
                                             class="rounded-circle me-3"
                                             width="45" height="45"
                                             style="object-fit: cover;">
                                    <?php else: ?>
                                        <div class="avatar-initial rounded-circle me-3 d-flex align-items-center justify-content-center"
                                             style="width: 45px; height: 45px; background: linear-gradient(135deg, #667eea, #764ba2); color: white; font-weight: bold; font-size: 1.1rem;">
                                            <?= strtoupper(substr($user['username'], 0, 1)) ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div>
                                        <div class="fw-semibold">
                                            <?= htmlspecialchars($user['full_name'] ?? $user['username']) ?>
                                            <?php if ($user['id'] === $_SESSION['user_id']): ?>
                                                <span class="badge bg-info ms-1" style="font-size: 0.65rem;">Tú</span>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-muted">@<?= htmlspecialchars($user['username']) ?></small>
                                        <br>
                                        <small class="text-muted">
                                            <i class="bi bi-envelope me-1"></i><?= htmlspecialchars($user['email']) ?>
                                        </small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php
                                // Determinar qué rol(es) mostrar según el contexto
                                $userAreasList = $userAreasMap[$user['id']] ?? [];
                                
                                $roleBadges = [
                                    'owner' => ['bg' => 'danger', 'icon' => 'shield-fill', 'text' => 'Owner', 'desc' => 'Acceso total al sistema'],
                                    'primary_admin' => ['bg' => 'purple', 'icon' => 'shield-lock-fill', 'text' => 'Admin Ppal', 'desc' => 'Administrador principal de área'],
                                    'admin' => ['bg' => 'success', 'icon' => 'shield-check', 'text' => 'Admin', 'desc' => 'Administrador de área'],
                                    'editor' => ['bg' => 'info', 'icon' => 'pencil-square', 'text' => 'Editor', 'desc' => 'Editor de contenido'],
                                    'driver' => ['bg' => 'warning', 'icon' => 'truck', 'text' => 'Conductor', 'desc' => 'Conductor de vehículos']
                                ];
                                
                                if ($user['role'] === 'owner'):
                                    // Usuario Owner: mostrar badge Owner con popover
                                    $badge = $roleBadges['owner'];
                                    $ownerPopoverContent = '<div class="info-row"><span class="info-icon"><i class="bi bi-shield-fill-check text-warning"></i></span><span>Máximo nivel de acceso</span></div>';
                                    $ownerPopoverContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-globe"></i></span><span>Control total del sistema</span></div>';
                                    $ownerPopoverContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-building"></i></span><span>Acceso a todas las áreas</span></div>';
                                ?>
                                    <span class="badge text-bg-<?= $badge['bg'] ?>" 
                                          data-bs-toggle="popover" 
                                          data-bs-trigger="hover focus"
                                          data-bs-placement="top" 
                                          data-bs-html="true"
                                          data-bs-custom-class="user-popover"
                                          data-bs-title="<i class='bi bi-<?= $badge['icon'] ?> me-1'></i><?= $badge['desc'] ?>"
                                          data-bs-content="<?= htmlspecialchars($ownerPopoverContent) ?>">
                                        <i class="bi bi-<?= $badge['icon'] ?> me-1"></i><?= $badge['text'] ?>
                                    </span>
                                <?php elseif ($isOwner):
                                    // Vista de Owner: mostrar TODOS los roles contextuales del usuario
                                    if (empty($userAreasList)):
                                ?>
                                    <span class="text-body-secondary small" 
                                          data-bs-toggle="popover" 
                                          data-bs-trigger="hover focus"
                                          data-bs-placement="top"
                                          data-bs-html="true"
                                          data-bs-custom-class="user-popover"
                                          data-bs-title="<i class='bi bi-exclamation-triangle me-1'></i>Sin asignaciones"
                                          data-bs-content="<div class='info-row'><span class='info-icon'><i class='bi bi-info-circle text-info'></i></span><span>Este usuario no tiene roles asignados en ningún área del sistema.</span></div>">
                                        <i class="bi bi-exclamation-circle me-1"></i>Sin roles
                                    </span>
                                <?php else:
                                    // Obtener roles únicos del usuario en todas sus áreas
                                    $uniqueRoles = [];
                                    foreach ($userAreasList as $areaInfo) {
                                        $role = $areaInfo['role'];
                                        if (!isset($uniqueRoles[$role])) {
                                            $uniqueRoles[$role] = [];
                                        }
                                        $uniqueRoles[$role][] = $areaInfo['name'];
                                    }
                                    // Ordenar por jerarquía: primary_admin > admin > editor
                                    $roleOrder = ['primary_admin' => 1, 'admin' => 2, 'editor' => 3];
                                    uksort($uniqueRoles, fn($a, $b) => ($roleOrder[$a] ?? 99) - ($roleOrder[$b] ?? 99));
                                ?>
                                    <div class="d-flex flex-wrap gap-1">
                                        <?php foreach ($uniqueRoles as $role => $areaNames): 
                                            $badge = $roleBadges[$role] ?? ['bg' => 'secondary', 'icon' => 'person', 'text' => ucfirst($role), 'desc' => 'Rol de usuario'];
                                            $count = count($areaNames);
                                            // Construir contenido del popover con lista de áreas
                                            $rolePopoverContent = '';
                                            foreach ($areaNames as $areaName) {
                                                $rolePopoverContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-building"></i></span><span>' . htmlspecialchars($areaName) . '</span></div>';
                                            }
                                        ?>
                                            <span class="badge text-bg-<?= $badge['bg'] ?>" 
                                                  <?= $badge['bg'] === 'purple' ? 'style="background-color: #6f42c1 !important;"' : '' ?>
                                                  data-bs-toggle="popover" 
                                                  data-bs-trigger="hover focus"
                                                  data-bs-placement="top" 
                                                  data-bs-html="true"
                                                  data-bs-custom-class="user-popover"
                                                  data-bs-title="<i class='bi bi-<?= $badge['icon'] ?> me-1'></i><?= $badge['desc'] ?>"
                                                  data-bs-content="<?= htmlspecialchars($rolePopoverContent) ?>">
                                                <i class="bi bi-<?= $badge['icon'] ?> me-1"></i><?= $badge['text'] ?>
                                                <?php if ($count > 1): ?><small class="opacity-75">(<?= $count ?>)</small><?php endif; ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <?php else:
                                    // Vista de PA/Admin: mostrar rol contextual en el área actual
                                    $displayRole = 'editor'; // Por defecto
                                    if ($selectedAreaId) {
                                        $userRoleInArea = Middleware::getUserRoleInArea($selectedAreaId, $user['id']);
                                        if ($userRoleInArea) {
                                            $displayRole = $userRoleInArea;
                                        }
                                    }
                                    $badge = $roleBadges[$displayRole] ?? ['bg' => 'secondary', 'icon' => 'person', 'text' => ucfirst($displayRole), 'desc' => 'Rol de usuario'];
                                    // Contenido del popover para rol contextual
                                    $contextRoleContent = '<div class="info-row"><span class="info-icon"><i class="bi bi-building"></i></span><span>Área actual seleccionada</span></div>';
                                    $contextRoleContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-person-check"></i></span><span>Permisos de ' . strtolower($badge['text']) . '</span></div>';
                                ?>
                                    <span class="badge text-bg-<?= $badge['bg'] ?>" 
                                          <?= $badge['bg'] === 'purple' ? 'style="background-color: #6f42c1 !important;"' : '' ?>
                                          data-bs-toggle="popover" 
                                          data-bs-trigger="hover focus"
                                          data-bs-placement="top" 
                                          data-bs-html="true"
                                          data-bs-custom-class="user-popover"
                                          data-bs-title="<i class='bi bi-<?= $badge['icon'] ?> me-1'></i><?= $badge['desc'] ?>"
                                          data-bs-content="<?= htmlspecialchars($contextRoleContent) ?>">
                                        <i class="bi bi-<?= $badge['icon'] ?> me-1"></i><?= $badge['text'] ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php 
                                // Para Owner: mostrar todas las áreas del usuario con sus roles
                                // Para PA/Admin: mostrar solo el área actual seleccionada
                                $roleAbrev = ['primary_admin' => 'Admin Ppal', 'admin' => 'Admin', 'editor' => 'Editor'];
                                
                                if ($isOwner): 
                                    // Comportamiento para Owner: todas las áreas con roles contextuales
                                    if (empty($userAreasList) && $user['role'] !== 'owner'): 
                                        $noAreasContent = '<div class="info-row"><span class="info-icon"><i class="bi bi-info-circle text-info"></i></span><span>Este usuario no tiene acceso a ninguna área organizacional.</span></div>';
                                        $noAreasContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-plus-circle"></i></span><span>Asigna un área desde "Editar usuario".</span></div>';
                                ?>
                                    <span class="text-body-secondary small" 
                                          data-bs-toggle="popover" 
                                          data-bs-trigger="hover focus"
                                          data-bs-placement="top"
                                          data-bs-html="true"
                                          data-bs-custom-class="user-popover"
                                          data-bs-title="<i class='bi bi-exclamation-triangle me-1'></i>Sin áreas asignadas"
                                          data-bs-content="<?= htmlspecialchars($noAreasContent) ?>">
                                        <i class="bi bi-exclamation-triangle me-1"></i>Sin áreas
                                    </span>
                                <?php elseif ($user['role'] === 'owner'): 
                                    $globalAccessContent = '<div class="info-row"><span class="info-icon"><i class="bi bi-building text-primary"></i></span><span>Acceso a todas las áreas</span></div>';
                                    $globalAccessContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-car-front"></i></span><span>Todos los vehículos</span></div>';
                                    $globalAccessContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-people"></i></span><span>Gestión de todos los usuarios</span></div>';
                                ?>
                                    <span class="badge text-bg-dark" 
                                          data-bs-toggle="popover" 
                                          data-bs-trigger="hover focus"
                                          data-bs-placement="top"
                                          data-bs-html="true"
                                          data-bs-custom-class="user-popover"
                                          data-bs-title="<i class='bi bi-globe me-1'></i>Acceso Global"
                                          data-bs-content="<?= htmlspecialchars($globalAccessContent) ?>">
                                        <i class="bi bi-globe me-1"></i>Acceso global
                                    </span>
                                <?php else: 
                                    // Generar lista completa para popover
                                    $totalAreas = count($userAreasList);
                                ?>
                                    <div class="d-flex flex-wrap gap-1">
                                        <?php foreach (array_slice($userAreasList, 0, 2) as $area): 
                                            $roleFullName = $roleAbrev[$area['role']] ?? $area['role'];
                                            $areaPopoverContent = '<div class="info-row"><span class="info-icon"><i class="bi bi-person-badge"></i></span><span>Rol: <strong>' . $roleFullName . '</strong></span></div>';
                                        ?>
                                            <span class="badge" 
                                                  style="background-color: <?= htmlspecialchars($area['color']) ?>;cursor:pointer;"
                                                  data-bs-toggle="popover"
                                                  data-bs-trigger="hover focus"
                                                  data-bs-placement="top"
                                                  data-bs-html="true"
                                                  data-bs-custom-class="user-popover"
                                                  data-bs-title="<i class='bi bi-building me-1'></i><?= htmlspecialchars($area['name']) ?>"
                                                  data-bs-content="<?= htmlspecialchars($areaPopoverContent) ?>">
                                                <i class="bi bi-building me-1"></i><?= htmlspecialchars($area['name']) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if ($totalAreas > 2): 
                                            // Construir contenido del popover para áreas adicionales
                                            $moreAreasContent = '';
                                            foreach (array_slice($userAreasList, 2) as $extraArea) {
                                                $extraRoleName = $roleAbrev[$extraArea['role']] ?? $extraArea['role'];
                                                $moreAreasContent .= '<div class="info-row"><span class="info-icon" style="color:' . htmlspecialchars($extraArea['color']) . ';"><i class="bi bi-circle-fill"></i></span><span>' . htmlspecialchars($extraArea['name']) . ' <small class="text-body-secondary">(' . $extraRoleName . ')</small></span></div>';
                                            }
                                        ?>
                                            <span class="badge bg-body-secondary text-body border" 
                                                  style="cursor:pointer;"
                                                  data-bs-toggle="popover"
                                                  data-bs-trigger="hover focus"
                                                  data-bs-placement="top"
                                                  data-bs-html="true"
                                                  data-bs-custom-class="user-popover"
                                                  data-bs-title="<i class='bi bi-list me-1'></i>Áreas adicionales"
                                                  data-bs-content="<?= htmlspecialchars($moreAreasContent) ?>">
                                                <i class="bi bi-plus-lg me-1"></i><?= $totalAreas - 2 ?> más
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php else: 
                                    // Comportamiento para PA/Admin: solo área actual
                                    $currentAreaName = '';
                                    $currentAreaColor = '';
                                    $vehicleCount = 0;
                                    foreach ($areas as $area) {
                                        if ($area['id'] === $selectedAreaId) {
                                            $currentAreaName = $area['name'];
                                            $currentAreaColor = $area['color'];
                                            $vehicleCount = count($area['vehicles'] ?? []);
                                            break;
                                        }
                                    }
                                    $currentAreaPopoverContent = '<div class="info-row"><span class="info-icon"><i class="bi bi-car-front"></i></span><span>' . $vehicleCount . ' vehículo(s) asignados</span></div>';
                                    $currentAreaPopoverContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-check2-circle text-success"></i></span><span>Área actualmente seleccionada</span></div>';
                                ?>
                                    <span class="badge" 
                                          style="background-color: <?= htmlspecialchars($currentAreaColor) ?>;cursor:pointer;"
                                          data-bs-toggle="popover"
                                          data-bs-trigger="hover focus"
                                          data-bs-placement="top"
                                          data-bs-html="true"
                                          data-bs-custom-class="user-popover"
                                          data-bs-title="<i class='bi bi-building me-1'></i><?= htmlspecialchars($currentAreaName) ?>"
                                          data-bs-content="<?= htmlspecialchars($currentAreaPopoverContent) ?>">
                                        <i class="bi bi-building me-1"></i><?= htmlspecialchars($currentAreaName) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php 
                                $isActive = $user['active'] ?? true;
                                $createdAt = isset($user['created_at']) ? date('d/m/Y', strtotime($user['created_at'])) : 'N/A';
                                $lastLogin = !empty($user['last_login']) ? date('d/m/Y H:i', strtotime($user['last_login'])) : 'Nunca';
                                
                                if ($isActive): 
                                    $activePopoverContent = '<div class="info-row"><span class="info-icon"><i class="bi bi-calendar-check text-success"></i></span><span>Creado: <strong>' . $createdAt . '</strong></span></div>';
                                    $activePopoverContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-door-open"></i></span><span>Puede acceder al sistema</span></div>';
                                    $activePopoverContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-shield-check"></i></span><span>Permisos habilitados</span></div>';
                                ?>
                                    <span class="badge bg-success-subtle text-success" 
                                          style="cursor:pointer;"
                                          data-bs-toggle="popover"
                                          data-bs-trigger="hover focus"
                                          data-bs-placement="top"
                                          data-bs-html="true"
                                          data-bs-custom-class="user-popover"
                                          data-bs-title="<i class='bi bi-check-circle-fill me-1'></i>Cuenta Activa"
                                          data-bs-content="<?= htmlspecialchars($activePopoverContent) ?>">
                                        <i class="bi bi-check-circle me-1"></i>Activo
                                    </span>
                                <?php else: 
                                    $inactivePopoverContent = '<div class="info-row"><span class="info-icon"><i class="bi bi-calendar-x text-danger"></i></span><span>Creado: <strong>' . $createdAt . '</strong></span></div>';
                                    $inactivePopoverContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-door-closed"></i></span><span>Acceso bloqueado</span></div>';
                                    $inactivePopoverContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-arrow-counterclockwise"></i></span><span>Puede ser reactivado</span></div>';
                                ?>
                                    <span class="badge bg-danger-subtle text-danger"
                                          style="cursor:pointer;"
                                          data-bs-toggle="popover"
                                          data-bs-trigger="hover focus"
                                          data-bs-placement="top"
                                          data-bs-html="true"
                                          data-bs-custom-class="user-popover"
                                          data-bs-title="<i class='bi bi-x-circle-fill me-1'></i>Cuenta Inactiva"
                                          data-bs-content="<?= htmlspecialchars($inactivePopoverContent) ?>">
                                        <i class="bi bi-x-circle me-1"></i>Inactivo
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($user['last_login'])): 
                                    $lastLoginDate = new DateTime($user['last_login']);
                                    $now = new DateTime();
                                    $diff = $now->diff($lastLoginDate);
                                    
                                    // Calcular texto relativo
                                    if ($diff->days == 0) {
                                        $relativeTime = 'Hoy';
                                        $badgeClass = 'text-bg-success';
                                        $activityLevel = 'Muy activo';
                                        $activityIcon = 'bi-lightning-charge-fill text-success';
                                    } elseif ($diff->days == 1) {
                                        $relativeTime = 'Ayer';
                                        $badgeClass = 'text-bg-success';
                                        $activityLevel = 'Muy activo';
                                        $activityIcon = 'bi-lightning-charge text-success';
                                    } elseif ($diff->days < 7) {
                                        $relativeTime = 'Hace ' . $diff->days . ' días';
                                        $badgeClass = 'text-bg-info';
                                        $activityLevel = 'Activo recientemente';
                                        $activityIcon = 'bi-activity text-info';
                                    } elseif ($diff->days < 30) {
                                        $weeks = floor($diff->days / 7);
                                        $relativeTime = 'Hace ' . $weeks . ' sem.';
                                        $badgeClass = 'text-bg-warning';
                                        $activityLevel = 'Actividad moderada';
                                        $activityIcon = 'bi-clock text-warning';
                                    } else {
                                        $months = floor($diff->days / 30);
                                        $relativeTime = 'Hace ' . $months . ' mes' . ($months > 1 ? 'es' : '');
                                        $badgeClass = 'text-bg-secondary';
                                        $activityLevel = 'Poco activo';
                                        $activityIcon = 'bi-clock-history text-secondary';
                                    }
                                    
                                    $lastAccessContent = '<div class="info-row"><span class="info-icon"><i class="bi bi-calendar-event"></i></span><span>' . date('d/m/Y', strtotime($user['last_login'])) . '</span></div>';
                                    $lastAccessContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-clock"></i></span><span>' . date('H:i', strtotime($user['last_login'])) . ' hrs</span></div>';
                                    $lastAccessContent .= '<div class="info-row"><span class="info-icon"><i class="' . $activityIcon . '"></i></span><span>' . $activityLevel . '</span></div>';
                                ?>
                                    <span class="badge <?= $badgeClass ?>"
                                          style="cursor:pointer;"
                                          data-bs-toggle="popover"
                                          data-bs-trigger="hover focus"
                                          data-bs-placement="top"
                                          data-bs-html="true"
                                          data-bs-custom-class="user-popover"
                                          data-bs-title="<i class='bi bi-box-arrow-in-right me-1'></i>Último acceso"
                                          data-bs-content="<?= htmlspecialchars($lastAccessContent) ?>">
                                        <i class="bi bi-clock-history me-1"></i><?= $relativeTime ?>
                                    </span>
                                <?php else: 
                                    $neverAccessContent = '<div class="info-row"><span class="info-icon"><i class="bi bi-info-circle text-info"></i></span><span>Este usuario aún no ha iniciado sesión en el sistema.</span></div>';
                                    $neverAccessContent .= '<div class="info-row"><span class="info-icon"><i class="bi bi-envelope"></i></span><span>Verifica que tenga sus credenciales.</span></div>';
                                ?>
                                    <span class="badge bg-body-secondary text-body-secondary border"
                                          style="cursor:pointer;"
                                          data-bs-toggle="popover"
                                          data-bs-trigger="hover focus"
                                          data-bs-placement="top"
                                          data-bs-html="true"
                                          data-bs-custom-class="user-popover"
                                          data-bs-title="<i class='bi bi-dash-circle me-1'></i>Sin actividad"
                                          data-bs-content="<?= htmlspecialchars($neverAccessContent) ?>">
                                        <i class="bi bi-dash-circle me-1"></i>Nunca
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="btn-group">
                                    <button type="button" class="btn btn-sm btn-outline-info" 
                                            onclick="viewUser('<?= $user['id'] ?>')" data-bs-toggle="tooltip" data-bs-placement="top" title="Ver detalles">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" 
                                            onclick="openEditModal('<?= $user['id'] ?>')" data-bs-toggle="tooltip" data-bs-placement="top" title="Editar">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <?php if ($user['role'] !== 'owner'): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" 
                                                onclick="openPasswordModal('<?= $user['id'] ?>', '<?= htmlspecialchars(addslashes($user['username'])) ?>')" 
                                                data-bs-toggle="tooltip" data-bs-placement="top" title="Cambiar contraseña">
                                            <i class="bi bi-key"></i>
                                        </button>
                                        <?php if ($user['active'] ?? true): ?>
                                            <button type="button" class="btn btn-sm btn-outline-danger" 
                                                    onclick="confirmDeactivate('<?= $user['id'] ?>', '<?= htmlspecialchars(addslashes($user['full_name'] ?? $user['username'])) ?>')" 
                                                    data-bs-toggle="tooltip" data-bs-placement="top" title="Desactivar">
                                                <i class="bi bi-person-x"></i>
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-outline-success" 
                                                    onclick="activateUser('<?= $user['id'] ?>')" 
                                                    data-bs-toggle="tooltip" data-bs-placement="top" title="Reactivar">
                                                <i class="bi bi-person-check"></i>
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if (empty($users)): ?>
            <div class="text-center py-5">
                <i class="bi bi-people fs-1 text-muted mb-3 d-block"></i>
                <h5 class="text-muted">No hay usuarios registrados</h5>
                <p class="text-muted mb-3">Crea el primer usuario para comenzar</p>
                <button type="button" class="btn btn-primary" onclick="openCreateModal()">
                    <i class="bi bi-person-plus me-1"></i>Crear Primer Usuario
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal de Crear/Editar Usuario -->
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="userModalTitle">
                    <i class="bi bi-person-plus me-2"></i>Nuevo Usuario
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="userForm" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="id" id="userId">
                <input type="hidden" name="action" id="userAction" value="create">
                
                <div class="modal-body">
                    <div class="row">
                        <!-- Columna izquierda: Imagen de perfil -->
                        <div class="col-md-4 text-center mb-4 mb-md-0">
                            <label class="form-label fw-bold">Imagen de Perfil</label>
                            <div class="profile-image-upload">
                                <div class="profile-preview-container mb-3">
                                    <div id="profilePreview" class="profile-preview mx-auto">
                                        <i class="bi bi-person-fill"></i>
                                    </div>
                                </div>
                                <input type="file" class="d-none" id="profileImage" name="profile_image" 
                                       accept="image/jpeg,image/png,image/gif,image/webp">
                                <div class="d-flex justify-content-center gap-2">
                                    <button type="button" class="btn btn-outline-primary btn-sm" 
                                            onclick="document.getElementById('profileImage').click()">
                                        <i class="bi bi-camera me-1"></i>Seleccionar
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm d-none" 
                                            id="removeImageBtn" onclick="removeProfileImage()">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                                <small class="text-muted d-block mt-2">JPG, PNG, GIF o WebP. Máx 2MB</small>
                            </div>
                        </div>
                        
                        <!-- Columna derecha: Datos del usuario -->
                        <div class="col-md-8">
                            <!-- Nombre completo -->
                            <div class="mb-3">
                                <label for="fullName" class="form-label">Nombre Completo</label>
                                <input type="text" class="form-control" id="fullName" name="full_name" 
                                       placeholder="Ej: Juan Pérez García" maxlength="100">
                            </div>
                            
                            <!-- Username y Email -->
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="username" class="form-label">
                                        Nombre de Usuario <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text">@</span>
                                        <input type="text" class="form-control" id="username" name="username" 
                                               required minlength="3" maxlength="30"
                                               pattern="[a-zA-Z0-9_]+"
                                               placeholder="usuario123">
                                    </div>
                                    <small class="text-muted">Solo letras, números y guiones bajos</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="email" class="form-label">
                                        Email <span class="text-danger">*</span>
                                    </label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           required placeholder="usuario@ejemplo.com">
                                </div>
                            </div>
                            
                            <!-- Contraseña (solo al crear) -->
                            <div class="row" id="passwordFields">
                                <div class="col-md-6 mb-3">
                                    <label for="password" class="form-label">
                                        Contraseña <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="password" name="password" 
                                               minlength="6" placeholder="Mínimo 6 caracteres">
                                        <button class="btn btn-outline-secondary" type="button" 
                                                onclick="togglePassword('password')">
                                            <i class="bi bi-eye" id="passwordIcon"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="confirmPassword" class="form-label">
                                        Confirmar Contraseña <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="confirmPassword" name="confirm_password" 
                                               minlength="6" placeholder="Repetir contraseña">
                                        <button class="btn btn-outline-secondary" type="button" 
                                                onclick="togglePassword('confirmPassword')">
                                            <i class="bi bi-eye" id="confirmPasswordIcon"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Cambio de contraseña en edición (solo Owner) -->
                            <div class="row d-none" id="editPasswordFields">
                                <div class="col-12 mb-2">
                                    <div class="alert alert-warning small mb-0">
                                        <i class="bi bi-shield-lock me-1"></i>
                                        Soporte Owner: deja ambos campos vacíos si no deseas cambiar la contraseña.
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="resetPassword" class="form-label">
                                        Nueva Contraseña
                                    </label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="resetPassword"
                                               minlength="6" placeholder="Mínimo 6 caracteres">
                                        <button class="btn btn-outline-secondary" type="button"
                                                onclick="togglePassword('resetPassword')">
                                            <i class="bi bi-eye" id="resetPasswordIcon"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="resetConfirmPassword" class="form-label">
                                        Confirmar Nueva Contraseña
                                    </label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="resetConfirmPassword"
                                               minlength="6" placeholder="Repetir contraseña">
                                        <button class="btn btn-outline-secondary" type="button"
                                                onclick="togglePassword('resetConfirmPassword')">
                                            <i class="bi bi-eye" id="resetConfirmPasswordIcon"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Rol y Teléfono -->
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="role" class="form-label">
                                        Rol Base <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="role" name="role" required>
                                        <option value="none">Ninguno (Solo acceso por área)</option>
                                        <option value="driver">Conductor</option>
                                        <?php if ($isOwner): ?>
                                        <option value="owner">Owner (Propietario)</option>
                                        <?php endif; ?>
                                    </select>
                                    <small class="text-muted">
                                        <i class="bi bi-info-circle me-1"></i>
                                        El rol base es global. Los permisos por área se configuran abajo.
                                    </small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="phone" class="form-label">Teléfono</label>
                                    <input type="tel" class="form-control" id="phone" name="phone" 
                                           placeholder="+52 555 123 4567">
                                </div>
                            </div>
                            
                            <!-- Estado (solo en edición) -->
                            <div class="mb-3 d-none" id="userActiveContainer">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="userActive" name="active" checked>
                                    <label class="form-check-label" for="userActive">Usuario activo</label>
                                </div>
                            </div>
                            
                            <!-- Información de roles -->
                            <div class="alert alert-info small mb-0">
                                <i class="bi bi-info-circle me-1"></i>
                                <strong>Roles Base:</strong><br>
                                • <strong>Ninguno:</strong> El usuario solo tiene permisos según las áreas asignadas abajo.<br>
                                • <strong>Conductor:</strong> Puede registrar salidas/entradas del vehículo asignado vía QR.<br>
                                <?php if ($isOwner): ?>
                                • <strong>Owner:</strong> Acceso total al sistema (¡usar con precaución!).<br>
                                <?php endif; ?>
                                <hr class="my-2">
                                <strong>Roles por Área:</strong> Admin Principal, Admin y Editor se asignan en cada área específica.
                            </div>
                        </div>
                    </div>
                    
                    <!-- Separador -->
                    <hr class="my-4">
                    
                    <!-- Sección de Asignación de Áreas -->
                    <div class="area-assignment-section" id="areaAssignmentSection">
                        <h6 class="mb-3">
                            <i class="bi bi-building me-2"></i>Asignación de Áreas
                            <span class="badge bg-secondary ms-2" id="assignedAreasCount">0</span>
                        </h6>
                        <p class="text-muted small mb-3">
                            Selecciona las áreas donde el usuario tendrá acceso y define su rol en cada una.
                        </p>
                        
                        <div class="row g-2" id="areaAssignmentList">
                            <?php foreach ($areasForAssignment as $area): ?>
                            <div class="col-md-6">
                                <div class="card border area-assignment-card" data-area-id="<?= htmlspecialchars($area['id']) ?>">
                                    <div class="card-body p-2">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <div class="d-flex align-items-center">
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input area-checkbox" type="checkbox" 
                                                           id="area_<?= htmlspecialchars($area['id']) ?>"
                                                           data-area-id="<?= htmlspecialchars($area['id']) ?>"
                                                           onchange="toggleAreaAssignment('<?= htmlspecialchars($area['id']) ?>')">
                                                </div>
                                                <span class="ms-2 d-flex align-items-center">
                                                    <span class="badge me-2" style="background-color: <?= htmlspecialchars($area['color']) ?>; width: 12px; height: 12px;"></span>
                                                    <label class="form-check-label mb-0" for="area_<?= htmlspecialchars($area['id']) ?>">
                                                        <?= htmlspecialchars($area['name']) ?>
                                                    </label>
                                                </span>
                                            </div>
                                            <select class="form-select form-select-sm area-role-select" 
                                                    id="role_<?= htmlspecialchars($area['id']) ?>"
                                                    data-area-id="<?= htmlspecialchars($area['id']) ?>"
                                                    style="width: auto; min-width: 130px;" disabled>
                                                <?php 
                                                // Mostrar solo los roles contextuales (por área)
                                                $contextualRoles = [];
                                                if ($isOwner) {
                                                    $contextualRoles = ['primary_admin', 'admin', 'editor'];
                                                } elseif ($contextualRole === 'primary_admin') {
                                                    $contextualRoles = ['admin', 'editor'];
                                                } elseif ($contextualRole === 'admin') {
                                                    $contextualRoles = ['editor'];
                                                }
                                                
                                                $roleLabels = [
                                                    'primary_admin' => 'Admin Principal',
                                                    'admin' => 'Admin',
                                                    'editor' => 'Editor'
                                                ];
                                                
                                                foreach ($contextualRoles as $roleValue): 
                                                ?>
                                                <option value="<?= $roleValue ?>"><?= $roleLabels[$roleValue] ?? $roleValue ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="mt-3 small text-muted">
                            <i class="bi bi-lightbulb me-1"></i>
                            <strong>Nota:</strong> Los usuarios sin áreas asignadas no podrán acceder al sistema.
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="saveUserBtn">
                        <i class="bi bi-check-lg me-1"></i>Guardar Usuario
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal de Selección de Usuario para Asignación -->
<div class="modal fade" id="assignUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-person-plus me-2"></i>Agregar Usuario al Área
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <!-- Buscador -->
                <div class="mb-3">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control" id="assignUserSearch" 
                               placeholder="Buscar por nombre, username o email..." 
                               oninput="filterAvailableUsers()">
                    </div>
                </div>
                
                <!-- Spinner de carga -->
                <div id="assignUserLoading" class="text-center py-4 d-none">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Cargando...</span>
                    </div>
                    <p class="mt-2 text-muted">Cargando usuarios disponibles...</p>
                </div>
                
                <!-- Mensaje de vacío -->
                <div id="assignUserEmpty" class="text-center py-4 d-none">
                    <i class="bi bi-people text-muted" style="font-size: 3rem;"></i>
                    <p class="mt-2 text-muted mb-0">No hay usuarios disponibles para asignar</p>
                    <small class="text-muted">Todos los usuarios ya están asignados a esta área</small>
                </div>
                
                <!-- Lista de usuarios disponibles -->
                <div id="availableUsersList" class="list-group">
                    <!-- Se llena dinámicamente -->
                </div>
                
                <!-- Separador -->
                <hr class="my-4">
                
                <!-- Opción de crear nuevo -->
                <div class="text-center">
                    <p class="text-muted mb-2">¿No encuentras al usuario?</p>
                    <button type="button" class="btn btn-outline-primary" onclick="openNewUserFromAssign()">
                        <i class="bi bi-person-plus me-1"></i>Crear Usuario Nuevo
                    </button>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Asignación de Rol a Usuario Existente -->
<div class="modal fade" id="assignRoleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-person-gear me-2"></i>Asignar Rol en el Área
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <!-- Info del usuario seleccionado -->
                <div class="d-flex align-items-center mb-4 p-3 bg-light rounded">
                    <div id="assignRoleUserImage" class="rounded-circle bg-secondary d-flex align-items-center justify-content-center me-3" 
                         style="width: 60px; height: 60px; overflow: hidden;">
                        <i class="bi bi-person-fill text-white" style="font-size: 1.5rem;"></i>
                    </div>
                    <div>
                        <h6 class="mb-0" id="assignRoleUserName">Nombre del Usuario</h6>
                        <small class="text-muted" id="assignRoleUserEmail">email@ejemplo.com</small>
                        <div>
                            <span class="badge bg-secondary" id="assignRoleUserCurrentRole">Rol actual</span>
                        </div>
                    </div>
                </div>
                
                <!-- Info del área -->
                <div class="mb-3">
                    <label class="form-label fw-bold">Área a asignar:</label>
                    <div class="d-flex align-items-center">
                        <span class="badge me-2" id="assignRoleAreaColor" style="width: 16px; height: 16px;"></span>
                        <span id="assignRoleAreaName">Nombre del Área</span>
                    </div>
                </div>
                
                <!-- Selector de rol -->
                <div class="mb-3">
                    <label for="assignRoleSelect" class="form-label fw-bold">
                        Rol en esta área <span class="text-danger">*</span>
                    </label>
                    <select class="form-select" id="assignRoleSelect" required>
                        <!-- Se llena dinámicamente según allowedRoles -->
                    </select>
                    <small class="text-muted">El rol determina los permisos del usuario en esta área</small>
                </div>
                
                <!-- Info adicional -->
                <div class="alert alert-info small">
                    <i class="bi bi-info-circle me-1"></i>
                    El usuario mantendrá sus otras asignaciones de áreas sin cambios.
                </div>
                
                <input type="hidden" id="assignRoleUserId">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="backToUserSelection()">
                    <i class="bi bi-arrow-left me-1"></i>Volver
                </button>
                <button type="button" class="btn btn-primary" onclick="confirmAssignUser()">
                    <i class="bi bi-check-lg me-1"></i>Asignar Usuario
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Cambiar Contraseña -->
<div class="modal fade" id="passwordModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-key me-2"></i>Cambiar Contraseña
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="passwordForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="id" id="passwordUserId">
                
                <div class="modal-body">
                    <p class="text-muted mb-3">
                        Cambiar contraseña del usuario: <strong id="passwordUserName"></strong>
                    </p>
                    
                    <div class="mb-3">
                        <label for="newPassword" class="form-label">Nueva Contraseña <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="newPassword" name="new_password" 
                                   required minlength="6" placeholder="Mínimo 6 caracteres">
                            <button class="btn btn-outline-secondary" type="button" 
                                    onclick="togglePassword('newPassword')">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="confirmNewPassword" class="form-label">Confirmar Contraseña <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="confirmNewPassword" name="confirm_password" 
                                   required minlength="6" placeholder="Repetir contraseña">
                            <button class="btn btn-outline-secondary" type="button" 
                                    onclick="togglePassword('confirmNewPassword')">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i>Cambiar Contraseña
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal de Confirmación de Desactivación -->
<div class="modal fade" id="deactivateModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title">
                    <i class="bi bi-exclamation-triangle me-2"></i>Confirmar Desactivación
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>¿Estás seguro de que deseas desactivar al usuario "<strong id="deactivateUserName"></strong>"?</p>
                <p class="text-muted small mb-0">El usuario no podrá acceder al sistema hasta que sea reactivado.</p>
            </div>
            <div class="modal-footer">
                <input type="hidden" id="deactivateUserId">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-warning" onclick="deactivateUser()">
                    <i class="bi bi-person-x me-1"></i>Desactivar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Ver Usuario -->
<div class="modal fade" id="viewUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">
                    <i class="bi bi-person-badge me-2"></i>Perfil del Usuario
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="viewUserContent">
                <!-- Contenido cargado dinámicamente -->
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Cargando...</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" id="editFromViewBtn">
                    <i class="bi bi-pencil me-1"></i>Editar
                </button>
            </div>
        </div>
    </div>
</div>

<style>
/* Popovers modernos para usuarios */
.user-popover {
    --bs-popover-max-width: 300px;
    --bs-popover-border-color: var(--bs-border-color);
    --bs-popover-header-bg: var(--bs-tertiary-bg);
    --bs-popover-body-padding-x: 0.875rem;
    --bs-popover-body-padding-y: 0.625rem;
}

.user-popover .popover-header {
    font-size: 0.8rem;
    font-weight: 600;
    border-bottom: 1px solid var(--bs-border-color);
    padding: 0.5rem 0.75rem;
}

.user-popover .popover-body {
    font-size: 0.8125rem;
}

.user-popover .popover-body .info-row {
    display: flex;
    align-items: center;
    padding: 0.35rem 0;
    border-bottom: 1px solid var(--bs-border-color-translucent);
}

.user-popover .popover-body .info-row:last-child {
    border-bottom: none;
}

.user-popover .popover-body .info-icon {
    width: 20px;
    text-align: center;
    margin-right: 0.5rem;
    opacity: 0.7;
}

/* Badge interactivo para popovers */
[data-bs-toggle="popover"] {
    cursor: pointer;
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

[data-bs-toggle="popover"]:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 6px rgba(0,0,0,0.12);
}

/* Estilos para imagen de perfil */
.profile-preview {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea, #764ba2);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 3rem;
    overflow: hidden;
    border: 4px solid #e9ecef;
}

.profile-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

/* Badges sutiles */
.bg-success-subtle {
    background-color: rgba(25, 135, 84, 0.1) !important;
}

.bg-danger-subtle {
    background-color: rgba(220, 53, 69, 0.1) !important;
}

/* Tabla */
#usersTable tbody tr {
    transition: background-color 0.2s;
}

#usersTable tbody tr.hidden {
    display: none;
}

/* =====================================================
   TEMA OSCURO / DARK MODE - Users.php
   ===================================================== */

[data-bs-theme="dark"] .profile-preview {
    border-color: var(--bs-border-color);
}

[data-bs-theme="dark"] .bg-success-subtle {
    background-color: rgba(25, 135, 84, 0.2) !important;
}

[data-bs-theme="dark"] .bg-danger-subtle {
    background-color: rgba(220, 53, 69, 0.2) !important;
}

[data-bs-theme="dark"] .card {
    border: 1px solid var(--bs-border-color);
}

[data-bs-theme="dark"] .table {
    --bs-table-bg: transparent;
}

[data-bs-theme="dark"] .table > :not(caption) > * > * {
    background-color: transparent;
}

[data-bs-theme="dark"] .input-group-text {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
}

[data-bs-theme="dark"] .btn-outline-secondary {
    color: var(--bs-body-color);
    border-color: var(--bs-border-color);
}

[data-bs-theme="dark"] .btn-outline-secondary:hover {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
}

[data-bs-theme="dark"] .modal-header.bg-warning {
    color: #000;
}

[data-bs-theme="dark"] .alert-info {
    background-color: rgba(13, 202, 240, 0.1);
    border-color: rgba(13, 202, 240, 0.2);
    color: var(--bs-body-color);
}

/* Area assignment cards */
.area-assignment-card {
    transition: all 0.2s ease;
}

.area-assignment-card.selected {
    border-color: var(--bs-primary) !important;
    background-color: rgba(var(--bs-primary-rgb), 0.05);
}

.area-assignment-card:hover {
    border-color: var(--bs-border-color);
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

[data-bs-theme="dark"] .area-assignment-card.selected {
    background-color: rgba(var(--bs-primary-rgb), 0.15);
}

.area-assignment-section {
    display: none;
}

.area-assignment-section.show {
    display: block;
}

/* Estilos para lista de usuarios disponibles */
.available-user-item {
    transition: background-color 0.15s ease;
}

.available-user-item:hover {
    background-color: rgba(var(--bs-primary-rgb), 0.05);
}

[data-bs-theme="dark"] .available-user-item:hover {
    background-color: rgba(var(--bs-primary-rgb), 0.15);
}

[data-bs-theme="dark"] #assignRoleModal .bg-light {
    background-color: var(--bs-tertiary-bg) !important;
}
</style>

<script>
// Variables globales
const baseUrl = '<?= BASE_URL ?>';
const csrfToken = '<?= generateCsrfToken() ?>';
const allAreas = <?= json_encode(array_values($areasForJs)) ?>;
const areasForAssignment = <?= json_encode(array_values($areasForAssignmentJs)) ?>;
const allowedRoles = <?= json_encode($allowedRolesToCreate) ?>;
const isOwner = <?= $isOwner ? 'true' : 'false' ?>;
const selectedAreaId = '<?= $_SESSION['selected_area_id'] ?? '' ?>';
const selectedAreaName = '<?= htmlspecialchars($selectedArea['name'] ?? '') ?>';
const selectedAreaColor = '<?= htmlspecialchars($selectedArea['color'] ?? '#6c757d') ?>';
let userModal, passwordModal, deactivateModal, assignUserModal, assignRoleModal;
let currentUserData = null;
let imageToRemove = false;
let availableUsersData = []; // Cache de usuarios disponibles para asignación

document.addEventListener('DOMContentLoaded', function() {
    // Inicializar modales
    userModal = new bootstrap.Modal(document.getElementById('userModal'));
    passwordModal = new bootstrap.Modal(document.getElementById('passwordModal'));
    deactivateModal = new bootstrap.Modal(document.getElementById('deactivateModal'));
    assignUserModal = new bootstrap.Modal(document.getElementById('assignUserModal'));
    assignRoleModal = new bootstrap.Modal(document.getElementById('assignRoleModal'));
    
    // Inicializar popovers de Bootstrap
    initPopovers();
    
    // Eventos de filtrado
    initFilterEvents();
    
    // Eventos del formulario
    initFormEvents();
});

// Inicializar todos los popovers
function initPopovers() {
    const popoverElements = document.querySelectorAll('[data-bs-toggle="popover"]');
    popoverElements.forEach(el => {
        // Destruir popover existente si hay
        const existingPopover = bootstrap.Popover.getInstance(el);
        if (existingPopover) existingPopover.dispose();
        // Crear nuevo popover
        new bootstrap.Popover(el, {
            container: 'body',
            trigger: 'hover focus'
        });
    });
}

function initFilterEvents() {
    const searchInput = document.getElementById('searchInput');
    const filterRole = document.getElementById('filterRole');
    const filterStatus = document.getElementById('filterStatus');
    
    [searchInput, filterRole, filterStatus].forEach(el => {
        el?.addEventListener('input', filterUsers);
        el?.addEventListener('change', filterUsers);
    });
}

function filterUsers() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const role = document.getElementById('filterRole').value;
    const status = document.getElementById('filterStatus').value;
    
    const rows = document.querySelectorAll('.user-row');
    let visibleCount = 0;
    
    rows.forEach(row => {
        const username = row.dataset.username || '';
        const fullname = row.dataset.fullname || '';
        const email = row.dataset.email || '';
        const rowRole = row.dataset.role || '';
        const rowStatus = row.dataset.active || '';
        
        let show = true;
        
        // Filtrar por búsqueda
        if (search && !username.includes(search) && !fullname.includes(search) && !email.includes(search)) {
            show = false;
        }
        
        // Filtrar por rol
        if (role && rowRole !== role) {
            show = false;
        }
        
        // Filtrar por estado
        if (status && rowStatus !== status) {
            show = false;
        }
        
        row.classList.toggle('hidden', !show);
        if (show) visibleCount++;
    });
    
    document.getElementById('userCount').textContent = `${visibleCount} usuario${visibleCount !== 1 ? 's' : ''}`;
}

function initFormEvents() {
    // Preview de imagen de perfil
    document.getElementById('profileImage')?.addEventListener('change', function(e) {
        const file = e.target.files[0];
        const preview = document.getElementById('profilePreview');
        const removeBtn = document.getElementById('removeImageBtn');
        
        if (file) {
            const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!allowedTypes.includes(file.type)) {
                showAlert('Tipo de archivo no permitido', 'danger');
                this.value = '';
                return;
            }
            
            if (file.size > 2 * 1024 * 1024) {
                showAlert('La imagen no debe superar 2MB', 'danger');
                this.value = '';
                return;
            }
            
            const reader = new FileReader();
            reader.onload = function(e) {
                preview.innerHTML = `<img src="${e.target.result}" alt="Preview">`;
                removeBtn.classList.remove('d-none');
            };
            reader.readAsDataURL(file);
            imageToRemove = false;
        }
    });
    
    // Envío del formulario de usuario
    document.getElementById('userForm')?.addEventListener('submit', function(e) {
        e.preventDefault();
        saveUser();
    });
    
    // Envío del formulario de contraseña
    document.getElementById('passwordForm')?.addEventListener('submit', function(e) {
        e.preventDefault();
        changePassword();
    });
}

function togglePassword(inputId) {
    const input = document.getElementById(inputId);
    const icon = input.nextElementSibling?.querySelector('i') || document.getElementById(inputId + 'Icon');
    
    if (input.type === 'password') {
        input.type = 'text';
        if (icon) {
            icon.classList.remove('bi-eye');
            icon.classList.add('bi-eye-slash');
        }
    } else {
        input.type = 'password';
        if (icon) {
            icon.classList.remove('bi-eye-slash');
            icon.classList.add('bi-eye');
        }
    }
}

function removeProfileImage() {
    const preview = document.getElementById('profilePreview');
    const removeBtn = document.getElementById('removeImageBtn');
    const input = document.getElementById('profileImage');
    
    preview.innerHTML = '<i class="bi bi-person-fill"></i>';
    removeBtn.classList.add('d-none');
    input.value = '';
    imageToRemove = true;
}

// Toggle area assignment
function toggleAreaAssignment(areaId) {
    const checkbox = document.getElementById(`area_${areaId}`);
    const roleSelect = document.getElementById(`role_${areaId}`);
    const card = document.querySelector(`.area-assignment-card[data-area-id="${areaId}"]`);
    
    if (checkbox.checked) {
        roleSelect.disabled = false;
        card.classList.add('selected');
    } else {
        roleSelect.disabled = true;
        roleSelect.value = 'editor';
        card.classList.remove('selected');
    }
    
    updateAssignedAreasCount();
}

// Update assigned areas count
function updateAssignedAreasCount() {
    const checkboxes = document.querySelectorAll('.area-checkbox:checked');
    const countBadge = document.getElementById('assignedAreasCount');
    countBadge.textContent = checkboxes.length;
    
    // Highlight badge if no areas selected
    if (checkboxes.length === 0) {
        countBadge.classList.remove('bg-secondary', 'bg-primary');
        countBadge.classList.add('bg-warning');
    } else {
        countBadge.classList.remove('bg-secondary', 'bg-warning');
        countBadge.classList.add('bg-primary');
    }
}

// Get area assignments from form
function getAreaAssignments() {
    const assignments = [];
    const checkboxes = document.querySelectorAll('.area-checkbox:checked');
    
    checkboxes.forEach(checkbox => {
        const areaId = checkbox.dataset.areaId;
        const roleSelect = document.getElementById(`role_${areaId}`);
        assignments.push({
            area_id: areaId,
            role: roleSelect.value
        });
    });
    
    return assignments;
}

// Set area assignments in form
function setAreaAssignments(userAreas) {
    // Reset all checkboxes and selects
    document.querySelectorAll('.area-checkbox').forEach(checkbox => {
        checkbox.checked = false;
        const areaId = checkbox.dataset.areaId;
        const roleSelect = document.getElementById(`role_${areaId}`);
        roleSelect.disabled = true;
        roleSelect.value = 'editor';
        document.querySelector(`.area-assignment-card[data-area-id="${areaId}"]`)?.classList.remove('selected');
    });
    
    // Set assignments from user data
    if (userAreas && Array.isArray(userAreas)) {
        userAreas.forEach(assignment => {
            const areaId = assignment.id || assignment.area_id;
            const role = assignment.role;
            
            const checkbox = document.getElementById(`area_${areaId}`);
            const roleSelect = document.getElementById(`role_${areaId}`);
            const card = document.querySelector(`.area-assignment-card[data-area-id="${areaId}"]`);
            
            if (checkbox && roleSelect) {
                checkbox.checked = true;
                roleSelect.disabled = false;
                roleSelect.value = role;
                card?.classList.add('selected');
            }
        });
    }
    
    updateAssignedAreasCount();
}

// =====================================================
// NUEVO FLUJO: Asignación de Usuarios Existentes
// =====================================================

// Abrir modal de selección de usuario (primera etapa del flujo)
function openAssignUserModal() {
    // Limpiar búsqueda y lista
    document.getElementById('assignUserSearch').value = '';
    document.getElementById('availableUsersList').innerHTML = '';
    document.getElementById('assignUserLoading').classList.remove('d-none');
    document.getElementById('assignUserEmpty').classList.add('d-none');
    
    assignUserModal.show();
    
    // Cargar usuarios disponibles para el área actual
    loadAvailableUsers();
}

// Cargar usuarios disponibles que no están en el área actual
async function loadAvailableUsers() {
    try {
        const response = await fetch(`${baseUrl}/api/users.php?action=available_for_area&area_id=${selectedAreaId}`);
        const data = await response.json();
        
        document.getElementById('assignUserLoading').classList.add('d-none');
        
        if (!data.success) {
            showAlert(data.message || 'Error al cargar usuarios disponibles', 'danger');
            return;
        }
        
        availableUsersData = data.users || [];
        renderAvailableUsers(availableUsersData);
        
    } catch (error) {
        console.error('Error loading available users:', error);
        document.getElementById('assignUserLoading').classList.add('d-none');
        showAlert('Error de conexión al cargar usuarios', 'danger');
    }
}

// Renderizar lista de usuarios disponibles
function renderAvailableUsers(users) {
    const listContainer = document.getElementById('availableUsersList');
    const emptyMessage = document.getElementById('assignUserEmpty');
    
    if (users.length === 0) {
        listContainer.innerHTML = '';
        emptyMessage.classList.remove('d-none');
        return;
    }
    
    emptyMessage.classList.add('d-none');
    
    // Definir etiquetas de roles
    const roleLabels = {
        'owner': 'Propietario',
        'primary_admin': 'Admin Principal',
        'admin': 'Administrador',
        'editor': 'Editor',
        'driver': 'Conductor'
    };
    
    const roleBadgeClasses = {
        'owner': 'bg-danger',
        'primary_admin': 'bg-warning text-dark',
        'admin': 'bg-info',
        'editor': 'bg-secondary',
        'driver': 'bg-warning'
    };
    
    listContainer.innerHTML = users.map(user => {
        const profileImage = user.profile_image 
            ? `<img src="${baseUrl}/${user.profile_image}?t=${Date.now()}" alt="${user.full_name || user.username}" class="rounded-circle" style="width: 45px; height: 45px; object-fit: cover;">`
            : `<div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center" style="width: 45px; height: 45px;"><i class="bi bi-person-fill text-white"></i></div>`;
        
        const displayName = user.full_name || user.username;
        const roleLabel = roleLabels[user.role] || user.role;
        const badgeClass = roleBadgeClasses[user.role] || 'bg-secondary';
        
        // Mostrar áreas actuales del usuario
        const currentAreas = (user.assigned_areas || []).map(a => a.name).join(', ') || 'Sin áreas asignadas';
        
        return `
            <div class="list-group-item list-group-item-action d-flex align-items-center justify-content-between available-user-item"
                 data-username="${(user.username || '').toLowerCase()}"
                 data-fullname="${(user.full_name || '').toLowerCase()}"
                 data-email="${(user.email || '').toLowerCase()}">
                <div class="d-flex align-items-center">
                    ${profileImage}
                    <div class="ms-3">
                        <h6 class="mb-0">${displayName}</h6>
                        <small class="text-muted">@${user.username} · ${user.email}</small>
                        <div class="mt-1">
                            <span class="badge ${badgeClass} me-1">${roleLabel}</span>
                            <small class="text-muted"><i class="bi bi-building me-1"></i>${currentAreas}</small>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm" onclick="selectUserToAssign('${user.id}')">
                    <i class="bi bi-plus-lg me-1"></i>Seleccionar
                </button>
            </div>
        `;
    }).join('');
}

// Filtrar usuarios disponibles por búsqueda
function filterAvailableUsers() {
    const search = document.getElementById('assignUserSearch').value.toLowerCase().trim();
    
    if (!search) {
        renderAvailableUsers(availableUsersData);
        return;
    }
    
    const filtered = availableUsersData.filter(user => {
        const username = (user.username || '').toLowerCase();
        const fullname = (user.full_name || '').toLowerCase();
        const email = (user.email || '').toLowerCase();
        
        return username.includes(search) || fullname.includes(search) || email.includes(search);
    });
    
    renderAvailableUsers(filtered);
}

// Seleccionar un usuario para asignar (segunda etapa del flujo)
function selectUserToAssign(userId) {
    const user = availableUsersData.find(u => u.id === userId);
    if (!user) {
        showAlert('Usuario no encontrado', 'danger');
        return;
    }
    
    // Cerrar modal de selección
    assignUserModal.hide();
    
    // Configurar modal de asignación de rol
    document.getElementById('assignRoleUserId').value = user.id;
    
    // Mostrar datos del usuario
    const roleLabels = {
        'owner': 'Propietario',
        'primary_admin': 'Admin Principal',
        'admin': 'Administrador',
        'editor': 'Editor',
        'driver': 'Conductor'
    };
    
    const imageContainer = document.getElementById('assignRoleUserImage');
    if (user.profile_image) {
        imageContainer.innerHTML = `<img src="${baseUrl}/${user.profile_image}?t=${Date.now()}" alt="${user.full_name || user.username}" style="width: 100%; height: 100%; object-fit: cover;">`;
    } else {
        imageContainer.innerHTML = '<i class="bi bi-person-fill text-white" style="font-size: 1.5rem;"></i>';
    }
    
    document.getElementById('assignRoleUserName').textContent = user.full_name || user.username;
    document.getElementById('assignRoleUserEmail').textContent = user.email;
    document.getElementById('assignRoleUserCurrentRole').textContent = roleLabels[user.role] || user.role;
    
    // Mostrar info del área
    document.getElementById('assignRoleAreaColor').style.backgroundColor = selectedAreaColor;
    document.getElementById('assignRoleAreaName').textContent = selectedAreaName;
    
    // Llenar selector de roles
    const roleSelect = document.getElementById('assignRoleSelect');
    const roleOptionsLabels = {
        'primary_admin': 'Admin Principal',
        'admin': 'Administrador',
        'editor': 'Editor',
        'driver': 'Conductor'
    };
    
    roleSelect.innerHTML = allowedRoles.map(role => 
        `<option value="${role}">${roleOptionsLabels[role] || role}</option>`
    ).join('');
    
    // Pre-seleccionar el rol más bajo por defecto
    roleSelect.value = allowedRoles[allowedRoles.length - 1];
    
    // Mostrar modal de asignación de rol
    assignRoleModal.show();
}

// Volver al modal de selección de usuarios
function backToUserSelection() {
    assignRoleModal.hide();
    assignUserModal.show();
}

// Confirmar asignación de usuario al área
async function confirmAssignUser() {
    const userId = document.getElementById('assignRoleUserId').value;
    const role = document.getElementById('assignRoleSelect').value;
    
    if (!userId || !role) {
        showAlert('Datos incompletos', 'danger');
        return;
    }
    
    try {
        const response = await fetch(`${baseUrl}/api/users.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                action: 'assign_to_area',
                csrf_token: csrfToken,
                user_id: userId,
                area_id: selectedAreaId,
                role: role
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            assignRoleModal.hide();
            showAlert(data.message || 'Usuario asignado exitosamente', 'success');
            // Recargar la página para mostrar el nuevo usuario
            setTimeout(() => location.reload(), 1000);
        } else {
            showAlert(data.message || 'Error al asignar usuario', 'danger');
        }
    } catch (error) {
        console.error('Error assigning user:', error);
        showAlert('Error de conexión al asignar usuario', 'danger');
    }
}

// Abrir modal de crear usuario nuevo desde el flujo de asignación
function openNewUserFromAssign() {
    assignUserModal.hide();
    openDirectCreateModal();
}

// =====================================================
// FIN NUEVO FLUJO
// =====================================================

// Abrir modal para crear - AHORA ABRE EL FLUJO DE ASIGNACIÓN
function openCreateModal() {
    // Abrir el nuevo flujo de asignación de usuarios
    openAssignUserModal();
}

// Abrir modal directo para crear usuario nuevo (sin flujo de asignación)
function openDirectCreateModal() {
    currentUserData = null;
    imageToRemove = false;
    
    document.getElementById('userModalTitle').innerHTML = '<i class="bi bi-person-plus me-2"></i>Nuevo Usuario';
    document.getElementById('userForm').reset();
    document.getElementById('userId').value = '';
    document.getElementById('userAction').value = 'create';
    document.getElementById('passwordFields').classList.remove('d-none');
    document.getElementById('password').required = true;
    document.getElementById('confirmPassword').required = true;
    document.getElementById('editPasswordFields').classList.add('d-none');
    document.getElementById('resetPassword').value = '';
    document.getElementById('resetConfirmPassword').value = '';
    document.getElementById('userActiveContainer').classList.add('d-none');
    document.getElementById('username').readOnly = false;
    document.getElementById('role').disabled = false;
    
    // Resetear preview de imagen
    document.getElementById('profilePreview').innerHTML = '<i class="bi bi-person-fill"></i>';
    document.getElementById('removeImageBtn').classList.add('d-none');
    
    // Mostrar sección de áreas y resetear asignaciones
    document.getElementById('areaAssignmentSection').classList.add('show');
    
    // Para Admin/PA con solo un área disponible, pre-seleccionarla automáticamente
    const availableAreas = areasForAssignment;
    if (availableAreas.length === 1) {
        // Pre-seleccionar la única área disponible con el rol por defecto (editor)
        setAreaAssignments([{
            area_id: availableAreas[0].id,
            role: allowedRoles[allowedRoles.length - 1] // Usar el rol más bajo disponible (editor)
        }]);
    } else {
        setAreaAssignments([]);
    }
    
    userModal.show();
}

// Ver detalles de usuario
async function viewUser(userId) {
    try {
        const response = await fetch(`${baseUrl}/api/users.php?action=get&id=${userId}`);
        const data = await response.json();
        
        if (!data.success) {
            showAlert(data.message || 'Error al cargar el usuario', 'danger');
            return;
        }
        
        const user = data.user;
        const roleLabels = {
            'owner': { label: 'Propietario', color: 'danger', icon: 'shield-fill' },
            'primary_admin': { label: 'Admin Principal', color: 'primary', icon: 'shield-lock-fill' },
            'admin': { label: 'Administrador', color: 'warning', icon: 'shield-check' },
            'editor': { label: 'Editor', color: 'info', icon: 'pencil-square' },
            'driver': { label: 'Conductor', color: 'warning', icon: 'truck' }
        };
        
        const roleInfo = roleLabels[user.role] || { label: user.role, color: 'secondary', icon: 'person' };
        
        // Construir HTML de áreas asignadas
        let areasHtml = '';
        if (user.assigned_areas && user.assigned_areas.length > 0) {
            areasHtml = `
                <div class="mt-4">
                    <h6 class="text-primary border-bottom pb-2">
                        <i class="bi bi-building me-2"></i>Áreas Asignadas
                    </h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Área</th>
                                    <th>Rol en el Área</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${user.assigned_areas.map(area => {
                                    const areaRoleInfo = roleLabels[area.role] || { label: area.role, color: 'secondary', icon: 'person' };
                                    return `
                                        <tr>
                                            <td>
                                                <span class="badge" style="background-color: ${area.color || '#6c757d'}">
                                                    ${area.name}
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-${areaRoleInfo.color}">
                                                    <i class="bi bi-${areaRoleInfo.icon} me-1"></i>${areaRoleInfo.label}
                                                </span>
                                            </td>
                                        </tr>
                                    `;
                                }).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        } else if (user.role !== 'owner') {
            areasHtml = `
                <div class="mt-4">
                    <h6 class="text-primary border-bottom pb-2">
                        <i class="bi bi-building me-2"></i>Áreas Asignadas
                    </h6>
                    <div class="alert alert-warning mb-0">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        Este usuario no tiene áreas asignadas
                    </div>
                </div>
            `;
        }
        
        // Imagen de perfil
        let profileImageHtml = '';
        if (user.profile_image) {
            profileImageHtml = `<img src="${baseUrl}/${user.profile_image}?t=${Date.now()}" alt="Profile" class="rounded-circle" style="width: 100px; height: 100px; object-fit: cover;">`;
        } else {
            profileImageHtml = `
                <div class="rounded-circle d-flex align-items-center justify-content-center mx-auto" 
                     style="width: 100px; height: 100px; background: linear-gradient(135deg, #667eea, #764ba2); color: white; font-size: 2.5rem;">
                    <i class="bi bi-person-fill"></i>
                </div>
            `;
        }
        
        // Construir contenido del modal
        document.getElementById('viewUserContent').innerHTML = `
            <div class="row">
                <div class="col-md-4 text-center border-end">
                    <div class="mb-3">
                        ${profileImageHtml}
                    </div>
                    <h5 class="mb-1">${user.full_name || user.username}</h5>
                    <p class="text-muted mb-2">@${user.username}</p>
                    <span class="badge bg-${roleInfo.color}">
                        <i class="bi bi-${roleInfo.icon} me-1"></i>${roleInfo.label}
                    </span>
                    ${user.active === false ? '<span class="badge bg-danger ms-1">Inactivo</span>' : '<span class="badge bg-success ms-1">Activo</span>'}
                </div>
                <div class="col-md-8">
                    <h6 class="text-primary border-bottom pb-2">
                        <i class="bi bi-info-circle me-2"></i>Información Personal
                    </h6>
                    <table class="table table-sm table-borderless">
                        <tr>
                            <th width="35%"><i class="bi bi-envelope me-2 text-muted"></i>Email:</th>
                            <td>${user.email || '<span class="text-muted">No especificado</span>'}</td>
                        </tr>
                        <tr>
                            <th><i class="bi bi-telephone me-2 text-muted"></i>Teléfono:</th>
                            <td>${user.phone || '<span class="text-muted">No especificado</span>'}</td>
                        </tr>
                        <tr>
                            <th><i class="bi bi-calendar-check me-2 text-muted"></i>Creado:</th>
                            <td>${user.created_at ? formatDate(user.created_at) : 'N/A'}</td>
                        </tr>
                        <tr>
                            <th><i class="bi bi-clock-history me-2 text-muted"></i>Último acceso:</th>
                            <td>${user.last_login ? formatDate(user.last_login) : '<span class="text-muted">Nunca</span>'}</td>
                        </tr>
                    </table>
                    
                    ${areasHtml}
                </div>
            </div>
        `;
        
        // Configurar botón de editar
        const editBtn = document.getElementById('editFromViewBtn');
        if (editBtn) {
            editBtn.onclick = () => {
                bootstrap.Modal.getInstance(document.getElementById('viewUserModal')).hide();
                openEditModal(userId);
            };
        }
        
        // Abrir modal
        const modal = new bootstrap.Modal(document.getElementById('viewUserModal'));
        modal.show();
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al cargar el usuario', 'danger');
    }
}

// Abrir modal para editar
async function openEditModal(userId) {
    try {
        const response = await fetch(`${baseUrl}/api/users.php?action=get&id=${userId}`);
        const data = await response.json();
        
        if (!data.success) {
            showAlert(data.message || 'Error al cargar el usuario', 'danger');
            return;
        }
        
        currentUserData = data.user;
        imageToRemove = false;
        
        document.getElementById('userModalTitle').innerHTML = '<i class="bi bi-person me-2"></i>Editar Usuario';
        document.getElementById('userId').value = currentUserData.id;
        document.getElementById('userAction').value = 'update';
        document.getElementById('fullName').value = currentUserData.full_name || '';
        document.getElementById('username').value = currentUserData.username || '';
        document.getElementById('email').value = currentUserData.email || '';
        document.getElementById('phone').value = currentUserData.phone || '';
        
        // Mapear el rol base (owner, driver, o ninguno/vacío -> none)
        const baseRole = currentUserData.role;
        if (baseRole === 'owner') {
            document.getElementById('role').value = 'owner';
        } else if (baseRole === 'driver') {
            document.getElementById('role').value = 'driver';
        } else {
            document.getElementById('role').value = 'none';
        }
        
        document.getElementById('userActive').checked = currentUserData.active !== false;
        
        // Ocultar campos de contraseña en edición
        document.getElementById('passwordFields').classList.add('d-none');
        document.getElementById('password').required = false;
        document.getElementById('confirmPassword').required = false;
        document.getElementById('password').value = '';
        document.getElementById('confirmPassword').value = '';

        // Soporte de contraseña en edición: solo Owner
        document.getElementById('resetPassword').value = '';
        document.getElementById('resetConfirmPassword').value = '';
        if (isOwner) {
            document.getElementById('editPasswordFields').classList.remove('d-none');
        } else {
            document.getElementById('editPasswordFields').classList.add('d-none');
        }
        
        // Mostrar estado
        document.getElementById('userActiveContainer').classList.remove('d-none');
        
        // Si es owner, no permitir cambiar username ni rol, ocultar sección de áreas
        if (currentUserData.role === 'owner') {
            document.getElementById('username').readOnly = true;
            document.getElementById('role').disabled = true;
            document.getElementById('areaAssignmentSection').classList.remove('show');
        } else {
            document.getElementById('username').readOnly = false;
            document.getElementById('role').disabled = false;
            document.getElementById('areaAssignmentSection').classList.add('show');
            // Cargar áreas asignadas
            setAreaAssignments(currentUserData.assigned_areas || []);
        }
        
        // Imagen de perfil
        const preview = document.getElementById('profilePreview');
        const removeBtn = document.getElementById('removeImageBtn');
        
        if (currentUserData.profile_image) {
            preview.innerHTML = `<img src="${baseUrl}/${currentUserData.profile_image}?t=${Date.now()}" alt="Profile">`;
            removeBtn.classList.remove('d-none');
        } else {
            preview.innerHTML = '<i class="bi bi-person-fill"></i>';
            removeBtn.classList.add('d-none');
        }
        
        userModal.show();
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al cargar el usuario', 'danger');
    }
}

// Guardar usuario
async function saveUser() {
    const action = document.getElementById('userAction').value;
    const userId = document.getElementById('userId').value;
    const userRole = document.getElementById('role').value;
    
    // Validar contraseñas si es creación
    if (action === 'create') {
        const password = document.getElementById('password').value;
        const confirmPassword = document.getElementById('confirmPassword').value;
        
        if (password !== confirmPassword) {
            showAlert('Las contraseñas no coinciden', 'danger');
            return;
        }
    }
    
    // Validar que tenga al menos un área asignada (excepto si es owner)
    const areaAssignments = getAreaAssignments();
    if (userRole !== 'owner' && userRole !== 'driver' && areaAssignments.length === 0) {
        showAlert('Debes asignar al menos un área al usuario', 'warning');
        return;
    }
    
    // Si es driver y no tiene áreas, mostrar advertencia pero permitir
    if (userRole === 'driver' && areaAssignments.length === 0) {
        // Los conductores pueden no tener áreas, su acceso es por vehículo asignado
    }
    
    const saveBtn = document.getElementById('saveUserBtn');
    const originalText = saveBtn.innerHTML;
    saveBtn.disabled = true;
    saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Guardando...';
    
    try {
        // Preparar datos del usuario
        const userData = {
            action: action,
            csrf_token: csrfToken,
            full_name: document.getElementById('fullName').value,
            username: document.getElementById('username').value,
            email: document.getElementById('email').value,
            phone: document.getElementById('phone').value,
            role: userRole === 'none' ? '' : userRole, // Convertir 'none' a vacío
            area_assignments: areaAssignments
        };
        
        if (action === 'create') {
            userData.password = document.getElementById('password').value;
        }
        
        if (action === 'update') {
            userData.id = userId;
            userData.active = document.getElementById('userActive').checked;

            // Soporte Owner: reset de contraseña dentro del modal de edición
            if (isOwner) {
                const resetPassword = document.getElementById('resetPassword').value;
                const resetConfirmPassword = document.getElementById('resetConfirmPassword').value;
                const passwordRequested = resetPassword.length > 0 || resetConfirmPassword.length > 0;

                if (passwordRequested) {
                    if (resetPassword.length < 6) {
                        showAlert('La nueva contraseña debe tener al menos 6 caracteres', 'danger');
                        return;
                    }
                    if (resetPassword !== resetConfirmPassword) {
                        showAlert('Las contraseñas no coinciden', 'danger');
                        return;
                    }
                    userData.new_password = resetPassword;
                    userData.confirm_password = resetConfirmPassword;
                    userData.password_change_source = 'edit_modal';
                }
            }
        }
        
        const response = await fetch(`${baseUrl}/api/users.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(userData)
        });
        
        const data = await response.json();
        
        if (!data.success) {
            showAlert(data.message || 'Error al guardar el usuario', 'danger');
            return;
        }
        
        const savedUserId = data.user?.id || userId;
        
        // Manejar imagen de perfil
        const imageInput = document.getElementById('profileImage');
        
        // Si hay nueva imagen, subirla
        if (imageInput.files.length > 0) {
            const imageFormData = new FormData();
            imageFormData.append('action', 'upload_image');
            imageFormData.append('csrf_token', csrfToken);
            imageFormData.append('id', savedUserId);
            imageFormData.append('profile_image', imageInput.files[0]);
            
            const imageResponse = await fetch(`${baseUrl}/api/users.php`, {
                method: 'POST',
                body: imageFormData
            });
            
            const imageData = await imageResponse.json();
            if (!imageData.success) {
                console.warn('Error al subir imagen:', imageData.message);
            }
        }
        // Si se marcó para remover y es edición, remover imagen
        else if (imageToRemove && action === 'update' && currentUserData?.profile_image) {
            await fetch(`${baseUrl}/api/users.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    action: 'remove_image',
                    csrf_token: csrfToken,
                    id: savedUserId
                })
            });
        }
        
        showAlert(action === 'create' ? 'Usuario creado exitosamente' : 'Usuario actualizado exitosamente', 'success');
        userModal.hide();
        
        // Recargar página para ver cambios
        setTimeout(() => location.reload(), 1000);
        
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al guardar el usuario', 'danger');
    } finally {
        saveBtn.disabled = false;
        saveBtn.innerHTML = originalText;
    }
}

// Abrir modal de contraseña
function openPasswordModal(userId, username) {
    document.getElementById('passwordUserId').value = userId;
    document.getElementById('passwordUserName').textContent = username;
    document.getElementById('passwordForm').reset();
    passwordModal.show();
}

// Cambiar contraseña
async function changePassword() {
    const userId = document.getElementById('passwordUserId').value;
    const newPassword = document.getElementById('newPassword').value;
    const confirmPassword = document.getElementById('confirmNewPassword').value;
    
    if (newPassword !== confirmPassword) {
        showAlert('Las contraseñas no coinciden', 'danger');
        return;
    }
    
    try {
        const response = await fetch(`${baseUrl}/api/users.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                action: 'change_password',
                csrf_token: csrfToken,
                id: userId,
                new_password: newPassword,
                confirm_password: confirmPassword,
                password_change_source: 'password_modal'
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showAlert('Contraseña actualizada exitosamente', 'success');
            passwordModal.hide();
        } else {
            showAlert(data.message || 'Error al cambiar la contraseña', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al cambiar la contraseña', 'danger');
    }
}

// Confirmar desactivación
function confirmDeactivate(userId, userName) {
    document.getElementById('deactivateUserId').value = userId;
    document.getElementById('deactivateUserName').textContent = userName;
    deactivateModal.show();
}

// Desactivar usuario
async function deactivateUser() {
    const userId = document.getElementById('deactivateUserId').value;
    
    try {
        const response = await fetch(`${baseUrl}/api/users.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                action: 'delete',
                csrf_token: csrfToken,
                id: userId,
                permanent: false
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showAlert('Usuario desactivado exitosamente', 'success');
            deactivateModal.hide();
            setTimeout(() => location.reload(), 1000);
        } else {
            showAlert(data.message || 'Error al desactivar el usuario', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al desactivar el usuario', 'danger');
    }
}

// Activar usuario
async function activateUser(userId) {
    try {
        const response = await fetch(`${baseUrl}/api/users.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                action: 'activate',
                csrf_token: csrfToken,
                id: userId
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showAlert('Usuario reactivado exitosamente', 'success');
            setTimeout(() => location.reload(), 1000);
        } else {
            showAlert(data.message || 'Error al reactivar el usuario', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al reactivar el usuario', 'danger');
    }
}

// Formatear fecha
function formatDate(dateStr) {
    if (!dateStr) return 'N/A';
    const date = new Date(dateStr);
    return date.toLocaleDateString('es-ES', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

// Mostrar alerta
function showAlert(message, type = 'info') {
    const alertContainer = document.querySelector('.container-fluid');
    const existingAlert = alertContainer.querySelector('.alert-dynamic');
    if (existingAlert) existingAlert.remove();
    
    const alert = document.createElement('div');
    alert.className = `alert alert-${type} alert-dismissible fade show alert-dynamic`;
    alert.innerHTML = `
        <i class="bi bi-${type === 'success' ? 'check-circle' : type === 'danger' ? 'exclamation-triangle' : 'info-circle'} me-2"></i>
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    alertContainer.insertBefore(alert, alertContainer.children[1]);
    
    setTimeout(() => alert.remove(), 5000);
}
</script>

<?php require_once ROOT_PATH . '/views/layout/footer.php'; ?>
