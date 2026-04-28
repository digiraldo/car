<?php
/**
 * vehicles.php - Gestión de Vehículos
 * 
 * Página para listar, crear, editar y eliminar vehículos.
 * Los vehículos se filtran según el área seleccionada y
 * los permisos del usuario (RBAC).
 * 
 * Permisos:
 * - Owner: Acceso total a todos los vehículos
 * - Admin: CRUD en vehículos de sus áreas
 * - Editor: Solo visualización y cambio de estado
 */
require_once __DIR__ . '/config.php';

// Verificar autenticación y selección de área
Middleware::requireAuth();
Middleware::requireAreaSelection();

// Obtener contexto del usuario
$userRole = Middleware::getUserRole();
$userId = Middleware::getUserId();
$isOwner = Middleware::isOwner();
$selectedAreaId = $_SESSION['selected_area_id'] ?? null;
$selectedArea = Middleware::getSelectedArea();
$selectedAreaName = $selectedArea ? $selectedArea['name'] : 'Todas las áreas';

// Obtener rol contextual del usuario en el área seleccionada
$contextualRole = Middleware::getUserRoleInSelectedArea();
$isPrimaryAdmin = $contextualRole === 'primary_admin';
$isAdmin = $contextualRole === 'admin';
$isEditor = $contextualRole === 'editor';
$canManageDrivers = $isOwner || $isPrimaryAdmin; // Owner y Admin Principal pueden gestionar conductores
$canViewQR = $isOwner || $isPrimaryAdmin || $isAdmin || $isEditor; // Todos los roles pueden ver QR

// Verificar permisos para crear/editar
$canCreate = Middleware::can('create_vehicles', $selectedAreaId);
$canEdit = Middleware::can('edit_vehicles', $selectedAreaId);
$canDelete = Middleware::can('delete_vehicles', $selectedAreaId);

// Instanciar managers
$vehicleManager = new VehicleManager();
$areaManager = new AreaManager();

// Obtener IDs de vehículos accesibles
if ($selectedAreaId) {
    $accessibleVehicleIds = $areaManager->getVehicleIds($selectedAreaId);
} else {
    $accessibleVehicleIds = Middleware::getUserVehicleIds();
}

// Obtener vehículos
$allVehicles = $vehicleManager->getAll();

if ($isOwner && !$selectedAreaId) {
    // Owner ve todos los vehículos
    $vehicles = $allVehicles;
} else {
    // Filtrar por área o vehículos accesibles
    $vehicles = array_filter($allVehicles, fn($v) => in_array($v['id'], $accessibleVehicleIds));
    $vehicles = array_values($vehicles);
}

// Añadir información del área y conductor a cada vehículo
$authManager = new AuthManager();
foreach ($vehicles as $key => $vehicle) {
    if (!empty($vehicle['area_id'])) {
        $area = $areaManager->getById($vehicle['area_id']);
        $vehicles[$key]['area_name'] = $area ? $area['name'] : 'Área desconocida';
        $vehicles[$key]['area_color'] = $area ? ($area['color'] ?? '#667eea') : '#667eea';
    } else {
        $vehicles[$key]['area_name'] = 'Sin asignar';
        $vehicles[$key]['area_color'] = '#6c757d';
    }
    
    // Agregar información del conductor asignado
    if (!empty($vehicle['assigned_driver_id'])) {
        $driver = $authManager->getUserById($vehicle['assigned_driver_id']);
        if ($driver) {
            $vehicles[$key]['assigned_driver'] = [
                'id' => $driver['id'],
                'username' => $driver['username'],
                'full_name' => $driver['full_name'] ?? $driver['username'],
                'email' => $driver['email'] ?? '',
                'phone' => $driver['phone'] ?? ''
            ];
        }
    }
}

// Obtener áreas disponibles para el formulario
$availableAreas = $isOwner ? $areaManager->getAll(true) : Middleware::getUserAdminAreas();

// Obtener tipos y opciones para los selects
$vehicleTypes = VehicleManager::getVehicleTypes();
$fuelTypes = VehicleManager::getFuelTypes();
$transmissionTypes = VehicleManager::getTransmissionTypes();
$statusTypes = VehicleManager::getVehicleStatuses();

// Estadísticas
$stats = $vehicleManager->getStats($isOwner && !$selectedAreaId ? null : $accessibleVehicleIds);

$pageTitle = 'Vehículos';

// Incluir header
include ROOT_PATH . '/views/layout/header.php';
?>

<style>
/* Asegurar scroll en modal de vehículos */
#vehicleModal .modal-body {
    max-height: calc(100vh - 210px);
    overflow-y: auto;
}

#viewVehicleModal .modal-body {
    max-height: calc(100vh - 180px);
    overflow-y: auto;
}

/* Mejorar visualización del scroll en modales */
.modal-body::-webkit-scrollbar {
    width: 8px;
}

.modal-body::-webkit-scrollbar-track {
    background: var(--bs-tertiary-bg, #f8f9fa);
    border-radius: 4px;
}

.modal-body::-webkit-scrollbar-thumb {
    background: var(--bs-secondary-bg, #dee2e6);
    border-radius: 4px;
}

.modal-body::-webkit-scrollbar-thumb:hover {
    background: var(--bs-secondary, #6c757d);
}

/* Zona de subida de fotos */
.upload-zone {
    border-color: var(--bs-secondary) !important;
    background: var(--bs-tertiary-bg, #f8f9fa);
}

.upload-zone:hover,
.upload-zone.drag-over {
    border-color: var(--bs-primary) !important;
    background: rgba(var(--bs-primary-rgb), 0.1);
}

.upload-zone.drag-over {
    transform: scale(1.02);
}

/* Vista previa de fotos */
.photo-preview-item {
    position: relative;
    overflow: hidden;
    border-radius: 0.5rem;
}

.photo-preview-item img {
    width: 100%;
    height: 100px;
    object-fit: cover;
    transition: transform 0.3s;
}

.photo-preview-item:hover img {
    transform: scale(1.05);
}

.photo-preview-item .photo-remove-btn {
    position: absolute;
    top: 5px;
    right: 5px;
    width: 24px;
    height: 24px;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.3s;
}

.photo-preview-item:hover .photo-remove-btn {
    opacity: 1;
}

/* Fotos existentes */
.existing-photo-item {
    position: relative;
    overflow: hidden;
    border-radius: 0.5rem;
    border: 2px solid var(--bs-border-color);
}

.existing-photo-item img {
    width: 100%;
    height: 100px;
    object-fit: cover;
}

.existing-photo-item .photo-delete-btn {
    position: absolute;
    top: 5px;
    right: 5px;
    width: 24px;
    height: 24px;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.3s;
}

.existing-photo-item:hover .photo-delete-btn {
    opacity: 1;
}

.existing-photo-item.deleting {
    opacity: 0.5;
    pointer-events: none;
}
</style>

<div class="container-fluid py-4">
    <!-- Encabezado -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h1 class="h3 mb-0">
                <i class="bi bi-car-front me-2"></i>Vehículos
            </h1>
            <p class="text-muted mb-0">
                <?php if ($selectedAreaId): ?>
                    Área: <strong><?= htmlspecialchars($selectedAreaName) ?></strong>
                <?php else: ?>
                    Mostrando todos los vehículos
                <?php endif; ?>
                <span class="badge bg-secondary ms-2"><?= count($vehicles) ?> vehículo(s)</span>
            </p>
        </div>
        
        <div class="d-flex gap-2">
            <?php if ($canCreate): ?>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#vehicleModal" onclick="openCreateModal()">
                <i class="bi bi-plus-circle me-2"></i>Nuevo Vehículo
            </button>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Tarjetas de estadísticas -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h2 mb-0 text-primary"><?= $stats['total'] ?></div>
                    <small class="text-muted">Total</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h2 mb-0 text-success"><?= $stats['available'] ?></div>
                    <small class="text-muted">Disponibles</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h2 mb-0 text-warning"><?= $stats['rented'] ?></div>
                    <small class="text-muted">En Uso</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h2 mb-0 text-danger"><?= $stats['maintenance'] ?></div>
                    <small class="text-muted">Mantenimiento</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h2 mb-0 text-secondary"><?= $stats['unavailable'] ?? 0 ?></div>
                    <small class="text-muted">No Disponibles</small>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filtros rápidos -->
    <div class="card mb-4">
        <div class="card-body py-2">
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <span class="text-muted me-2">Filtrar:</span>
                <button type="button" class="btn btn-sm btn-outline-secondary filter-btn active" data-status="all">
                    <i class="bi bi-grid me-1"></i>Todos
                </button>
                <button type="button" class="btn btn-sm btn-outline-success filter-btn" data-status="available">
                    <i class="bi bi-check-circle me-1"></i>Disponibles
                </button>
                <button type="button" class="btn btn-sm btn-outline-warning filter-btn" data-status="rented">
                    <i class="bi bi-key me-1"></i>En Uso
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger filter-btn" data-status="maintenance">
                    <i class="bi bi-tools me-1"></i>Mantenimiento
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary filter-btn" data-status="unavailable">
                    <i class="bi bi-x-circle me-1"></i>No Disponibles
                </button>
            </div>
        </div>
    </div>
    
    <!-- Tabla de vehículos -->
    <div class="card">
        <div class="card-body">
            <?php if (empty($vehicles)): ?>
            <div class="text-center py-5">
                <i class="bi bi-car-front fs-1 text-muted d-block mb-3"></i>
                <h5 class="text-muted">No hay vehículos registrados</h5>
                <p class="text-muted">
                    <?php if ($selectedAreaId): ?>
                        No hay vehículos asignados a esta área.
                    <?php else: ?>
                        Aún no se han registrado vehículos en el sistema.
                    <?php endif; ?>
                </p>
                <?php if ($canCreate): ?>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#vehicleModal" onclick="openCreateModal()">
                    <i class="bi bi-plus-circle me-2"></i>Agregar Primer Vehículo
                </button>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="table-responsive">
                <table id="vehiclesTable" class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th data-bs-toggle="tooltip" title="Marca, modelo y año del vehículo">Vehículo</th>
                            <th data-bs-toggle="tooltip" title="Número de placa de identificación">Placa</th>
                            <th data-bs-toggle="tooltip" title="Clasificación del vehículo (Sedan, SUV, etc.)">Tipo</th>
                            <th data-bs-toggle="tooltip" title="Estado actual: Disponible, En Uso, Mantenimiento o No Disponible">Estado</th>
                            <th data-bs-toggle="tooltip" title="Área organizacional asignada">Área</th>
                            <th data-bs-toggle="tooltip" title="Kilometraje actual registrado">Kilometraje</th>
                            <th class="text-end" data-bs-toggle="tooltip" title="Ver, editar, asignar conductor, QR y más">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vehicles as $vehicle): ?>
                        <tr data-vehicle-id="<?= htmlspecialchars($vehicle['id']) ?>" data-status="<?= htmlspecialchars($vehicle['status'] ?? 'available') ?>">
                            <td>
                                <div class="d-flex align-items-center">
                                    <?php if (!empty($vehicle['photos'][0])): ?>
                                    <img src="<?= BASE_URL ?>/<?= htmlspecialchars($vehicle['photos'][0]) ?>" 
                                         alt="<?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model']) ?>"
                                         class="rounded me-3"
                                         style="width: 50px; height: 50px; object-fit: cover;">
                                    <?php else: ?>
                                    <div class="bg-secondary rounded me-3 d-flex align-items-center justify-content-center"
                                         style="width: 50px; height: 50px;">
                                        <i class="bi bi-car-front text-white"></i>
                                    </div>
                                    <?php endif; ?>
                                    <div>
                                        <strong><?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model']) ?></strong>
                                        <br>
                                        <small class="text-muted"><?= htmlspecialchars($vehicle['year'] ?? '') ?> • <?= htmlspecialchars($vehicle['color'] ?? '') ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-dark fs-6"><?= htmlspecialchars($vehicle['plate']) ?></span>
                            </td>
                            <td>
                                <?= htmlspecialchars($vehicleTypes[$vehicle['type'] ?? 'sedan'] ?? $vehicle['type']) ?>
                            </td>
                            <td>
                                <?php 
                                $status = $vehicle['status'] ?? 'available';
                                $statusInfo = $statusTypes[$status] ?? $statusTypes['available'];
                                ?>
                                <span class="badge bg-<?= $statusInfo['color'] ?>">
                                    <i class="bi bi-<?= $statusInfo['icon'] ?> me-1"></i>
                                    <?= $statusInfo['label'] ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge" style="background-color: <?= htmlspecialchars($vehicle['area_color']) ?>;">
                                    <?= htmlspecialchars($vehicle['area_name']) ?>
                                </span>
                            </td>
                            <td>
                                <?= number_format($vehicle['mileage'] ?? 0) ?> km
                            </td>
                            <td class="text-end">
                                <div class="btn-group">
                                    <button type="button" class="btn btn-sm btn-outline-primary" 
                                            onclick="viewVehicle('<?= htmlspecialchars($vehicle['id']) ?>')"
                                            data-bs-toggle="tooltip" data-bs-placement="top" title="Ver detalles">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <?php if ($canEdit && $vehicle['status'] !== 'unavailable'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" 
                                            onclick="editVehicle('<?= htmlspecialchars($vehicle['id']) ?>')"
                                            data-bs-toggle="tooltip" data-bs-placement="top" title="Editar">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($vehicle['status'] === 'unavailable'): ?>
                                        <?php if ($isOwner): ?>
                                        <!-- Restaurar - Solo Owner -->
                                        <button type="button" class="btn btn-sm btn-outline-success" 
                                                onclick="openRestoreModal('<?= htmlspecialchars($vehicle['id']) ?>', '<?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model']) ?> (<?= htmlspecialchars($vehicle['plate']) ?>)', <?= htmlspecialchars(json_encode($vehicle['unavailable_info'] ?? [])) ?>)"
                                                data-bs-toggle="tooltip" data-bs-placement="top" title="Restaurar vehículo">
                                            <i class="bi bi-arrow-counterclockwise"></i>
                                        </button>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php if ($canDelete && $vehicle['status'] === 'available'): ?>
                                        <!-- Dar de Baja -->
                                        <button type="button" class="btn btn-sm btn-outline-secondary" 
                                                onclick="openUnavailableModal('<?= htmlspecialchars($vehicle['id']) ?>', '<?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model']) ?> (<?= htmlspecialchars($vehicle['plate']) ?>)', <?= (int)($vehicle['mileage'] ?? 0) ?>)"
                                                data-bs-toggle="tooltip" data-bs-placement="top" title="Dar de baja">
                                            <i class="bi bi-x-circle"></i>
                                        </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($isOwner && $vehicle['status'] === 'available'): ?>
                                        <!-- Transferir - Solo Owner -->
                                        <button type="button" class="btn btn-sm btn-outline-info" 
                                                onclick="openTransferModal('<?= htmlspecialchars($vehicle['id']) ?>', '<?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model']) ?>', '<?= htmlspecialchars($vehicle['plate']) ?>', '<?= htmlspecialchars($vehicle['area_id'] ?? '') ?>', '<?= htmlspecialchars($vehicle['area_name'] ?? 'Sin asignar') ?>', '<?= htmlspecialchars($vehicle['area_color'] ?? '#6c757d') ?>', '<?= htmlspecialchars($vehicle['photos'][0] ?? '') ?>')"
                                                data-bs-toggle="tooltip" data-bs-placement="top" title="Transferir a otra área">
                                            <i class="bi bi-arrow-left-right"></i>
                                        </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($canManageDrivers): ?>
                                        <!-- Asignar Conductor - Owner y Admin Principal -->
                                        <?php 
                                        $hasDriver = !empty($vehicle['assigned_driver']);
                                        $driverName = $hasDriver ? ($vehicle['assigned_driver']['full_name'] ?? $vehicle['assigned_driver']['username']) : '';
                                        ?>
                                        <button type="button" class="btn btn-sm <?= $hasDriver ? 'btn-warning' : 'btn-outline-warning' ?>" 
                                                onclick="openDriverModal('<?= htmlspecialchars($vehicle['id']) ?>', '<?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model']) ?>', '<?= htmlspecialchars($vehicle['plate']) ?>', '<?= htmlspecialchars($vehicle['photos'][0] ?? '') ?>', <?= htmlspecialchars(json_encode($vehicle['assigned_driver'] ?? null)) ?>)"
                                                data-bs-toggle="tooltip" data-bs-placement="top" title="<?= $hasDriver ? 'Conductor: ' . htmlspecialchars($driverName) : 'Asignar conductor' ?>">
                                            <i class="bi bi-<?= $hasDriver ? 'person-check' : 'person-plus' ?>"></i>
                                            <?php if ($hasDriver): ?>
                                            <span class="d-none d-xl-inline ms-1"><?= htmlspecialchars(mb_substr($driverName, 0, 10)) ?><?= mb_strlen($driverName) > 10 ? '...' : '' ?></span>
                                            <?php endif; ?>
                                        </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($canViewQR): ?>
                                        <!-- Código QR - Visible para todos los roles -->
                                        <button type="button" class="btn btn-sm btn-outline-dark" 
                                                onclick="openQRModal('<?= htmlspecialchars($vehicle['id']) ?>', '<?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model']) ?>', '<?= htmlspecialchars($vehicle['plate']) ?>')"
                                                data-bs-toggle="tooltip" data-bs-placement="top" title="Ver código QR">
                                            <i class="bi bi-qr-code"></i>
                                        </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($canDelete): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" 
                                                onclick="deleteVehicle('<?= htmlspecialchars($vehicle['id']) ?>', '<?= htmlspecialchars($vehicle['plate']) ?>')"
                                                data-bs-toggle="tooltip" data-bs-placement="top" title="Eliminar">
                                            <i class="bi bi-trash"></i>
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
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Crear/Editar Vehículo -->
<div class="modal fade" id="vehicleModal" tabindex="-1" aria-labelledby="vehicleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form id="vehicleForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="id" id="vehicleId">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="vehicleModalLabel">
                        <i class="bi bi-car-front me-2"></i>
                        <span id="modalTitle">Nuevo Vehículo</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                
                <div class="modal-body">
                    <!-- Información Básica -->
                    <div class="row g-3 mb-4">
                        <div class="col-12">
                            <h6 class="text-primary mb-3">
                                <i class="bi bi-info-circle me-2"></i>Información Básica
                            </h6>
                        </div>
                        
                        <div class="col-md-4">
                            <label for="vehiclePlate" class="form-label">Placa <span class="text-danger">*</span></label>
                            <input type="text" class="form-control text-uppercase" id="vehiclePlate" name="plate" 
                                   required maxlength="10" placeholder="ABC-123">
                        </div>
                        
                        <div class="col-md-4">
                            <label for="vehicleBrand" class="form-label">Marca <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="vehicleBrand" name="brand" 
                                   required placeholder="Toyota, Chevrolet, Ford...">
                        </div>
                        
                        <div class="col-md-4">
                            <label for="vehicleModel" class="form-label">Modelo <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="vehicleModel" name="model" 
                                   required placeholder="Corolla, Spark, Ranger...">
                        </div>
                        
                        <div class="col-md-3">
                            <label for="vehicleYear" class="form-label">Año</label>
                            <input type="number" class="form-control" id="vehicleYear" name="year" 
                                   min="1900" max="<?= date('Y') + 1 ?>" value="<?= date('Y') ?>">
                        </div>
                        
                        <div class="col-md-3">
                            <label for="vehicleColor" class="form-label">Color</label>
                            <input type="text" class="form-control" id="vehicleColor" name="color" 
                                   placeholder="Blanco, Negro, Rojo...">
                        </div>
                        
                        <div class="col-md-3">
                            <label for="vehicleType" class="form-label">Tipo</label>
                            <select class="form-select" id="vehicleType" name="type">
                                <?php foreach ($vehicleTypes as $value => $label): ?>
                                <option value="<?= $value ?>"><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-3">
                            <label for="vehicleVin" class="form-label">VIN</label>
                            <input type="text" class="form-control" id="vehicleVin" name="vin" 
                                   maxlength="17" placeholder="Número de chasis">
                        </div>
                    </div>
                    
                    <!-- Especificaciones -->
                    <div class="row g-3 mb-4">
                        <div class="col-12">
                            <h6 class="text-primary mb-3">
                                <i class="bi bi-gear me-2"></i>Especificaciones
                            </h6>
                        </div>
                        
                        <div class="col-md-4">
                            <label for="vehicleFuelType" class="form-label">Tipo de Combustible</label>
                            <select class="form-select" id="vehicleFuelType" name="fuel_type">
                                <?php foreach ($fuelTypes as $value => $label): ?>
                                <option value="<?= $value ?>"><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-4">
                            <label for="vehicleTransmission" class="form-label">Transmisión</label>
                            <select class="form-select" id="vehicleTransmission" name="transmission">
                                <?php foreach ($transmissionTypes as $value => $label): ?>
                                <option value="<?= $value ?>"><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-4">
                            <label for="vehicleMileage" class="form-label">Kilometraje</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="vehicleMileage" name="mileage" 
                                       min="0" value="0">
                                <span class="input-group-text">km</span>
                            </div>
                        </div>
                        
                        <div class="col-md-4">
                            <label for="vehicleRatePerKm" class="form-label">Tarifa por Km</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="vehicleRatePerKm" name="rate_per_km" 
                                       min="0" step="0.01" value="0">
                            </div>
                        </div>
                        
                        <div class="col-md-8">
                            <label for="vehicleArea" class="form-label">Área Asignada</label>
                            <select class="form-select" id="vehicleArea" name="area_id" <?= !$canCreate && !$isOwner ? 'disabled' : '' ?>>
                                <?php if ($isOwner): ?>
                                <option value="">Sin asignar</option>
                                <?php endif; ?>
                                <?php foreach ($availableAreas as $area): ?>
                                <option value="<?= htmlspecialchars($area['id']) ?>" 
                                        data-color="<?= htmlspecialchars($area['color'] ?? '#667eea') ?>"
                                        <?= $selectedAreaId === $area['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($area['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <!-- Fotos del Vehículo -->
                    <div class="row g-3 mb-4">
                        <div class="col-12">
                            <h6 class="text-primary mb-3">
                                <i class="bi bi-camera me-2"></i>Fotos del Vehículo
                            </h6>
                        </div>
                        
                        <!-- Contenedor de fotos existentes (solo visible en edición) -->
                        <div class="col-12" id="existingPhotosContainer" style="display: none;">
                            <label class="form-label">Fotos Actuales</label>
                            <div class="row g-2" id="existingPhotosGrid">
                                <!-- Se llenará dinámicamente -->
                            </div>
                        </div>
                        
                        <!-- Subir nuevas fotos -->
                        <div class="col-12">
                            <label for="vehiclePhotos" class="form-label">
                                <span id="photoLabelText">Agregar Fotos</span>
                                <small class="text-muted ms-2">(Máx. 2MB por imagen, formatos: JPG, PNG, GIF, WebP)</small>
                            </label>
                            <div class="upload-zone p-4 border border-2 border-dashed rounded text-center" 
                                 id="uploadZone" style="cursor: pointer; transition: all 0.3s;">
                                <input type="file" class="d-none" id="vehiclePhotos" name="photos[]" 
                                       multiple accept="image/jpeg,image/png,image/gif,image/webp">
                                <i class="bi bi-cloud-upload fs-1 text-muted mb-2 d-block"></i>
                                <p class="mb-1 text-muted">Arrastra las imágenes aquí o haz clic para seleccionar</p>
                                <small class="text-muted">Puedes seleccionar múltiples imágenes</small>
                            </div>
                        </div>
                        
                        <!-- Vista previa de nuevas fotos -->
                        <div class="col-12" id="photoPreviewContainer" style="display: none;">
                            <label class="form-label">Vista Previa</label>
                            <div class="row g-2" id="photoPreviewGrid">
                                <!-- Se llenará dinámicamente -->
                            </div>
                        </div>
                    </div>
                    
                    <!-- Notas -->
                    <div class="row g-3">
                        <div class="col-12">
                            <h6 class="text-primary mb-3">
                                <i class="bi bi-journal-text me-2"></i>Notas Adicionales
                            </h6>
                        </div>
                        
                        <div class="col-12">
                            <textarea class="form-control" id="vehicleNotes" name="notes" rows="3" 
                                      placeholder="Información adicional sobre el vehículo..."></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="bi bi-x-circle me-1"></i>Cancelar
                    </button>
                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <i class="bi bi-check-circle me-1"></i>
                        <span id="submitBtnText">Guardar</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Ver Detalles -->
<div class="modal fade" id="viewVehicleModal" tabindex="-1" aria-labelledby="viewVehicleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="viewVehicleModalLabel">
                    <i class="bi bi-car-front me-2"></i>Detalles del Vehículo
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="viewVehicleContent">
                <!-- Contenido cargado dinámicamente -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <?php if ($canEdit): ?>
                <button type="button" class="btn btn-primary" id="editFromViewBtn">
                    <i class="bi bi-pencil me-1"></i>Editar
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal Confirmación de Eliminación -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body text-center pt-0">
                <i class="bi bi-exclamation-triangle text-danger" style="font-size: 4rem;"></i>
                <h4 class="mt-3">¿Eliminar vehículo?</h4>
                <p class="text-muted mb-0">
                    Estás a punto de eliminar el vehículo con placa 
                    <strong id="deleteVehiclePlate" class="text-dark"></strong>
                </p>
                <p class="text-muted small">Esta acción no se puede deshacer.</p>
            </div>
            <div class="modal-footer border-0 justify-content-center">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">
                    <i class="bi bi-trash me-1"></i>Eliminar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Dar de Baja Vehículo -->
<div class="modal fade" id="unavailableModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title">
                    <i class="bi bi-x-circle me-2"></i>Dar de Baja Vehículo
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    <strong>Atención:</strong> El vehículo <strong id="unavailableVehicleName"></strong> será marcado como no disponible.
                </div>
                
                <div class="mb-3">
                    <label for="unavailableReason" class="form-label">Motivo de baja <span class="text-danger">*</span></label>
                    <select class="form-select" id="unavailableReason" required>
                        <option value="">Seleccionar motivo...</option>
                        <?php foreach (VehicleManager::getUnavailableReasons() as $value => $label): ?>
                        <option value="<?= $value ?>"><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label for="unavailableMileage" class="form-label">Kilometraje final</label>
                    <div class="input-group">
                        <input type="number" class="form-control" id="unavailableMileage" min="0" placeholder="Kilometraje actual">
                        <span class="input-group-text">km</span>
                    </div>
                    <small class="text-muted">Se usará el kilometraje actual si no se especifica</small>
                </div>
                
                <div class="mb-3">
                    <label for="unavailableNotes" class="form-label">Notas / Observaciones</label>
                    <textarea class="form-control" id="unavailableNotes" rows="3" placeholder="Información adicional sobre la baja..."></textarea>
                </div>
                
                <div class="alert alert-info small mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    <strong>Nota:</strong> El historial del vehículo se conservará pero no podrá registrar nuevas operaciones. Solo el propietario puede restaurar vehículos dados de baja.
                </div>
                
                <input type="hidden" id="unavailableVehicleId">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" onclick="confirmMarkUnavailable()">
                    <i class="bi bi-x-circle me-1"></i>Confirmar Baja
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Restaurar Vehículo -->
<div class="modal fade" id="restoreModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title">
                    <i class="bi bi-arrow-counterclockwise me-2"></i>Restaurar Vehículo
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body text-center">
                <i class="bi bi-arrow-counterclockwise text-success" style="font-size: 4rem;"></i>
                <h5 class="mt-3">¿Restaurar vehículo?</h5>
                <p class="text-muted mb-2">
                    El vehículo <strong id="restoreVehicleName"></strong> será restaurado y estará disponible nuevamente.
                </p>
                <div id="restoreUnavailableInfo" class="text-start bg-light p-3 rounded small">
                    <!-- Info de baja se llena dinámicamente -->
                </div>
                <input type="hidden" id="restoreVehicleId">
            </div>
            <div class="modal-footer justify-content-center">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success" onclick="confirmRestore()">
                    <i class="bi bi-check-lg me-1"></i>Restaurar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Transferir Vehículo -->
<div class="modal fade" id="transferModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="bi bi-arrow-left-right me-2"></i>Transferir Vehículo
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-center mb-4">
                    <div id="transferVehiclePhoto" class="bg-secondary rounded me-3 d-flex align-items-center justify-content-center" style="width: 60px; height: 60px; overflow: hidden;">
                        <i class="bi bi-car-front text-white fs-4"></i>
                    </div>
                    <div>
                        <h6 class="mb-0" id="transferVehicleName"></h6>
                        <span class="badge bg-dark" id="transferVehiclePlate"></span>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label fw-bold">Área actual:</label>
                    <div class="d-flex align-items-center">
                        <span class="badge me-2" id="transferCurrentAreaBadge" style="width: 16px; height: 16px;"></span>
                        <span id="transferCurrentAreaName">Sin asignar</span>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="transferTargetArea" class="form-label fw-bold">Transferir a: <span class="text-danger">*</span></label>
                    <select class="form-select" id="transferTargetArea" required>
                        <option value="">Seleccionar área destino...</option>
                        <?php foreach ($areaManager->getAll(true) as $area): ?>
                        <option value="<?= htmlspecialchars($area['id']) ?>" data-color="<?= htmlspecialchars($area['color'] ?? '#667eea') ?>">
                            <?= htmlspecialchars($area['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label for="transferReason" class="form-label">Motivo (opcional)</label>
                    <textarea class="form-control" id="transferReason" rows="2" placeholder="Razón de la transferencia..."></textarea>
                </div>
                
                <div class="alert alert-info small mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    El historial de rentas y mantenimientos se conservará intacto.
                </div>
                
                <input type="hidden" id="transferVehicleId">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="confirmTransfer()">
                    <i class="bi bi-arrow-left-right me-1"></i>Transferir
                </button>
            </div>
        </div>
    </div>
</div>

<?php if ($canManageDrivers): ?>
<!-- Modal Asignar Conductor -->
<div class="modal fade" id="driverModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title">
                    <i class="bi bi-truck me-2"></i>Asignar Conductor
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <!-- Info del vehículo -->
                <div class="d-flex align-items-center mb-4 p-3 bg-light rounded">
                    <div id="driverVehiclePhoto" class="bg-secondary rounded me-3 d-flex align-items-center justify-content-center" style="width: 70px; height: 70px; overflow: hidden;">
                        <i class="bi bi-car-front text-white fs-3"></i>
                    </div>
                    <div>
                        <h5 class="mb-1" id="driverVehicleName"></h5>
                        <span class="badge bg-dark fs-6" id="driverVehiclePlate"></span>
                    </div>
                </div>
                
                <!-- Conductor actual (si existe) -->
                <div class="mb-4" id="currentDriverContainer" style="display: none;">
                    <label class="form-label fw-bold text-success">
                        <i class="bi bi-check-circle me-1"></i>Conductor asignado actualmente:
                    </label>
                    <div class="d-flex align-items-center justify-content-between p-3 border border-success rounded bg-success bg-opacity-10">
                        <div class="d-flex align-items-center">
                            <div id="currentDriverAvatar" class="rounded-circle bg-warning d-flex align-items-center justify-content-center me-3" style="width: 50px; height: 50px;">
                                <i class="bi bi-person-fill fs-4"></i>
                            </div>
                            <div>
                                <strong id="currentDriverName">Sin asignar</strong>
                                <br>
                                <small class="text-muted" id="currentDriverUsername">@username</small>
                            </div>
                        </div>
                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="unassignDriver()">
                            <i class="bi bi-x-circle me-1"></i>Quitar
                        </button>
                    </div>
                </div>
                
                <!-- Selector de conductor -->
                <div class="mb-3" id="selectDriverContainer">
                    <label for="selectDriver" class="form-label fw-bold">
                        <i class="bi bi-person-plus me-1"></i>Seleccionar Conductor:
                    </label>
                    <select class="form-select form-select-lg" id="selectDriver">
                        <option value="">-- Seleccionar conductor --</option>
                        <!-- Se llena dinámicamente -->
                    </select>
                </div>
                
                <!-- Preview del conductor seleccionado -->
                <div class="mb-3 d-none" id="selectedDriverPreview">
                    <div class="d-flex align-items-center p-3 border border-warning rounded bg-warning bg-opacity-10">
                        <div id="selectedDriverAvatar" class="rounded-circle bg-warning d-flex align-items-center justify-content-center me-3" style="width: 50px; height: 50px;">
                            <i class="bi bi-person-fill fs-4"></i>
                        </div>
                        <div>
                            <strong id="selectedDriverName"></strong>
                            <br>
                            <small class="text-muted" id="selectedDriverEmail"></small>
                        </div>
                    </div>
                </div>
                
                <div class="alert alert-info small mb-0">
                    <i class="bi bi-qr-code me-2"></i>
                    <strong>¿Cómo funciona?</strong><br>
                    El conductor asignado podrá iniciar sesión con su usuario y contraseña, 
                    o escanear el código QR del vehículo para registrar salidas y llegadas desde su dispositivo móvil.
                </div>
                
                <input type="hidden" id="driverVehicleId">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-warning" id="btnAssignDriver" onclick="assignDriver()">
                    <i class="bi bi-person-check me-1"></i>Asignar Conductor
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canViewQR): ?>
<!-- Modal Código QR -->
<div class="modal fade" id="qrModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title">
                    <i class="bi bi-qr-code me-2"></i>Código QR del Vehículo
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body text-center">
                <div class="mb-3">
                    <h6 id="qrVehicleName" class="mb-1"></h6>
                    <span class="badge bg-dark fs-6" id="qrVehiclePlate"></span>
                </div>
                
                <div class="bg-white p-3 rounded d-inline-block mb-3" id="qrImageContainer">
                    <!-- QR se carga dinámicamente -->
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Cargando...</span>
                    </div>
                </div>
                
                <p class="text-muted small mb-3">
                    Escanea este código QR para acceder a la página de checkout del vehículo.
                </p>
                
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-outline-primary" onclick="downloadQR()">
                        <i class="bi bi-download me-2"></i>Descargar QR
                    </button>
                    <button type="button" class="btn btn-outline-secondary" onclick="printQR()">
                        <i class="bi bi-printer me-2"></i>Imprimir
                    </button>
                    <button type="button" class="btn btn-outline-success" onclick="openQRUrl()">
                        <i class="bi bi-box-arrow-up-right me-2"></i>Abrir URL
                    </button>
                    <button type="button" class="btn btn-outline-info" onclick="copyQRUrl()">
                        <i class="bi bi-clipboard me-2"></i>Copiar URL
                    </button>
                </div>
                
                <!-- Campo oculto para la URL -->
                <input type="hidden" id="qrCheckoutUrl" value="">
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
// Variables globales
const baseUrl = '<?= BASE_URL ?>';
const csrfToken = '<?= generateCsrfToken() ?>';
const isOwner = <?= $isOwner ? 'true' : 'false' ?>;
const canManageDrivers = <?= $canManageDrivers ? 'true' : 'false' ?>;
const canViewQR = <?= $canViewQR ? 'true' : 'false' ?>;
const canDelete = <?= $canDelete ? 'true' : 'false' ?>;
let vehicleTable = null;
let currentVehicleId = null;

// Inicialización cuando el DOM esté listo
document.addEventListener('DOMContentLoaded', function() {
    // Inicializar DataTable si hay vehículos
    const tableElement = document.getElementById('vehiclesTable');
    if (tableElement) {
        vehicleTable = new DataTable('#vehiclesTable', {
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            },
            order: [[1, 'asc']], // Ordenar por placa
            pageLength: 25,
            responsive: true,
            columnDefs: [
                { orderable: false, targets: -1 } // Deshabilitar ordenamiento en columna de acciones
            ]
        });
    }
    
    // Filtros rápidos
    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const status = this.dataset.status;
            
            // Actualizar botones activos
            document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            
            // Aplicar filtro a DataTable
            if (vehicleTable) {
                if (status === 'all') {
                    vehicleTable.search('').columns().search('').draw();
                } else {
                    const statusLabels = {
                        'available': 'Disponible',
                        'rented': 'En Uso',
                        'maintenance': 'Mantenimiento',
                        'unavailable': 'No Disponible'
                    };
                    vehicleTable.columns(3).search(statusLabels[status] || status).draw();
                }
            }
        });
    });
    
    // Formulario de vehículo
    document.getElementById('vehicleForm').addEventListener('submit', handleFormSubmit);
});

/**
 * Abrir modal para crear nuevo vehículo
 */
function openCreateModal() {
    currentVehicleId = null;
    document.getElementById('vehicleForm').reset();
    document.getElementById('vehicleId').value = '';
    document.getElementById('modalTitle').textContent = 'Nuevo Vehículo';
    document.getElementById('submitBtnText').textContent = 'Guardar';
    document.querySelector('#vehicleModal input[name="csrf_token"]').value = csrfToken;
    
    // Establecer área seleccionada por defecto
    const areaSelect = document.getElementById('vehicleArea');
    const selectedAreaId = '<?= $selectedAreaId ?? '' ?>';
    if (selectedAreaId && areaSelect) {
        areaSelect.value = selectedAreaId;
    }
    
    // Limpiar fotos
    clearPhotoPreview();
    hideExistingPhotos();
    document.getElementById('photoLabelText').textContent = 'Agregar Fotos';
}

/**
 * Editar vehículo existente
 */
function editVehicle(id) {
    currentVehicleId = id;
    
    // Limpiar fotos antes de cargar
    clearPhotoPreview();
    
    // Cargar datos del vehículo
    fetch(`${baseUrl}/api/vehicles.php?action=get&id=${id}`)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.vehicle) {
                const v = data.vehicle;
                
                document.getElementById('vehicleId').value = v.id;
                document.getElementById('vehiclePlate').value = v.plate || '';
                document.getElementById('vehicleBrand').value = v.brand || '';
                document.getElementById('vehicleModel').value = v.model || '';
                document.getElementById('vehicleYear').value = v.year || new Date().getFullYear();
                document.getElementById('vehicleColor').value = v.color || '';
                document.getElementById('vehicleType').value = v.type || 'sedan';
                document.getElementById('vehicleVin').value = v.vin || '';
                document.getElementById('vehicleFuelType').value = v.fuel_type || 'gasoline';
                document.getElementById('vehicleTransmission').value = v.transmission || 'manual';
                document.getElementById('vehicleMileage').value = v.mileage || 0;
                document.getElementById('vehicleRatePerKm').value = v.rate_per_km || 0;
                document.getElementById('vehicleArea').value = v.area_id || '';
                document.getElementById('vehicleNotes').value = v.notes || '';
                
                document.getElementById('modalTitle').textContent = 'Editar Vehículo';
                document.getElementById('submitBtnText').textContent = 'Actualizar';
                document.querySelector('#vehicleModal input[name="csrf_token"]').value = csrfToken;
                
                // Mostrar fotos existentes
                if (v.photos && v.photos.length > 0) {
                    showExistingPhotos(v.photos);
                    document.getElementById('photoLabelText').textContent = 'Agregar Más Fotos';
                } else {
                    hideExistingPhotos();
                    document.getElementById('photoLabelText').textContent = 'Agregar Fotos';
                }
                
                // Abrir modal
                const modal = new bootstrap.Modal(document.getElementById('vehicleModal'));
                modal.show();
            } else {
                showAlert('error', data.message || 'Error al cargar el vehículo');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showAlert('error', 'Error de conexión');
        });
}

/**
 * Ver detalles del vehículo
 */
function viewVehicle(id) {
    currentVehicleId = id;
    
    fetch(`${baseUrl}/api/vehicles.php?action=get&id=${id}`)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.vehicle) {
                const v = data.vehicle;
                const statusLabels = <?= json_encode($statusTypes) ?>;
                const typeLabels = <?= json_encode($vehicleTypes) ?>;
                const fuelLabels = <?= json_encode($fuelTypes) ?>;
                const transLabels = <?= json_encode($transmissionTypes) ?>;
                
                const statusInfo = statusLabels[v.status] || statusLabels['available'];
                const tripTypeLabels = {
                    rental: { label: 'Renta', badge: 'success' },
                    errand: { label: 'Diligencia', badge: 'info' },
                    maintenance: { label: 'Mantenimiento/Reparación', badge: 'warning' }
                };
                const statusOpLabels = {
                    in_progress: { label: 'En Progreso', badge: 'warning' },
                    returned: { label: 'Cerrada', badge: 'success' },
                    cancelled: { label: 'Cancelada', badge: 'secondary' },
                    overdue: { label: 'Vencida', badge: 'danger' }
                };
                
                let photosHtml = '';
                if (v.photos && v.photos.length > 0) {
                    photosHtml = `
                        <div class="mb-4">
                            <div class="row g-2">
                                ${v.photos.map(photo => `
                                    <div class="col-4 col-md-3">
                                        <img src="${baseUrl}/${photo}" class="img-fluid rounded" 
                                             style="height: 100px; width: 100%; object-fit: cover;"
                                             onclick="window.open('${baseUrl}/${photo}', '_blank')">
                                    </div>
                                `).join('')}
                            </div>
                        </div>
                    `;
                }
                
                document.getElementById('viewVehicleContent').innerHTML = `
                    ${photosHtml}
                    <div class="row">
                        <div class="col-md-6">
                            <h5 class="mb-3">
                                <strong>${v.brand} ${v.model}</strong>
                                <span class="badge bg-dark ms-2">${v.plate}</span>
                            </h5>
                            
                            <p class="mb-2">
                                <span class="badge bg-${statusInfo.color}">
                                    <i class="bi bi-${statusInfo.icon} me-1"></i>${statusInfo.label}
                                </span>
                                <span class="badge ms-1" style="background-color: ${v.area_color};">
                                    ${v.area_name}
                                </span>
                            </p>
                            
                            <table class="table table-sm">
                                <tr>
                                    <th width="40%">Año:</th>
                                    <td>${v.year || 'N/A'}</td>
                                </tr>
                                <tr>
                                    <th>Color:</th>
                                    <td>${v.color || 'N/A'}</td>
                                </tr>
                                <tr>
                                    <th>Tipo:</th>
                                    <td>${typeLabels[v.type] || v.type}</td>
                                </tr>
                                <tr>
                                    <th>VIN:</th>
                                    <td><code>${v.vin || 'N/A'}</code></td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <h6 class="text-primary mb-3">
                                <i class="bi bi-gear me-2"></i>Especificaciones
                            </h6>
                            
                            <table class="table table-sm">
                                <tr>
                                    <th width="50%">Combustible:</th>
                                    <td>${fuelLabels[v.fuel_type] || v.fuel_type}</td>
                                </tr>
                                <tr>
                                    <th>Transmisión:</th>
                                    <td>${transLabels[v.transmission] || v.transmission}</td>
                                </tr>
                                <tr>
                                    <th>Kilometraje:</th>
                                    <td>${Number(v.mileage || 0).toLocaleString()} km</td>
                                </tr>
                                <tr>
                                    <th>Tarifa/Km:</th>
                                    <td>$${Number(v.rate_per_km || 0).toFixed(2)}</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    
                    ${v.notes ? `
                    <div class="mt-3">
                        <h6 class="text-primary">
                            <i class="bi bi-journal-text me-2"></i>Notas
                        </h6>
                        <p class="text-muted mb-0">${v.notes}</p>
                    </div>
                    ` : ''}
                    
                    ${v.assigned_driver ? `
                    <div class="mt-3 pt-3 border-top">
                        <h6 class="text-warning">
                            <i class="bi bi-person-badge me-2"></i>Conductor Asignado
                        </h6>
                        <div class="d-flex align-items-center p-3 bg-warning bg-opacity-10 rounded border border-warning">
                            <div class="rounded-circle bg-warning d-flex align-items-center justify-content-center me-3" style="width: 50px; height: 50px;">
                                <i class="bi bi-person-fill fs-4"></i>
                            </div>
                            <div>
                                <strong>${v.assigned_driver.full_name || v.assigned_driver.username}</strong>
                                <br>
                                <small class="text-muted">@${v.assigned_driver.username}</small>
                                ${v.assigned_driver.phone ? `<br><small class="text-muted"><i class="bi bi-telephone me-1"></i>${v.assigned_driver.phone}</small>` : ''}
                            </div>
                        </div>
                    </div>
                    ` : `
                    <div class="mt-3 pt-3 border-top">
                        <h6 class="text-muted">
                            <i class="bi bi-person-x me-2"></i>Sin Conductor Asignado
                        </h6>
                        <p class="text-muted small mb-0">Este vehículo no tiene un conductor asignado actualmente.</p>
                    </div>
                    `}
                    
                    ${v.status === 'unavailable' && v.unavailable_info ? `
                    <div class="mt-3 pt-3 border-top">
                        <h6 class="text-danger">
                            <i class="bi bi-exclamation-triangle me-2"></i>Información de Baja
                        </h6>
                        <div class="alert alert-secondary mb-0">
                            <table class="table table-sm table-borderless mb-0">
                                <tr>
                                    <th width="35%">Motivo:</th>
                                    <td><span class="badge bg-danger">${v.unavailable_info.reason_label || v.unavailable_info.reason}</span></td>
                                </tr>
                                <tr>
                                    <th>Fecha de Baja:</th>
                                    <td>${v.unavailable_info.date || 'N/A'}</td>
                                </tr>
                                ${v.unavailable_info.final_mileage ? `
                                <tr>
                                    <th>Km Final:</th>
                                    <td>${Number(v.unavailable_info.final_mileage).toLocaleString()} km</td>
                                </tr>
                                ` : ''}
                                ${v.unavailable_info.notes ? `
                                <tr>
                                    <th>Observaciones:</th>
                                    <td>${v.unavailable_info.notes}</td>
                                </tr>
                                ` : ''}
                                <tr>
                                    <th>Registrado:</th>
                                    <td><small class="text-muted">${formatDate(v.unavailable_info.marked_at)}</small></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    ` : ''}
                    
                    ${v.transfer_history && v.transfer_history.length > 0 ? `
                    <div class="mt-3 pt-3 border-top">
                        <h6 class="text-info">
                            <i class="bi bi-arrow-left-right me-2"></i>Historial de Transferencias
                        </h6>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Desde</th>
                                        <th>Hacia</th>
                                        <th>Motivo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${v.transfer_history.map(t => `
                                        <tr>
                                            <td><small>${formatDate(t.transferred_at)}</small></td>
                                            <td><span class="badge" style="background-color: ${t.from_area_color || '#6c757d'}">${t.from_area_name}</span></td>
                                            <td><span class="badge" style="background-color: ${t.to_area_color || '#6c757d'}">${t.to_area_name}</span></td>
                                            <td><small>${t.reason || '-'}</small></td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    </div>
                    ` : ''}

                    ${v.operations && v.operations.length > 0 ? `
                    <div class="mt-3 pt-3 border-top">
                        <h6 class="text-primary">
                            <i class="bi bi-journal-text me-2"></i>Historial de Salidas
                        </h6>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead>
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Tipo</th>
                                        <th>Responsable</th>
                                        <th>Destino</th>
                                        <th>Km</th>
                                        <th>Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${v.operations.map(op => {
                                        const tripInfo = tripTypeLabels[op.trip_type] || { label: op.trip_type, badge: 'secondary' };
                                        const opStatus = statusOpLabels[op.status] || { label: op.status, badge: 'secondary' };
                                        const kmText = op.km_traveled !== null && op.km_traveled !== undefined
                                            ? `${Number(op.km_traveled).toLocaleString()} km`
                                            : '-';
                                        return `
                                            <tr>
                                                <td><small>${formatDate(op.departure_datetime || op.created_at)}</small></td>
                                                <td><span class="badge bg-${tripInfo.badge}">${tripInfo.label}</span></td>
                                                <td>${op.assigned_to || '-'}</td>
                                                <td>${op.destination || '-'}</td>
                                                <td>${kmText}</td>
                                                <td><span class="badge bg-${opStatus.badge}">${opStatus.label}</span></td>
                                            </tr>
                                        `;
                                    }).join('')}
                                </tbody>
                            </table>
                        </div>
                    </div>
                    ` : ''}
                    
                    <div class="mt-3 pt-3 border-top">
                        <small class="text-muted">
                            Creado: ${formatDate(v.created_at)} | 
                            Actualizado: ${formatDate(v.updated_at)}
                        </small>
                    </div>
                `;
                
                // Configurar botón de editar (ocultar si está no disponible)
                const editBtn = document.getElementById('editFromViewBtn');
                if (editBtn) {
                    if (v.status === 'unavailable') {
                        editBtn.style.display = 'none';
                    } else {
                        editBtn.style.display = '';
                        editBtn.onclick = () => {
                            bootstrap.Modal.getInstance(document.getElementById('viewVehicleModal')).hide();
                            editVehicle(id);
                        };
                    }
                }
                
                // Abrir modal
                const modal = new bootstrap.Modal(document.getElementById('viewVehicleModal'));
                modal.show();
            } else {
                showAlert('error', data.message || 'Error al cargar el vehículo');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showAlert('error', 'Error de conexión');
        });
}

/**
 * Eliminar vehículo
 */
function deleteVehicle(id, plate) {
    currentVehicleId = id;
    document.getElementById('deleteVehiclePlate').textContent = plate;
    
    const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
    modal.show();
    
    document.getElementById('confirmDeleteBtn').onclick = () => {
        fetch(`${baseUrl}/api/vehicles.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'delete',
                id: id,
                csrf_token: csrfToken
            })
        })
        .then(response => response.json())
        .then(data => {
            modal.hide();
            
            if (data.success) {
                showAlert('success', 'Vehículo eliminado exitosamente');
                setTimeout(() => location.reload(), 1500);
            } else {
                showAlert('error', data.message || 'Error al eliminar el vehículo');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            modal.hide();
            showAlert('error', 'Error de conexión');
        });
    };
}

/**
 * Manejar envío del formulario
 */
async function handleFormSubmit(e) {
    e.preventDefault();
    
    const form = e.target;
    const formData = new FormData(form);
    const isEdit = !!formData.get('id');
    
    const data = {
        action: isEdit ? 'update' : 'create',
        csrf_token: formData.get('csrf_token'),
        plate: formData.get('plate'),
        brand: formData.get('brand'),
        model: formData.get('model'),
        year: formData.get('year'),
        color: formData.get('color'),
        type: formData.get('type'),
        vin: formData.get('vin'),
        fuel_type: formData.get('fuel_type'),
        transmission: formData.get('transmission'),
        mileage: formData.get('mileage'),
        rate_per_km: formData.get('rate_per_km'),
        area_id: formData.get('area_id'),
        notes: formData.get('notes')
    };
    
    if (isEdit) {
        data.id = formData.get('id');
    }
    
    // Deshabilitar botón
    const submitBtn = document.getElementById('submitBtn');
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Guardando...';
    
    try {
        const response = await fetch(`${baseUrl}/api/vehicles.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(data)
        });
        
        const result = await response.json();
        
        if (result.success) {
            // Obtener el ID del vehículo (nuevo o existente)
            const vehicleId = result.vehicle?.id || data.id;
            
            // Subir fotos si hay fotos seleccionadas
            if (selectedFiles.length > 0 && vehicleId) {
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Subiendo fotos...';
                await uploadPhotos(vehicleId);
            }
            
            submitBtn.disabled = false;
            submitBtn.innerHTML = `<i class="bi bi-check-circle me-1"></i><span id="submitBtnText">${isEdit ? 'Actualizar' : 'Guardar'}</span>`;
            
            bootstrap.Modal.getInstance(document.getElementById('vehicleModal')).hide();
            showAlert('success', result.message);
            setTimeout(() => location.reload(), 1500);
        } else {
            submitBtn.disabled = false;
            submitBtn.innerHTML = `<i class="bi bi-check-circle me-1"></i><span id="submitBtnText">${isEdit ? 'Actualizar' : 'Guardar'}</span>`;
            showAlert('error', result.message || 'Error al guardar');
        }
    } catch (error) {
        console.error('Error:', error);
        submitBtn.disabled = false;
        submitBtn.innerHTML = `<i class="bi bi-check-circle me-1"></i><span id="submitBtnText">${isEdit ? 'Actualizar' : 'Guardar'}</span>`;
        showAlert('error', 'Error de conexión');
    }
}

/**
 * Mostrar alerta
 */
function showAlert(type, message) {
    const alertHtml = `
        <div class="alert alert-${type === 'error' ? 'danger' : type} alert-dismissible fade show position-fixed" 
             style="top: 80px; right: 20px; z-index: 9999; min-width: 300px;" role="alert">
            <i class="bi bi-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-triangle' : 'info-circle'} me-2"></i>
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    `;
    
    document.body.insertAdjacentHTML('beforeend', alertHtml);
    
    // Auto cerrar después de 5 segundos
    setTimeout(() => {
        const alert = document.querySelector('.alert.position-fixed');
        if (alert) {
            alert.remove();
        }
    }, 5000);
}

// =============================================
// FUNCIONES DE GESTIÓN DE FOTOS
// =============================================

// Variables para fotos
let selectedFiles = [];
const maxFileSize = 2 * 1024 * 1024; // 2MB
const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

/**
 * Inicializar zona de subida de fotos
 */
function initPhotoUpload() {
    const uploadZone = document.getElementById('uploadZone');
    const fileInput = document.getElementById('vehiclePhotos');
    
    if (!uploadZone || !fileInput) return;
    
    // Click para abrir selector de archivos
    uploadZone.addEventListener('click', () => fileInput.click());
    
    // Drag and drop
    uploadZone.addEventListener('dragover', (e) => {
        e.preventDefault();
        uploadZone.classList.add('drag-over');
    });
    
    uploadZone.addEventListener('dragleave', () => {
        uploadZone.classList.remove('drag-over');
    });
    
    uploadZone.addEventListener('drop', (e) => {
        e.preventDefault();
        uploadZone.classList.remove('drag-over');
        handleFiles(e.dataTransfer.files);
    });
    
    // Selección de archivos
    fileInput.addEventListener('change', (e) => {
        handleFiles(e.target.files);
    });
}

/**
 * Procesar archivos seleccionados
 */
function handleFiles(files) {
    for (let file of files) {
        // Validar tipo
        if (!allowedTypes.includes(file.type)) {
            showAlert('error', `El archivo "${file.name}" no es una imagen válida`);
            continue;
        }
        
        // Validar tamaño
        if (file.size > maxFileSize) {
            showAlert('error', `El archivo "${file.name}" excede el tamaño máximo de 2MB`);
            continue;
        }
        
        // Añadir a la lista
        selectedFiles.push(file);
        addPhotoPreview(file);
    }
    
    // Mostrar contenedor de vista previa
    if (selectedFiles.length > 0) {
        document.getElementById('photoPreviewContainer').style.display = 'block';
    }
}

/**
 * Añadir vista previa de una foto
 */
function addPhotoPreview(file) {
    const reader = new FileReader();
    reader.onload = (e) => {
        const previewGrid = document.getElementById('photoPreviewGrid');
        const index = selectedFiles.indexOf(file);
        
        const photoItem = document.createElement('div');
        photoItem.className = 'col-4 col-md-3 col-lg-2';
        photoItem.innerHTML = `
            <div class="photo-preview-item" data-index="${index}">
                <img src="${e.target.result}" alt="Vista previa" class="img-fluid">
                <button type="button" class="btn btn-danger btn-sm photo-remove-btn" 
                        onclick="removePreviewPhoto(${index})" title="Eliminar">
                    <i class="bi bi-x"></i>
                </button>
            </div>
        `;
        previewGrid.appendChild(photoItem);
    };
    reader.readAsDataURL(file);
}

/**
 * Eliminar foto de la vista previa
 */
function removePreviewPhoto(index) {
    selectedFiles.splice(index, 1);
    rebuildPhotoPreview();
}

/**
 * Reconstruir vista previa de fotos
 */
function rebuildPhotoPreview() {
    const previewGrid = document.getElementById('photoPreviewGrid');
    previewGrid.innerHTML = '';
    
    if (selectedFiles.length === 0) {
        document.getElementById('photoPreviewContainer').style.display = 'none';
        return;
    }
    
    selectedFiles.forEach((file, index) => {
        const reader = new FileReader();
        reader.onload = (e) => {
            const photoItem = document.createElement('div');
            photoItem.className = 'col-4 col-md-3 col-lg-2';
            photoItem.innerHTML = `
                <div class="photo-preview-item" data-index="${index}">
                    <img src="${e.target.result}" alt="Vista previa" class="img-fluid">
                    <button type="button" class="btn btn-danger btn-sm photo-remove-btn" 
                            onclick="removePreviewPhoto(${index})" title="Eliminar">
                        <i class="bi bi-x"></i>
                    </button>
                </div>
            `;
            previewGrid.appendChild(photoItem);
        };
        reader.readAsDataURL(file);
    });
}

/**
 * Limpiar vista previa de fotos
 */
function clearPhotoPreview() {
    selectedFiles = [];
    document.getElementById('photoPreviewGrid').innerHTML = '';
    document.getElementById('photoPreviewContainer').style.display = 'none';
    document.getElementById('vehiclePhotos').value = '';
}

/**
 * Mostrar fotos existentes del vehículo
 */
function showExistingPhotos(photos) {
    const container = document.getElementById('existingPhotosContainer');
    const grid = document.getElementById('existingPhotosGrid');
    
    if (!photos || photos.length === 0) {
        container.style.display = 'none';
        return;
    }
    
    grid.innerHTML = '';
    
    photos.forEach((photo, index) => {
        const photoItem = document.createElement('div');
        photoItem.className = 'col-4 col-md-3 col-lg-2';
        photoItem.innerHTML = `
            <div class="existing-photo-item" data-photo="${photo}">
                <img src="${baseUrl}/${photo}" alt="Foto del vehículo" class="img-fluid" 
                     onclick="window.open('${baseUrl}/${photo}', '_blank')" style="cursor: pointer;">
                <button type="button" class="btn btn-danger btn-sm photo-delete-btn" 
                        onclick="deleteExistingPhoto('${photo}')" title="Eliminar foto">
                    <i class="bi bi-trash"></i>
                </button>
            </div>
        `;
        grid.appendChild(photoItem);
    });
    
    container.style.display = 'block';
}

/**
 * Ocultar fotos existentes
 */
function hideExistingPhotos() {
    document.getElementById('existingPhotosContainer').style.display = 'none';
    document.getElementById('existingPhotosGrid').innerHTML = '';
}

/**
 * Eliminar foto existente del servidor
 */
function deleteExistingPhoto(photoPath) {
    if (!confirm('¿Estás seguro de eliminar esta foto?')) return;
    
    const photoItem = document.querySelector(`.existing-photo-item[data-photo="${photoPath}"]`);
    if (photoItem) {
        photoItem.classList.add('deleting');
    }
    
    fetch(`${baseUrl}/api/vehicles.php`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({
            action: 'remove_photo',
            id: currentVehicleId,
            photo_path: photoPath,
            csrf_token: csrfToken
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert('success', 'Foto eliminada correctamente');
            // Eliminar el elemento del DOM
            if (photoItem) {
                photoItem.parentElement.remove();
            }
            // Verificar si quedan fotos
            const grid = document.getElementById('existingPhotosGrid');
            if (grid.children.length === 0) {
                hideExistingPhotos();
                document.getElementById('photoLabelText').textContent = 'Agregar Fotos';
            }
        } else {
            if (photoItem) {
                photoItem.classList.remove('deleting');
            }
            showAlert('error', data.message || 'Error al eliminar la foto');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        if (photoItem) {
            photoItem.classList.remove('deleting');
        }
        showAlert('error', 'Error de conexión');
    });
}

/**
 * Subir fotos seleccionadas al servidor
 */
async function uploadPhotos(vehicleId) {
    if (selectedFiles.length === 0) return true;
    
    let allSuccess = true;
    
    for (let file of selectedFiles) {
        const formData = new FormData();
        formData.append('action', 'upload_photo');
        formData.append('id', vehicleId);
        formData.append('photo', file);
        formData.append('csrf_token', csrfToken);
        
        try {
            const response = await fetch(`${baseUrl}/api/vehicles.php`, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            });
            
            const result = await response.json();
            
            if (!result.success) {
                showAlert('error', `Error al subir ${file.name}: ${result.message}`);
                allSuccess = false;
            }
        } catch (error) {
            console.error('Error uploading photo:', error);
            showAlert('error', `Error al subir ${file.name}`);
            allSuccess = false;
        }
    }
    
    return allSuccess;
}

// Inicializar cuando el DOM esté listo
document.addEventListener('DOMContentLoaded', function() {
    initPhotoUpload();
});

/**
 * Formatear fecha
 */
function formatDate(dateStr) {
    if (!dateStr) return 'N/A';
    const date = new Date(dateStr);
    return date.toLocaleDateString('es-ES', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

// =============================================
// FUNCIONES PARA DAR DE BAJA / RESTAURAR / TRANSFERIR
// =============================================

/**
 * Abrir modal para dar de baja vehículo
 */
function openUnavailableModal(vehicleId, vehicleName, currentMileage) {
    document.getElementById('unavailableVehicleId').value = vehicleId;
    document.getElementById('unavailableVehicleName').textContent = vehicleName;
    document.getElementById('unavailableMileage').value = currentMileage;
    document.getElementById('unavailableMileage').min = currentMileage;
    document.getElementById('unavailableReason').value = '';
    document.getElementById('unavailableNotes').value = '';
    
    const modal = new bootstrap.Modal(document.getElementById('unavailableModal'));
    modal.show();
}

/**
 * Confirmar dar de baja vehículo
 */
async function confirmMarkUnavailable() {
    const vehicleId = document.getElementById('unavailableVehicleId').value;
    const reason = document.getElementById('unavailableReason').value;
    const mileage = document.getElementById('unavailableMileage').value;
    const notes = document.getElementById('unavailableNotes').value;
    
    if (!reason) {
        showAlert('error', 'Debes seleccionar un motivo de baja');
        return;
    }
    
    try {
        const response = await fetch(`${baseUrl}/api/vehicles.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'mark_unavailable',
                id: vehicleId,
                reason: reason,
                final_mileage: mileage ? parseInt(mileage) : null,
                notes: notes,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        bootstrap.Modal.getInstance(document.getElementById('unavailableModal')).hide();
        
        if (data.success) {
            showAlert('success', data.message);
            setTimeout(() => location.reload(), 1500);
        } else {
            showAlert('error', data.message || 'Error al dar de baja el vehículo');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('error', 'Error de conexión');
    }
}

/**
 * Abrir modal para restaurar vehículo
 */
function openRestoreModal(vehicleId, vehicleName, unavailableInfo) {
    document.getElementById('restoreVehicleId').value = vehicleId;
    document.getElementById('restoreVehicleName').textContent = vehicleName;
    
    // Mostrar información de la baja
    const infoContainer = document.getElementById('restoreUnavailableInfo');
    if (unavailableInfo && Object.keys(unavailableInfo).length > 0) {
        infoContainer.innerHTML = `
            <p class="mb-1"><strong>Motivo de baja:</strong> ${unavailableInfo.reason_label || unavailableInfo.reason}</p>
            <p class="mb-1"><strong>Fecha:</strong> ${unavailableInfo.date || 'N/A'}</p>
            ${unavailableInfo.final_mileage ? `<p class="mb-1"><strong>Kilometraje final:</strong> ${Number(unavailableInfo.final_mileage).toLocaleString()} km</p>` : ''}
            ${unavailableInfo.notes ? `<p class="mb-0"><strong>Notas:</strong> ${unavailableInfo.notes}</p>` : ''}
        `;
        infoContainer.style.display = 'block';
    } else {
        infoContainer.style.display = 'none';
    }
    
    const modal = new bootstrap.Modal(document.getElementById('restoreModal'));
    modal.show();
}

/**
 * Confirmar restaurar vehículo
 */
async function confirmRestore() {
    const vehicleId = document.getElementById('restoreVehicleId').value;
    
    try {
        const response = await fetch(`${baseUrl}/api/vehicles.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'restore',
                id: vehicleId,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        bootstrap.Modal.getInstance(document.getElementById('restoreModal')).hide();
        
        if (data.success) {
            showAlert('success', data.message);
            setTimeout(() => location.reload(), 1500);
        } else {
            showAlert('error', data.message || 'Error al restaurar el vehículo');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('error', 'Error de conexión');
    }
}

/**
 * Abrir modal para transferir vehículo
 */
function openTransferModal(vehicleId, vehicleName, plate, currentAreaId, currentAreaName, currentAreaColor, photoPath) {
    document.getElementById('transferVehicleId').value = vehicleId;
    document.getElementById('transferVehicleName').textContent = vehicleName;
    document.getElementById('transferVehiclePlate').textContent = plate;
    document.getElementById('transferCurrentAreaName').textContent = currentAreaName || 'Sin asignar';
    document.getElementById('transferCurrentAreaBadge').style.backgroundColor = currentAreaColor || '#6c757d';
    document.getElementById('transferTargetArea').value = '';
    document.getElementById('transferReason').value = '';
    
    // Foto del vehículo
    const photoContainer = document.getElementById('transferVehiclePhoto');
    if (photoPath) {
        photoContainer.innerHTML = `<img src="${baseUrl}/${photoPath}" alt="${vehicleName}" style="width: 100%; height: 100%; object-fit: cover;">`;
    } else {
        photoContainer.innerHTML = '<i class="bi bi-car-front text-white fs-4"></i>';
    }
    
    // Ocultar área actual del selector
    const targetSelect = document.getElementById('transferTargetArea');
    for (let option of targetSelect.options) {
        if (option.value === currentAreaId) {
            option.disabled = true;
            option.style.display = 'none';
        } else {
            option.disabled = false;
            option.style.display = '';
        }
    }
    
    const modal = new bootstrap.Modal(document.getElementById('transferModal'));
    modal.show();
}

/**
 * Confirmar transferir vehículo
 */
async function confirmTransfer() {
    const vehicleId = document.getElementById('transferVehicleId').value;
    const targetAreaId = document.getElementById('transferTargetArea').value;
    const reason = document.getElementById('transferReason').value;
    
    if (!targetAreaId) {
        showAlert('error', 'Debes seleccionar un área destino');
        return;
    }
    
    try {
        const response = await fetch(`${baseUrl}/api/vehicles.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'transfer',
                id: vehicleId,
                target_area_id: targetAreaId,
                reason: reason,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        bootstrap.Modal.getInstance(document.getElementById('transferModal')).hide();
        
        if (data.success) {
            showAlert('success', data.message);
            setTimeout(() => location.reload(), 1500);
        } else {
            showAlert('error', data.message || 'Error al transferir el vehículo');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('error', 'Error de conexión');
    }
}

// =============================================
// FUNCIONES PARA CONDUCTOR Y QR
// =============================================

// Cache de conductores para preview
let driversCache = [];

/**
 * Abrir modal para asignar conductor
 */
async function openDriverModal(vehicleId, vehicleName, plate, photoPath, currentDriver) {
    document.getElementById('driverVehicleId').value = vehicleId;
    document.getElementById('driverVehicleName').textContent = vehicleName;
    document.getElementById('driverVehiclePlate').textContent = plate;
    
    // Foto del vehículo
    const photoContainer = document.getElementById('driverVehiclePhoto');
    if (photoPath) {
        photoContainer.innerHTML = `<img src="${baseUrl}/${photoPath}" alt="${vehicleName}" style="width: 100%; height: 100%; object-fit: cover;">`;
    } else {
        photoContainer.innerHTML = '<i class="bi bi-car-front text-white fs-3"></i>';
    }
    
    // Resetear preview
    document.getElementById('selectedDriverPreview').classList.add('d-none');
    
    // Mostrar conductor actual si existe
    const currentDriverContainer = document.getElementById('currentDriverContainer');
    const selectDriverContainer = document.getElementById('selectDriverContainer');
    const selectLabel = selectDriverContainer.querySelector('label');
    
    if (currentDriver && currentDriver.id) {
        currentDriverContainer.style.display = 'block';
        document.getElementById('currentDriverName').textContent = currentDriver.full_name || currentDriver.name || currentDriver.username || 'Conductor asignado';
        document.getElementById('currentDriverUsername').textContent = '@' + (currentDriver.username || 'usuario');
        selectLabel.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i>Cambiar a otro conductor:';
    } else {
        currentDriverContainer.style.display = 'none';
        selectLabel.innerHTML = '<i class="bi bi-person-plus me-1"></i>Seleccionar Conductor:';
    }
    
    // Cargar lista de conductores disponibles
    try {
        const response = await fetch(`${baseUrl}/api/users.php?action=list&role=driver`);
        const data = await response.json();
        
        const selectDriver = document.getElementById('selectDriver');
        selectDriver.innerHTML = '<option value="">-- Seleccionar conductor --</option>';
        driversCache = [];
        
        if (data.success && data.users && data.users.length > 0) {
            data.users.forEach(user => {
                driversCache.push(user);
                
                // No mostrar el conductor actual en la lista
                if (!currentDriver || user.id !== currentDriver.id) {
                    const option = document.createElement('option');
                    option.value = user.id;
                    
                    // Mostrar nombre completo y username
                    const displayName = user.full_name || user.username;
                    let optionText = `${displayName} (@${user.username})`;
                    
                    if (user.assigned_vehicle_id && user.assigned_vehicle_id !== vehicleId) {
                        optionText += ' ⚠️ Ya asignado';
                        option.disabled = true;
                    }
                    
                    option.textContent = optionText;
                    option.dataset.fullname = user.full_name || '';
                    option.dataset.username = user.username || '';
                    option.dataset.email = user.email || '';
                    option.dataset.phone = user.phone || '';
                    selectDriver.appendChild(option);
                }
            });
            
            // Agregar evento para mostrar preview al seleccionar
            selectDriver.onchange = function() {
                showDriverPreview(this.value);
            };
        } else {
            selectDriver.innerHTML = '<option value="">No hay conductores disponibles</option>';
        }
    } catch (error) {
        console.error('Error cargando conductores:', error);
        document.getElementById('selectDriver').innerHTML = '<option value="">Error al cargar conductores</option>';
    }
    
    const modal = new bootstrap.Modal(document.getElementById('driverModal'));
    modal.show();
}

/**
 * Mostrar preview del conductor seleccionado
 */
function showDriverPreview(driverId) {
    const preview = document.getElementById('selectedDriverPreview');
    
    if (!driverId) {
        preview.classList.add('d-none');
        return;
    }
    
    // Buscar conductor en cache
    const driver = driversCache.find(d => d.id === driverId);
    
    if (driver) {
        document.getElementById('selectedDriverName').textContent = driver.full_name || driver.username;
        document.getElementById('selectedDriverEmail').textContent = driver.email || '@' + driver.username;
        preview.classList.remove('d-none');
    } else {
        preview.classList.add('d-none');
    }
}

/**
 * Asignar conductor al vehículo
 */
async function assignDriver() {
    const vehicleId = document.getElementById('driverVehicleId').value;
    const driverId = document.getElementById('selectDriver').value;
    
    if (!driverId) {
        showAlert('error', 'Debes seleccionar un conductor');
        return;
    }
    
    // Deshabilitar botón mientras se procesa
    const btn = document.getElementById('btnAssignDriver');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Asignando...';
    
    try {
        const response = await fetch(`${baseUrl}/api/vehicles.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'assign_driver',
                vehicle_id: vehicleId,
                driver_id: driverId,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        // Cerrar modal de forma segura
        const modalElement = document.getElementById('driverModal');
        const modalInstance = bootstrap.Modal.getInstance(modalElement);
        
        // Remover foco del botón antes de cerrar para evitar error de aria-hidden
        document.activeElement?.blur();
        
        if (modalInstance) {
            modalInstance.hide();
        }
        
        if (data.success) {
            showAlert('success', data.message || 'Conductor asignado exitosamente');
            setTimeout(() => location.reload(), 1500);
        } else {
            showAlert('error', data.message || 'Error al asignar conductor');
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('error', 'Error de conexión');
        btn.disabled = false;
        btn.innerHTML = originalText;
    }
}

/**
 * Quitar conductor del vehículo
 */
async function unassignDriver() {
    const vehicleId = document.getElementById('driverVehicleId').value;
    
    if (!confirm('¿Estás seguro de quitar el conductor asignado?')) {
        return;
    }
    
    try {
        const response = await fetch(`${baseUrl}/api/vehicles.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'unassign_driver',
                vehicle_id: vehicleId,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        // Cerrar modal de forma segura
        const modalElement = document.getElementById('driverModal');
        const modalInstance = bootstrap.Modal.getInstance(modalElement);
        
        // Remover foco del botón antes de cerrar para evitar error de aria-hidden
        document.activeElement?.blur();
        
        if (modalInstance) {
            modalInstance.hide();
        }
        
        if (data.success) {
            showAlert('success', data.message || 'Conductor removido exitosamente');
            setTimeout(() => location.reload(), 1500);
        } else {
            showAlert('error', data.message || 'Error al quitar conductor');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('error', 'Error de conexión');
    }
}

/**
 * Abrir modal de código QR
 */
async function openQRModal(vehicleId, vehicleName, plate) {
    document.getElementById('qrVehicleName').textContent = vehicleName;
    document.getElementById('qrVehiclePlate').textContent = plate;
    document.getElementById('qrCheckoutUrl').value = ''; // Limpiar URL anterior
    
    const qrContainer = document.getElementById('qrImageContainer');
    qrContainer.innerHTML = `
        <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Cargando...</span>
        </div>
    `;
    
    const modal = new bootstrap.Modal(document.getElementById('qrModal'));
    modal.show();
    
    // Cargar QR desde la API
    try {
        const response = await fetch(`${baseUrl}/api/vehicles.php?action=generate_qr&vehicle_id=${vehicleId}`);
        const data = await response.json();
        
        if (data.success && data.qr_image_url) {
            qrContainer.innerHTML = `<img src="${data.qr_image_url}" alt="Código QR" id="qrImage" style="max-width: 250px;">`;
            qrContainer.dataset.vehicleId = vehicleId;
            qrContainer.dataset.plate = plate;
            
            // Guardar la URL del checkout para los botones
            if (data.url) {
                document.getElementById('qrCheckoutUrl').value = data.url;
            }
        } else {
            qrContainer.innerHTML = `
                <div class="text-danger">
                    <i class="bi bi-exclamation-triangle fs-1"></i>
                    <p class="mb-0 mt-2">${data.message || 'Error al generar QR'}</p>
                </div>
            `;
        }
    } catch (error) {
        console.error('Error:', error);
        qrContainer.innerHTML = `
            <div class="text-danger">
                <i class="bi bi-exclamation-triangle fs-1"></i>
                <p class="mb-0 mt-2">Error de conexión</p>
            </div>
        `;
    }
}

/**
 * Descargar código QR
 */
function downloadQR() {
    const qrImage = document.getElementById('qrImage');
    const qrContainer = document.getElementById('qrImageContainer');
    
    if (!qrImage) {
        showAlert('error', 'No hay código QR para descargar');
        return;
    }
    
    const plate = qrContainer.dataset.plate || 'vehiculo';
    
    // Crear enlace de descarga
    const link = document.createElement('a');
    link.href = qrImage.src;
    link.download = `QR_${plate}.png`;
    link.target = '_blank';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

/**
 * Imprimir código QR
 */
function printQR() {
    const qrImage = document.getElementById('qrImage');
    const qrContainer = document.getElementById('qrImageContainer');
    
    if (!qrImage) {
        showAlert('error', 'No hay código QR para imprimir');
        return;
    }
    
    const vehicleName = document.getElementById('qrVehicleName').textContent;
    const plate = document.getElementById('qrVehiclePlate').textContent;
    
    // Crear ventana de impresión
    const printWindow = window.open('', '_blank');
    printWindow.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <title>QR - ${plate}</title>
            <style>
                body {
                    font-family: Arial, sans-serif;
                    text-align: center;
                    padding: 20px;
                }
                .qr-container {
                    border: 2px solid #333;
                    padding: 20px;
                    display: inline-block;
                    border-radius: 10px;
                }
                .vehicle-name {
                    font-size: 18px;
                    font-weight: bold;
                    margin-bottom: 10px;
                }
                .plate {
                    font-size: 24px;
                    font-weight: bold;
                    background: #333;
                    color: white;
                    padding: 5px 15px;
                    border-radius: 5px;
                    display: inline-block;
                    margin-bottom: 15px;
                }
                .qr-image {
                    max-width: 300px;
                }
                .instructions {
                    margin-top: 15px;
                    font-size: 12px;
                    color: #666;
                }
                @media print {
                    body { margin: 0; }
                    .qr-container { border: 2px solid #000; }
                }
            </style>
        </head>
        <body onload="window.print(); window.close();">
            <div class="qr-container">
                <div class="vehicle-name">${vehicleName}</div>
                <div class="plate">${plate}</div>
                <div>
                    <img src="${qrImage.src}" class="qr-image" alt="QR Code">
                </div>
                <div class="instructions">
                    Escanea para registrar salida/entrada
                </div>
            </div>
        </body>
        </html>
    `);
    printWindow.document.close();
}

// Abrir URL del QR en nueva pestaña
function openQRUrl() {
    const url = document.getElementById('qrCheckoutUrl').value;
    if (url) {
        window.open(url, '_blank');
    } else {
        showAlert('error', 'No hay URL disponible');
    }
}

// Copiar URL del QR al portapapeles
function copyQRUrl() {
    const url = document.getElementById('qrCheckoutUrl').value;
    if (url) {
        navigator.clipboard.writeText(url).then(() => {
            showAlert('success', 'URL copiada al portapapeles');
        }).catch(err => {
            // Fallback para navegadores antiguos
            const tempInput = document.createElement('input');
            tempInput.value = url;
            document.body.appendChild(tempInput);
            tempInput.select();
            document.execCommand('copy');
            document.body.removeChild(tempInput);
            showAlert('success', 'URL copiada al portapapeles');
        });
    } else {
        showAlert('error', 'No hay URL para copiar');
    }
}
</script>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
