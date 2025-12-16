<?php
/**
 * areas.php - Gestión de Áreas Organizacionales
 * 
 * Página para administrar las áreas del sistema.
 * Solo accesible para usuarios con rol Owner.
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación y permisos
Middleware::requireAuth();
Middleware::requireRole('owner');

$pageTitle = 'Gestión de Áreas';

// Obtener áreas
$areaManager = new AreaManager();
$areas = $areaManager->getAll();

// Obtener usuarios para asignación
$authManager = new AuthManager();
$allUsers = $authManager->getAll();
$availableUsers = array_filter($allUsers, function($user) {
    return ($user['active'] ?? true) && ($user['role'] ?? '') !== 'owner';
});

require_once ROOT_PATH . '/views/layout/header.php';
?>

<div class="container-fluid">
    <!-- Encabezado -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">
                <i class="bi bi-building me-2"></i>Gestión de Áreas
            </h1>
            <p class="text-muted mb-0">Administra las áreas organizacionales del sistema</p>
        </div>
        <button type="button" class="btn btn-primary" onclick="openCreateModal()">
            <i class="bi bi-plus-lg me-1"></i>Nueva Área
        </button>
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
    
    <!-- Grid de Áreas -->
    <div class="row g-4" id="areasGrid">
        <?php if (empty($areas)): ?>
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center py-5">
                    <i class="bi bi-building fs-1 text-muted mb-3 d-block"></i>
                    <h5 class="text-muted">No hay áreas registradas</h5>
                    <p class="text-muted mb-3">Crea la primera área para comenzar a organizar los vehículos</p>
                    <button type="button" class="btn btn-primary" onclick="openCreateModal()">
                        <i class="bi bi-plus-lg me-1"></i>Crear Primera Área
                    </button>
                </div>
            </div>
        </div>
        <?php else: ?>
        <?php foreach ($areas as $area): ?>
        <div class="col-md-6 col-lg-4" id="area-card-<?= $area['id'] ?>">
            <div class="card border-0 shadow-sm h-100 area-card <?= !($area['active'] ?? true) ? 'opacity-50' : '' ?>">
                <!-- Header del área con color/logo -->
                <div class="area-card-header text-white p-4 text-center" 
                     style="background-color: <?= htmlspecialchars($area['color'] ?? '#667eea') ?>; border-radius: 0.5rem 0.5rem 0 0;">
                    <?php if (!empty($area['logo']) && file_exists(ROOT_PATH . '/' . $area['logo'])): ?>
                        <img src="<?= BASE_URL ?>/<?= htmlspecialchars($area['logo']) ?>" 
                             alt="<?= htmlspecialchars($area['name']) ?>" 
                             class="rounded-circle mb-2"
                             width="70" height="70"
                             style="object-fit: cover; border: 3px solid rgba(255,255,255,0.3);">
                    <?php else: ?>
                        <div class="area-icon-large mx-auto mb-2">
                            <i class="bi bi-building fs-1"></i>
                        </div>
                    <?php endif; ?>
                    <h5 class="mb-0"><?= htmlspecialchars($area['name']) ?></h5>
                    <?php if (!($area['active'] ?? true)): ?>
                        <span class="badge bg-dark mt-2">Inactiva</span>
                    <?php endif; ?>
                </div>
                
                <!-- Body del área -->
                <div class="card-body">
                    <p class="text-muted small mb-3">
                        <?= !empty($area['description']) ? htmlspecialchars(substr($area['description'], 0, 100)) . (strlen($area['description']) > 100 ? '...' : '') : 'Sin descripción' ?>
                    </p>
                    
                    <!-- Estadísticas -->
                    <div class="row g-2 mb-3">
                        <div class="col-4 text-center">
                            <div class="p-2 bg-light rounded" data-bs-toggle="tooltip" title="Vehículos asignados a esta área">
                                <div class="fw-bold text-primary"><?= count($area['vehicles'] ?? []) ?></div>
                                <small class="text-muted">Vehículos</small>
                            </div>
                        </div>
                        <div class="col-4 text-center">
                            <div class="p-2 bg-light rounded" data-bs-toggle="tooltip" title="Usuarios con rol de administrador en esta área">
                                <div class="fw-bold text-success"><?= count($area['admins'] ?? []) ?></div>
                                <small class="text-muted">Admins</small>
                            </div>
                        </div>
                        <div class="col-4 text-center">
                            <div class="p-2 bg-light rounded" data-bs-toggle="tooltip" title="Usuarios con rol de editor en esta área">
                                <div class="fw-bold text-info"><?= count($area['editors'] ?? []) ?></div>
                                <small class="text-muted">Editores</small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Website -->
                    <?php if (!empty($area['website'])): ?>
                    <div class="mb-3">
                        <a href="<?= htmlspecialchars($area['website']) ?>" target="_blank" 
                           class="btn btn-outline-primary btn-sm w-100">
                            <i class="bi bi-globe me-1"></i>Visitar Sitio Web
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Footer con acciones -->
                <div class="card-footer bg-transparent border-top-0">
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-primary btn-sm flex-grow-1" 
                                onclick="openEditModal('<?= $area['id'] ?>')"
                                data-bs-toggle="tooltip" data-bs-placement="top" title="Editar información del área">
                            <i class="bi bi-pencil me-1"></i>Editar
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" 
                                onclick="openUsersModal('<?= $area['id'] ?>')" 
                                data-bs-toggle="tooltip" data-bs-placement="top" title="Gestionar administradores y editores">
                            <i class="bi bi-people"></i>
                        </button>
                        <?php if (empty($area['vehicles'])): ?>
                        <button type="button" class="btn btn-outline-danger btn-sm" 
                                onclick="confirmDelete('<?= $area['id'] ?>', '<?= htmlspecialchars(addslashes($area['name'])) ?>')" 
                                data-bs-toggle="tooltip" data-bs-placement="top" title="Eliminar área">
                            <i class="bi bi-trash"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Modal de Crear/Editar Área -->
<div class="modal fade" id="areaModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="areaModalTitle">
                    <i class="bi bi-building-add me-2"></i>Nueva Área
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="areaForm" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="id" id="areaId">
                <input type="hidden" name="action" id="areaAction" value="create">
                
                <div class="modal-body">
                    <div class="row">
                        <!-- Columna izquierda: Preview en tiempo real -->
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Vista Previa</label>
                            <div class="area-preview-card card border-0 shadow-sm">
                                <div class="area-preview-header text-center text-white p-4" 
                                     id="previewHeader" 
                                     style="background-color: #667eea; border-radius: 0.5rem 0.5rem 0 0;">
                                    <!-- Logo o Icono -->
                                    <div id="previewLogo">
                                        <i class="bi bi-building fs-1 mb-2 d-block"></i>
                                    </div>
                                    <h6 class="mb-0" id="previewName">Nombre del Área</h6>
                                </div>
                                <div class="card-body p-3">
                                    <p class="text-muted small mb-2" id="previewDescription">
                                        Descripción del área...
                                    </p>
                                    <div class="d-flex justify-content-between small text-muted">
                                        <span><i class="bi bi-car-front me-1"></i>0 vehículos</span>
                                        <span id="previewWebsite" class="d-none">
                                            <i class="bi bi-globe text-primary"></i>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Paleta de colores sugeridos -->
                            <label class="form-label mt-3">Colores Sugeridos</label>
                            <div class="color-palette d-flex flex-wrap gap-2">
                                <button type="button" class="color-swatch" data-color="#667eea" 
                                        style="background: #667eea;" title="Púrpura"></button>
                                <button type="button" class="color-swatch" data-color="#ee3a36" 
                                        style="background: #ee3a36;" title="Rojo"></button>
                                <button type="button" class="color-swatch" data-color="#860223" 
                                        style="background: #860223;" title="Granate"></button>
                                <button type="button" class="color-swatch" data-color="#00431e" 
                                        style="background: #00431e;" title="Verde Oscuro"></button>
                                <button type="button" class="color-swatch" data-color="#28a745" 
                                        style="background: #28a745;" title="Verde"></button>
                                <button type="button" class="color-swatch" data-color="#f0e600" 
                                        style="background: #f0e600;" title="Amarillo"></button>
                                <button type="button" class="color-swatch" data-color="#fd7e14" 
                                        style="background: #fd7e14;" title="Naranja"></button>
                                <button type="button" class="color-swatch" data-color="#002b53" 
                                        style="background: #002b53;" title="Azul Marino"></button>
                                <button type="button" class="color-swatch" data-color="#0d6efd" 
                                        style="background: #0d6efd;" title="Azul"></button>
                                <button type="button" class="color-swatch" data-color="#492613" 
                                        style="background: #492613;" title="Marrón"></button>
                                <button type="button" class="color-swatch" data-color="#620952" 
                                        style="background: #620952;" title="Púrpura Oscuro"></button>
                                <button type="button" class="color-swatch" data-color="#474747" 
                                        style="background: #474747;" title="Gris"></button>
                            </div>
                        </div>
                        
                        <!-- Columna derecha: Campos del formulario -->
                        <div class="col-md-8">
                            <!-- Nombre -->
                            <div class="mb-3">
                                <label for="areaName" class="form-label">
                                    Nombre del Área <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control" id="areaName" name="name" 
                                       required maxlength="100" placeholder="Ej: Hadime Raíces">
                            </div>
                            
                            <!-- Descripción -->
                            <div class="mb-3">
                                <label for="areaDescription" class="form-label">Descripción</label>
                                <textarea class="form-control" id="areaDescription" name="description" 
                                          rows="3" maxlength="500" 
                                          placeholder="Descripción breve del área..."></textarea>
                                <small class="text-muted"><span id="descCharCount">0</span>/500 caracteres</small>
                            </div>
                            
                            <!-- Color -->
                            <div class="mb-3">
                                <label for="areaColor" class="form-label">
                                    Color Identificativo <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <input type="color" class="form-control form-control-color" 
                                           id="areaColor" name="color" value="#667eea" 
                                           title="Seleccionar color">
                                    <input type="text" class="form-control" id="areaColorHex" 
                                           value="#667eea" pattern="^#[0-9A-Fa-f]{6}$" 
                                           maxlength="7" style="max-width: 100px;">
                                </div>
                                <small class="text-muted">
                                    Haz clic en el cuadro de color o usa la paleta sugerida
                                </small>
                            </div>
                            
                            <!-- Logo -->
                            <div class="mb-3">
                                <label for="areaLogo" class="form-label">Logo (opcional)</label>
                                <div class="input-group">
                                    <input type="file" class="form-control" id="areaLogo" name="logo" 
                                           accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml">
                                    <button type="button" class="btn btn-outline-danger d-none" 
                                            id="removeLogoBtn" onclick="removeLogo()">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </div>
                                <small class="text-muted">
                                    JPG, PNG, GIF, WebP o SVG. Máx 2MB. Recomendado: 200x200px
                                </small>
                                <div id="currentLogo" class="mt-2 d-none">
                                    <small class="text-info">
                                        <i class="bi bi-image me-1"></i>Logo actual: <span id="currentLogoName"></span>
                                    </small>
                                </div>
                            </div>
                            
                            <!-- Sitio Web -->
                            <div class="mb-3">
                                <label for="areaWebsite" class="form-label">Sitio Web (opcional)</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-globe"></i></span>
                                    <input type="url" class="form-control" id="areaWebsite" name="website" 
                                           placeholder="https://ejemplo.org">
                                </div>
                            </div>
                            
                            <!-- Estado (solo en edición) -->
                            <div class="mb-3 d-none" id="areaActiveContainer">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="areaActive" name="active" checked>
                                    <label class="form-check-label" for="areaActive">Área activa</label>
                                </div>
                            </div>
                            
                            <!-- Separador para asignación de usuarios -->
                            <hr class="my-3">
                            <h6 class="fw-bold mb-3">
                                <i class="bi bi-people me-2"></i>Asignación de Usuarios (opcional)
                            </h6>
                            
                            <!-- Administradores -->
                            <div class="mb-3">
                                <label for="areaFormAdmins" class="form-label">
                                    <i class="bi bi-shield-check text-success me-1"></i>Administradores
                                </label>
                                <select class="form-select" id="areaFormAdmins" name="admins[]" multiple size="3">
                                    <?php foreach ($availableUsers as $user): ?>
                                    <option value="<?= $user['id'] ?>" data-name="<?= htmlspecialchars($user['full_name'] ?? $user['username']) ?>">
                                        <?= htmlspecialchars($user['full_name'] ?? $user['username']) ?> 
                                        (<?= htmlspecialchars($user['email']) ?>)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Ctrl+clic para seleccionar múltiples. Pueden gestionar vehículos y usuarios del área.</small>
                            </div>
                            
                            <!-- Editores -->
                            <div class="mb-3">
                                <label for="areaFormEditors" class="form-label">
                                    <i class="bi bi-pencil-square text-info me-1"></i>Editores
                                </label>
                                <select class="form-select" id="areaFormEditors" name="editors[]" multiple size="3">
                                    <?php foreach ($availableUsers as $user): ?>
                                    <option value="<?= $user['id'] ?>" data-name="<?= htmlspecialchars($user['full_name'] ?? $user['username']) ?>">
                                        <?= htmlspecialchars($user['full_name'] ?? $user['username']) ?> 
                                        (<?= htmlspecialchars($user['email']) ?>)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Ctrl+clic para seleccionar múltiples. Pueden registrar salidas y mantenimientos.</small>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="saveAreaBtn">
                        <i class="bi bi-check-lg me-1"></i>Guardar Área
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal de Gestión de Usuarios del Área (Mejorado) -->
<div class="modal fade" id="usersModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-people me-2"></i>Gestionar Usuarios: <span id="usersModalAreaName"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="usersAreaId">
                
                <!-- Tabs para Admins y Editors -->
                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#adminsTab" type="button">
                            <i class="bi bi-shield-check text-success me-1"></i>Administradores
                            <span class="badge bg-success ms-1" id="adminsCount">0</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#editorsTab" type="button">
                            <i class="bi bi-pencil-square text-info me-1"></i>Editores
                            <span class="badge bg-info ms-1" id="editorsCount">0</span>
                        </button>
                    </li>
                </ul>
                
                <div class="tab-content">
                    <!-- Tab Administradores -->
                    <div class="tab-pane fade show active" id="adminsTab" role="tabpanel">
                        <p class="text-muted small mb-3">
                            <i class="bi bi-info-circle me-1"></i>
                            Los administradores pueden gestionar vehículos, rentas, mantenimientos y editores de esta área.
                        </p>
                        
                        <!-- Agregar Admin -->
                        <div class="input-group mb-3">
                            <select class="form-select" id="addAdminSelect">
                                <option value="">-- Seleccionar usuario para agregar --</option>
                                <?php foreach ($availableUsers as $user): ?>
                                <option value="<?= $user['id'] ?>" 
                                        data-name="<?= htmlspecialchars($user['full_name'] ?? $user['username']) ?>"
                                        data-email="<?= htmlspecialchars($user['email']) ?>"
                                        data-image="<?= htmlspecialchars($user['profile_image'] ?? '') ?>">
                                    <?= htmlspecialchars($user['full_name'] ?? $user['username']) ?> 
                                    (<?= htmlspecialchars($user['email']) ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-success" type="button" onclick="addUserToRole('admin')">
                                <i class="bi bi-plus-lg me-1"></i>Agregar
                            </button>
                        </div>
                        
                        <!-- Lista de Admins -->
                        <div id="adminsList" class="user-list">
                            <div class="text-center text-muted py-3" id="noAdminsMsg">
                                <i class="bi bi-person-x fs-4 d-block mb-2"></i>
                                No hay administradores asignados
                            </div>
                        </div>
                    </div>
                    
                    <!-- Tab Editores -->
                    <div class="tab-pane fade" id="editorsTab" role="tabpanel">
                        <p class="text-muted small mb-3">
                            <i class="bi bi-info-circle me-1"></i>
                            Los editores pueden registrar salidas de vehículos y mantenimientos en esta área.
                        </p>
                        
                        <!-- Agregar Editor -->
                        <div class="input-group mb-3">
                            <select class="form-select" id="addEditorSelect">
                                <option value="">-- Seleccionar usuario para agregar --</option>
                                <?php foreach ($availableUsers as $user): ?>
                                <option value="<?= $user['id'] ?>" 
                                        data-name="<?= htmlspecialchars($user['full_name'] ?? $user['username']) ?>"
                                        data-email="<?= htmlspecialchars($user['email']) ?>"
                                        data-image="<?= htmlspecialchars($user['profile_image'] ?? '') ?>">
                                    <?= htmlspecialchars($user['full_name'] ?? $user['username']) ?> 
                                    (<?= htmlspecialchars($user['email']) ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-info" type="button" onclick="addUserToRole('editor')">
                                <i class="bi bi-plus-lg me-1"></i>Agregar
                            </button>
                        </div>
                        
                        <!-- Lista de Editors -->
                        <div id="editorsList" class="user-list">
                            <div class="text-center text-muted py-3" id="noEditorsMsg">
                                <i class="bi bi-person-x fs-4 d-block mb-2"></i>
                                No hay editores asignados
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Datos ocultos para tracking -->
                <input type="hidden" id="currentAdmins" value="[]">
                <input type="hidden" id="currentEditors" value="[]">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="saveUsers()">
                    <i class="bi bi-check-lg me-1"></i>Guardar Cambios
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Confirmación de Eliminación -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="bi bi-exclamation-triangle me-2"></i>Confirmar Eliminación
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>¿Estás seguro de que deseas eliminar el área "<strong id="deleteAreaName"></strong>"?</p>
                <p class="text-muted small mb-0">Esta acción no se puede deshacer.</p>
            </div>
            <div class="modal-footer">
                <input type="hidden" id="deleteAreaId">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" onclick="deleteArea()">
                    <i class="bi bi-trash me-1"></i>Eliminar
                </button>
            </div>
        </div>
    </div>
</div>

<style>
/* Estilos para el selector de color */
.color-swatch {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    border: 2px solid transparent;
    cursor: pointer;
    transition: transform 0.2s, border-color 0.2s;
}

.color-swatch:hover {
    transform: scale(1.15);
}

.color-swatch.active {
    border-color: #212529;
    box-shadow: 0 0 0 2px white, 0 0 0 4px #212529;
}

.form-control-color {
    width: 50px;
    padding: 0.25rem;
}

.area-preview-card {
    transition: all 0.3s ease;
}

.area-card {
    transition: transform 0.2s, box-shadow 0.2s;
}

.area-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.15) !important;
}

.area-icon-large {
    width: 70px;
    height: 70px;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* Multi-select básico */
select[multiple] {
    min-height: 100px;
}

/* Estilos para lista de usuarios en modal */
.user-list {
    max-height: 300px;
    overflow-y: auto;
    border: 1px solid var(--bs-border-color);
    border-radius: 0.375rem;
}

.user-list-item {
    display: flex;
    align-items: center;
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--bs-border-color);
    transition: background-color 0.2s;
}

.user-list-item:last-child {
    border-bottom: none;
}

.user-list-item:hover {
    background-color: var(--bs-tertiary-bg);
}

.user-list-item .user-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    object-fit: cover;
    margin-right: 1rem;
    border: 2px solid var(--bs-border-color);
}

.user-list-item .user-avatar-placeholder {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    margin-right: 1rem;
}

.user-list-item .user-info {
    flex-grow: 1;
}

.user-list-item .user-name {
    font-weight: 500;
    margin-bottom: 0;
}

.user-list-item .user-email {
    font-size: 0.85rem;
    color: var(--bs-secondary-color);
    margin-bottom: 0;
}

.user-list-item .btn-remove {
    opacity: 0.6;
    transition: opacity 0.2s;
}

.user-list-item:hover .btn-remove {
    opacity: 1;
}

/* =====================================================
   TEMA OSCURO / DARK MODE - Areas.php
   ===================================================== */

[data-bs-theme="dark"] .area-card {
    border: 1px solid var(--bs-border-color);
}

[data-bs-theme="dark"] .area-card .card-body {
    background-color: var(--bs-body-bg);
}

[data-bs-theme="dark"] .area-preview-card .card-body {
    background-color: var(--bs-tertiary-bg);
}

[data-bs-theme="dark"] .color-swatch.active {
    border-color: #ffffff;
    box-shadow: 0 0 0 2px var(--bs-body-bg), 0 0 0 4px #ffffff;
}

[data-bs-theme="dark"] .btn-outline-secondary {
    color: var(--bs-body-color);
    border-color: var(--bs-border-color);
}

[data-bs-theme="dark"] .btn-outline-secondary:hover {
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-body-color);
}

[data-bs-theme="dark"] select[multiple] {
    background-color: var(--bs-body-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-body-color);
}

[data-bs-theme="dark"] select[multiple] option {
    background-color: var(--bs-body-bg);
    color: var(--bs-body-color);
}

[data-bs-theme="dark"] .form-control-color {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
}

[data-bs-theme="dark"] .text-truncate-2 {
    color: var(--bs-secondary-color);
}
</style>

<script>
// Variables globales
const baseUrl = '<?= BASE_URL ?>';
const csrfToken = '<?= generateCsrfToken() ?>';
let areaModal, usersModal, deleteModal;
let currentAreaData = null;

document.addEventListener('DOMContentLoaded', function() {
    // Inicializar modales
    areaModal = new bootstrap.Modal(document.getElementById('areaModal'));
    usersModal = new bootstrap.Modal(document.getElementById('usersModal'));
    deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
    
    // Eventos del formulario de área
    initAreaFormEvents();
});

function initAreaFormEvents() {
    const nameInput = document.getElementById('areaName');
    const descInput = document.getElementById('areaDescription');
    const colorInput = document.getElementById('areaColor');
    const colorHexInput = document.getElementById('areaColorHex');
    const logoInput = document.getElementById('areaLogo');
    const websiteInput = document.getElementById('areaWebsite');
    const previewHeader = document.getElementById('previewHeader');
    const previewName = document.getElementById('previewName');
    const previewDescription = document.getElementById('previewDescription');
    const previewLogo = document.getElementById('previewLogo');
    const previewWebsite = document.getElementById('previewWebsite');
    const colorSwatches = document.querySelectorAll('.color-swatch');
    const descCharCount = document.getElementById('descCharCount');
    
    // Actualizar preview del nombre
    nameInput?.addEventListener('input', function() {
        previewName.textContent = this.value || 'Nombre del Área';
    });
    
    // Actualizar preview de la descripción y contador
    descInput?.addEventListener('input', function() {
        previewDescription.textContent = this.value || 'Descripción del área...';
        descCharCount.textContent = this.value.length;
    });
    
    // Actualizar preview del color (desde color picker)
    colorInput?.addEventListener('input', function() {
        const color = this.value;
        previewHeader.style.backgroundColor = color;
        colorHexInput.value = color;
        updateActiveColorSwatch(color);
    });
    
    // Actualizar preview del color (desde input hex)
    colorHexInput?.addEventListener('input', function() {
        let color = this.value;
        if (/^#[0-9A-Fa-f]{6}$/.test(color)) {
            previewHeader.style.backgroundColor = color;
            colorInput.value = color;
            updateActiveColorSwatch(color);
        }
    });
    
    // Selección desde paleta de colores sugeridos
    colorSwatches.forEach(swatch => {
        swatch.addEventListener('click', function() {
            const color = this.dataset.color;
            colorInput.value = color;
            colorHexInput.value = color;
            previewHeader.style.backgroundColor = color;
            updateActiveColorSwatch(color);
        });
    });
    
    // Preview del logo
    logoInput?.addEventListener('change', function(e) {
        const file = e.target.files[0];
        const removeBtn = document.getElementById('removeLogoBtn');
        
        if (file) {
            // Validar tipo
            const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
            if (!allowedTypes.includes(file.type)) {
                showAlert('Tipo de archivo no permitido', 'danger');
                this.value = '';
                return;
            }
            
            // Validar tamaño
            if (file.size > 2 * 1024 * 1024) {
                showAlert('El archivo no debe superar 2MB', 'danger');
                this.value = '';
                return;
            }
            
            const reader = new FileReader();
            reader.onload = function(e) {
                previewLogo.innerHTML = `
                    <img src="${e.target.result}" 
                         class="rounded-circle mb-2" 
                         width="60" height="60" 
                         style="object-fit: cover; border: 3px solid rgba(255,255,255,0.3);">
                `;
            };
            reader.readAsDataURL(file);
            removeBtn.classList.remove('d-none');
        } else {
            previewLogo.innerHTML = '<i class="bi bi-building fs-1 mb-2 d-block"></i>';
            removeBtn.classList.add('d-none');
        }
    });
    
    // Preview del sitio web
    websiteInput?.addEventListener('input', function() {
        if (this.value.trim()) {
            previewWebsite.classList.remove('d-none');
        } else {
            previewWebsite.classList.add('d-none');
        }
    });
    
    // Envío del formulario
    document.getElementById('areaForm')?.addEventListener('submit', function(e) {
        e.preventDefault();
        saveArea();
    });
}

function updateActiveColorSwatch(color) {
    document.querySelectorAll('.color-swatch').forEach(s => s.classList.remove('active'));
    const activeSwatch = document.querySelector(`.color-swatch[data-color="${color}"]`);
    if (activeSwatch) activeSwatch.classList.add('active');
}

// Abrir modal para crear
function openCreateModal() {
    currentAreaData = null;
    document.getElementById('areaModalTitle').innerHTML = '<i class="bi bi-building-add me-2"></i>Nueva Área';
    document.getElementById('areaForm').reset();
    document.getElementById('areaId').value = '';
    document.getElementById('areaAction').value = 'create';
    document.getElementById('areaActiveContainer').classList.add('d-none');
    document.getElementById('currentLogo').classList.add('d-none');
    document.getElementById('removeLogoBtn').classList.add('d-none');
    
    // Limpiar selección de usuarios
    const adminsSelect = document.getElementById('areaFormAdmins');
    const editorsSelect = document.getElementById('areaFormEditors');
    Array.from(adminsSelect.options).forEach(opt => opt.selected = false);
    Array.from(editorsSelect.options).forEach(opt => opt.selected = false);
    
    // Resetear preview
    document.getElementById('previewHeader').style.backgroundColor = '#667eea';
    document.getElementById('previewName').textContent = 'Nombre del Área';
    document.getElementById('previewDescription').textContent = 'Descripción del área...';
    document.getElementById('previewLogo').innerHTML = '<i class="bi bi-building fs-1 mb-2 d-block"></i>';
    document.getElementById('previewWebsite').classList.add('d-none');
    document.getElementById('descCharCount').textContent = '0';
    
    // Resetear color picker
    document.getElementById('areaColor').value = '#667eea';
    document.getElementById('areaColorHex').value = '#667eea';
    updateActiveColorSwatch('#667eea');
    
    areaModal.show();
}

// Abrir modal para editar
async function openEditModal(areaId) {
    try {
        const response = await fetch(`${baseUrl}/api/areas.php?action=get&id=${areaId}`);
        const data = await response.json();
        
        if (!data.success) {
            showAlert(data.message || 'Error al cargar el área', 'danger');
            return;
        }
        
        currentAreaData = data.area;
        
        document.getElementById('areaModalTitle').innerHTML = '<i class="bi bi-building me-2"></i>Editar Área';
        document.getElementById('areaId').value = currentAreaData.id;
        document.getElementById('areaAction').value = 'update';
        document.getElementById('areaName').value = currentAreaData.name || '';
        document.getElementById('areaDescription').value = currentAreaData.description || '';
        document.getElementById('areaColor').value = currentAreaData.color || '#667eea';
        document.getElementById('areaColorHex').value = currentAreaData.color || '#667eea';
        document.getElementById('areaWebsite').value = currentAreaData.website || '';
        document.getElementById('areaActive').checked = currentAreaData.active !== false;
        document.getElementById('areaActiveContainer').classList.remove('d-none');
        document.getElementById('descCharCount').textContent = (currentAreaData.description || '').length;
        
        // Cargar usuarios asignados
        const admins = currentAreaData.admins || [];
        const editors = currentAreaData.editors || [];
        
        const adminsSelect = document.getElementById('areaFormAdmins');
        Array.from(adminsSelect.options).forEach(opt => {
            opt.selected = admins.includes(opt.value);
        });
        
        const editorsSelect = document.getElementById('areaFormEditors');
        Array.from(editorsSelect.options).forEach(opt => {
            opt.selected = editors.includes(opt.value);
        });
        
        // Preview
        document.getElementById('previewHeader').style.backgroundColor = currentAreaData.color || '#667eea';
        document.getElementById('previewName').textContent = currentAreaData.name || 'Nombre del Área';
        document.getElementById('previewDescription').textContent = currentAreaData.description || 'Descripción del área...';
        
        // Logo
        if (currentAreaData.logo) {
            document.getElementById('previewLogo').innerHTML = `
                <img src="${baseUrl}/${currentAreaData.logo}" 
                     class="rounded-circle mb-2" 
                     width="60" height="60" 
                     style="object-fit: cover; border: 3px solid rgba(255,255,255,0.3);">
            `;
            document.getElementById('currentLogo').classList.remove('d-none');
            document.getElementById('currentLogoName').textContent = currentAreaData.logo.split('/').pop();
            document.getElementById('removeLogoBtn').classList.remove('d-none');
        } else {
            document.getElementById('previewLogo').innerHTML = '<i class="bi bi-building fs-1 mb-2 d-block"></i>';
            document.getElementById('currentLogo').classList.add('d-none');
            document.getElementById('removeLogoBtn').classList.add('d-none');
        }
        
        // Website preview
        if (currentAreaData.website) {
            document.getElementById('previewWebsite').classList.remove('d-none');
        } else {
            document.getElementById('previewWebsite').classList.add('d-none');
        }
        
        updateActiveColorSwatch(currentAreaData.color || '#667eea');
        
        areaModal.show();
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al cargar el área', 'danger');
    }
}

// Guardar área
async function saveArea() {
    const form = document.getElementById('areaForm');
    const action = document.getElementById('areaAction').value;
    const areaId = document.getElementById('areaId').value;
    
    const saveBtn = document.getElementById('saveAreaBtn');
    const originalText = saveBtn.innerHTML;
    saveBtn.disabled = true;
    saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Guardando...';
    
    try {
        // Obtener usuarios seleccionados
        const admins = Array.from(document.getElementById('areaFormAdmins').selectedOptions).map(o => o.value);
        const editors = Array.from(document.getElementById('areaFormEditors').selectedOptions).map(o => o.value);
        
        // Remover de editors los que estén en admins (un usuario no puede ser ambos)
        const filteredEditors = editors.filter(e => !admins.includes(e));
        
        // Primero guardar datos del área
        const areaData = {
            action: action,
            csrf_token: csrfToken,
            name: document.getElementById('areaName').value,
            description: document.getElementById('areaDescription').value,
            color: document.getElementById('areaColor').value,
            website: document.getElementById('areaWebsite').value,
            admins: admins,
            editors: filteredEditors
        };
        
        if (action === 'update') {
            areaData.id = areaId;
            areaData.active = document.getElementById('areaActive').checked;
        }
        
        const response = await fetch(`${baseUrl}/api/areas.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(areaData)
        });
        
        const data = await response.json();
        
        if (!data.success) {
            showAlert(data.message || 'Error al guardar el área', 'danger');
            return;
        }
        
        const savedAreaId = data.area?.id || areaId;
        
        // Si hay un logo nuevo, subirlo
        const logoInput = document.getElementById('areaLogo');
        if (logoInput.files.length > 0) {
            const logoFormData = new FormData();
            logoFormData.append('action', 'upload_logo');
            logoFormData.append('csrf_token', csrfToken);
            logoFormData.append('id', savedAreaId);
            logoFormData.append('logo', logoInput.files[0]);
            
            const logoResponse = await fetch(`${baseUrl}/api/areas.php`, {
                method: 'POST',
                body: logoFormData
            });
            
            const logoData = await logoResponse.json();
            if (!logoData.success) {
                console.warn('Error al subir logo:', logoData.message);
            }
        }
        
        showAlert(action === 'create' ? 'Área creada exitosamente' : 'Área actualizada exitosamente', 'success');
        areaModal.hide();
        
        // Recargar página para ver cambios
        setTimeout(() => location.reload(), 1000);
        
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al guardar el área', 'danger');
    } finally {
        saveBtn.disabled = false;
        saveBtn.innerHTML = originalText;
    }
}

// Remover logo
async function removeLogo() {
    if (!currentAreaData?.id) {
        // Si es nueva área, solo limpiar el input
        document.getElementById('areaLogo').value = '';
        document.getElementById('previewLogo').innerHTML = '<i class="bi bi-building fs-1 mb-2 d-block"></i>';
        document.getElementById('removeLogoBtn').classList.add('d-none');
        document.getElementById('currentLogo').classList.add('d-none');
        return;
    }
    
    if (!confirm('¿Eliminar el logo de esta área?')) return;
    
    try {
        const response = await fetch(`${baseUrl}/api/areas.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                action: 'remove_logo',
                csrf_token: csrfToken,
                id: currentAreaData.id
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            document.getElementById('previewLogo').innerHTML = '<i class="bi bi-building fs-1 mb-2 d-block"></i>';
            document.getElementById('removeLogoBtn').classList.add('d-none');
            document.getElementById('currentLogo').classList.add('d-none');
            document.getElementById('areaLogo').value = '';
            currentAreaData.logo = null;
            showAlert('Logo eliminado', 'success');
        } else {
            showAlert(data.message || 'Error al eliminar logo', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al eliminar logo', 'danger');
    }
}

// Abrir modal de usuarios (mejorado)
async function openUsersModal(areaId) {
    try {
        const response = await fetch(`${baseUrl}/api/areas.php?action=get&id=${areaId}`);
        const data = await response.json();
        
        if (!data.success) {
            showAlert(data.message || 'Error al cargar el área', 'danger');
            return;
        }
        
        const area = data.area;
        document.getElementById('usersModalAreaName').textContent = area.name;
        document.getElementById('usersAreaId').value = areaId;
        
        // Guardar arrays actuales
        const admins = area.admins || [];
        const editors = area.editors || [];
        document.getElementById('currentAdmins').value = JSON.stringify(admins);
        document.getElementById('currentEditors').value = JSON.stringify(editors);
        
        // Renderizar listas
        renderUserList('admin', admins);
        renderUserList('editor', editors);
        
        // Actualizar contadores
        document.getElementById('adminsCount').textContent = admins.length;
        document.getElementById('editorsCount').textContent = editors.length;
        
        // Actualizar opciones disponibles en los selects
        updateAvailableUsers();
        
        usersModal.show();
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al cargar usuarios', 'danger');
    }
}

// Renderizar lista de usuarios
function renderUserList(role, userIds) {
    const listId = role === 'admin' ? 'adminsList' : 'editorsList';
    const noMsgId = role === 'admin' ? 'noAdminsMsg' : 'noEditorsMsg';
    const listEl = document.getElementById(listId);
    const selectId = role === 'admin' ? 'addAdminSelect' : 'addEditorSelect';
    const select = document.getElementById(selectId);
    
    // Limpiar lista actual (excepto el mensaje de vacío)
    listEl.querySelectorAll('.user-list-item').forEach(el => el.remove());
    
    if (userIds.length === 0) {
        document.getElementById(noMsgId).classList.remove('d-none');
        return;
    }
    
    document.getElementById(noMsgId).classList.add('d-none');
    
    userIds.forEach(userId => {
        // Buscar datos del usuario en el select
        const option = select.querySelector(`option[value="${userId}"]`);
        if (!option) return;
        
        const name = option.dataset.name || 'Usuario';
        const email = option.dataset.email || '';
        const image = option.dataset.image || '';
        const initial = name.charAt(0).toUpperCase();
        
        const itemHtml = `
            <div class="user-list-item" data-user-id="${userId}">
                ${image ? 
                    `<img src="${baseUrl}/${image}" class="user-avatar" alt="${name}">` :
                    `<div class="user-avatar-placeholder">${initial}</div>`
                }
                <div class="user-info">
                    <p class="user-name">${escapeHtml(name)}</p>
                    <p class="user-email">${escapeHtml(email)}</p>
                </div>
                <button type="button" class="btn btn-outline-danger btn-sm btn-remove" 
                        onclick="removeUserFromRole('${role}', '${userId}')" title="Eliminar">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        `;
        
        listEl.insertAdjacentHTML('beforeend', itemHtml);
    });
}

// Agregar usuario a un rol
function addUserToRole(role) {
    const selectId = role === 'admin' ? 'addAdminSelect' : 'addEditorSelect';
    const select = document.getElementById(selectId);
    const userId = select.value;
    
    if (!userId) {
        showAlert('Selecciona un usuario para agregar', 'warning');
        return;
    }
    
    // Obtener arrays actuales
    let admins = JSON.parse(document.getElementById('currentAdmins').value || '[]');
    let editors = JSON.parse(document.getElementById('currentEditors').value || '[]');
    
    // Verificar si ya está asignado
    if (admins.includes(userId) || editors.includes(userId)) {
        showAlert('El usuario ya está asignado a esta área', 'warning');
        return;
    }
    
    // Agregar al array correspondiente
    if (role === 'admin') {
        admins.push(userId);
        document.getElementById('currentAdmins').value = JSON.stringify(admins);
        document.getElementById('adminsCount').textContent = admins.length;
    } else {
        editors.push(userId);
        document.getElementById('currentEditors').value = JSON.stringify(editors);
        document.getElementById('editorsCount').textContent = editors.length;
    }
    
    // Re-renderizar lista
    renderUserList(role, role === 'admin' ? admins : editors);
    
    // Actualizar opciones disponibles
    updateAvailableUsers();
    
    // Limpiar select
    select.value = '';
}

// Eliminar usuario de un rol
function removeUserFromRole(role, userId) {
    let admins = JSON.parse(document.getElementById('currentAdmins').value || '[]');
    let editors = JSON.parse(document.getElementById('currentEditors').value || '[]');
    
    if (role === 'admin') {
        admins = admins.filter(id => id !== userId);
        document.getElementById('currentAdmins').value = JSON.stringify(admins);
        document.getElementById('adminsCount').textContent = admins.length;
        renderUserList('admin', admins);
    } else {
        editors = editors.filter(id => id !== userId);
        document.getElementById('currentEditors').value = JSON.stringify(editors);
        document.getElementById('editorsCount').textContent = editors.length;
        renderUserList('editor', editors);
    }
    
    // Actualizar opciones disponibles
    updateAvailableUsers();
}

// Actualizar qué usuarios están disponibles en los selects
function updateAvailableUsers() {
    const admins = JSON.parse(document.getElementById('currentAdmins').value || '[]');
    const editors = JSON.parse(document.getElementById('currentEditors').value || '[]');
    const assignedUsers = [...admins, ...editors];
    
    // Actualizar ambos selects
    ['addAdminSelect', 'addEditorSelect'].forEach(selectId => {
        const select = document.getElementById(selectId);
        Array.from(select.options).forEach(opt => {
            if (opt.value) {
                opt.disabled = assignedUsers.includes(opt.value);
                opt.style.display = assignedUsers.includes(opt.value) ? 'none' : '';
            }
        });
    });
}

// Función de escape HTML
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Guardar usuarios (mejorado)
async function saveUsers() {
    const areaId = document.getElementById('usersAreaId').value;
    const admins = JSON.parse(document.getElementById('currentAdmins').value || '[]');
    const editors = JSON.parse(document.getElementById('currentEditors').value || '[]');
    
    try {
        const response = await fetch(`${baseUrl}/api/areas.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                action: 'update_users',
                csrf_token: csrfToken,
                id: areaId,
                admins: admins,
                editors: editors
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showAlert('Usuarios actualizados exitosamente', 'success');
            usersModal.hide();
            setTimeout(() => location.reload(), 1000);
        } else {
            showAlert(data.message || 'Error al actualizar usuarios', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al actualizar usuarios', 'danger');
    }
}

// Confirmar eliminación
function confirmDelete(areaId, areaName) {
    document.getElementById('deleteAreaId').value = areaId;
    document.getElementById('deleteAreaName').textContent = areaName;
    deleteModal.show();
}

// Eliminar área
async function deleteArea() {
    const areaId = document.getElementById('deleteAreaId').value;
    
    try {
        const response = await fetch(`${baseUrl}/api/areas.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                action: 'delete',
                csrf_token: csrfToken,
                id: areaId,
                permanent: true
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showAlert('Área eliminada exitosamente', 'success');
            deleteModal.hide();
            
            // Remover tarjeta del DOM
            const card = document.getElementById(`area-card-${areaId}`);
            if (card) {
                card.remove();
            }
            
            // Verificar si no quedan áreas
            const grid = document.getElementById('areasGrid');
            if (grid.children.length === 0) {
                location.reload();
            }
        } else {
            showAlert(data.message || 'Error al eliminar el área', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al eliminar el área', 'danger');
    }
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
