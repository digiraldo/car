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
$canEditAny = $isOwner || $contextualRole === 'primary_admin'; // Puede editar cualquier estado
$canCancel = in_array($contextualRole, ['primary_admin', 'admin']) || $isOwner;
$canDelete = $contextualRole === 'primary_admin' || $isOwner;

// Instanciar managers
$rentalManager = new RentalManager();
$vehicleManager = new VehicleManager();
$areaManager = new AreaManager();
$tripConfigManager = new TripConfigManager();

// Obtener configuración de salidas (destinos y propósitos)
$tripDestinations = $tripConfigManager->getDestinations();
$tripPurposes = $tripConfigManager->getPurposes();
$vehicleExpenses = $tripConfigManager->getVehicleExpenses();
$allowCustomDestination = $tripConfigManager->allowCustomDestination();
$allowCustomPurpose = $tripConfigManager->allowCustomPurpose();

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
        <?php elseif ($canCreate && empty($availableVehicles)): ?>
        <button type="button" class="btn btn-secondary" disabled 
                title="No hay vehículos disponibles. Todos están en salida o mantenimiento.">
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
                            <th data-bs-toggle="tooltip" title="Vehículo asignado a la salida">Vehículo</th>
                            <th data-bs-toggle="tooltip" title="Tipo de salida: Renta, Diligencia o Mantenimiento/Reparación">Tipo</th>
                            <th data-bs-toggle="tooltip" title="Cliente (rentas) o Responsable interno (diligencias)">Cliente/Responsable</th>
                            <th data-bs-toggle="tooltip" title="Lugar de destino del viaje">Destino</th>
                            <th data-bs-toggle="tooltip" title="Fecha, hora y kilometraje de salida">Salida</th>
                            <th data-bs-toggle="tooltip" title="Fecha, hora y kilometraje de retorno">Retorno</th>
                            <th data-bs-toggle="tooltip" title="Kilómetros recorridos (Km Final - Km Inicial)">Km</th>
                            <th data-bs-toggle="tooltip" title="Estado actual: En Progreso, Completado o Cancelado">Estado</th>
                            <th class="text-end" data-bs-toggle="tooltip" title="Ver detalles, registrar retorno, editar o eliminar">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rentals as $rental): 
                            $tripType = $rental['trip_type'] ?? 'rental';
                            if ($tripType === 'other') {
                                $tripType = 'errand';
                            }
                            $tripTypes = RentalManager::getTripTypes();
                            $tripTypeInfo = $tripTypes[$tripType] ?? ['label' => $tripType, 'color' => 'secondary', 'icon' => 'question'];
                            
                            // Obtener responsable según tipo
                            $responsable = $rental['assigned_to'];
                            if ($tripType === 'rental' && isset($rental['client']['name'])) {
                                $responsable = $rental['client']['name'];
                            } elseif (isset($rental['internal']['responsible'])) {
                                $responsable = $rental['internal']['responsible'];
                            }
                            
                            // Obtener destino según tipo
                            $destino = $rental['destination'] ?? '';
                            if (isset($rental['internal']['destination'])) {
                                $destino = $rental['internal']['destination'];
                            }

                            $departureRaw = $rental['departure']['datetime'] ?? ($rental['departure_datetime'] ?? null);
                            $departureTs = RentalManager::parseDateToTimestamp($departureRaw);
                            $departureFormatted = RentalManager::formatDateForDisplay($departureRaw);

                            $returnRaw = $rental['return']['datetime'] ?? ($rental['return_datetime'] ?? null);
                            $returnTs = RentalManager::parseDateToTimestamp($returnRaw);
                            $returnFormatted = RentalManager::formatDateForDisplay($returnRaw);
                        ?>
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
                            <td>
                                <span class="badge bg-<?= $tripTypeInfo['color'] ?>">
                                    <i class="bi bi-<?= $tripTypeInfo['icon'] ?> me-1"></i><?= $tripTypeInfo['label'] ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($responsable) ?></td>
                            <td>
                                <?php if ($destino): ?>
                                    <span title="<?= htmlspecialchars($rental['internal']['purpose'] ?? $rental['purpose'] ?? '') ?>">
                                        <?= htmlspecialchars($destino) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td data-order="<?= (int)$departureTs ?>">
                                <small>
                                    <?= htmlspecialchars($departureFormatted) ?>
                                    <br>
                                    <span class="text-muted"><?= number_format($rental['departure']['odometer'] ?? $rental['departure_odometer']) ?> km</span>
                                </small>
                            </td>
                            <td data-order="<?= (int)$returnTs ?>">
                                <?php $returnOdometer = $rental['return']['odometer'] ?? $rental['return_odometer'] ?? null; ?>
                                <?php if ($returnRaw): ?>
                                <small>
                                    <?= htmlspecialchars($returnFormatted) ?>
                                    <br>
                                    <span class="text-muted"><?= number_format($returnOdometer) ?> km</span>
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
                                            onclick="viewRental('<?= $rental['id'] ?>')" data-bs-toggle="tooltip" data-bs-placement="top" title="Ver detalles">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    
                                    <?php if ($rental['status'] === 'in_progress'): ?>
                                        <button type="button" class="btn btn-sm btn-outline-success" 
                                                onclick="openCheckinModal('<?= $rental['id'] ?>')" data-bs-toggle="tooltip" data-bs-placement="top" title="Registrar retorno">
                                            <i class="bi bi-box-arrow-in-down"></i>
                                        </button>
                                        
                                        <?php if ($canEdit || $rental['created_by'] === $userId): ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary" 
                                                onclick="openEditModal('<?= $rental['id'] ?>')" data-bs-toggle="tooltip" data-bs-placement="top" title="Editar">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($canCancel): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" 
                                                onclick="openCancelModal('<?= $rental['id'] ?>')" data-bs-toggle="tooltip" data-bs-placement="top" title="Cancelar">
                                            <i class="bi bi-x-circle"></i>
                                        </button>
                                        <?php endif; ?>
                                    <?php elseif ($canEditAny && in_array($rental['status'], ['returned', 'cancelled'])): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" 
                                                onclick="openEditModal('<?= $rental['id'] ?>')" data-bs-toggle="tooltip" data-bs-placement="top" title="Editar registro (admin)">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($canDelete && $rental['status'] !== 'in_progress'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" 
                                            onclick="deleteRental('<?= $rental['id'] ?>')" data-bs-toggle="tooltip" data-bs-placement="top" title="Eliminar">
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

<!-- Modal Nueva/Editar Salida (Check-out) -->
<div class="modal fade" id="rentalModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="rentalModalTitle">
                    <i class="bi bi-box-arrow-right me-2"></i>Nueva Salida
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="rentalForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="id" id="rentalId">
                <input type="hidden" name="action" id="rentalAction" value="create">
                <input type="hidden" name="trip_type" id="tripTypeValue" value="rental">
                
                <div class="modal-body">
                    <!-- Aviso para registros cerrados (solo visible cuando se edita un registro no activo) -->
                    <div id="closedRecordWarning" class="alert alert-warning d-flex align-items-center gap-2 mb-3" style="display:none!important;">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span>Estás editando un <strong>registro cerrado</strong>. Los cambios se guardan sin afectar el estado ni los datos financieros calculados al cierre.</span>
                    </div>
                    <div class="row g-3">
                        <!-- Tipo de Salida - 4 Botones -->
                        <div class="col-12">
                            <label class="form-label fw-bold">Tipo de Salida <span class="text-danger">*</span></label>
                            <div class="row g-2" id="tripTypeSelector">
                                <div class="col-4">
                                    <button type="button" class="btn btn-success w-100 py-3 trip-type-btn active" data-type="rental">
                                        <i class="bi bi-cash-stack d-block fs-3 mb-1"></i>
                                        <span class="fw-bold">Renta</span>
                                    </button>
                                </div>
                                <div class="col-4">
                                    <button type="button" class="btn btn-outline-info w-100 py-3 trip-type-btn" data-type="errand">
                                        <i class="bi bi-signpost-2 d-block fs-3 mb-1"></i>
                                        <span class="fw-bold">Diligencia</span>
                                    </button>
                                </div>
                                <div class="col-4">
                                    <button type="button" class="btn btn-outline-warning w-100 py-3 trip-type-btn" data-type="maintenance">
                                        <i class="bi bi-tools d-block fs-3 mb-1"></i>
                                        <span class="fw-bold">Mantenimiento/Reparación</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Vehículo -->
                        <div class="col-12">
                            <label for="vehicleSelect" class="form-label fw-bold">
                                <i class="bi bi-car-front me-1"></i>Vehículo <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="vehicleSelect" name="vehicle_id" required>
                                <option value="">Seleccionar vehículo disponible...</option>
                                <?php foreach ($availableVehicles as $vehicle): ?>
                                <option value="<?= $vehicle['id'] ?>" 
                                        data-mileage="<?= $vehicle['mileage'] ?>"
                                        data-rate="<?= $vehicle['rate_per_km'] ?? 0 ?>"
                                        data-info="<?= htmlspecialchars($vehicle['info']) ?>">
                                    <?= htmlspecialchars($vehicle['plate'] . ' - ' . $vehicle['brand'] . ' ' . $vehicle['model']) ?>
                                    (<?= number_format($vehicle['mileage']) ?> km) - <?= htmlspecialchars($vehicle['area_name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- ======== SECCIÓN CLIENTE (solo para Renta) ======== -->
                        <div class="col-12" id="clientSection">
                            <hr class="my-2">
                            <h6 class="text-muted"><i class="bi bi-person me-2"></i>Datos del Cliente</h6>
                        </div>
                        
                        <div class="col-md-6 client-field">
                            <label for="clientName" class="form-label">Nombre <span class="text-danger client-required">*</span></label>
                            <input type="text" class="form-control" id="clientName" name="client_name" placeholder="Nombre del cliente">
                        </div>
                        
                        <div class="col-md-6 client-field">
                            <label for="clientPhone" class="form-label">Teléfono</label>
                            <input type="tel" class="form-control" id="clientPhone" name="client_phone" placeholder="+57 300 123 4567">
                        </div>
                        
                        <div class="col-md-6 client-field">
                            <label for="clientEmail" class="form-label">Email</label>
                            <input type="email" class="form-control" id="clientEmail" name="client_email" placeholder="correo@ejemplo.com">
                        </div>
                        
                        <div class="col-md-6 client-field">
                            <label for="clientDocument" class="form-label">Documento / Licencia</label>
                            <input type="text" class="form-control" id="clientDocument" name="client_document" placeholder="CC / Pasaporte / Licencia">
                        </div>
                        
                        <!-- ======== SECCIÓN INTERNA (Diligencia) ======== -->
                        <div class="col-12 internal-section" style="display: none;">
                            <hr class="my-2">
                            <h6 class="text-muted"><i class="bi bi-signpost-2 me-2"></i>Información del Viaje</h6>
                        </div>
                        
                        <div class="col-md-6 internal-field" style="display: none;">
                            <label for="responsibleName" class="form-label">Responsable <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="responsibleName" name="responsible_name" placeholder="Nombre del responsable">
                        </div>
                        
                        <div class="col-md-6 internal-field" style="display: none;">
                            <label for="destinationSelect" class="form-label">Destino</label>
                            <select class="form-select" id="destinationSelect" name="destination_select">
                                <option value="">Seleccionar destino...</option>
                                <?php foreach ($tripDestinations as $dest): ?>
                                <option value="<?= htmlspecialchars($dest) ?>"><?= htmlspecialchars($dest) ?></option>
                                <?php endforeach; ?>
                                <?php if ($allowCustomDestination): ?>
                                <option value="_custom">📝 Otro (especificar)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6 internal-field custom-destination-field" style="display: none;">
                            <label for="customDestination" class="form-label">Destino Personalizado</label>
                            <input type="text" class="form-control" id="customDestination" name="custom_destination" placeholder="Especifique el destino">
                        </div>
                        
                        <div class="col-md-6 internal-field" style="display: none;">
                            <label for="purposeSelect" class="form-label">Propósito</label>
                            <select class="form-select" id="purposeSelect" name="purpose_select">
                                <option value="">Seleccionar propósito...</option>
                                <?php foreach ($tripPurposes as $purp): ?>
                                <option value="<?= htmlspecialchars($purp) ?>"><?= htmlspecialchars($purp) ?></option>
                                <?php endforeach; ?>
                                <?php if ($allowCustomPurpose): ?>
                                <option value="_custom">📝 Otro (especificar)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6 internal-field custom-purpose-field" style="display: none;">
                            <label for="customPurpose" class="form-label">Propósito Personalizado</label>
                            <input type="text" class="form-control" id="customPurpose" name="custom_purpose" placeholder="Especifique el propósito">
                        </div>
                        
                        <div class="col-12 internal-field" style="display: none;">
                            <label for="tripDescription" class="form-label">Descripción adicional</label>
                            <input type="text" class="form-control" id="tripDescription" name="trip_description" placeholder="Detalles adicionales del viaje...">
                        </div>
                        
                        <!-- ======== SECCIÓN MANTENIMIENTO ======== -->
                        <div id="maintenanceSection" class="col-12 maintenance-field" style="display: none;">
                            <hr class="my-2">
                            <h6 class="text-muted"><i class="bi bi-tools me-2"></i>Información del Mantenimiento</h6>
                        </div>
                        
                        <div class="col-md-6 maintenance-field" style="display: none;">
                            <label for="maintenanceSubtype" class="form-label">Tipo de Mantenimiento <span class="text-danger">*</span></label>
                            <select class="form-select" id="maintenanceSubtype" name="maintenance_subtype">
                                <option value="corrective">🔧 Correctivo (Reparación)</option>
                                <option value="preventive">📅 Preventivo (Programado)</option>
                                <option value="inspection">📋 Inspección (Revisión)</option>
                            </select>
                        </div>
                        
                        <div class="col-md-6 maintenance-field" style="display: none;">
                            <label for="maintenancePriority" class="form-label">Prioridad</label>
                            <select class="form-select" id="maintenancePriority" name="maintenance_priority">
                                <option value="low">🟢 Baja</option>
                                <option value="medium" selected>🟡 Media</option>
                                <option value="high">🟠 Alta</option>
                                <option value="urgent">🔴 Urgente</option>
                            </select>
                        </div>
                        
                        <div class="col-12 maintenance-field" style="display: none;">
                            <label for="maintenanceDescription" class="form-label">Descripción del trabajo <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="maintenanceDescription" name="maintenance_description" rows="2" placeholder="Describa el mantenimiento o reparación a realizar..."></textarea>
                        </div>
                        
                        <div class="col-md-6 maintenance-field" style="display: none;">
                            <label for="maintenanceProvider" class="form-label">Taller / Proveedor</label>
                            <input type="text" class="form-control" id="maintenanceProvider" name="maintenance_provider" placeholder="Nombre del taller o mecánico">
                        </div>
                        
                        <div class="col-md-6 maintenance-field" style="display: none;">
                            <label for="maintenanceContact" class="form-label">Contacto</label>
                            <input type="tel" class="form-control" id="maintenanceContact" name="maintenance_contact" placeholder="+57 300 123 4567">
                        </div>
                        
                        <div class="col-md-6 maintenance-field" style="display: none;">
                            <label for="maintenanceEstimatedCost" class="form-label">Costo Estimado</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="maintenanceEstimatedCost" name="maintenance_estimated_cost" min="0" step="0.01" placeholder="0.00">
                            </div>
                        </div>

                        <div class="col-12 maintenance-field" style="display: none;">
                            <hr class="my-1">
                            <h6 class="text-muted mb-1"><i class="bi bi-speedometer2 me-2"></i>Próximo Servicio por Kilometraje</h6>
                            <small class="text-muted d-block mb-2">Indique el <strong>intervalo en km</strong> después del cual se debe realizar el próximo servicio (se suma al odómetro al retorno del vehículo).</small>
                        </div>

                        <div class="col-md-6 maintenance-field" style="display: none;">
                            <label for="maintenanceNextServiceMinKm" class="form-label">
                                Desde (km) <i class="bi bi-info-circle text-muted" data-bs-toggle="tooltip" title="Km mínimos después del retorno para el próximo servicio. Ej: 7000 = alertar desde los 7,000 km recorridos"></i>
                            </label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="maintenanceNextServiceMinKm" name="maintenance_next_service_interval_min_km" min="0" step="1" placeholder="7000">
                                <span class="input-group-text">km</span>
                            </div>
                        </div>

                        <div class="col-md-6 maintenance-field" style="display: none;">
                            <label for="maintenanceNextServiceMaxKm" class="form-label">
                                Hasta (km) <i class="bi bi-info-circle text-muted" data-bs-toggle="tooltip" title="Km máximos después del retorno para el próximo servicio. Ej: 10000 = máximo a los 10,000 km recorridos"></i>
                            </label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="maintenanceNextServiceMaxKm" name="maintenance_next_service_interval_max_km" min="0" step="1" placeholder="10000">
                                <span class="input-group-text">km</span>
                            </div>
                        </div>

                        <div class="col-12 maintenance-field" id="checkoutNextServicePreview" style="display: none;">
                            <div class="alert alert-info py-2 mb-0 d-flex align-items-center gap-2">
                                <i class="bi bi-info-circle-fill"></i>
                                <span id="checkoutNextServicePreviewText">Ingrese km de salida e intervalo para calcular el próximo servicio.</span>
                            </div>
                        </div>
                        
                        <!-- ======== DATOS DE SALIDA (siempre visible) ======== -->
                        <div class="col-12">
                            <hr class="my-2">
                            <h6 class="text-muted"><i class="bi bi-calendar-event me-2"></i>Datos de Salida</h6>
                        </div>
                        
                        <div class="col-md-3">
                            <label for="checkoutDate" class="form-label">Fecha <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="checkoutDate" name="checkout_date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        
                        <div class="col-md-3">
                            <label for="checkoutTime" class="form-label">Hora <span class="text-danger">*</span></label>
                            <input type="time" class="form-control" id="checkoutTime" name="checkout_time" value="<?= date('H:i') ?>" required>
                        </div>
                        
                        <div class="col-md-3">
                            <label for="departureOdometer" class="form-label">Km Inicial <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="departureOdometer" name="departure_odometer" min="0" required>
                                <span class="input-group-text">km</span>
                            </div>
                        </div>
                        
                        <div class="col-md-3 rental-rate-field">
                            <label for="ratePerKm" class="form-label">Tarifa/Km</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="ratePerKm" name="rate_per_km" step="0.01" min="0" value="0">
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="fuelStart" class="form-label">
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
                        
                        <div class="col-md-6">
                            <label for="vehicleConditionStart" class="form-label">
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
                        
                        <div class="col-12">
                            <label for="notesCheckout" class="form-label">Notas de salida</label>
                            <textarea class="form-control" id="notesCheckout" name="notes" rows="2" placeholder="Observaciones sobre el estado del vehículo..."></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-box-arrow-right me-2"></i>Registrar Salida
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Registrar Retorno (Check-in) -->
<div class="modal fade" id="checkinModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="bi bi-box-arrow-in-left me-2"></i>Check-in (Retorno)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="checkinForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="id" id="checkinRentalId">
                <input type="hidden" name="action" value="checkin">
                <input type="hidden" name="trip_type" id="checkinTripType" value="rental">
                <input type="hidden" name="rate_per_km" id="checkinRatePerKm" value="0">
                
                <div class="modal-body">
                    <!-- Info del viaje -->
                    <div class="alert alert-info mb-3" id="checkinRentalInfo">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <strong id="checkinVehicleInfo">Vehículo</strong>
                                <br>
                                <small>
                                    <span id="checkinTripTypeLabel" class="badge bg-secondary me-1">Tipo</span>
                                    <span id="checkinClientInfo">Cliente/Responsable</span>
                                </small>
                            </div>
                            <div class="text-end">
                                <small class="text-muted">Km salida</small>
                                <br>
                                <strong id="checkinDepartureKm">0</strong> km
                            </div>
                        </div>
                    </div>
                    
                    <div class="row g-3">
                        <!-- Datos de retorno -->
                        <div class="col-md-4">
                            <label for="checkinDate" class="form-label">
                                Fecha Retorno <span class="text-danger">*</span>
                                <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Fecha en que el vehículo fue devuelto"></i>
                            </label>
                            <input type="date" class="form-control" id="checkinDate" name="checkin_date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        
                        <div class="col-md-4">
                            <label for="checkinTime" class="form-label">
                                Hora Retorno <span class="text-danger">*</span>
                                <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Hora en que el vehículo fue devuelto"></i>
                            </label>
                            <input type="time" class="form-control" id="checkinTime" name="checkin_time" value="<?= date('H:i') ?>" required>
                        </div>
                        
                        <div class="col-md-4">
                            <label for="returnOdometer" class="form-label">
                                Km Final <span class="text-danger">*</span>
                                <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Kilometraje del odómetro al momento del retorno. Debe ser mayor o igual al km de salida."></i>
                            </label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="returnOdometer" name="return_odometer" min="0" required>
                                <span class="input-group-text">km</span>
                            </div>
                        </div>
                        
                        <!-- Cálculo de costos (solo para tipo rental) -->
                        <div class="col-12 rental-costs-section">
                            <div class="card border">
                                <div class="card-header bg-transparent border-bottom py-2">
                                    <i class="bi bi-calculator me-2"></i>Cálculo de Costos
                                    <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="El costo base se calcula automáticamente según km recorridos × tarifa"></i>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-md-4 text-center">
                                            <label class="form-label small text-muted">
                                                Km Recorridos
                                                <i class="bi bi-info-circle ms-1" data-bs-toggle="tooltip" title="Diferencia entre Km Final y Km Inicial"></i>
                                            </label>
                                            <div class="fs-4 fw-bold text-primary" id="kmTraveledDisplay">0 km</div>
                                        </div>
                                        <div class="col-md-4 text-center">
                                            <label class="form-label small text-muted">
                                                Tarifa/Km
                                                <i class="bi bi-info-circle ms-1" data-bs-toggle="tooltip" title="Tarifa por kilómetro configurada para el cliente"></i>
                                            </label>
                                            <div class="fs-4" id="rateDisplay">$0.00</div>
                                        </div>
                                        <div class="col-md-4 text-center">
                                            <label class="form-label small text-muted">
                                                Costo Renta
                                                <i class="bi bi-info-circle ms-1" data-bs-toggle="tooltip" title="Km Recorridos × Tarifa/Km"></i>
                                            </label>
                                            <div class="fs-4 fw-bold text-success" id="rentalCostDisplay">$0.00</div>
                                        </div>
                                    </div>
                                    
                                    <hr>
                                    
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="additionalCharges" class="form-label">
                                                Aportes Adicionales (+)
                                                <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Cargos extra como gasolina, peajes, limpieza, etc."></i>
                                            </label>
                                            <div class="input-group">
                                                <span class="input-group-text">$</span>
                                                <input type="number" class="form-control" id="additionalCharges" name="additional_charges" step="0.01" min="0" value="0">
                                            </div>
                                            <input type="text" class="form-control form-control-sm mt-1" id="additionalChargesDesc" name="additional_charges_desc" placeholder="Descripción (gasolina, peajes, etc.)">
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label for="discounts" class="form-label">
                                                Gastos a Reembolsar (-)
                                                <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Descuentos o reembolsos que se deducen del total"></i>
                                            </label>
                                            <div class="input-group">
                                                <span class="input-group-text">$</span>
                                                <input type="number" class="form-control" id="discounts" name="discounts" step="0.01" min="0" value="0">
                                            </div>
                                            <input type="text" class="form-control form-control-sm mt-1" id="discountsDesc" name="discounts_desc" placeholder="Descripción (descuento, reembolso, etc.)">
                                        </div>
                                    </div>
                                    
                                    <hr>
                                    
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="fs-5">TOTAL A PAGAR:</span>
                                        <span class="fs-3 fw-bold text-success" id="totalAmountDisplay">$0.00</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Gastos del vehículo (para diligencias) -->
                        <div class="col-12 errand-expenses-section" style="display: none;">
                            <div class="card border">
                                <div class="card-header bg-transparent border-bottom py-2">
                                    <i class="bi bi-receipt me-2"></i>Gastos del Vehículo
                                    <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Registre los gastos incurridos durante la diligencia"></i>
                                </div>
                                <div class="card-body">
                                    <div class="row g-2" id="vehicleExpensesContainer">
                                        <?php foreach ($vehicleExpenses as $expense): ?>
                                        <div class="col-md-6">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text" style="min-width: 140px;">
                                                    <input type="checkbox" class="form-check-input me-2 expense-checkbox" 
                                                           value="<?= htmlspecialchars($expense) ?>" data-expense="<?= htmlspecialchars($expense) ?>">
                                                    <?= htmlspecialchars($expense) ?>
                                                </span>
                                                <span class="input-group-text">$</span>
                                                <input type="number" class="form-control expense-amount" 
                                                       data-expense="<?= htmlspecialchars($expense) ?>" 
                                                       step="0.01" min="0" value="0" disabled>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <hr>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span>Total Gastos:</span>
                                        <span class="fs-5 fw-bold text-danger" id="totalExpensesDisplay">$0.00</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Combustible Final -->
                        <div class="col-md-6">
                            <label for="fuelEnd" class="form-label">
                                <i class="bi bi-fuel-pump me-1"></i>Combustible
                                <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Nivel de combustible al retornar el vehículo"></i>
                            </label>
                            <select class="form-select" id="fuelEnd" name="fuel_end">
                                <?php foreach ($fuelLevels as $value => $label): ?>
                                <option value="<?= $value ?>"><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Condición Final -->
                        <div class="col-md-6">
                            <label for="vehicleConditionEnd" class="form-label">
                                <i class="bi bi-check2-square me-1"></i>Condición
                                <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Estado general del vehículo al momento del retorno"></i>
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
                                <input class="form-check-input" type="checkbox" id="needsMaintenance" name="needs_maintenance" value="1">
                                <label class="form-check-label" for="needsMaintenance">
                                    <i class="bi bi-tools me-1"></i>Requiere mantenimiento
                                    <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Marcar si el vehículo necesita revisión o reparación"></i>
                                </label>
                            </div>
                        </div>
                        
                        <!-- Notas de retorno -->
                        <div class="col-12">
                            <label for="returnNotes" class="form-label">
                                Observaciones
                                <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Comentarios sobre el estado del vehículo, daños encontrados, etc."></i>
                            </label>
                            <textarea class="form-control" id="returnNotes" name="return_notes" rows="2" 
                                      placeholder="Observaciones sobre el estado del vehículo al retorno..."></textarea>
                        </div>

                        <div class="col-12 maintenance-checkin-section" style="display: none;">
                            <hr>
                            <h6 class="text-muted"><i class="bi bi-speedometer2 me-2"></i>Próximo Servicio por Kilometraje</h6>
                            <small class="text-muted d-block mb-2">Indique cada cuántos km se debe realizar el próximo servicio (se suma al odómetro de retorno ingresado arriba).</small>
                        </div>

                        <div class="col-md-6 maintenance-checkin-section" style="display: none;">
                            <label for="maintenanceCheckinNextMinKm" class="form-label">
                                Intervalo mínimo (km) <i class="bi bi-info-circle text-muted" data-bs-toggle="tooltip" title="Km mínimos desde el retorno para alertar del próximo servicio. Ej: 7000"></i>
                            </label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="maintenanceCheckinNextMinKm" name="maintenance_next_service_interval_min_km" min="0" step="1" placeholder="7000">
                                <span class="input-group-text">km</span>
                            </div>
                        </div>

                        <div class="col-md-6 maintenance-checkin-section" style="display: none;">
                            <label for="maintenanceCheckinNextMaxKm" class="form-label">
                                Intervalo máximo (km) <i class="bi bi-info-circle text-muted" data-bs-toggle="tooltip" title="Km máximos desde el retorno para el próximo servicio. Ej: 10000"></i>
                            </label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="maintenanceCheckinNextMaxKm" name="maintenance_next_service_interval_max_km" min="0" step="1" placeholder="10000">
                                <span class="input-group-text">km</span>
                            </div>
                        </div>

                        <div class="col-12 maintenance-checkin-section" id="checkinNextServicePreview" style="display: none;">
                            <div class="alert alert-info py-2 mb-0 d-flex align-items-center gap-2">
                                <i class="bi bi-info-circle-fill"></i>
                                <span id="checkinNextServicePreviewText">Ingrese el odómetro de retorno e intervalo para ver el km del próximo servicio.</span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="checkinSubmitBtn">
                        <i class="bi bi-box-arrow-in-left me-2"></i>Registrar Retorno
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
let currentTripType = 'rental';
let departureKm = 0;
let ratePerKm = 0;

// Tipos de salida
const tripTypes = {
    rental: { label: 'Renta', color: 'success', icon: 'cash-stack' },
    errand: { label: 'Diligencia', color: 'info', icon: 'signpost-2' },
    maintenance: { label: 'Mantenimiento/Reparación', color: 'warning', icon: 'tools' }
};

// Inicializar DataTable y eventos
document.addEventListener('DOMContentLoaded', function() {
    // Inicializar DataTable si hay datos
    if (document.querySelector('#rentalsTable tbody tr')) {
        dataTable = new DataTable('#rentalsTable', {
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            },
            order: [[4, 'desc']],
            pageLength: 25,
            responsive: true,
            columnDefs: [
                { orderable: false, targets: -1 }
            ]
        });
    }
    
    // Filtros de estado
    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            filterTable(this.dataset.filter);
        });
    });
    
    // Selector de tipo de salida
    document.querySelectorAll('.trip-type-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            selectTripType(this.dataset.type);
        });
    });
    
    // Cambio de vehículo - actualizar km y tarifa
    document.getElementById('vehicleSelect').addEventListener('change', function() {
        const selected = this.options[this.selectedIndex];
        if (selected.value) {
            document.getElementById('departureOdometer').value = selected.dataset.mileage || 0;
            document.getElementById('ratePerKm').value = selected.dataset.rate || 0;
        }
        updateCheckoutNextServicePreview();
    });

    // Preview dinámico del próximo servicio (checkout)
    ['maintenanceNextServiceMinKm', 'maintenanceNextServiceMaxKm', 'departureOdometer'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', updateCheckoutNextServicePreview);
    });

    // Preview dinámico del próximo servicio (checkin)
    ['maintenanceCheckinNextMinKm', 'maintenanceCheckinNextMaxKm', 'returnOdometer'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', updateCheckinNextServicePreview);
    });
    
    // Destino personalizado
    document.getElementById('destinationSelect')?.addEventListener('change', function() {
        const customField = document.querySelector('.custom-destination-field');
        if (this.value === '_custom') {
            customField.style.display = 'block';
            document.getElementById('customDestination').required = true;
        } else {
            customField.style.display = 'none';
            document.getElementById('customDestination').required = false;
            document.getElementById('customDestination').value = '';
        }
    });
    
    // Propósito personalizado
    document.getElementById('purposeSelect')?.addEventListener('change', function() {
        const customField = document.querySelector('.custom-purpose-field');
        if (this.value === '_custom') {
            customField.style.display = 'block';
            document.getElementById('customPurpose').required = true;
        } else {
            customField.style.display = 'none';
            document.getElementById('customPurpose').required = false;
            document.getElementById('customPurpose').value = '';
        }
    });
    
    // Calcular costos en check-in
    document.getElementById('returnOdometer').addEventListener('input', calculateCheckinCosts);
    document.getElementById('additionalCharges')?.addEventListener('input', calculateCheckinCosts);
    document.getElementById('discounts')?.addEventListener('input', calculateCheckinCosts);
    
    // Checkboxes de gastos
    document.querySelectorAll('.expense-checkbox').forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            const amountInput = this.closest('.input-group').querySelector('.expense-amount');
            amountInput.disabled = !this.checked;
            if (!this.checked) amountInput.value = 0;
            calculateExpenses();
        });
    });
    
    document.querySelectorAll('.expense-amount').forEach(input => {
        input.addEventListener('input', calculateExpenses);
    });
    
    // Detectar parámetros de URL para abrir modal automáticamente
    const urlParams = new URLSearchParams(window.location.search);
    const action = urlParams.get('action');
    const tripTypeParam = urlParams.get('type');
    
    if (action === 'new') {
        // Abrir modal de nueva salida
        setTimeout(() => {
            const modal = new bootstrap.Modal(document.getElementById('rentalModal'));
            modal.show();
            
            // Si se especificó un tipo, seleccionarlo
            if (tripTypeParam && tripTypes[tripTypeParam]) {
                selectTripType(tripTypeParam);
            }
        }, 300);
    }
    
    // Filtrar tabla si se especificó filtro en URL
    const filterParam = urlParams.get('filter');
    if (filterParam === 'maintenance') {
        // Activar filtro de mantenimiento si existe
        const maintenanceFilter = document.querySelector('.filter-btn[data-filter="maintenance"]');
        if (maintenanceFilter) {
            maintenanceFilter.click();
        }
    }
});

// Seleccionar tipo de salida
function selectTripType(type) {
    if (type === 'other') {
        type = 'errand';
    }

    if (!tripTypes[type]) {
        type = 'rental';
    }

    currentTripType = type;
    document.getElementById('tripTypeValue').value = type;
    
    // Actualizar botones
    document.querySelectorAll('.trip-type-btn').forEach(btn => {
        const btnType = btn.dataset.type;
        btn.classList.remove('active', 'btn-success', 'btn-info', 'btn-warning', 'btn-secondary', 
                            'btn-outline-success', 'btn-outline-info', 'btn-outline-warning', 'btn-outline-secondary');
        
        if (btnType === type) {
            btn.classList.add('active', `btn-${tripTypes[btnType].color}`);
        } else {
            btn.classList.add(`btn-outline-${tripTypes[btnType].color}`);
        }
    });
    
    // Mostrar/ocultar secciones según tipo
    const clientSection = document.getElementById('clientSection');
    const clientFields = document.querySelectorAll('.client-field');
    const internalSection = document.querySelector('.internal-section');
    const internalFields = document.querySelectorAll('.internal-field:not(.custom-destination-field):not(.custom-purpose-field)');
    const rentalRateField = document.querySelector('.rental-rate-field');
    const maintenanceSection = document.getElementById('maintenanceSection');
    const maintenanceFields = document.querySelectorAll('.maintenance-field');
    
    if (type === 'rental') {
        // Mostrar cliente, ocultar interno y mantenimiento
        clientSection.style.display = 'block';
        clientFields.forEach(f => f.style.display = 'block');
        internalSection.style.display = 'none';
        internalFields.forEach(f => f.style.display = 'none');
        maintenanceSection.style.display = 'none';
        maintenanceFields.forEach(f => f.style.display = 'none');
        rentalRateField.style.display = 'block';
        
        // Cliente requerido
        document.getElementById('clientName').required = true;
        document.getElementById('responsibleName').required = false;
        document.getElementById('maintenanceDescription').required = false;
    } else if (type === 'maintenance') {
        // Mostrar mantenimiento, ocultar cliente e interno
        clientSection.style.display = 'none';
        clientFields.forEach(f => f.style.display = 'none');
        internalSection.style.display = 'none';
        internalFields.forEach(f => f.style.display = 'none');
        maintenanceSection.style.display = 'block';
        maintenanceFields.forEach(f => f.style.display = 'block');
        rentalRateField.style.display = 'none';
        
        // Descripción requerida para mantenimiento
        document.getElementById('clientName').required = false;
        document.getElementById('responsibleName').required = false;
        document.getElementById('maintenanceDescription').required = true;
    } else {
        // Mostrar interno, ocultar cliente y mantenimiento
        clientSection.style.display = 'none';
        clientFields.forEach(f => f.style.display = 'none');
        internalSection.style.display = 'block';
        internalFields.forEach(f => f.style.display = 'block');
        maintenanceSection.style.display = 'none';
        maintenanceFields.forEach(f => f.style.display = 'none');
        rentalRateField.style.display = 'none';
        
        // Responsable requerido
        document.getElementById('clientName').required = false;
        document.getElementById('responsibleName').required = true;
        document.getElementById('maintenanceDescription').required = false;
    }

    // Actualizar preview según tipo
    if (type === 'maintenance') {
        updateCheckoutNextServicePreview();
    } else {
        const prev = document.getElementById('checkoutNextServicePreview');
        if (prev) prev.style.display = 'none';
    }
}

// Calcular costos en check-in
function calculateCheckinCosts() {
    const returnKm = parseInt(document.getElementById('returnOdometer').value) || 0;
    const kmTraveled = returnKm - departureKm;
    const rentalCost = kmTraveled * ratePerKm;
    const additionalCharges = parseFloat(document.getElementById('additionalCharges')?.value) || 0;
    const discounts = parseFloat(document.getElementById('discounts')?.value) || 0;
    const total = rentalCost + additionalCharges - discounts;
    
    // Actualizar displays
    document.getElementById('kmTraveledDisplay').textContent = `${kmTraveled.toLocaleString()} km`;
    document.getElementById('rateDisplay').textContent = formatMoney(ratePerKm);
    document.getElementById('rentalCostDisplay').textContent = formatMoney(rentalCost);
    document.getElementById('totalAmountDisplay').textContent = formatMoney(total);
    
    // Validación visual
    if (kmTraveled < 0) {
        document.getElementById('kmTraveledDisplay').classList.add('text-danger');
        document.getElementById('kmTraveledDisplay').classList.remove('text-primary');
    } else {
        document.getElementById('kmTraveledDisplay').classList.remove('text-danger');
        document.getElementById('kmTraveledDisplay').classList.add('text-primary');
    }
}

// Preview del próximo servicio en el modal de checkout (nueva salida / edición)
function updateCheckoutNextServicePreview() {
    const depKm = parseInt(document.getElementById('departureOdometer')?.value) || 0;
    const minKm = parseInt(document.getElementById('maintenanceNextServiceMinKm')?.value) || 0;
    const maxKm = parseInt(document.getElementById('maintenanceNextServiceMaxKm')?.value) || 0;
    const previewEl = document.getElementById('checkoutNextServicePreview');
    const textEl = document.getElementById('checkoutNextServicePreviewText');

    if (!previewEl || !textEl) return;

    // Mostrar solo si el tipo de salida es mantenimiento y hay campos visibles
    const maintenanceFields = document.querySelector('.maintenance-field[style*="block"], .maintenance-field:not([style*="none"])');
    const isVisible = document.getElementById('maintenanceNextServiceMinKm')?.closest('.maintenance-field')?.style.display !== 'none';
    if (!isVisible) {
        previewEl.style.display = 'none';
        return;
    }

    if (minKm > 0 || maxKm > 0) {
        let msg = '';
        if (minKm > 0 && maxKm > 0) {
            const calcMin = depKm + minKm;
            const calcMax = depKm + maxKm;
            msg = `Próx. servicio aprox.: entre <strong>${calcMin.toLocaleString('es-CO')} km</strong> y <strong>${calcMax.toLocaleString('es-CO')} km</strong> (odómetro actual + intervalo).`;
        } else if (minKm > 0) {
            msg = `Próx. servicio aprox.: desde <strong>${(depKm + minKm).toLocaleString('es-CO')} km</strong> (odómetro actual + ${minKm.toLocaleString('es-CO')} km).`;
        } else if (maxKm > 0) {
            msg = `Próx. servicio aprox.: antes de <strong>${(depKm + maxKm).toLocaleString('es-CO')} km</strong> (odómetro actual + ${maxKm.toLocaleString('es-CO')} km).`;
        }
        textEl.innerHTML = msg;
        previewEl.style.display = '';
    } else {
        previewEl.style.display = 'none';
    }
}

// Preview del próximo servicio en el modal de checkin (cierre/retorno)
function updateCheckinNextServicePreview() {
    const retKm = parseInt(document.getElementById('returnOdometer')?.value) || 0;
    const minKm = parseInt(document.getElementById('maintenanceCheckinNextMinKm')?.value) || 0;
    const maxKm = parseInt(document.getElementById('maintenanceCheckinNextMaxKm')?.value) || 0;
    const previewEl = document.getElementById('checkinNextServicePreview');
    const textEl = document.getElementById('checkinNextServicePreviewText');

    if (!previewEl || !textEl) return;

    if (minKm > 0 || maxKm > 0) {
        let msg = '';
        if (retKm > 0) {
            if (minKm > 0 && maxKm > 0) {
                const calcMin = retKm + minKm;
                const calcMax = retKm + maxKm;
                msg = `Se programará alerta entre <strong>${calcMin.toLocaleString('es-CO')} km</strong> y <strong>${calcMax.toLocaleString('es-CO')} km</strong> (retorno ${retKm.toLocaleString('es-CO')} km + intervalo).`;
            } else if (minKm > 0) {
                msg = `Se programará alerta desde <strong>${(retKm + minKm).toLocaleString('es-CO')} km</strong>.`;
            } else {
                msg = `Se programará alerta antes de <strong>${(retKm + maxKm).toLocaleString('es-CO')} km</strong>.`;
            }
        } else {
            msg = `Ingrese el odómetro de retorno para calcular el km del próximo servicio (intervalo: ${minKm > 0 ? minKm.toLocaleString('es-CO') + '–' : ''}${maxKm > 0 ? maxKm.toLocaleString('es-CO') : ''} km).`;
        }
        textEl.innerHTML = msg;
        previewEl.style.display = '';
    } else {
        previewEl.style.display = 'none';
    }
}

// Calcular gastos del vehículo
function calculateExpenses() {
    let total = 0;
    document.querySelectorAll('.expense-amount:not(:disabled)').forEach(input => {
        total += parseFloat(input.value) || 0;
    });
    document.getElementById('totalExpensesDisplay').textContent = formatMoney(total);
}

// Formatear dinero
function formatMoney(amount) {
    return '$' + parseFloat(amount).toLocaleString('es-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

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
    if (dataTable) dataTable.draw();
}

// Abrir modal de nueva salida
function openCreateModal() {
    document.getElementById('rentalModalTitle').innerHTML = '<i class="bi bi-box-arrow-right me-2"></i>Nueva Salida';
    document.getElementById('rentalAction').value = 'create';
    document.getElementById('rentalId').value = '';
    document.getElementById('rentalForm').reset();
    
    // Reset tipo de salida a 'rental'
    selectTripType('rental');
    
    // Fecha/hora actual
    document.getElementById('checkoutDate').value = new Date().toISOString().split('T')[0];
    document.getElementById('checkoutTime').value = new Date().toTimeString().slice(0, 5);
    
    // Habilitar selector de vehículo
    document.getElementById('vehicleSelect').disabled = false;
    document.getElementById('departureOdometer').readOnly = false;
    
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
        
        const isClosedRecord = rental.status !== 'in_progress';
        document.getElementById('rentalModalTitle').innerHTML = isClosedRecord
            ? '<i class="bi bi-pencil-square me-2"></i>Editar Registro (Admin)'
            : '<i class="bi bi-pencil me-2"></i>Editar Salida';
        document.getElementById('rentalAction').value = 'update';
        document.getElementById('rentalId').value = rental.id;

        // Aviso para registros cerrados
        const closedWarning = document.getElementById('closedRecordWarning');
        if (closedWarning) {
            closedWarning.style.display = isClosedRecord ? '' : 'none';
        }
        
        // Seleccionar tipo de salida
        const normalizedType = rental.trip_type === 'other' ? 'errand' : (rental.trip_type || 'rental');
        selectTripType(normalizedType);
        
        // Llenar formulario según tipo
        document.getElementById('vehicleSelect').value = rental.vehicle_id;
        document.getElementById('vehicleSelect').disabled = true;
        
        if (rental.trip_type === 'rental' && rental.client) {
            document.getElementById('clientName').value = rental.client.name || '';
            document.getElementById('clientPhone').value = rental.client.phone || '';
            document.getElementById('clientEmail').value = rental.client.email || '';
            document.getElementById('clientDocument').value = rental.client.document || '';
        } else if (normalizedType === 'maintenance' && rental.maintenance) {
            document.getElementById('maintenanceSubtype').value = rental.maintenance.subtype || 'corrective';
            document.getElementById('maintenancePriority').value = rental.maintenance.priority || 'medium';
            document.getElementById('maintenanceDescription').value = rental.maintenance.description || '';
            document.getElementById('maintenanceProvider').value = rental.maintenance.provider || '';
            document.getElementById('maintenanceContact').value = rental.maintenance.contact || '';
            document.getElementById('maintenanceEstimatedCost').value = rental.maintenance.estimated_cost || 0;
            document.getElementById('maintenanceNextServiceMinKm').value = rental.maintenance.next_service_interval_km_min || '';
            document.getElementById('maintenanceNextServiceMaxKm').value = rental.maintenance.next_service_interval_km_max || '';
            updateCheckoutNextServicePreview();
        } else if (rental.internal) {
            document.getElementById('responsibleName').value = rental.internal.responsible || '';
            document.getElementById('destinationSelect').value = rental.internal.destination || '';
            document.getElementById('purposeSelect').value = rental.internal.purpose || '';
            document.getElementById('tripDescription').value = rental.internal.description || '';
        }
        
        // Datos de salida
        const depDatetime = rental.departure?.datetime || rental.departure_datetime;
        if (depDatetime) {
            const dt = new Date(depDatetime);
            document.getElementById('checkoutDate').value = dt.toISOString().split('T')[0];
            document.getElementById('checkoutTime').value = dt.toTimeString().slice(0, 5);
        }
        
        document.getElementById('departureOdometer').value = rental.departure?.odometer || rental.departure_odometer || 0;
        // Admin/owner puede editar el odómetro de salida incluso en registros cerrados
        document.getElementById('departureOdometer').readOnly = !isClosedRecord ? true : false;
        document.getElementById('ratePerKm').value = rental.financials?.rate_per_km || 0;
        document.getElementById('fuelStart').value = rental.departure?.fuel_level || rental.fuel_start || 'full';
        document.getElementById('vehicleConditionStart').value = rental.departure?.vehicle_condition || rental.vehicle_condition_start || 'good';
        document.getElementById('notesCheckout').value = rental.departure?.notes || rental.notes || '';
        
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
        
        // Obtener datos
        const tripType = rental.trip_type === 'other' ? 'errand' : (rental.trip_type || 'rental');
        departureKm = rental.departure?.odometer || rental.departure_odometer || 0;
        ratePerKm = rental.financials?.rate_per_km || 0;
        
        // Configurar hidden fields
        document.getElementById('checkinRentalId').value = rental.id;
        document.getElementById('checkinTripType').value = tripType;
        document.getElementById('checkinRatePerKm').value = ratePerKm;
        
        // Info del viaje
        const vehicleInfo = rental.vehicle_info || {};
        document.getElementById('checkinVehicleInfo').textContent = 
            `${vehicleInfo.plate || ''} - ${vehicleInfo.brand || ''} ${vehicleInfo.model || ''}`;
        
        // Tipo de salida badge
        const tripTypeLabel = document.getElementById('checkinTripTypeLabel');
        tripTypeLabel.textContent = tripTypes[tripType]?.label || tripType;
        tripTypeLabel.className = `badge bg-${tripTypes[tripType]?.color || 'secondary'} me-1`;
        
        // Cliente/Responsable
        let clientInfo = '';
        if (tripType === 'rental' && rental.client) {
            clientInfo = rental.client.name || rental.assigned_to || '';
        } else if (rental.internal) {
            clientInfo = rental.internal.responsible || rental.assigned_to || '';
        } else {
            clientInfo = rental.assigned_to || '';
        }
        document.getElementById('checkinClientInfo').textContent = clientInfo;
        
        // Km de salida
        document.getElementById('checkinDepartureKm').textContent = departureKm.toLocaleString();
        
        // Mostrar/ocultar secciones según tipo
        const rentalCostsSection = document.querySelector('.rental-costs-section');
        const errandExpensesSection = document.querySelector('.errand-expenses-section');
        const maintenanceCheckinSections = document.querySelectorAll('.maintenance-checkin-section');
        
        if (tripType === 'rental') {
            rentalCostsSection.style.display = 'block';
            errandExpensesSection.style.display = 'none';
            maintenanceCheckinSections.forEach(el => el.style.display = 'none');
            document.getElementById('rateDisplay').textContent = formatMoney(ratePerKm);
        } else if (tripType === 'maintenance') {
            rentalCostsSection.style.display = 'none';
            errandExpensesSection.style.display = 'none';
            maintenanceCheckinSections.forEach(el => el.style.display = 'block');

            const nextMin = rental.maintenance?.next_service_interval_km_min || '';
            const nextMax = rental.maintenance?.next_service_interval_km_max || '';
            document.getElementById('maintenanceCheckinNextMinKm').value = nextMin;
            document.getElementById('maintenanceCheckinNextMaxKm').value = nextMax;
            updateCheckinNextServicePreview();
        } else {
            rentalCostsSection.style.display = 'none';
            errandExpensesSection.style.display = 'block';
            maintenanceCheckinSections.forEach(el => el.style.display = 'none');
        }
        
        // Reset form
        document.getElementById('returnOdometer').value = '';
        document.getElementById('returnOdometer').min = departureKm;
        document.getElementById('checkinDate').value = new Date().toISOString().split('T')[0];
        document.getElementById('checkinTime').value = new Date().toTimeString().slice(0, 5);
        document.getElementById('additionalCharges').value = 0;
        document.getElementById('discounts').value = 0;
        document.getElementById('additionalChargesDesc').value = '';
        document.getElementById('discountsDesc').value = '';
        document.getElementById('returnNotes').value = '';
        document.getElementById('needsMaintenance').checked = false;
        
        // Reset gastos
        document.querySelectorAll('.expense-checkbox').forEach(cb => {
            cb.checked = false;
        });
        document.querySelectorAll('.expense-amount').forEach(input => {
            input.value = 0;
            input.disabled = true;
        });
        
        // Calcular inicial
        calculateCheckinCosts();
        calculateExpenses();
        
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
        const tripType = rental.trip_type === 'other' ? 'errand' : (rental.trip_type || 'rental');
        
        let kmTraveled = '-';
        if (rental.return_odometer && rental.departure_odometer) {
            kmTraveled = (rental.return_odometer - rental.departure_odometer).toLocaleString() + ' km';
        }
        
        // Información del responsable/cliente según tipo
        let responsibleInfo = '';
        if (tripType === 'rental' && rental.client) {
            responsibleInfo = `
                <tr>
                    <th width="35%">Cliente:</th>
                    <td><strong>${rental.client.name || rental.assigned_to || 'N/A'}</strong></td>
                </tr>
                ${rental.client.phone ? `<tr><th>Teléfono:</th><td>${rental.client.phone}</td></tr>` : ''}
                ${rental.client.email ? `<tr><th>Email:</th><td>${rental.client.email}</td></tr>` : ''}
                ${rental.client.document ? `<tr><th>Documento:</th><td>${rental.client.document}</td></tr>` : ''}
            `;
        } else if (rental.internal) {
            responsibleInfo = `
                <tr>
                    <th width="35%">Responsable:</th>
                    <td><strong>${rental.internal.responsible || rental.assigned_to || 'N/A'}</strong></td>
                </tr>
                ${rental.internal.destination ? `<tr><th>Destino:</th><td>${rental.internal.destination}</td></tr>` : ''}
                ${rental.internal.purpose ? `<tr><th>Motivo:</th><td>${rental.internal.purpose}</td></tr>` : ''}
                ${rental.internal.description ? `<tr><th>Descripción:</th><td>${rental.internal.description}</td></tr>` : ''}
            `;
        } else {
            responsibleInfo = `
                <tr>
                    <th width="35%">Nombre:</th>
                    <td><strong>${rental.assigned_to || 'N/A'}</strong></td>
                </tr>
                ${rental.destination ? `<tr><th>Destino:</th><td>${rental.destination}</td></tr>` : ''}
                ${rental.purpose ? `<tr><th>Motivo:</th><td>${rental.purpose}</td></tr>` : ''}
            `;
        }
        
        // Información financiera
        let financialInfo = '';
        if (tripType === 'rental' && rental.financials && rental.status === 'returned') {
            financialInfo = `
                <div class="row mt-3">
                    <div class="col-12">
                        <h6 class="text-success border-bottom pb-2">
                            <i class="bi bi-currency-dollar me-2"></i>Información Financiera
                        </h6>
                        <table class="table table-sm table-borderless">
                            <tr>
                                <th width="35%">Tarifa por km:</th>
                                <td>${formatMoney(rental.financials.rate_per_km || 0)}</td>
                            </tr>
                            <tr>
                                <th>Costo de renta:</th>
                                <td>${formatMoney(rental.financials.rental_cost || 0)}</td>
                            </tr>
                            ${rental.financials.additional_charges > 0 ? `
                            <tr>
                                <th>Cargos adicionales:</th>
                                <td>${formatMoney(rental.financials.additional_charges)} ${rental.financials.additional_charges_desc ? `<small class="text-muted">(${rental.financials.additional_charges_desc})</small>` : ''}</td>
                            </tr>` : ''}
                            ${rental.financials.discounts > 0 ? `
                            <tr>
                                <th>Descuentos:</th>
                                <td>-${formatMoney(rental.financials.discounts)} ${rental.financials.discounts_desc ? `<small class="text-muted">(${rental.financials.discounts_desc})</small>` : ''}</td>
                            </tr>` : ''}
                            <tr class="table-success">
                                <th>Total:</th>
                                <td><strong>${formatMoney(rental.financials.total_cost || 0)}</strong></td>
                            </tr>
                        </table>
                    </div>
                </div>
            `;
        } else if (tripType !== 'rental' && rental.expenses && rental.expenses.length > 0) {
            let expenseRows = rental.expenses.map(e => `
                <tr>
                    <td>${e.type}</td>
                    <td class="text-end">${formatMoney(e.amount)}</td>
                </tr>
            `).join('');
            
            financialInfo = `
                <div class="row mt-3">
                    <div class="col-12">
                        <h6 class="text-warning border-bottom pb-2">
                            <i class="bi bi-receipt me-2"></i>Gastos del Vehículo
                        </h6>
                        <table class="table table-sm">
                            <thead><tr><th>Concepto</th><th class="text-end">Monto</th></tr></thead>
                            <tbody>
                                ${expenseRows}
                                <tr class="table-warning">
                                    <th>Total:</th>
                                    <td class="text-end"><strong>${formatMoney(rental.total_expenses || 0)}</strong></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        }
        
        // Información de mantenimiento y próximo servicio
        let maintenanceInfo = '';
        if (tripType === 'maintenance' && rental.maintenance) {
            const mnt = rental.maintenance;
            const subtypeLabels = {
                corrective: 'Correctivo', preventive: 'Preventivo',
                emergency: 'Emergencia', inspection: 'Inspección', other: 'Otro'
            };
            const priorityLabels = {
                low: '<span class="badge bg-success">Baja</span>',
                medium: '<span class="badge bg-warning text-dark">Media</span>',
                high: '<span class="badge bg-orange text-white" style="background:#fd7e14">Alta</span>',
                urgent: '<span class="badge bg-danger">Urgente</span>'
            };

            let nextServiceHtml = '';
            const dueMin = mnt.next_service_due_odometer_min;
            const dueMax = mnt.next_service_due_odometer_max;
            const intMin = mnt.next_service_interval_km_min;
            const intMax = mnt.next_service_interval_km_max;

            if (dueMin !== null && dueMin !== undefined || dueMax !== null && dueMax !== undefined) {
                let rangeText = '';
                if (dueMin && dueMax) {
                    rangeText = `${parseInt(dueMin).toLocaleString('es-CO')} – ${parseInt(dueMax).toLocaleString('es-CO')} km`;
                } else if (dueMin) {
                    rangeText = `desde ${parseInt(dueMin).toLocaleString('es-CO')} km`;
                } else if (dueMax) {
                    rangeText = `antes de ${parseInt(dueMax).toLocaleString('es-CO')} km`;
                }

                let intervalText = '';
                if (intMin || intMax) {
                    intervalText = `<small class="text-muted">(intervalo: ${intMin ? parseInt(intMin).toLocaleString('es-CO') : ''}${intMin && intMax ? '–' : ''}${intMax ? parseInt(intMax).toLocaleString('es-CO') : ''} km)</small>`;
                }

                nextServiceHtml = `
                    <tr>
                        <th width="45%">Próximo servicio aprox.:</th>
                        <td>
                            <span class="badge bg-warning text-dark fs-6 me-1">
                                <i class="bi bi-speedometer2 me-1"></i>${rangeText}
                            </span>
                            ${intervalText}
                        </td>
                    </tr>`;
            } else if (intMin || intMax) {
                const returnOdometer = parseInt(rental.return?.odometer || rental.return_odometer || 0);
                const calcMin = intMin ? (returnOdometer + parseInt(intMin)) : null;
                const calcMax = intMax ? (returnOdometer + parseInt(intMax)) : null;

                // Si existe odómetro de retorno, mostrar también el rango absoluto sugerido
                if (returnOdometer > 0 && (calcMin || calcMax)) {
                    const rangeText = (calcMin && calcMax)
                        ? `${calcMin.toLocaleString('es-CO')} - ${calcMax.toLocaleString('es-CO')} km`
                        : (calcMin ? `desde ${calcMin.toLocaleString('es-CO')} km` : `antes de ${calcMax.toLocaleString('es-CO')} km`);

                    nextServiceHtml = `
                    <tr>
                        <th width="45%">Llevar a servicio:</th>
                        <td>
                            <span class="badge bg-warning text-dark fs-6 me-1">
                                <i class="bi bi-speedometer2 me-1"></i>${rangeText}
                            </span>
                            <small class="text-muted">(calculado con entrega en ${returnOdometer.toLocaleString('es-CO')} km)</small>
                        </td>
                    </tr>
                    <tr>
                        <th width="45%">Intervalo próx. servicio:</th>
                        <td>
                            <span class="text-muted">${intMin ? parseInt(intMin).toLocaleString('es-CO') : ''}${intMin && intMax ? '–' : ''}${intMax ? parseInt(intMax).toLocaleString('es-CO') : ''} km después del retorno</span>
                        </td>
                    </tr>`;
                } else {
                    // Hay intervalo pero no se puede calcular rango absoluto aún
                    nextServiceHtml = `
                    <tr>
                        <th width="45%">Intervalo próx. servicio:</th>
                        <td>
                            <span class="text-muted">${intMin ? parseInt(intMin).toLocaleString('es-CO') : ''}${intMin && intMax ? '–' : ''}${intMax ? parseInt(intMax).toLocaleString('es-CO') : ''} km después del retorno</span>
                        </td>
                    </tr>`;
                }
            }

            maintenanceInfo = `
                <div class="row mt-3">
                    <div class="col-12">
                        <h6 class="text-warning border-bottom pb-2">
                            <i class="bi bi-tools me-2"></i>Datos del Mantenimiento
                        </h6>
                        <table class="table table-sm table-borderless">
                            ${mnt.subtype ? `<tr><th width="45%">Tipo:</th><td>${subtypeLabels[mnt.subtype] || mnt.subtype}</td></tr>` : ''}
                            ${mnt.priority ? `<tr><th>Prioridad:</th><td>${priorityLabels[mnt.priority] || mnt.priority}</td></tr>` : ''}
                            ${mnt.description ? `<tr><th>Descripción:</th><td>${mnt.description}</td></tr>` : ''}
                            ${mnt.provider ? `<tr><th>Taller/Proveedor:</th><td>${mnt.provider}</td></tr>` : ''}
                            ${mnt.contact ? `<tr><th>Contacto:</th><td>${mnt.contact}</td></tr>` : ''}
                            ${mnt.estimated_cost ? `<tr><th>Costo estimado:</th><td>${formatMoney(mnt.estimated_cost)}</td></tr>` : ''}
                            ${nextServiceHtml}
                        </table>
                    </div>
                </div>
            `;
        }

        document.getElementById('viewRentalContent').innerHTML = `
            <div class="row">
                <div class="col-md-6">
                    <h6 class="text-primary border-bottom pb-2">
                        <i class="bi bi-car-front me-2"></i>Vehículo
                        <span class="badge bg-${tripTypes[tripType]?.color || 'secondary'} float-end">
                            <i class="bi bi-${tripTypes[tripType]?.icon || 'question'} me-1"></i>
                            ${tripTypes[tripType]?.label || tripType}
                        </span>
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
                        <i class="bi bi-person me-2"></i>${tripType === 'rental' ? 'Cliente' : 'Responsable'}
                    </h6>
                    <table class="table table-sm table-borderless">
                        ${responsibleInfo}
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
                            <td>${formatDate(rental.departure?.datetime || rental.departure_datetime)}</td>
                        </tr>
                        <tr>
                            <th>Kilometraje:</th>
                            <td>${(rental.departure?.odometer || rental.departure_odometer || 0).toLocaleString()} km</td>
                        </tr>
                        <tr>
                            <th>Combustible:</th>
                            <td>${fuelLevels[rental.departure?.fuel_level || rental.fuel_start] || rental.fuel_start || '-'}</td>
                        </tr>
                        <tr>
                            <th>Condición:</th>
                            <td>${conditions[rental.departure?.vehicle_condition || rental.vehicle_condition_start] || '-'}</td>
                        </tr>
                    </table>
                </div>
                <div class="col-md-6">
                    <h6 class="text-info border-bottom pb-2">
                        <i class="bi bi-box-arrow-in-down me-2"></i>Retorno
                    </h6>
                    ${rental.return?.datetime || rental.return_datetime ? `
                    <table class="table table-sm table-borderless">
                        <tr>
                            <th width="35%">Fecha/Hora:</th>
                            <td>${formatDate(rental.return?.datetime || rental.return_datetime)}</td>
                        </tr>
                        <tr>
                            <th>Kilometraje:</th>
                            <td>${(rental.return?.odometer || rental.return_odometer || 0).toLocaleString()} km</td>
                        </tr>
                        <tr>
                            <th>Combustible:</th>
                            <td>${fuelLevels[rental.return?.fuel_level || rental.fuel_end] || rental.fuel_end || '-'}</td>
                        </tr>
                        <tr>
                            <th>Condición:</th>
                            <td>${conditions[rental.return?.vehicle_condition || rental.vehicle_condition_end] || '-'}</td>
                        </tr>
                    </table>
                    ` : '<p class="text-muted">Pendiente de retorno</p>'}
                </div>
            </div>
            
            ${financialInfo}
            
            ${maintenanceInfo}
            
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
            
            ${rental.departure?.notes || rental.notes || rental.return?.notes || rental.return_notes ? `
            <div class="row mt-3">
                <div class="col-12">
                    <h6 class="text-secondary border-bottom pb-2">
                        <i class="bi bi-journal-text me-2"></i>Notas
                    </h6>
                    ${(rental.departure?.notes || rental.notes) ? `<p class="mb-1"><strong>Salida:</strong> ${rental.departure?.notes || rental.notes}</p>` : ''}
                    ${(rental.return?.notes || rental.return_notes) ? `<p class="mb-0"><strong>Retorno:</strong> ${rental.return?.notes || rental.return_notes}</p>` : ''}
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
    
    // Construir datos según tipo de salida
    const tripType = data.trip_type === 'other' ? 'errand' : (data.trip_type || 'rental');
    
    // Construir datetime
    data.departure_datetime = `${data.checkout_date}T${data.checkout_time}:00`;
    delete data.checkout_date;
    delete data.checkout_time;
    
    // Organizar datos según estructura del backend
    if (tripType === 'rental') {
        data.client = {
            name: data.client_name,
            phone: data.client_phone || '',
            email: data.client_email || '',
            document: data.client_document || ''
        };
        data.rate_per_km = parseFloat(data.rate_per_km) || 0;
        // Valores por defecto para Renta
        data.internal = {
            responsible: data.client_name || '',
            destination: 'Renta',
            purpose: 'Rentado',
            description: ''
        };
        // Limpiar campos internos del formulario
        delete data.responsible_name;
        delete data.destination_select;
        delete data.purpose_select;
        delete data.trip_description;
    } else if (tripType === 'maintenance') {
        // Datos específicos de mantenimiento
        data.maintenance = {
            subtype: data.maintenance_subtype || 'corrective',
            priority: data.maintenance_priority || 'medium',
            description: data.maintenance_description || '',
            provider: data.maintenance_provider || '',
            contact: data.maintenance_contact || '',
            estimated_cost: parseFloat(data.maintenance_estimated_cost) || 0,
            next_service_interval_km_min: parseInt(data.maintenance_next_service_interval_min_km) || null,
            next_service_interval_km_max: parseInt(data.maintenance_next_service_interval_max_km) || null
        };
        // Datos internos para mantenimiento
        data.internal = {
            responsible: 'Mantenimiento',
            destination: data.maintenance_provider || 'Taller',
            purpose: 'Mantenimiento',
            description: data.maintenance_description || ''
        };
        // Limpiar campos no necesarios
        delete data.client_name;
        delete data.client_phone;
        delete data.client_email;
        delete data.client_document;
        delete data.rate_per_km;
        delete data.responsible_name;
        delete data.destination_select;
        delete data.purpose_select;
        delete data.trip_description;
        // Limpiar temporales de mantenimiento del nivel raíz
        delete data.maintenance_subtype;
        delete data.maintenance_priority;
        delete data.maintenance_description;
        delete data.maintenance_provider;
        delete data.maintenance_contact;
        delete data.maintenance_estimated_cost;
        delete data.maintenance_next_service_interval_min_km;
        delete data.maintenance_next_service_interval_max_km;
    } else {
        // Obtener valores de destino y propósito (usando los nombres correctos de los campos)
        const destinationValue = data.destination_select || '';
        const purposeValue = data.purpose_select || '';
        
        data.internal = {
            responsible: data.responsible_name,
            destination: destinationValue === '_custom' ? data.custom_destination : destinationValue,
            purpose: purposeValue === '_custom' ? data.custom_purpose : purposeValue,
            description: data.trip_description || ''
        };
        data.assigned_to = data.responsible_name;
        // Limpiar campos de cliente
        delete data.client_name;
        delete data.client_phone;
        delete data.client_email;
        delete data.client_document;
        delete data.rate_per_km;
        // Limpiar campos del formulario
        delete data.destination_select;
        delete data.purpose_select;
    }
    
    // Limpiar campos temporales
    delete data.custom_destination;
    delete data.custom_purpose;
    
    // Convertir odómetro a número
    data.departure_odometer = parseInt(data.departure_odometer) || 0;
    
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
    
    // Construir datetime
    data.return_datetime = `${data.checkin_date}T${data.checkin_time}:00`;
    delete data.checkin_date;
    delete data.checkin_time;
    
    // Convertir valores numéricos
    data.return_odometer = parseInt(data.return_odometer) || 0;
    data.additional_charges = parseFloat(data.additional_charges) || 0;
    data.discounts = parseFloat(data.discounts) || 0;
    data.needs_maintenance = document.getElementById('needsMaintenance').checked;
    
    // Recopilar gastos si es diligencia
    const tripType = data.trip_type === 'other' ? 'errand' : (data.trip_type || 'rental');
    if (tripType === 'errand') {
        const expenses = [];
        document.querySelectorAll('.expense-checkbox:checked').forEach(checkbox => {
            const expenseType = checkbox.value;
            const amountInput = checkbox.closest('.input-group').querySelector('.expense-amount');
            const amount = parseFloat(amountInput.value) || 0;
            if (amount > 0) {
                expenses.push({ type: expenseType, amount: amount });
            }
        });
        data.expenses = expenses;
    } else if (tripType === 'maintenance') {
        data.maintenance_next_service_interval_min_km = parseInt(data.maintenance_next_service_interval_min_km) || null;
        data.maintenance_next_service_interval_max_km = parseInt(data.maintenance_next_service_interval_max_km) || null;
    }
    
    // Calcular costo total
    const kmTraveled = data.return_odometer - departureKm;
    const ratePerKm = parseFloat(data.rate_per_km) || 0;
    const rentalCost = kmTraveled * ratePerKm;
    let totalExpenses = 0;
    
    if (data.expenses) {
        totalExpenses = data.expenses.reduce((sum, exp) => sum + exp.amount, 0);
    }
    
    data.rental_cost = rentalCost;
    data.total_cost = rentalCost + data.additional_charges - data.discounts + totalExpenses;
    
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
