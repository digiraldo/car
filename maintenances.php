<?php
/**
 * maintenances.php - Vista de Mantenimientos (Sistema Unificado)
 * 
 * Esta página muestra los mantenimientos filtrados del sistema unificado de salidas.
 * Los mantenimientos ahora se gestionan como trip_type='maintenance' en rentals.
 * 
 * Subtipos de mantenimiento: preventive, corrective, inspection
 * Estados: active (en progreso), returned (completado), cancelled
 * Prioridades: low, medium, high, urgent
 * 
 * Permisos:
 * - Owner: Acceso total a todos los mantenimientos
 * - Primary Admin/Admin: Acceso a mantenimientos de sus áreas
 * - Editor: Solo visualización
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

// Verificar permisos para mantenimientos
$canManage = Middleware::canManageMaintenances();
$canCreate = $canManage;

// Instanciar managers (Sistema Unificado)
$rentalManager = new RentalManager();
$vehicleManager = new VehicleManager();
$areaManager = new AreaManager();

// Obtener IDs de vehículos accesibles
if ($selectedAreaId) {
    $accessibleVehicleIds = $areaManager->getVehicleIds($selectedAreaId);
} else {
    $accessibleVehicleIds = Middleware::getUserVehicleIds();
}

// Obtener mantenimientos del sistema unificado
$allMaintenances = $rentalManager->getByTripType('maintenance');

// Filtrar por vehículos accesibles si no es Owner sin área seleccionada
if (!($isOwner && !$selectedAreaId)) {
    $maintenances = array_filter($allMaintenances, function($m) use ($accessibleVehicleIds) {
        return in_array($m['vehicle_id'], $accessibleVehicleIds);
    });
    $maintenances = array_values($maintenances);
} else {
    $maintenances = $allMaintenances;
}

// Añadir información del vehículo y área a cada mantenimiento
foreach ($maintenances as $key => $maintenance) {
    if (!empty($maintenance['vehicle_id'])) {
        $vehicle = $vehicleManager->getById($maintenance['vehicle_id']);
        if ($vehicle) {
            $maintenances[$key]['vehicle'] = [
                'id' => $vehicle['id'],
                'plate' => $vehicle['plate'] ?? '',
                'brand' => $vehicle['brand'] ?? '',
                'model' => $vehicle['model'] ?? '',
                'display_name' => ($vehicle['brand'] ?? '') . ' ' . ($vehicle['model'] ?? '') . ' (' . ($vehicle['plate'] ?? '') . ')'
            ];
        }
    }
    
    // Obtener área del vehículo
    $vehicle = $vehicleManager->getById($maintenance['vehicle_id']);
    if ($vehicle && !empty($vehicle['area_id'])) {
        $area = $areaManager->getById($vehicle['area_id']);
        $maintenances[$key]['area_name'] = $area ? $area['name'] : 'Área desconocida';
        $maintenances[$key]['area_color'] = $area ? ($area['color'] ?? '#667eea') : '#667eea';
    } else {
        $maintenances[$key]['area_name'] = 'Sin asignar';
        $maintenances[$key]['area_color'] = '#6c757d';
    }
    
    // Adaptar campos del sistema unificado al formato de visualización
    $maintenances[$key]['type'] = $maintenance['maintenance']['subtype'] ?? 'corrective';
    $maintenances[$key]['priority'] = $maintenance['maintenance']['priority'] ?? 'medium';
    $maintenances[$key]['description'] = $maintenance['maintenance']['description'] ?? '';
    $maintenances[$key]['provider'] = $maintenance['maintenance']['provider'] ?? '';
    $maintenances[$key]['estimated_cost'] = $maintenance['maintenance']['estimated_cost'] ?? 0;
    $maintenances[$key]['actual_cost'] = $maintenance['maintenance']['actual_cost'] ?? 0;
    
    // Mapear status: active -> in_progress, returned -> completed
    $statusMap = ['active' => 'in_progress', 'returned' => 'completed', 'cancelled' => 'cancelled'];
    $maintenances[$key]['status'] = $statusMap[$maintenance['status']] ?? $maintenance['status'];
    
    // Fecha programada = fecha de salida
    $maintenances[$key]['scheduled_date'] = $maintenance['departure']['datetime'] ?? null;
    $maintenances[$key]['completed_date'] = $maintenance['return']['datetime'] ?? null;
}

// Obtener vehículos disponibles para el formulario (solo status='available')
// Un vehículo NO está disponible si tiene una salida activa o un mantenimiento en progreso
$availableVehicles = [];
foreach ($accessibleVehicleIds as $vehicleId) {
    $vehicle = $vehicleManager->getById($vehicleId);
    if ($vehicle && $vehicle['status'] === 'available') {
        $area = $areaManager->getById($vehicle['area_id']);
        $availableVehicles[] = [
            'id' => $vehicle['id'],
            'plate' => $vehicle['plate'],
            'brand' => $vehicle['brand'],
            'model' => $vehicle['model'],
            'mileage' => $vehicle['mileage'] ?? 0,
            'area_id' => $vehicle['area_id'],
            'area_name' => $area['name'] ?? 'N/A',
            'area_color' => $area['color'] ?? '#6c757d',
            'info' => "{$vehicle['brand']} {$vehicle['model']} ({$vehicle['plate']})"
        ];
    }
}

// Tipos, estados y prioridades (del sistema unificado)
$maintenanceTypes = $rentalManager->getMaintenanceSubtypes();
$maintenanceStatuses = [
    'in_progress' => ['label' => 'En Progreso', 'color' => 'primary'],
    'completed' => ['label' => 'Completado', 'color' => 'success'],
    'cancelled' => ['label' => 'Cancelado', 'color' => 'danger']
];
$maintenancePriorities = $rentalManager->getMaintenancePriorities();

// Estadísticas calculadas desde datos unificados
$stats = [
    'total' => count($maintenances),
    'by_status' => [
        'in_progress' => count(array_filter($maintenances, fn($m) => $m['status'] === 'in_progress')),
        'completed' => count(array_filter($maintenances, fn($m) => $m['status'] === 'completed')),
        'cancelled' => count(array_filter($maintenances, fn($m) => $m['status'] === 'cancelled')),
        'scheduled' => 0 // Ya no existe este estado en el sistema unificado
    ],
    'pending' => count(array_filter($maintenances, fn($m) => $m['status'] === 'in_progress'))
];

$pageTitle = 'Mantenimientos';

// Incluir header
include ROOT_PATH . '/views/layout/header.php';
?>

<style>
/* Estilos para modales */
#maintenanceModal .modal-body,
#viewMaintenanceModal .modal-body {
    max-height: calc(100vh - 210px);
    overflow-y: auto;
}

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

/* Badges de estado */
.badge-scheduled { background-color: #6c757d; }
.badge-in_progress { background-color: #0d6efd; }
.badge-completed { background-color: #198754; }
.badge-cancelled { background-color: #dc3545; }

/* Badges de tipo */
.badge-preventive { background-color: #198754; }
.badge-corrective { background-color: #fd7e14; }
.badge-inspection { background-color: #0dcaf0; color: #000; }

/* Badges de prioridad */
.badge-priority-low { background-color: #6c757d; }
.badge-priority-medium { background-color: #ffc107; color: #000; }
.badge-priority-high { background-color: #fd7e14; }
.badge-priority-urgent { background-color: #dc3545; }

/* Zona de adjuntos */
.attachment-zone {
    border: 2px dashed var(--bs-secondary);
    border-radius: 0.5rem;
    padding: 1.5rem;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s;
    background: var(--bs-tertiary-bg, #f8f9fa);
}

.attachment-zone:hover,
.attachment-zone.drag-over {
    border-color: var(--bs-primary);
    background: rgba(var(--bs-primary-rgb), 0.1);
}

/* Lista de adjuntos */
.attachment-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.5rem;
    border: 1px solid var(--bs-border-color);
    border-radius: 0.375rem;
    margin-bottom: 0.5rem;
    background: var(--bs-body-bg);
}

.attachment-item .attachment-info {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    overflow: hidden;
}

.attachment-item .attachment-name {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.attachment-item .attachment-size {
    color: var(--bs-secondary);
    font-size: 0.75rem;
}

/* Estadísticas */
.stat-card {
    transition: transform 0.2s;
}

.stat-card:hover {
    transform: translateY(-2px);
}
</style>

<div class="container-fluid py-4">
    <!-- Encabezado -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h1 class="h3 mb-0">
                <i class="bi bi-tools me-2"></i>Mantenimientos
            </h1>
            <p class="text-muted mb-0">
                <?php if ($selectedAreaId): ?>
                    Área: <strong><?= htmlspecialchars($selectedAreaName) ?></strong>
                <?php else: ?>
                    Mostrando todos los mantenimientos
                <?php endif; ?>
                <span class="badge bg-secondary ms-2"><?= count($maintenances) ?> registro(s)</span>
            </p>
        </div>
        
        <div class="d-flex gap-2">
            <a href="rentals.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left-right me-2"></i>Ver Todas las Salidas
            </a>
            <?php if ($canCreate && !empty($availableVehicles)): ?>
            <a href="rentals.php?action=new&type=maintenance" class="btn btn-warning">
                <i class="bi bi-plus-circle me-2"></i>Nuevo Mantenimiento
            </a>
            <?php elseif ($canCreate && empty($availableVehicles)): ?>
            <button type="button" class="btn btn-secondary" disabled 
                    title="No hay vehículos disponibles. Todos están en salida o mantenimiento.">
                <i class="bi bi-plus-circle me-2"></i>Nuevo Mantenimiento
            </button>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Aviso de sistema unificado -->
    <div class="alert alert-info alert-dismissible fade show mb-4" role="alert">
        <i class="bi bi-info-circle me-2"></i>
        <strong>Sistema Unificado:</strong> Los mantenimientos ahora se gestionan desde el módulo de Salidas.
        <a href="rentals.php?filter=maintenance" class="alert-link">Ir a Salidas</a> para ver y gestionar todos los registros.
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    
    <!-- Tarjetas de estadísticas -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">Total</p>
                        <h2 class="stat-value mb-0"><?= $stats['total'] ?? 0 ?></h2>
                    </div>
                    <i class="bi bi-tools stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #6c757d, #495057);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">Programados</p>
                        <h2 class="stat-value mb-0"><?= $stats['by_status']['scheduled'] ?? 0 ?></h2>
                    </div>
                    <i class="bi bi-calendar-event stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #17a2b8, #138496);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">En Progreso</p>
                        <h2 class="stat-value mb-0"><?= $stats['by_status']['in_progress'] ?? 0 ?></h2>
                    </div>
                    <i class="bi bi-gear-wide-connected stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #28a745, #20c997);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">Completados</p>
                        <h2 class="stat-value mb-0"><?= $stats['by_status']['completed'] ?? 0 ?></h2>
                    </div>
                    <i class="bi bi-check-circle-fill stat-icon"></i>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #ffc107, #fd7e14);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">Pendientes</p>
                        <h2 class="stat-value mb-0"><?= $stats['pending'] ?? 0 ?></h2>
                    </div>
                    <i class="bi bi-exclamation-triangle stat-icon"></i>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filtros rápidos -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small text-muted">Tipo</label>
                    <select id="filterType" class="form-select form-select-sm">
                        <option value="">Todos los tipos</option>
                        <?php foreach ($maintenanceTypes as $key => $label): ?>
                        <option value="<?= $key ?>"><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small text-muted">Estado</label>
                    <select id="filterStatus" class="form-select form-select-sm">
                        <option value="">Todos los estados</option>
                        <?php foreach ($maintenanceStatuses as $key => $label): ?>
                        <option value="<?= $key ?>"><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small text-muted">Prioridad</label>
                    <select id="filterPriority" class="form-select form-select-sm">
                        <option value="">Todas las prioridades</option>
                        <?php foreach ($maintenancePriorities as $key => $label): ?>
                        <option value="<?= $key ?>"><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small text-muted">Vehículo</label>
                    <select id="filterVehicle" class="form-select form-select-sm">
                        <option value="">Todos los vehículos</option>
                        <?php foreach ($availableVehicles as $vehicle): ?>
                        <option value="<?= $vehicle['id'] ?>">
                            <?= htmlspecialchars($vehicle['plate'] . ' - ' . $vehicle['brand'] . ' ' . $vehicle['model']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Tabla de mantenimientos -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table id="maintenancesTable" class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th data-bs-toggle="tooltip" title="Vehículo asignado al mantenimiento">Vehículo</th>
                            <th data-bs-toggle="tooltip" title="Tipo de mantenimiento: Preventivo, Correctivo o Inspección">Tipo</th>
                            <th data-bs-toggle="tooltip" title="Descripción del trabajo a realizar">Descripción</th>
                            <th data-bs-toggle="tooltip" title="Estado actual: Programado, En Progreso, Completado o Cancelado">Estado</th>
                            <th data-bs-toggle="tooltip" title="Nivel de urgencia: Baja, Media, Alta o Urgente">Prioridad</th>
                            <th data-bs-toggle="tooltip" title="Fecha programada para el mantenimiento">Fecha Prog.</th>
                            <th data-bs-toggle="tooltip" title="Taller o proveedor del servicio">Proveedor</th>
                            <th class="text-end" data-bs-toggle="tooltip" title="Ver detalles, iniciar, completar o cancelar mantenimiento">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($maintenances as $maintenance): ?>
                        <tr data-id="<?= $maintenance['id'] ?>" 
                            data-type="<?= $maintenance['type'] ?>"
                            data-status="<?= $maintenance['status'] ?>"
                            data-priority="<?= $maintenance['priority'] ?? 'medium' ?>"
                            data-vehicle="<?= $maintenance['vehicle_id'] ?>">
                            <td>
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-car-front me-2 text-primary"></i>
                                    <div>
                                        <div class="fw-medium">
                                            <?= htmlspecialchars($maintenance['vehicle']['display_name'] ?? 'N/A') ?>
                                        </div>
                                        <small class="text-muted">
                                            <span class="badge" style="background-color: <?= $maintenance['area_color'] ?>">
                                                <?= htmlspecialchars($maintenance['area_name']) ?>
                                            </span>
                                        </small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge badge-<?= $maintenance['type'] ?>">
                                    <?= $maintenanceTypes[$maintenance['type']]['label'] ?? $maintenance['type'] ?>
                                </span>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="text-truncate" style="max-width: 180px;" 
                                         data-bs-toggle="tooltip" data-bs-placement="top"
                                         title="<?= htmlspecialchars($maintenance['description'] ?? 'Sin descripción') ?>">
                                        <?= htmlspecialchars($maintenance['description'] ?? 'Sin descripción') ?>
                                    </div>
                                    <?php if (!empty($maintenance['attachments'])): ?>
                                    <span class="badge bg-light text-dark border" 
                                          data-bs-toggle="tooltip" title="<?= count($maintenance['attachments']) ?> archivo(s) adjunto(s)">
                                        <i class="bi bi-paperclip"></i> <?= count($maintenance['attachments']) ?>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge badge-<?= $maintenance['status'] ?>">
                                    <?= $maintenanceStatuses[$maintenance['status']]['label'] ?? $maintenance['status'] ?>
                                </span>
                            </td>
                            <td>
                                <?php $priority = $maintenance['priority'] ?? 'medium'; ?>
                                <span class="badge badge-priority-<?= $priority ?>">
                                    <?= $maintenancePriorities[$priority]['label'] ?? $priority ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($maintenance['scheduled_date'])): ?>
                                    <?= date('d/m/Y', strtotime($maintenance['scheduled_date'])) ?>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($maintenance['provider'] ?? '-') ?>
                            </td>
                            <td class="text-end">
                                <div class="btn-group">
                                    <button type="button" class="btn btn-sm btn-outline-info" 
                                            onclick="viewMaintenance('<?= $maintenance['id'] ?>')" 
                                            data-bs-toggle="tooltip" data-bs-placement="top" title="Ver detalles">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    
                                    <?php if ($canManage || $maintenance['created_by'] === $userId): ?>
                                    <?php if ($maintenance['status'] === 'scheduled'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-primary" 
                                            onclick="startMaintenance('<?= $maintenance['id'] ?>')" 
                                            data-bs-toggle="tooltip" data-bs-placement="top" title="Iniciar mantenimiento">
                                        <i class="bi bi-play-fill"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" 
                                            onclick="editMaintenance('<?= $maintenance['id'] ?>')" 
                                            data-bs-toggle="tooltip" data-bs-placement="top" title="Editar">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($maintenance['status'] === 'in_progress'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" 
                                            onclick="openAttachmentsModal('<?= $maintenance['id'] ?>')" 
                                            data-bs-toggle="tooltip" data-bs-placement="top" title="Adjuntar archivos">
                                        <i class="bi bi-paperclip"></i>
                                        <?php if (!empty($maintenance['attachments'])): ?>
                                        <span class="badge bg-primary rounded-pill"><?= count($maintenance['attachments']) ?></span>
                                        <?php endif; ?>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-success" 
                                            onclick="completeMaintenance('<?= $maintenance['id'] ?>')" 
                                            data-bs-toggle="tooltip" data-bs-placement="top" title="Completar mantenimiento">
                                        <i class="bi bi-check-lg"></i>
                                    </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($maintenance['status'] === 'completed'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" 
                                            onclick="openAttachmentsModal('<?= $maintenance['id'] ?>')" 
                                            data-bs-toggle="tooltip" data-bs-placement="top" title="Ver/Agregar adjuntos">
                                        <i class="bi bi-paperclip"></i>
                                        <?php if (!empty($maintenance['attachments'])): ?>
                                        <span class="badge bg-success rounded-pill"><?= count($maintenance['attachments']) ?></span>
                                        <?php endif; ?>
                                    </button>
                                    <?php endif; ?>
                                    
                                    <?php if (in_array($maintenance['status'], ['scheduled', 'in_progress']) && $canManage): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" 
                                            onclick="cancelMaintenance('<?= $maintenance['id'] ?>')" 
                                            data-bs-toggle="tooltip" data-bs-placement="top" title="Cancelar mantenimiento">
                                        <i class="bi bi-x-lg"></i>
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
        </div>
    </div>
</div>

<!-- Modal Crear/Editar Mantenimiento -->
<div class="modal fade" id="maintenanceModal" tabindex="-1" aria-labelledby="maintenanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="maintenanceModalLabel">
                    <i class="bi bi-tools me-2"></i>Nuevo Mantenimiento
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <form id="maintenanceForm">
                    <input type="hidden" id="maintenanceId" name="id">
                    
                    <!-- Vehículo -->
                    <div class="mb-3">
                        <label for="vehicleId" class="form-label">Vehículo <span class="text-danger">*</span></label>
                        <select class="form-select" id="vehicleId" name="vehicle_id" required>
                            <option value="">Seleccionar vehículo...</option>
                            <?php foreach ($availableVehicles as $vehicle): ?>
                            <option value="<?= $vehicle['id'] ?>" data-area="<?= $vehicle['area_id'] ?>">
                                <?= htmlspecialchars($vehicle['plate'] . ' - ' . $vehicle['brand'] . ' ' . $vehicle['model']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="row">
                        <!-- Tipo -->
                        <div class="col-md-6 mb-3">
                            <label for="maintenanceType" class="form-label">Tipo <span class="text-danger">*</span></label>
                            <select class="form-select" id="maintenanceType" name="type" required>
                                <?php foreach ($maintenanceTypes as $key => $typeInfo): ?>
                                <option value="<?= $key ?>"><?= $typeInfo['label'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Prioridad -->
                        <div class="col-md-6 mb-3">
                            <label for="maintenancePriority" class="form-label">Prioridad <span class="text-danger">*</span></label>
                            <select class="form-select" id="maintenancePriority" name="priority" required>
                                <?php foreach ($maintenancePriorities as $key => $priorityInfo): ?>
                                <option value="<?= $key ?>" <?= $key === 'medium' ? 'selected' : '' ?>><?= $priorityInfo['label'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <!-- Descripción -->
                    <div class="mb-3">
                        <label for="description" class="form-label">Descripción <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="description" name="description" rows="3" required 
                                  placeholder="Describa el mantenimiento a realizar..."></textarea>
                    </div>
                    
                    <div class="row">
                        <!-- Fecha programada -->
                        <div class="col-md-6 mb-3">
                            <label for="scheduledDate" class="form-label">Fecha Programada <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="scheduledDate" name="scheduled_date" required>
                        </div>
                        
                        <!-- Costo estimado -->
                        <div class="col-md-6 mb-3">
                            <label for="estimatedCost" class="form-label">Costo Estimado</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="estimatedCost" name="estimated_cost" 
                                       min="0" step="0.01" placeholder="0.00">
                            </div>
                        </div>
                    </div>
                    
                    <!-- Kilometraje actual (auto-llenado) -->
                    <div class="mb-3" id="odometerSection">
                        <label for="currentOdometer" class="form-label">
                            <i class="bi bi-speedometer me-1"></i>Kilometraje Actual
                            <small class="text-muted">(Referencia)</small>
                        </label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="currentOdometer" name="current_odometer" 
                                   min="0" step="1" placeholder="Se carga automáticamente" readonly>
                            <span class="input-group-text">km</span>
                            <button type="button" class="btn btn-outline-secondary" onclick="refreshOdometer()" title="Actualizar">
                                <i class="bi bi-arrow-clockwise"></i>
                            </button>
                        </div>
                        <small class="text-muted" id="odometerSource">Seleccione un vehículo</small>
                    </div>
                    
                    <div class="row">
                        <!-- Proveedor -->
                        <div class="col-md-6 mb-3">
                            <label for="provider" class="form-label">Proveedor/Taller</label>
                            <input type="text" class="form-control" id="provider" name="provider" 
                                   placeholder="Nombre del taller o proveedor">
                        </div>
                        
                        <!-- Contacto -->
                        <div class="col-md-6 mb-3">
                            <label for="contact" class="form-label">Contacto</label>
                            <input type="text" class="form-control" id="contact" name="contact" 
                                   placeholder="Teléfono o email de contacto">
                        </div>
                    </div>
                    
                    <!-- Notas -->
                    <div class="mb-3">
                        <label for="notes" class="form-label">Notas Adicionales</label>
                        <textarea class="form-control" id="notes" name="notes" rows="2" 
                                  placeholder="Observaciones adicionales..."></textarea>
                    </div>
                    
                    <!-- Adjuntos (solo en edición) -->
                    <div id="attachmentsSection" class="mb-3" style="display: none;">
                        <label class="form-label">Archivos Adjuntos</label>
                        <div id="attachmentsList" class="mb-2"></div>
                        <div class="attachment-zone" id="attachmentZone" onclick="document.getElementById('attachmentInput').click()">
                            <i class="bi bi-cloud-upload fs-3 text-muted"></i>
                            <p class="mb-0 text-muted">Arrastra archivos aquí o haz clic para seleccionar</p>
                            <small class="text-muted">Formatos: JPG, PNG, PDF, DOC, XLS. Máx. 5 MB por archivo.</small>
                        </div>
                        <input type="file" id="attachmentInput" class="d-none" 
                               accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx"
                               onchange="uploadAttachment(this.files[0])">
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="saveMaintenance()">
                    <i class="bi bi-check-lg me-1"></i>Guardar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Ver Mantenimiento -->
<div class="modal fade" id="viewMaintenanceModal" tabindex="-1" aria-labelledby="viewMaintenanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="viewMaintenanceModalLabel">
                    <i class="bi bi-tools me-2"></i>Detalles del Mantenimiento
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="viewMaintenanceContent">
                <!-- Contenido dinámico -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Completar Mantenimiento -->
<div class="modal fade" id="completeMaintenanceModal" tabindex="-1" aria-labelledby="completeMaintenanceModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="completeMaintenanceModalLabel">
                    <i class="bi bi-check-circle me-2"></i>Completar Mantenimiento
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <form id="completeMaintenanceForm">
                    <input type="hidden" id="completeMaintenanceId">
                    
                    <!-- Kilometraje -->
                    <div class="mb-3">
                        <label for="completeOdometer" class="form-label">
                            <i class="bi bi-speedometer me-1"></i>Kilometraje Final <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="completeOdometer" name="odometer_end" min="0" required>
                            <span class="input-group-text">km</span>
                        </div>
                        <small class="text-muted" id="completeOdometerRef">Kilometraje inicial: -</small>
                    </div>
                    
                    <!-- Costo Real -->
                    <div class="mb-3">
                        <label for="actualCost" class="form-label">Costo Real</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="number" class="form-control" id="actualCost" name="actual_cost" 
                                   min="0" step="0.01" placeholder="0.00">
                        </div>
                    </div>
                    
                    <!-- Notas de completado -->
                    <div class="mb-3">
                        <label for="completeNotes" class="form-label">Notas de Finalización</label>
                        <textarea class="form-control" id="completeNotes" name="complete_notes" rows="3" 
                                  placeholder="Trabajos realizados, observaciones..."></textarea>
                    </div>
                    
                    <!-- Archivos adjuntos -->
                    <div class="mb-3">
                        <label class="form-label">
                            <i class="bi bi-paperclip me-1"></i>Archivos Adjuntos
                            <span class="badge bg-secondary ms-1" data-bs-toggle="tooltip" 
                                  title="Facturas, fotos del trabajo, documentos de garantía, etc.">?</span>
                        </label>
                        <input type="file" class="form-control" id="completeAttachments" name="attachments[]" multiple
                               accept="image/*,.pdf,.doc,.docx,.xls,.xlsx">
                        <small class="text-muted">Formatos: Imágenes, PDF, Word, Excel (máx. 5MB c/u)</small>
                        
                        <!-- Archivos existentes -->
                        <div id="completeExistingAttachments" class="mt-2"></div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success" onclick="confirmComplete()">
                    <i class="bi bi-check-lg me-1"></i>Completar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Adjuntar Archivos (para mantenimientos en progreso) -->
<div class="modal fade" id="attachmentsModal" tabindex="-1" aria-labelledby="attachmentsModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title" id="attachmentsModalLabel">
                    <i class="bi bi-paperclip me-2"></i>Archivos Adjuntos
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="attachmentMaintenanceId">
                
                <!-- Info del mantenimiento -->
                <div class="alert alert-info small mb-3" id="attachmentMaintenanceInfo">
                    Cargando información...
                </div>
                
                <!-- Archivos existentes -->
                <div class="mb-3">
                    <label class="form-label fw-bold">
                        <i class="bi bi-folder2-open me-1"></i>Archivos Existentes
                    </label>
                    <div id="modalExistingAttachments">
                        <p class="text-muted small">Sin archivos adjuntos</p>
                    </div>
                </div>
                
                <hr>
                
                <!-- Subir nuevos archivos -->
                <div class="mb-3">
                    <label class="form-label fw-bold">
                        <i class="bi bi-cloud-upload me-1"></i>Subir Nuevos Archivos
                    </label>
                    <div class="attachment-zone" id="modalAttachmentZone" onclick="document.getElementById('modalAttachmentInput').click()">
                        <i class="bi bi-cloud-upload fs-3 text-muted"></i>
                        <p class="mb-0 text-muted">Arrastra archivos aquí o haz clic para seleccionar</p>
                        <small class="text-muted">Facturas, fotos del trabajo, documentos. Máx. 5 MB por archivo.</small>
                    </div>
                    <input type="file" id="modalAttachmentInput" class="d-none" 
                           accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx"
                           onchange="uploadModalAttachment(this.files)" multiple>
                </div>
                
                <!-- Progreso de subida -->
                <div id="uploadProgress" class="d-none">
                    <div class="progress mb-2">
                        <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%"></div>
                    </div>
                    <small class="text-muted" id="uploadStatus">Subiendo...</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
// Variables globales
const baseUrl = '<?= BASE_URL ?>';
const csrfToken = '<?= generateCsrfToken() ?>';
const canManage = <?= json_encode($canManage) ?>;
const canDeleteAttachment = <?= json_encode($canManage) ?>;
let currentMaintenanceId = null;

const maintenanceTypes = <?= json_encode($maintenanceTypes) ?>;
const maintenanceStatuses = <?= json_encode($maintenanceStatuses) ?>;
const maintenancePriorities = <?= json_encode($maintenancePriorities) ?>;

// Inicialización
document.addEventListener('DOMContentLoaded', function() {
    // DataTable
    if (typeof $.fn.DataTable !== 'undefined' && document.getElementById('maintenancesTable')) {
        $('#maintenancesTable').DataTable({
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            },
            order: [[5, 'desc']], // Ordenar por fecha programada
            pageLength: 25,
            responsive: true,
            columnDefs: [
                { orderable: false, targets: -1 } // Última columna (acciones) no ordenable
            ]
        });
    }
    
    // Filtros
    document.getElementById('filterType')?.addEventListener('change', applyFilters);
    document.getElementById('filterStatus')?.addEventListener('change', applyFilters);
    document.getElementById('filterPriority')?.addEventListener('change', applyFilters);
    document.getElementById('filterVehicle')?.addEventListener('change', applyFilters);
    
    // Drag & Drop para adjuntos
    setupDragDrop();
    
    // Establecer fecha mínima
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('scheduledDate').min = today;
});

// Aplicar filtros
function applyFilters() {
    const type = document.getElementById('filterType').value;
    const status = document.getElementById('filterStatus').value;
    const priority = document.getElementById('filterPriority').value;
    const vehicle = document.getElementById('filterVehicle').value;
    
    const rows = document.querySelectorAll('#maintenancesTable tbody tr[data-id]');
    
    rows.forEach(row => {
        const matchType = !type || row.dataset.type === type;
        const matchStatus = !status || row.dataset.status === status;
        const matchPriority = !priority || row.dataset.priority === priority;
        const matchVehicle = !vehicle || row.dataset.vehicle === vehicle;
        
        row.style.display = matchType && matchStatus && matchPriority && matchVehicle ? '' : 'none';
    });
}

// Abrir modal de creación
function openCreateModal() {
    currentMaintenanceId = null;
    document.getElementById('maintenanceId').value = '';
    document.getElementById('maintenanceForm').reset();
    document.getElementById('maintenanceModalLabel').innerHTML = '<i class="bi bi-tools me-2"></i>Nuevo Mantenimiento';
    document.getElementById('attachmentsSection').style.display = 'none';
    
    // Limpiar odómetro
    document.getElementById('currentOdometer').value = '';
    document.getElementById('odometerSource').textContent = 'Seleccione un vehículo';
    
    // Establecer fecha de hoy por defecto
    document.getElementById('scheduledDate').value = new Date().toISOString().split('T')[0];
    
    new bootstrap.Modal(document.getElementById('maintenanceModal')).show();
}

// Cargar odómetro del vehículo seleccionado
async function loadVehicleOdometer(vehicleId) {
    if (!vehicleId) {
        document.getElementById('currentOdometer').value = '';
        document.getElementById('odometerSource').textContent = 'Seleccione un vehículo';
        return;
    }
    
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php?action=get_odometer&vehicle_id=${vehicleId}`);
        const data = await response.json();
        
        if (data.success) {
            document.getElementById('currentOdometer').value = data.data.odometer;
            
            // Mostrar fuente del odómetro
            const sources = {
                'vehicle': 'Registro del vehículo',
                'rental': 'Última salida completada',
                'maintenance': 'Último mantenimiento'
            };
            const sourceText = sources[data.data.source] || data.data.source;
            const dateText = data.data.source_date ? 
                ` (${new Date(data.data.source_date).toLocaleDateString('es-ES')})` : '';
            
            document.getElementById('odometerSource').innerHTML = 
                `<i class="bi bi-info-circle me-1"></i>Fuente: ${sourceText}${dateText}`;
        }
    } catch (error) {
        console.error('Error cargando odómetro:', error);
        document.getElementById('odometerSource').textContent = 'Error al cargar';
    }
}

// Actualizar odómetro manualmente
function refreshOdometer() {
    const vehicleId = document.getElementById('vehicleId').value;
    if (vehicleId) {
        loadVehicleOdometer(vehicleId);
        showToast('Kilometraje actualizado', 'info');
    }
}

// Event listener para cambio de vehículo
document.getElementById('vehicleId').addEventListener('change', function() {
    loadVehicleOdometer(this.value);
});

// Editar mantenimiento
async function editMaintenance(id) {
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php?action=get&id=${id}`);
        const data = await response.json();
        
        if (!data.success) {
            showToast(data.message || 'Error al cargar mantenimiento', 'danger');
            return;
        }
        
        const m = data.maintenance;
        currentMaintenanceId = m.id;
        
        document.getElementById('maintenanceId').value = m.id;
        document.getElementById('vehicleId').value = m.vehicle_id;
        document.getElementById('maintenanceType').value = m.type;
        document.getElementById('maintenancePriority').value = m.priority || 'medium';
        document.getElementById('description').value = m.description || '';
        document.getElementById('scheduledDate').value = m.scheduled_date || '';
        document.getElementById('estimatedCost').value = m.estimated_cost || '';
        document.getElementById('provider').value = m.provider || '';
        document.getElementById('contact').value = m.contact || '';
        document.getElementById('notes').value = m.notes || '';
        
        // Cargar odómetro del vehículo
        loadVehicleOdometer(m.vehicle_id);
        
        // Si el mantenimiento tiene odómetro registrado, mostrarlo
        if (m.odometer_start) {
            document.getElementById('currentOdometer').value = m.odometer_start;
            document.getElementById('odometerSource').innerHTML = 
                '<i class="bi bi-info-circle me-1"></i>Registrado al iniciar mantenimiento';
        }
        
        document.getElementById('maintenanceModalLabel').innerHTML = '<i class="bi bi-pencil me-2"></i>Editar Mantenimiento';
        document.getElementById('attachmentsSection').style.display = 'block';
        
        renderAttachments(m.attachments || []);
        
        new bootstrap.Modal(document.getElementById('maintenanceModal')).show();
    } catch (error) {
        console.error('Error:', error);
        showToast('Error al cargar mantenimiento', 'danger');
    }
}

// Guardar mantenimiento
async function saveMaintenance() {
    const form = document.getElementById('maintenanceForm');
    
    if (!form.checkValidity()) {
        form.reportValidity();
        return;
    }
    
    const formData = new FormData(form);
    const data = {
        action: currentMaintenanceId ? 'update' : 'create',
        csrf_token: csrfToken
    };
    
    formData.forEach((value, key) => {
        if (value !== '') data[key] = value;
    });
    
    // Obtener area_id del vehículo seleccionado
    const vehicleSelect = document.getElementById('vehicleId');
    const selectedOption = vehicleSelect.options[vehicleSelect.selectedIndex];
    data.area_id = selectedOption.dataset.area;
    
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });
        
        const result = await response.json();
        
        if (result.success) {
            showToast(currentMaintenanceId ? 'Mantenimiento actualizado' : 'Mantenimiento creado', 'success');
            bootstrap.Modal.getInstance(document.getElementById('maintenanceModal')).hide();
            setTimeout(() => location.reload(), 1000);
        } else {
            showToast(result.message || 'Error al guardar', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showToast('Error al guardar mantenimiento', 'danger');
    }
}

// Ver detalles del mantenimiento
async function viewMaintenance(id) {
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php?action=get&id=${id}`);
        const data = await response.json();
        
        if (!data.success) {
            showToast(data.message || 'Error al cargar mantenimiento', 'danger');
            return;
        }
        
        const m = data.maintenance;
        
        let html = `
            <div class="row">
                <div class="col-md-6">
                    <h6 class="text-muted mb-2">Información General</h6>
                    <p><strong>Vehículo:</strong> ${m.vehicle?.display_name || 'N/A'}</p>
                    <p><strong>Tipo:</strong> <span class="badge badge-${m.type}">${maintenanceTypes[m.type]?.label || m.type}</span></p>
                    <p><strong>Estado:</strong> <span class="badge badge-${m.status}">${maintenanceStatuses[m.status]?.label || m.status}</span></p>
                    <p><strong>Prioridad:</strong> <span class="badge badge-priority-${m.priority || 'medium'}">${maintenancePriorities[m.priority]?.label || 'Media'}</span></p>
                    <p><strong>Descripción:</strong><br>${m.description || 'Sin descripción'}</p>
                </div>
                <div class="col-md-6">
                    <h6 class="text-muted mb-2">Fechas y Costos</h6>
                    <p><strong>Fecha Programada:</strong> ${m.scheduled_date ? new Date(m.scheduled_date).toLocaleDateString('es-ES') : '-'}</p>
                    ${m.started_at ? `<p><strong>Iniciado:</strong> ${new Date(m.started_at).toLocaleString('es-ES')}</p>` : ''}
                    ${m.completed_at ? `<p><strong>Completado:</strong> ${new Date(m.completed_at).toLocaleString('es-ES')}</p>` : ''}
                    <p><strong>Costo Estimado:</strong> $${parseFloat(m.estimated_cost || 0).toFixed(2)}</p>
                    ${m.actual_cost ? `<p><strong>Costo Real:</strong> $${parseFloat(m.actual_cost).toFixed(2)}</p>` : ''}
                    ${m.odometer ? `<p><strong>Kilometraje:</strong> ${m.odometer.toLocaleString()} km</p>` : ''}
                </div>
            </div>
            
            <hr>
            
            <div class="row">
                <div class="col-md-6">
                    <h6 class="text-muted mb-2">Proveedor</h6>
                    <p><strong>Nombre:</strong> ${m.provider || '-'}</p>
                    <p><strong>Contacto:</strong> ${m.contact || '-'}</p>
                </div>
                <div class="col-md-6">
                    <h6 class="text-muted mb-2">Notas</h6>
                    <p>${m.notes || 'Sin notas adicionales'}</p>
                    ${m.complete_notes ? `<p><strong>Notas de finalización:</strong><br>${m.complete_notes}</p>` : ''}
                </div>
            </div>
        `;
        
        // Adjuntos
        if (m.attachments && m.attachments.length > 0) {
            html += `
                <hr>
                <h6 class="text-muted mb-2"><i class="bi bi-paperclip me-1"></i>Archivos Adjuntos (${m.attachments.length})</h6>
                <div class="list-group">
            `;
            
            m.attachments.forEach(att => {
                const icon = getFileIcon(att.type);
                html += `
                    <a href="${baseUrl}/${att.path}" target="_blank" class="list-group-item list-group-item-action d-flex align-items-center">
                        <i class="bi ${icon} me-2 text-primary"></i>
                        <span>${att.original_name}</span>
                        <small class="ms-auto text-muted">${formatFileSize(att.size)}</small>
                    </a>
                `;
            });
            
            html += '</div>';
        }
        
        document.getElementById('viewMaintenanceContent').innerHTML = html;
        new bootstrap.Modal(document.getElementById('viewMaintenanceModal')).show();
    } catch (error) {
        console.error('Error:', error);
        showToast('Error al cargar detalles', 'danger');
    }
}

// Iniciar mantenimiento
async function startMaintenance(id) {
    if (!confirm('¿Iniciar este mantenimiento? El vehículo quedará en estado de mantenimiento.')) {
        return;
    }
    
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'start',
                id: id,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showToast('Mantenimiento iniciado', 'success');
            setTimeout(() => location.reload(), 1000);
        } else {
            showToast(data.message || 'Error al iniciar', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showToast('Error al iniciar mantenimiento', 'danger');
    }
}

// Mostrar modal de completar
async function completeMaintenance(id) {
    document.getElementById('completeMaintenanceId').value = id;
    document.getElementById('completeMaintenanceForm').reset();
    document.getElementById('completeExistingAttachments').innerHTML = '';
    
    // Cargar datos del mantenimiento para mostrar el odómetro inicial y adjuntos existentes
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php?action=get&id=${id}`);
        const data = await response.json();
        
        if (data.success && data.maintenance) {
            const m = data.maintenance;
            const odometerStart = m.odometer_start || 0;
            
            // Mostrar referencia del odómetro inicial
            document.getElementById('completeOdometerRef').innerHTML = 
                `<i class="bi bi-info-circle me-1"></i>Kilometraje inicial: <strong>${odometerStart.toLocaleString()} km</strong>`;
            
            // Pre-llenar con el odómetro inicial como mínimo sugerido
            document.getElementById('completeOdometer').min = odometerStart;
            document.getElementById('completeOdometer').placeholder = `Mín. ${odometerStart.toLocaleString()} km`;
            
            // Si ya tiene costo estimado, mostrarlo como referencia
            if (m.estimated_cost) {
                document.getElementById('actualCost').placeholder = `Estimado: $${parseFloat(m.estimated_cost).toFixed(2)}`;
            }
            
            // Mostrar adjuntos existentes
            if (m.attachments && m.attachments.length > 0) {
                let attachmentsHtml = '<div class="list-group list-group-flush small">';
                attachmentsHtml += '<div class="list-group-item px-0 py-1 text-muted"><i class="bi bi-folder2-open me-1"></i>Archivos existentes:</div>';
                m.attachments.forEach(att => {
                    const icon = getFileIcon(att.type);
                    attachmentsHtml += `
                        <a href="${baseUrl}/${att.path}" target="_blank" class="list-group-item list-group-item-action d-flex align-items-center px-2 py-1">
                            <i class="bi ${icon} me-2 text-primary"></i>
                            <span class="text-truncate">${att.original_name}</span>
                            <small class="ms-auto text-muted">${formatFileSize(att.size)}</small>
                        </a>
                    `;
                });
                attachmentsHtml += '</div>';
                document.getElementById('completeExistingAttachments').innerHTML = attachmentsHtml;
            }
        }
    } catch (error) {
        console.error('Error cargando datos:', error);
    }
    
    new bootstrap.Modal(document.getElementById('completeMaintenanceModal')).show();
}

// Confirmar completar mantenimiento
async function confirmComplete() {
    const id = document.getElementById('completeMaintenanceId').value;
    const odometerEnd = document.getElementById('completeOdometer').value;
    const actualCost = document.getElementById('actualCost').value;
    const completeNotes = document.getElementById('completeNotes').value;
    const attachmentFiles = document.getElementById('completeAttachments').files;
    
    // Validar que se ingrese el kilometraje
    if (!odometerEnd) {
        showToast('El kilometraje final es requerido', 'warning');
        document.getElementById('completeOdometer').focus();
        return;
    }
    
    try {
        // Primero completar el mantenimiento
        const response = await fetch(`${baseUrl}/api/maintenances.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'complete',
                id: id,
                odometer_end: parseInt(odometerEnd),
                actual_cost: actualCost ? parseFloat(actualCost) : null,
                completion_notes: completeNotes,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            // Si hay archivos adjuntos, subirlos
            if (attachmentFiles.length > 0) {
                const formData = new FormData();
                formData.append('action', 'upload_attachment');
                formData.append('id', id);
                formData.append('csrf_token', csrfToken);
                
                for (let i = 0; i < attachmentFiles.length; i++) {
                    formData.append('attachments[]', attachmentFiles[i]);
                }
                
                const uploadResponse = await fetch(`${baseUrl}/api/maintenances.php`, {
                    method: 'POST',
                    body: formData
                });
                
                const uploadData = await uploadResponse.json();
                if (!uploadData.success) {
                    console.warn('Error al subir adjuntos:', uploadData.message);
                }
            }
            
            showToast('Mantenimiento completado', 'success');
            bootstrap.Modal.getInstance(document.getElementById('completeMaintenanceModal')).hide();
            setTimeout(() => location.reload(), 1000);
        } else {
            showToast(data.message || 'Error al completar', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showToast('Error al completar mantenimiento', 'danger');
    }
}

// Cancelar mantenimiento
async function cancelMaintenance(id) {
    const reason = prompt('Motivo de cancelación (opcional):');
    
    if (reason === null) return; // Usuario canceló el prompt
    
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'cancel',
                id: id,
                cancel_reason: reason,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showToast('Mantenimiento cancelado', 'success');
            setTimeout(() => location.reload(), 1000);
        } else {
            showToast(data.message || 'Error al cancelar', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showToast('Error al cancelar mantenimiento', 'danger');
    }
}

// ============================================
// GESTIÓN DE ADJUNTOS
// ============================================

function setupDragDrop() {
    const zone = document.getElementById('attachmentZone');
    if (!zone) return;
    
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
        zone.addEventListener(eventName, preventDefaults, false);
    });
    
    ['dragenter', 'dragover'].forEach(eventName => {
        zone.addEventListener(eventName, () => zone.classList.add('drag-over'), false);
    });
    
    ['dragleave', 'drop'].forEach(eventName => {
        zone.addEventListener(eventName, () => zone.classList.remove('drag-over'), false);
    });
    
    zone.addEventListener('drop', (e) => {
        const files = e.dataTransfer.files;
        if (files.length > 0) {
            uploadAttachment(files[0]);
        }
    });
}

function preventDefaults(e) {
    e.preventDefault();
    e.stopPropagation();
}

// Renderizar adjuntos
function renderAttachments(attachments) {
    const container = document.getElementById('attachmentsList');
    
    if (!attachments || attachments.length === 0) {
        container.innerHTML = '<p class="text-muted small">Sin archivos adjuntos</p>';
        return;
    }
    
    container.innerHTML = attachments.map(att => `
        <div class="attachment-item">
            <div class="attachment-info">
                <i class="bi ${getFileIcon(att.type)} text-primary"></i>
                <a href="${baseUrl}/${att.path}" target="_blank" class="attachment-name text-decoration-none">
                    ${att.original_name}
                </a>
                <span class="attachment-size">(${formatFileSize(att.size)})</span>
            </div>
            ${canDeleteAttachment ? `
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeAttachment('${att.path}')">
                    <i class="bi bi-trash"></i>
                </button>
            ` : ''}
        </div>
    `).join('');
}

// Subir adjunto
async function uploadAttachment(file) {
    if (!currentMaintenanceId) {
        showToast('Primero guarde el mantenimiento', 'warning');
        return;
    }
    
    if (!file) return;
    
    // Validar tamaño (5 MB)
    if (file.size > 5 * 1024 * 1024) {
        showToast('El archivo excede el tamaño máximo (5 MB)', 'warning');
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'upload_attachment');
    formData.append('maintenance_id', currentMaintenanceId);
    formData.append('attachment', file);
    formData.append('csrf_token', csrfToken);
    
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php`, {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            showToast('Archivo subido correctamente', 'success');
            document.getElementById('attachmentInput').value = '';
            
            // Recargar adjuntos
            const getResponse = await fetch(`${baseUrl}/api/maintenances.php?action=get&id=${currentMaintenanceId}`);
            const getData = await getResponse.json();
            if (getData.success) {
                renderAttachments(getData.maintenance.attachments || []);
            }
        } else {
            showToast(data.message || 'Error al subir archivo', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showToast('Error al subir archivo', 'danger');
    }
}

// Eliminar adjunto
async function removeAttachment(path) {
    if (!confirm('¿Eliminar este archivo?')) return;
    
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'remove_attachment',
                maintenance_id: currentMaintenanceId,
                attachment_path: path,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showToast('Archivo eliminado', 'success');
            
            // Recargar adjuntos
            const getResponse = await fetch(`${baseUrl}/api/maintenances.php?action=get&id=${currentMaintenanceId}`);
            const getData = await getResponse.json();
            if (getData.success) {
                renderAttachments(getData.maintenance.attachments || []);
            }
        } else {
            showToast(data.message || 'Error al eliminar archivo', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showToast('Error al eliminar archivo', 'danger');
    }
}

// Obtener icono de archivo
function getFileIcon(mimeType) {
    if (!mimeType) return 'bi-file-earmark';
    if (mimeType.startsWith('image/')) return 'bi-file-image';
    if (mimeType === 'application/pdf') return 'bi-file-pdf';
    if (mimeType.includes('word')) return 'bi-file-word';
    if (mimeType.includes('excel') || mimeType.includes('spreadsheet')) return 'bi-file-excel';
    return 'bi-file-earmark';
}

// Formatear tamaño de archivo
function formatFileSize(bytes) {
    if (!bytes) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
}

// ============================================
// MODAL DE ADJUNTOS (para mantenimientos en progreso)
// ============================================

let attachmentModalMaintenanceId = null;

// Abrir modal de adjuntos
async function openAttachmentsModal(id) {
    attachmentModalMaintenanceId = id;
    document.getElementById('attachmentMaintenanceId').value = id;
    document.getElementById('modalExistingAttachments').innerHTML = '<p class="text-muted small">Cargando...</p>';
    document.getElementById('uploadProgress').classList.add('d-none');
    
    // Configurar drag & drop para el modal
    setupModalDragDrop();
    
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php?action=get&id=${id}`);
        const data = await response.json();
        
        if (data.success && data.maintenance) {
            const m = data.maintenance;
            
            // Mostrar info del mantenimiento
            document.getElementById('attachmentMaintenanceInfo').innerHTML = `
                <strong>${m.vehicle?.display_name || 'Vehículo'}</strong><br>
                <small>
                    <span class="badge badge-${m.type}">${maintenanceTypes[m.type]?.label || m.type}</span>
                    <span class="badge badge-${m.status}">${maintenanceStatuses[m.status]?.label || m.status}</span>
                </small><br>
                <small class="text-muted">${m.description || 'Sin descripción'}</small>
            `;
            
            // Mostrar adjuntos existentes
            renderModalAttachments(m.attachments || []);
        }
    } catch (error) {
        console.error('Error cargando mantenimiento:', error);
        document.getElementById('attachmentMaintenanceInfo').innerHTML = 
            '<span class="text-danger">Error al cargar información</span>';
    }
    
    new bootstrap.Modal(document.getElementById('attachmentsModal')).show();
}

// Renderizar adjuntos en el modal
function renderModalAttachments(attachments) {
    const container = document.getElementById('modalExistingAttachments');
    
    if (!attachments || attachments.length === 0) {
        container.innerHTML = '<p class="text-muted small">Sin archivos adjuntos</p>';
        return;
    }
    
    container.innerHTML = '<div class="list-group list-group-flush">' + 
        attachments.map(att => `
            <div class="list-group-item d-flex align-items-center px-0 py-2">
                <i class="bi ${getFileIcon(att.type)} me-2 text-primary"></i>
                <div class="flex-grow-1 overflow-hidden">
                    <a href="${baseUrl}/${att.path}" target="_blank" class="text-decoration-none text-truncate d-block">
                        ${att.original_name}
                    </a>
                    <small class="text-muted">${formatFileSize(att.size)}</small>
                </div>
                ${canDeleteAttachment ? `
                    <button type="button" class="btn btn-sm btn-outline-danger ms-2" 
                            onclick="removeModalAttachment('${att.path}')" title="Eliminar">
                        <i class="bi bi-trash"></i>
                    </button>
                ` : ''}
            </div>
        `).join('') + '</div>';
}

// Configurar drag & drop para el modal de adjuntos
function setupModalDragDrop() {
    const zone = document.getElementById('modalAttachmentZone');
    if (!zone) return;
    
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
        zone.addEventListener(eventName, preventDefaults, false);
    });
    
    ['dragenter', 'dragover'].forEach(eventName => {
        zone.addEventListener(eventName, () => zone.classList.add('drag-over'), false);
    });
    
    ['dragleave', 'drop'].forEach(eventName => {
        zone.addEventListener(eventName, () => zone.classList.remove('drag-over'), false);
    });
    
    zone.addEventListener('drop', (e) => {
        const files = e.dataTransfer.files;
        if (files.length > 0) {
            uploadModalAttachment(files);
        }
    });
}

// Subir adjuntos desde el modal
async function uploadModalAttachment(files) {
    if (!attachmentModalMaintenanceId || !files || files.length === 0) return;
    
    const progressDiv = document.getElementById('uploadProgress');
    const progressBar = progressDiv.querySelector('.progress-bar');
    const statusText = document.getElementById('uploadStatus');
    
    progressDiv.classList.remove('d-none');
    progressBar.style.width = '0%';
    
    let uploaded = 0;
    const total = files.length;
    
    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        
        // Validar tamaño (5 MB)
        if (file.size > 5 * 1024 * 1024) {
            showToast(`${file.name} excede el tamaño máximo (5 MB)`, 'warning');
            continue;
        }
        
        statusText.textContent = `Subiendo ${file.name}...`;
        
        const formData = new FormData();
        formData.append('action', 'upload_attachment');
        formData.append('maintenance_id', attachmentModalMaintenanceId);
        formData.append('attachment', file);
        formData.append('csrf_token', csrfToken);
        
        try {
            const response = await fetch(`${baseUrl}/api/maintenances.php`, {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            
            if (data.success) {
                uploaded++;
            } else {
                showToast(`Error al subir ${file.name}: ${data.message}`, 'danger');
            }
        } catch (error) {
            console.error('Error subiendo archivo:', error);
            showToast(`Error al subir ${file.name}`, 'danger');
        }
        
        progressBar.style.width = `${((i + 1) / total) * 100}%`;
    }
    
    // Limpiar input
    document.getElementById('modalAttachmentInput').value = '';
    
    // Recargar adjuntos
    if (uploaded > 0) {
        showToast(`${uploaded} archivo(s) subido(s) correctamente`, 'success');
        
        const response = await fetch(`${baseUrl}/api/maintenances.php?action=get&id=${attachmentModalMaintenanceId}`);
        const data = await response.json();
        if (data.success) {
            renderModalAttachments(data.maintenance.attachments || []);
        }
    }
    
    setTimeout(() => {
        progressDiv.classList.add('d-none');
    }, 1000);
}

// Eliminar adjunto desde el modal
async function removeModalAttachment(path) {
    if (!confirm('¿Eliminar este archivo?')) return;
    
    try {
        const response = await fetch(`${baseUrl}/api/maintenances.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'remove_attachment',
                maintenance_id: attachmentModalMaintenanceId,
                attachment_path: path,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showToast('Archivo eliminado', 'success');
            
            // Recargar adjuntos
            const getResponse = await fetch(`${baseUrl}/api/maintenances.php?action=get&id=${attachmentModalMaintenanceId}`);
            const getData = await getResponse.json();
            if (getData.success) {
                renderModalAttachments(getData.maintenance.attachments || []);
            }
        } else {
            showToast(data.message || 'Error al eliminar archivo', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showToast('Error al eliminar archivo', 'danger');
    }
}

// Mostrar toast
function showToast(message, type = 'info') {
    // Usar toastr si está disponible, sino alert
    if (typeof toastr !== 'undefined') {
        toastr[type](message);
    } else {
        alert(message);
    }
}
</script>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
