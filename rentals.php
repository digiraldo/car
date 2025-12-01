<?php
/**
 * rentals.php - Gestión de Salidas/Rentas de Vehículos
 * 
 * Página para registrar y gestionar las salidas de vehículos,
 * retornos y seguimiento de kilometraje.
 * 
 * Permisos:
 * - Owner/Primary Admin/Admin: CRUD completo en sus áreas
 * - Editor: Crear salidas y registrar retornos de sus propias operaciones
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
$selectedVehicleId = $_SESSION['selected_vehicle_id'] ?? null;
$selectedArea = Middleware::getSelectedArea();
$selectedAreaName = $selectedArea ? $selectedArea['name'] : 'Todas las áreas';
$contextualRole = Middleware::getUserRoleInSelectedArea();

// Verificar permisos
$canCreate = true; // Todos pueden crear salidas
$canEdit = in_array($contextualRole, ['primary_admin', 'admin']) || $isOwner;
$canCancel = in_array($contextualRole, ['primary_admin', 'admin']) || $isOwner;
$canDelete = $contextualRole === 'primary_admin' || $isOwner;

// Instanciar managers
$rentalManager = new RentalManager();
$vehicleManager = new VehicleManager();
$areaManager = new AreaManager();

// Obtener IDs de vehículos accesibles
if ($selectedVehicleId) {
    $accessibleVehicleIds = [$selectedVehicleId];
} elseif ($selectedAreaId) {
    $accessibleVehicleIds = $areaManager->getVehicleIds($selectedAreaId);
} else {
    $accessibleVehicleIds = Middleware::getUserVehicleIds();
}

// Obtener rentas según contexto
$rentals = $rentalManager->getByVehicleIds($accessibleVehicleIds);

// Enriquecer datos de rentas
$statuses = RentalManager::getRentalStatuses();
foreach ($rentals as $key => $rental) {
    // Datos del vehículo
    $vehicle = $vehicleManager->getById($rental['vehicle_id']);
    $rentals[$key]['vehicle_plate'] = $vehicle['plate'] ?? 'N/A';
    $rentals[$key]['vehicle_brand'] = $vehicle['brand'] ?? '';
    $rentals[$key]['vehicle_model'] = $vehicle['model'] ?? '';
    $rentals[$key]['vehicle_info'] = ($vehicle['brand'] ?? '') . ' ' . ($vehicle['model'] ?? '');
    
    // Datos del área
    $area = $areaManager->getById($rental['area_id']);
    $rentals[$key]['area_name'] = $area['name'] ?? 'N/A';
    $rentals[$key]['area_color'] = $area['color'] ?? '#6c757d';
    
    // Datos de estado
    $status = $rental['status'] ?? 'in_progress';
    $rentals[$key]['status_label'] = $statuses[$status]['label'] ?? $status;
    $rentals[$key]['status_color'] = $statuses[$status]['color'] ?? 'secondary';
    $rentals[$key]['status_icon'] = $statuses[$status]['icon'] ?? 'question-circle';
    
    // Kilometraje recorrido
    if (isset($rental['return_odometer']) && isset($rental['departure_odometer'])) {
        $rentals[$key]['km_traveled'] = $rental['return_odometer'] - $rental['departure_odometer'];
    } else {
        $rentals[$key]['km_traveled'] = null;
    }
}

// Obtener vehículos disponibles para nueva salida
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
            'area_name' => $area['name'] ?? 'N/A',
            'area_color' => $area['color'] ?? '#6c757d',
            'info' => "{$vehicle['brand']} {$vehicle['model']} ({$vehicle['plate']})"
        ];
    }
}

// Estadísticas
$stats = $rentalManager->getStats($accessibleVehicleIds);

// Niveles de combustible
$fuelLevels = RentalManager::getFuelLevels();

// Condiciones del vehículo
$vehicleConditions = [
    'excellent' => 'Excelente',
    'good' => 'Bueno',
    'fair' => 'Regular',
    'poor' => 'Malo'
];

$pageTitle = 'Salidas de Vehículos';

// Incluir header
include ROOT_PATH . '/views/layout/header.php';
?>

<style>
/* Estilos para modales */
#rentalModal .modal-body,
#checkinModal .modal-body,
#viewRentalModal .modal-body {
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

/* Tarjetas de estadísticas */
.stat-card {
    border-radius: 1rem;
    padding: 1.25rem;
    color: white;
    transition: transform 0.2s, box-shadow 0.2s;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.stat-card .stat-icon {
    font-size: 2rem;
    opacity: 0.8;
}

.stat-card .stat-value {
    font-size: 1.75rem;
    font-weight: 700;
}

.stat-card .stat-label {
    font-size: 0.875rem;
    opacity: 0.9;
}

/* Filtros */
.filter-btn {
    transition: all 0.2s;
}

.filter-btn.active {
    box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), 0.25);
}

/* Tabla */
#rentalsTable tbody tr {
    transition: background-color 0.2s;
}

#rentalsTable tbody tr:hover {
    background-color: rgba(var(--bs-primary-rgb), 0.05);
}
</style>

<div class="container-fluid py-4">
    <!-- Encabezado -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">
                <i class="bi bi-car-front me-2"></i>Salidas de Vehículos
            </h1>
            <p class="text-muted mb-0">
                <?php if ($selectedVehicleId): 
                    $selVehicle = $vehicleManager->getById($selectedVehicleId);
                ?>
                    Vehículo: <strong><?= htmlspecialchars($selVehicle['plate'] ?? 'N/A') ?></strong>
                    <span class="text-muted">
                        (<?= htmlspecialchars(($selVehicle['brand'] ?? '') . ' ' . ($selVehicle['model'] ?? '')) ?>)
                    </span>
                <?php elseif ($selectedAreaId): ?>
                    Área: <strong><?= htmlspecialchars($selectedAreaName) ?></strong>
                <?php else: ?>
                    Mostrando todas las áreas
                <?php endif; ?>
            </p>
        </div>
        
        <?php if ($canCreate && !empty($availableVehicles)): ?>
        <button type="button" class="btn btn-primary" onclick="openCreateModal()">
            <i class="bi bi-plus-lg me-1"></i>Nueva Salida
        </button>
        <?php elseif (empty($availableVehicles)): ?>
        <button type="button" class="btn btn-secondary" disabled title="No hay vehículos disponibles">
            <i class="bi bi-plus-lg me-1"></i>Nueva Salida
        </button>
        <?php endif; ?>
    </div>
    
    <!-- Tarjetas de estadísticas -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">Total</p>
                        <h2 class="stat-value mb-0"><?= $stats['total'] ?></h2>
                    </div>
                    <i class="bi bi-car-front stat-icon"></i>
                </div>
            </div>
        </div>
        
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #ffc107, #fd7e14);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">En Progreso</p>
                        <h2 class="stat-value mb-0"><?= $stats['in_progress'] ?></h2>
                    </div>
                    <i class="bi bi-car-front-fill stat-icon"></i>
                </div>
            </div>
        </div>
        
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #28a745, #20c997);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">Devueltos</p>
                        <h2 class="stat-value mb-0"><?= $stats['returned'] ?></h2>
                    </div>
                    <i class="bi bi-check-circle-fill stat-icon"></i>
                </div>
            </div>
        </div>
        
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #17a2b8, #138496);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">Este Mes</p>
                        <h2 class="stat-value mb-0"><?= $stats['this_month'] ?></h2>
                    </div>
                    <i class="bi bi-calendar-month stat-icon"></i>
                </div>
            </div>
        </div>
        
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #6c757d, #495057);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">Km Total</p>
                        <h2 class="stat-value mb-0"><?= number_format($stats['total_km']) ?></h2>
                    </div>
                    <i class="bi bi-speedometer2 stat-icon"></i>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filtros de estado -->
    <div class="mb-4">
        <div class="btn-group flex-wrap" role="group">
            <button type="button" class="btn btn-outline-primary filter-btn active" data-filter="all">
                <i class="bi bi-list me-1"></i>Todos
            </button>
            <button type="button" class="btn btn-outline-warning filter-btn" data-filter="in_progress">
                <i class="bi bi-car-front-fill me-1"></i>En Progreso
            </button>
            <button type="button" class="btn btn-outline-success filter-btn" data-filter="returned">
                <i class="bi bi-check-circle-fill me-1"></i>Devueltos
            </button>
            <button type="button" class="btn btn-outline-danger filter-btn" data-filter="overdue">
                <i class="bi bi-exclamation-triangle-fill me-1"></i>Vencidos
            </button>
            <button type="button" class="btn btn-outline-secondary filter-btn" data-filter="cancelled">
                <i class="bi bi-x-circle-fill me-1"></i>Cancelados
            </button>
        </div>
    </div>
    
    <!-- Tabla de rentas -->
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table id="rentalsTable" class="table table-hover">
                    <thead>
                        <tr>
                            <th>Vehículo</th>
                            <th>Responsable</th>
                            <th>Destino</th>
                            <th>Salida</th>
                            <th>Retorno</th>
                            <th>Km</th>
                            <th>Estado</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rentals as $rental): ?>
                        <tr data-status="<?= htmlspecialchars($rental['status']) ?>">
                            <td>
                                <div class="d-flex align-items-center">
                                    <div>
                                        <strong><?= htmlspecialchars($rental['vehicle_plate']) ?></strong>
                                        <br>
                                        <small class="text-muted"><?= htmlspecialchars($rental['vehicle_info']) ?></small>
                                    </div>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($rental['assigned_to']) ?></td>
                            <td>
                                <?php if ($rental['destination']): ?>
                                    <span title="<?= htmlspecialchars($rental['purpose'] ?? '') ?>">
                                        <?= htmlspecialchars($rental['destination']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <small>
                                    <?= date('d/m/Y H:i', strtotime($rental['departure_datetime'])) ?>
                                    <br>
                                    <span class="text-muted"><?= number_format($rental['departure_odometer']) ?> km</span>
                                </small>
                            </td>
                            <td>
                                <?php if ($rental['return_datetime']): ?>
                                <small>
                                    <?= date('d/m/Y H:i', strtotime($rental['return_datetime'])) ?>
                                    <br>
                                    <span class="text-muted"><?= number_format($rental['return_odometer']) ?> km</span>
                                </small>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($rental['km_traveled'] !== null): ?>
                                    <span class="badge bg-info"><?= number_format($rental['km_traveled']) ?> km</span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-<?= $rental['status_color'] ?>">
                                    <i class="bi bi-<?= $rental['status_icon'] ?> me-1"></i>
                                    <?= htmlspecialchars($rental['status_label']) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="btn-group">
                                    <button type="button" class="btn btn-sm btn-outline-info" 
                                            onclick="viewRental('<?= $rental['id'] ?>')" title="Ver detalles">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    
                                    <?php if ($rental['status'] === 'in_progress'): ?>
                                        <button type="button" class="btn btn-sm btn-outline-success" 
                                                onclick="openCheckinModal('<?= $rental['id'] ?>')" title="Registrar retorno">
                                            <i class="bi bi-box-arrow-in-down"></i>
                                        </button>
                                        
                                        <?php if ($canEdit || $rental['created_by'] === $userId): ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary" 
                                                onclick="openEditModal('<?= $rental['id'] ?>')" title="Editar">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($canCancel): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" 
                                                onclick="openCancelModal('<?= $rental['id'] ?>')" title="Cancelar">
                                            <i class="bi bi-x-circle"></i>
                                        </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    
                                    <?php if ($canDelete && $rental['status'] !== 'in_progress'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" 
                                            onclick="deleteRental('<?= $rental['id'] ?>')" title="Eliminar">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if (empty($rentals)): ?>
            <div class="text-center py-5">
                <i class="bi bi-car-front fs-1 text-muted mb-3 d-block"></i>
                <h5 class="text-muted">No hay salidas registradas</h5>
                <?php if (!empty($availableVehicles)): ?>
                <p class="text-muted mb-3">Registra la primera salida de vehículo</p>
                <button type="button" class="btn btn-primary" onclick="openCreateModal()">
                    <i class="bi bi-plus-lg me-1"></i>Nueva Salida
                </button>
                <?php else: ?>
                <p class="text-muted mb-0">No hay vehículos disponibles para salida</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Nueva/Editar Salida -->
<div class="modal fade" id="rentalModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="rentalModalTitle">
                    <i class="bi bi-car-front me-2"></i>Nueva Salida
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="rentalForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="id" id="rentalId">
                <input type="hidden" name="action" id="rentalAction" value="create">
                
                <div class="modal-body">
                    <div class="row g-3">
                        <!-- Vehículo -->
                        <div class="col-12">
                            <label for="vehicleSelect" class="form-label fw-bold">
                                <i class="bi bi-car-front me-1"></i>Vehículo <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="vehicleSelect" name="vehicle_id" required>
                                <option value="">Seleccionar vehículo...</option>
                                <?php foreach ($availableVehicles as $vehicle): ?>
                                <option value="<?= $vehicle['id'] ?>" 
                                        data-mileage="<?= $vehicle['mileage'] ?>"
                                        data-info="<?= htmlspecialchars($vehicle['info']) ?>">
                                    <?= htmlspecialchars($vehicle['info']) ?> - 
                                    <span class="text-muted"><?= htmlspecialchars($vehicle['area_name']) ?></span>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Responsable -->
                        <div class="col-md-6">
                            <label for="assignedTo" class="form-label fw-bold">
                                <i class="bi bi-person me-1"></i>Responsable <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="assignedTo" name="assigned_to" 
                                   required placeholder="Nombre del conductor/responsable">
                        </div>
                        
                        <!-- Destino -->
                        <div class="col-md-6">
                            <label for="destination" class="form-label fw-bold">
                                <i class="bi bi-geo-alt me-1"></i>Destino
                            </label>
                            <input type="text" class="form-control" id="destination" name="destination" 
                                   placeholder="Lugar de destino">
                        </div>
                        
                        <!-- Motivo -->
                        <div class="col-12">
                            <label for="purpose" class="form-label fw-bold">
                                <i class="bi bi-card-text me-1"></i>Motivo/Propósito
                            </label>
                            <input type="text" class="form-control" id="purpose" name="purpose" 
                                   placeholder="Motivo de la salida">
                        </div>
                        
                        <!-- Fecha/Hora Salida -->
                        <div class="col-md-6">
                            <label for="departureDatetime" class="form-label fw-bold">
                                <i class="bi bi-calendar-event me-1"></i>Fecha/Hora Salida <span class="text-danger">*</span>
                            </label>
                            <input type="datetime-local" class="form-control" id="departureDatetime" 
                                   name="departure_datetime" required>
                        </div>
                        
                        <!-- Fecha/Hora Retorno Esperado -->
                        <div class="col-md-6">
                            <label for="expectedReturn" class="form-label fw-bold">
                                <i class="bi bi-calendar-check me-1"></i>Retorno Esperado
                            </label>
                            <input type="datetime-local" class="form-control" id="expectedReturn" 
                                   name="expected_return">
                        </div>
                        
                        <!-- Kilometraje Salida -->
                        <div class="col-md-6">
                            <label for="departureOdometer" class="form-label fw-bold">
                                <i class="bi bi-speedometer2 me-1"></i>Kilometraje Salida <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="departureOdometer" 
                                       name="departure_odometer" required min="0">
                                <span class="input-group-text">km</span>
                            </div>
                        </div>
                        
                        <!-- Combustible Inicial -->
                        <div class="col-md-6">
                            <label for="fuelStart" class="form-label fw-bold">
                                <i class="bi bi-fuel-pump me-1"></i>Combustible Inicial
                            </label>
                            <select class="form-select" id="fuelStart" name="fuel_start">
                                <?php foreach ($fuelLevels as $value => $label): ?>
                                <option value="<?= $value ?>" <?= $value === 'full' ? 'selected' : '' ?>>
                                    <?= $label ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Condición del Vehículo -->
                        <div class="col-md-6">
                            <label for="vehicleConditionStart" class="form-label fw-bold">
                                <i class="bi bi-check2-square me-1"></i>Condición del Vehículo
                            </label>
                            <select class="form-select" id="vehicleConditionStart" name="vehicle_condition_start">
                                <?php foreach ($vehicleConditions as $value => $label): ?>
                                <option value="<?= $value ?>" <?= $value === 'good' ? 'selected' : '' ?>>
                                    <?= $label ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Notas -->
                        <div class="col-12">
                            <label for="notes" class="form-label fw-bold">
                                <i class="bi bi-journal-text me-1"></i>Notas
                            </label>
                            <textarea class="form-control" id="notes" name="notes" rows="2" 
                                      placeholder="Observaciones adicionales"></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i>Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Registrar Retorno (Check-in) -->
<div class="modal fade" id="checkinModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title">
                    <i class="bi bi-box-arrow-in-down me-2"></i>Registrar Retorno
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="checkinForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="id" id="checkinRentalId">
                <input type="hidden" name="action" value="checkin">
                
                <div class="modal-body">
                    <!-- Info del vehículo -->
                    <div class="alert alert-info mb-3">
                        <strong id="checkinVehicleInfo"></strong>
                        <br>
                        <small>Km salida: <span id="checkinDepartureKm"></span></small>
                    </div>
                    
                    <div class="row g-3">
                        <!-- Fecha/Hora Retorno -->
                        <div class="col-12">
                            <label for="returnDatetime" class="form-label fw-bold">
                                <i class="bi bi-calendar-event me-1"></i>Fecha/Hora Retorno <span class="text-danger">*</span>
                            </label>
                            <input type="datetime-local" class="form-control" id="returnDatetime" 
                                   name="return_datetime" required>
                        </div>
                        
                        <!-- Kilometraje Retorno -->
                        <div class="col-12">
                            <label for="returnOdometer" class="form-label fw-bold">
                                <i class="bi bi-speedometer2 me-1"></i>Kilometraje Retorno <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="returnOdometer" 
                                       name="return_odometer" required min="0">
                                <span class="input-group-text">km</span>
                            </div>
                            <div class="form-text" id="kmTraveledInfo"></div>
                        </div>
                        
                        <!-- Combustible Final -->
                        <div class="col-md-6">
                            <label for="fuelEnd" class="form-label fw-bold">
                                <i class="bi bi-fuel-pump me-1"></i>Combustible
                            </label>
                            <select class="form-select" id="fuelEnd" name="fuel_end">
                                <?php foreach ($fuelLevels as $value => $label): ?>
                                <option value="<?= $value ?>"><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Condición Final -->
                        <div class="col-md-6">
                            <label for="vehicleConditionEnd" class="form-label fw-bold">
                                <i class="bi bi-check2-square me-1"></i>Condición
                            </label>
                            <select class="form-select" id="vehicleConditionEnd" name="vehicle_condition_end">
                                <?php foreach ($vehicleConditions as $value => $label): ?>
                                <option value="<?= $value ?>" <?= $value === 'good' ? 'selected' : '' ?>>
                                    <?= $label ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Requiere mantenimiento -->
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="needsMaintenance" 
                                       name="needs_maintenance" value="1">
                                <label class="form-check-label" for="needsMaintenance">
                                    <i class="bi bi-tools me-1"></i>Requiere mantenimiento
                                </label>
                            </div>
                        </div>
                        
                        <!-- Notas de retorno -->
                        <div class="col-12">
                            <label for="returnNotes" class="form-label fw-bold">
                                <i class="bi bi-journal-text me-1"></i>Observaciones
                            </label>
                            <textarea class="form-control" id="returnNotes" name="return_notes" rows="2" 
                                      placeholder="Novedades o comentarios del retorno"></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check-lg me-1"></i>Registrar Retorno
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Ver Detalles -->
<div class="modal fade" id="viewRentalModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">
                    <i class="bi bi-eye me-2"></i>Detalles de la Salida
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="viewRentalContent">
                <!-- Contenido cargado dinámicamente -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Cancelar Salida -->
<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="bi bi-x-circle me-2"></i>Cancelar Salida
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="cancelForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="id" id="cancelRentalId">
                <input type="hidden" name="action" value="cancel">
                
                <div class="modal-body">
                    <p>¿Estás seguro de que deseas cancelar esta salida?</p>
                    <p class="text-muted small">El vehículo volverá a estar disponible.</p>
                    
                    <div class="mb-3">
                        <label for="cancelReason" class="form-label">Motivo de cancelación</label>
                        <textarea class="form-control" id="cancelReason" name="reason" rows="2" 
                                  placeholder="Opcional: indica el motivo"></textarea>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">No, volver</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-x-circle me-1"></i>Sí, cancelar salida
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Variables globales
const baseUrl = '<?= BASE_URL ?>';
const csrfToken = '<?= generateCsrfToken() ?>';
let currentRentalId = null;
let currentRentalData = null;
let dataTable = null;

// Inicializar DataTable
document.addEventListener('DOMContentLoaded', function() {
    // Inicializar DataTable si hay datos
    if (document.querySelector('#rentalsTable tbody tr')) {
        dataTable = new DataTable('#rentalsTable', {
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            },
            order: [[3, 'desc']], // Ordenar por fecha de salida descendente
            pageLength: 25,
            responsive: true,
            columnDefs: [
                { orderable: false, targets: -1 } // Deshabilitar orden en columna acciones
            ]
        });
    }
    
    // Establecer fecha/hora actual por defecto
    const now = new Date();
    now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
    document.getElementById('departureDatetime').value = now.toISOString().slice(0, 16);
    document.getElementById('returnDatetime').value = now.toISOString().slice(0, 16);
    
    // Filtros de estado
    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            
            const filter = this.dataset.filter;
            filterTable(filter);
        });
    });
    
    // Actualizar kilometraje cuando cambia el vehículo
    document.getElementById('vehicleSelect').addEventListener('change', function() {
        const selected = this.options[this.selectedIndex];
        if (selected.value) {
            document.getElementById('departureOdometer').value = selected.dataset.mileage || 0;
        }
    });
    
    // Calcular km recorridos en check-in
    document.getElementById('returnOdometer').addEventListener('input', function() {
        const departureKm = parseInt(document.getElementById('checkinDepartureKm').textContent.replace(/,/g, '')) || 0;
        const returnKm = parseInt(this.value) || 0;
        const traveled = returnKm - departureKm;
        
        if (traveled >= 0) {
            document.getElementById('kmTraveledInfo').textContent = `Km recorridos: ${traveled.toLocaleString()} km`;
            document.getElementById('kmTraveledInfo').classList.remove('text-danger');
        } else {
            document.getElementById('kmTraveledInfo').textContent = 'El kilometraje no puede ser menor al de salida';
            document.getElementById('kmTraveledInfo').classList.add('text-danger');
        }
    });
});

// Filtrar tabla por estado
function filterTable(status) {
    const rows = document.querySelectorAll('#rentalsTable tbody tr');
    
    rows.forEach(row => {
        if (status === 'all' || row.dataset.status === status) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
    
    // Actualizar DataTable si está activo
    if (dataTable) {
        dataTable.draw();
    }
}

// Abrir modal de nueva salida
function openCreateModal() {
    document.getElementById('rentalModalTitle').innerHTML = '<i class="bi bi-car-front me-2"></i>Nueva Salida';
    document.getElementById('rentalAction').value = 'create';
    document.getElementById('rentalId').value = '';
    document.getElementById('rentalForm').reset();
    
    // Establecer fecha/hora actual
    const now = new Date();
    now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
    document.getElementById('departureDatetime').value = now.toISOString().slice(0, 16);
    
    // Habilitar selector de vehículo
    document.getElementById('vehicleSelect').disabled = false;
    
    new bootstrap.Modal(document.getElementById('rentalModal')).show();
}

// Abrir modal de edición
async function openEditModal(rentalId) {
    try {
        const response = await fetch(`${baseUrl}/api/rentals.php?action=get&id=${rentalId}`);
        const data = await response.json();
        
        if (!data.success) {
            showAlert(data.message || 'Error al cargar la salida', 'danger');
            return;
        }
        
        const rental = data.rental;
        currentRentalData = rental;
        
        document.getElementById('rentalModalTitle').innerHTML = '<i class="bi bi-pencil me-2"></i>Editar Salida';
        document.getElementById('rentalAction').value = 'update';
        document.getElementById('rentalId').value = rental.id;
        
        // Llenar formulario
        document.getElementById('vehicleSelect').value = rental.vehicle_id;
        document.getElementById('vehicleSelect').disabled = true; // No permitir cambiar vehículo
        document.getElementById('assignedTo').value = rental.assigned_to || '';
        document.getElementById('destination').value = rental.destination || '';
        document.getElementById('purpose').value = rental.purpose || '';
        document.getElementById('departureDatetime').value = rental.departure_datetime.slice(0, 16);
        document.getElementById('expectedReturn').value = rental.expected_return ? rental.expected_return.slice(0, 16) : '';
        document.getElementById('departureOdometer').value = rental.departure_odometer;
        document.getElementById('departureOdometer').readOnly = true; // No permitir cambiar km de salida
        document.getElementById('fuelStart').value = rental.fuel_start || 'full';
        document.getElementById('vehicleConditionStart').value = rental.vehicle_condition_start || 'good';
        document.getElementById('notes').value = rental.notes || '';
        
        new bootstrap.Modal(document.getElementById('rentalModal')).show();
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al cargar la salida', 'danger');
    }
}

// Abrir modal de check-in
async function openCheckinModal(rentalId) {
    try {
        const response = await fetch(`${baseUrl}/api/rentals.php?action=get&id=${rentalId}`);
        const data = await response.json();
        
        if (!data.success) {
            showAlert(data.message || 'Error al cargar la salida', 'danger');
            return;
        }
        
        const rental = data.rental;
        currentRentalData = rental;
        
        document.getElementById('checkinRentalId').value = rental.id;
        document.getElementById('checkinVehicleInfo').textContent = rental.vehicle_info?.info || 
            `${rental.vehicle_info?.brand} ${rental.vehicle_info?.model} (${rental.vehicle_info?.plate})`;
        document.getElementById('checkinDepartureKm').textContent = rental.departure_odometer.toLocaleString();
        document.getElementById('returnOdometer').min = rental.departure_odometer;
        document.getElementById('returnOdometer').value = '';
        document.getElementById('kmTraveledInfo').textContent = '';
        
        // Establecer fecha/hora actual
        const now = new Date();
        now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
        document.getElementById('returnDatetime').value = now.toISOString().slice(0, 16);
        
        document.getElementById('checkinForm').reset();
        document.getElementById('checkinRentalId').value = rental.id;
        document.getElementById('returnDatetime').value = now.toISOString().slice(0, 16);
        
        new bootstrap.Modal(document.getElementById('checkinModal')).show();
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al cargar la salida', 'danger');
    }
}

// Abrir modal de cancelación
function openCancelModal(rentalId) {
    document.getElementById('cancelRentalId').value = rentalId;
    document.getElementById('cancelReason').value = '';
    new bootstrap.Modal(document.getElementById('cancelModal')).show();
}

// Ver detalles de la renta
async function viewRental(rentalId) {
    try {
        const response = await fetch(`${baseUrl}/api/rentals.php?action=get&id=${rentalId}`);
        const data = await response.json();
        
        if (!data.success) {
            showAlert(data.message || 'Error al cargar la salida', 'danger');
            return;
        }
        
        const rental = data.rental;
        const vehicle = rental.vehicle_info;
        const fuelLevels = <?= json_encode($fuelLevels) ?>;
        const conditions = <?= json_encode($vehicleConditions) ?>;
        
        let kmTraveled = '-';
        if (rental.return_odometer && rental.departure_odometer) {
            kmTraveled = (rental.return_odometer - rental.departure_odometer).toLocaleString() + ' km';
        }
        
        const statusColors = {
            'in_progress': 'warning',
            'returned': 'success',
            'cancelled': 'secondary',
            'overdue': 'danger'
        };
        
        document.getElementById('viewRentalContent').innerHTML = `
            <div class="row">
                <div class="col-md-6">
                    <h6 class="text-primary border-bottom pb-2">
                        <i class="bi bi-car-front me-2"></i>Vehículo
                    </h6>
                    <table class="table table-sm table-borderless">
                        <tr>
                            <th width="35%">Placa:</th>
                            <td><strong>${vehicle?.plate || 'N/A'}</strong></td>
                        </tr>
                        <tr>
                            <th>Vehículo:</th>
                            <td>${vehicle?.brand || ''} ${vehicle?.model || ''}</td>
                        </tr>
                        <tr>
                            <th>Área:</th>
                            <td>
                                <span class="badge" style="background-color: ${rental.area_info?.color || '#6c757d'}">
                                    ${rental.area_info?.name || 'N/A'}
                                </span>
                            </td>
                        </tr>
                    </table>
                </div>
                <div class="col-md-6">
                    <h6 class="text-primary border-bottom pb-2">
                        <i class="bi bi-person me-2"></i>Responsable
                    </h6>
                    <table class="table table-sm table-borderless">
                        <tr>
                            <th width="35%">Nombre:</th>
                            <td><strong>${rental.assigned_to || 'N/A'}</strong></td>
                        </tr>
                        <tr>
                            <th>Destino:</th>
                            <td>${rental.destination || '-'}</td>
                        </tr>
                        <tr>
                            <th>Motivo:</th>
                            <td>${rental.purpose || '-'}</td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <div class="row mt-3">
                <div class="col-md-6">
                    <h6 class="text-success border-bottom pb-2">
                        <i class="bi bi-box-arrow-up me-2"></i>Salida
                    </h6>
                    <table class="table table-sm table-borderless">
                        <tr>
                            <th width="35%">Fecha/Hora:</th>
                            <td>${formatDate(rental.departure_datetime)}</td>
                        </tr>
                        <tr>
                            <th>Kilometraje:</th>
                            <td>${rental.departure_odometer?.toLocaleString() || '0'} km</td>
                        </tr>
                        <tr>
                            <th>Combustible:</th>
                            <td>${fuelLevels[rental.fuel_start] || rental.fuel_start || '-'}</td>
                        </tr>
                        <tr>
                            <th>Condición:</th>
                            <td>${conditions[rental.vehicle_condition_start] || rental.vehicle_condition_start || '-'}</td>
                        </tr>
                    </table>
                </div>
                <div class="col-md-6">
                    <h6 class="text-info border-bottom pb-2">
                        <i class="bi bi-box-arrow-in-down me-2"></i>Retorno
                    </h6>
                    ${rental.return_datetime ? `
                    <table class="table table-sm table-borderless">
                        <tr>
                            <th width="35%">Fecha/Hora:</th>
                            <td>${formatDate(rental.return_datetime)}</td>
                        </tr>
                        <tr>
                            <th>Kilometraje:</th>
                            <td>${rental.return_odometer?.toLocaleString() || '0'} km</td>
                        </tr>
                        <tr>
                            <th>Combustible:</th>
                            <td>${fuelLevels[rental.fuel_end] || rental.fuel_end || '-'}</td>
                        </tr>
                        <tr>
                            <th>Condición:</th>
                            <td>${conditions[rental.vehicle_condition_end] || rental.vehicle_condition_end || '-'}</td>
                        </tr>
                    </table>
                    ` : '<p class="text-muted">Pendiente de retorno</p>'}
                </div>
            </div>
            
            <div class="row mt-3">
                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="badge bg-${rental.status_color} fs-6">
                                <i class="bi bi-${rental.status === 'returned' ? 'check-circle' : rental.status === 'in_progress' ? 'hourglass-split' : 'x-circle'} me-1"></i>
                                ${rental.status_label}
                            </span>
                        </div>
                        <div class="text-end">
                            <strong>Km Recorridos:</strong> 
                            <span class="badge bg-info fs-6">${kmTraveled}</span>
                        </div>
                    </div>
                </div>
            </div>
            
            ${rental.notes || rental.return_notes ? `
            <div class="row mt-3">
                <div class="col-12">
                    <h6 class="text-secondary border-bottom pb-2">
                        <i class="bi bi-journal-text me-2"></i>Notas
                    </h6>
                    ${rental.notes ? `<p class="mb-1"><strong>Salida:</strong> ${rental.notes}</p>` : ''}
                    ${rental.return_notes ? `<p class="mb-0"><strong>Retorno:</strong> ${rental.return_notes}</p>` : ''}
                </div>
            </div>
            ` : ''}
            
            <div class="row mt-3">
                <div class="col-12">
                    <small class="text-muted">
                        Creado: ${formatDate(rental.created_at)} | 
                        Actualizado: ${formatDate(rental.updated_at)}
                    </small>
                </div>
            </div>
        `;
        
        new bootstrap.Modal(document.getElementById('viewRentalModal')).show();
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error al cargar los detalles', 'danger');
    }
}

// Eliminar renta
async function deleteRental(rentalId) {
    if (!confirm('¿Estás seguro de eliminar esta salida? Esta acción no se puede deshacer.')) {
        return;
    }
    
    try {
        const response = await fetch(`${baseUrl}/api/rentals.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'delete',
                id: rentalId,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showAlert('Salida eliminada exitosamente', 'success');
            setTimeout(() => location.reload(), 1500);
        } else {
            showAlert(data.message || 'Error al eliminar', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error de conexión', 'danger');
    }
}

// Manejar envío del formulario de salida
document.getElementById('rentalForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const data = Object.fromEntries(formData.entries());
    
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
        
        if (result.success) {
            bootstrap.Modal.getInstance(document.getElementById('rentalModal')).hide();
            showAlert(result.message || 'Operación exitosa', 'success');
            setTimeout(() => location.reload(), 1500);
        } else {
            showAlert(result.message || 'Error en la operación', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error de conexión', 'danger');
    }
});

// Manejar envío del formulario de check-in
document.getElementById('checkinForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const data = Object.fromEntries(formData.entries());
    
    // Convertir checkbox
    data.needs_maintenance = document.getElementById('needsMaintenance').checked;
    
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
        
        if (result.success) {
            bootstrap.Modal.getInstance(document.getElementById('checkinModal')).hide();
            showAlert(result.message || 'Retorno registrado', 'success');
            setTimeout(() => location.reload(), 1500);
        } else {
            showAlert(result.message || 'Error al registrar retorno', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error de conexión', 'danger');
    }
});

// Manejar envío del formulario de cancelación
document.getElementById('cancelForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const data = Object.fromEntries(formData.entries());
    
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
        
        if (result.success) {
            bootstrap.Modal.getInstance(document.getElementById('cancelModal')).hide();
            showAlert(result.message || 'Salida cancelada', 'success');
            setTimeout(() => location.reload(), 1500);
        } else {
            showAlert(result.message || 'Error al cancelar', 'danger');
        }
    } catch (error) {
        console.error('Error:', error);
        showAlert('Error de conexión', 'danger');
    }
});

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
    const container = document.querySelector('.container-fluid');
    const existingAlert = container.querySelector('.alert-dynamic');
    if (existingAlert) existingAlert.remove();
    
    const icons = {
        success: 'check-circle',
        danger: 'exclamation-triangle',
        warning: 'exclamation-circle',
        info: 'info-circle'
    };
    
    const alert = document.createElement('div');
    alert.className = `alert alert-${type} alert-dismissible fade show alert-dynamic`;
    alert.innerHTML = `
        <i class="bi bi-${icons[type] || 'info-circle'} me-2"></i>
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    container.insertBefore(alert, container.children[1]);
    
    setTimeout(() => alert.remove(), 5000);
}
</script>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
