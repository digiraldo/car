<?php
/**
 * CarTracker - Gestión de Mantenimientos
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación
Middleware::requireAuth();

if (!hasPermission('maintenance_view')) {
    setFlashMessage('error', 'No tienes permisos para acceder a esta sección.');
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$maintenanceManager = new MaintenanceManager();
$vehicleManager = new VehicleManager();
$canEdit = hasPermission('maintenance');

$error = '';

// Procesar acciones POST
if (Middleware::isPost() && $canEdit) {
    Middleware::requireCsrf();
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'create':
            $result = $maintenanceManager->create([
                'vehicle_id' => $_POST['vehicle_id'] ?? '',
                'type' => $_POST['type'] ?? 'preventive',
                'status' => $_POST['status'] ?? 'pending',
                'description' => $_POST['description'] ?? '',
                'details' => $_POST['details'] ?? '',
                'mileage' => $_POST['mileage'] ?? 0,
                'cost' => $_POST['cost'] ?? 0,
                'labor_cost' => $_POST['labor_cost'] ?? 0,
                'parts_cost' => $_POST['parts_cost'] ?? 0,
                'date' => $_POST['date'] ?? date('Y-m-d'),
                'scheduled_date' => $_POST['scheduled_date'] ?? null,
                'provider' => $_POST['provider'] ?? '',
                'invoice_number' => $_POST['invoice_number'] ?? '',
                'notes' => $_POST['notes'] ?? ''
            ]);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
                header('Location: ' . BASE_URL . '/maintenances.php');
                exit;
            } else {
                $error = $result['message'];
            }
            break;
            
        case 'update':
            $id = $_POST['maintenance_id'] ?? '';
            $result = $maintenanceManager->update($id, [
                'type' => $_POST['type'] ?? null,
                'status' => $_POST['status'] ?? null,
                'description' => $_POST['description'] ?? '',
                'details' => $_POST['details'] ?? '',
                'mileage' => $_POST['mileage'] ?? 0,
                'cost' => $_POST['cost'] ?? 0,
                'labor_cost' => $_POST['labor_cost'] ?? 0,
                'parts_cost' => $_POST['parts_cost'] ?? 0,
                'date' => $_POST['date'] ?? null,
                'scheduled_date' => $_POST['scheduled_date'] ?? null,
                'provider' => $_POST['provider'] ?? '',
                'invoice_number' => $_POST['invoice_number'] ?? '',
                'notes' => $_POST['notes'] ?? ''
            ]);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
                header('Location: ' . BASE_URL . '/maintenances.php');
                exit;
            } else {
                $error = $result['message'];
            }
            break;
            
        case 'delete':
            $id = $_POST['maintenance_id'] ?? '';
            $result = $maintenanceManager->delete($id);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
            } else {
                setFlashMessage('error', $result['message']);
            }
            
            header('Location: ' . BASE_URL . '/maintenances.php');
            exit;
            break;
            
        case 'complete':
            $id = $_POST['maintenance_id'] ?? '';
            $finalCost = isset($_POST['final_cost']) ? (float)$_POST['final_cost'] : null;
            $result = $maintenanceManager->complete($id, $finalCost);
            
            if ($result['success']) {
                setFlashMessage('success', 'Mantenimiento completado');
            } else {
                setFlashMessage('error', $result['message']);
            }
            
            header('Location: ' . BASE_URL . '/maintenances.php');
            exit;
            break;
    }
}

// Obtener estadísticas
$stats = $maintenanceManager->getStatistics();

// Obtener lista de vehículos para el selector
$vehicles = $vehicleManager->getAll();

// Verificar si hay un filtro de vehículo en la URL
$preFilterVehicleId = $_GET['vehicle_id'] ?? '';
$preFilterVehicle = null;
$vehicleCosts = null;
if ($preFilterVehicleId) {
    $preFilterVehicle = $vehicleManager->getById($preFilterVehicleId);
    if ($preFilterVehicle) {
        $vehicleCosts = $maintenanceManager->getTotalCostByVehicle($preFilterVehicleId);
    }
}

$pageTitle = 'Gestión de Mantenimientos';
include __DIR__ . '/views/layout/header.php';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1 class="page-title">Mantenimientos</h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/dashboard.php">Dashboard</a></li>
                <?php if ($preFilterVehicle): ?>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/vehicles.php">Vehículos</a></li>
                <li class="breadcrumb-item active"><?= htmlspecialchars($preFilterVehicle['plate']) ?></li>
                <?php else: ?>
                <li class="breadcrumb-item active">Mantenimientos</li>
                <?php endif; ?>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <?php if ($preFilterVehicle): ?>
        <a href="<?= BASE_URL ?>/maintenances.php" class="btn btn-outline-secondary">
            <i class="bi bi-x-lg me-2"></i>Ver Todos
        </a>
        <?php endif; ?>
        <?php if ($canEdit): ?>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#maintenanceModal">
            <i class="bi bi-plus-lg me-2"></i>Nuevo Mantenimiento
        </button>
        <?php endif; ?>
    </div>
</div>

<!-- Error Alert -->
<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($preFilterVehicle): ?>
<!-- Vehicle Info Card -->
<div class="alert alert-info d-flex align-items-center mb-4">
    <i class="bi bi-info-circle fs-4 me-3"></i>
    <div>
        <strong>Mostrando historial de:</strong> 
        <?= htmlspecialchars($preFilterVehicle['plate']) ?> - 
        <?= htmlspecialchars($preFilterVehicle['brand'] . ' ' . $preFilterVehicle['model']) ?>
        <span class="badge bg-<?= VEHICLE_STATES[$preFilterVehicle['status']]['color'] ?? 'secondary' ?> ms-2">
            <?= VEHICLE_STATES[$preFilterVehicle['status']]['name'] ?? $preFilterVehicle['status'] ?>
        </span>
    </div>
</div>

<!-- Vehicle Costs Summary -->
<?php if ($vehicleCosts): ?>
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card stat-card primary">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Total Registros</p>
                        <h4 class="mb-0"><?= $vehicleCosts['count'] ?></h4>
                    </div>
                    <i class="bi bi-clipboard-data fs-3 text-primary opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card info">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Materiales</p>
                        <h4 class="mb-0">$<?= number_format($vehicleCosts['cost'], 0) ?></h4>
                    </div>
                    <i class="bi bi-box-seam fs-3 text-info opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card warning">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Mano de Obra</p>
                        <h4 class="mb-0">$<?= number_format($vehicleCosts['labor_cost'], 0) ?></h4>
                    </div>
                    <i class="bi bi-person-gear fs-3 text-warning opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card success">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Costo Total</p>
                        <h4 class="mb-0">$<?= number_format($vehicleCosts['total_cost'], 0) ?></h4>
                    </div>
                    <i class="bi bi-currency-dollar fs-3 text-success opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php else: ?>

<!-- Statistics Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card stat-card primary">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Total</p>
                        <h4 class="mb-0"><?= $stats['total'] ?></h4>
                    </div>
                    <i class="bi bi-tools fs-3 text-primary opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card warning">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Pendientes</p>
                        <h4 class="mb-0"><?= $stats['by_status']['pending'] ?? 0 ?></h4>
                    </div>
                    <i class="bi bi-clock fs-3 text-warning opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card info">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">En Proceso</p>
                        <h4 class="mb-0"><?= $stats['by_status']['in_progress'] ?? 0 ?></h4>
                    </div>
                    <i class="bi bi-gear-wide-connected fs-3 text-info opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card success">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Costo Total</p>
                        <h4 class="mb-0">$<?= number_format($stats['total_cost'], 0) ?></h4>
                    </div>
                    <i class="bi bi-currency-dollar fs-3 text-success opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Error Alert -->
<?php if ($error): ?>
<div class="card mb-4">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small text-muted">Vehículo</label>
                <select class="form-select" id="filterVehicle">
                    <option value="">Todos los vehículos</option>
                    <?php foreach ($vehicles as $v): ?>
                        <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['plate'] . ' - ' . $v['brand'] . ' ' . $v['model']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted">Tipo</label>
                <select class="form-select" id="filterType">
                    <option value="">Todos</option>
                    <?php foreach (MaintenanceManager::TYPES as $key => $type): ?>
                        <option value="<?= $key ?>"><?= $type['name'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted">Estado</label>
                <select class="form-select" id="filterStatus">
                    <option value="">Todos</option>
                    <?php foreach (MaintenanceManager::STATUSES as $key => $status): ?>
                        <option value="<?= $key ?>"><?= $status['name'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted">Buscar</label>
                <input type="text" class="form-control" id="searchInput" placeholder="Descripción, proveedor...">
            </div>
            <div class="col-md-2">
                <button type="button" class="btn btn-outline-secondary w-100" id="clearFilters">
                    <i class="bi bi-x-lg me-1"></i>Limpiar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Maintenances Table -->
<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover" id="maintenancesTable">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Vehículo</th>
                        <th>Tipo</th>
                        <th>Descripción</th>
                        <th>Kilometraje</th>
                        <th>Costo Total</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <!-- Data loaded via DataTables -->
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Maintenance Modal (Create/Edit) -->
<div class="modal fade" id="maintenanceModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <form method="POST" action="" id="maintenanceForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="maintenance_id" id="maintenanceId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">
                        <i class="bi bi-tools me-2"></i>Nuevo Mantenimiento
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="row g-3">
                        <!-- Columna Izquierda -->
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="vehicle_id" class="form-label">Vehículo <span class="text-danger">*</span></label>
                                <select class="form-select" id="vehicle_id" name="vehicle_id" required>
                                    <option value="">Seleccionar vehículo...</option>
                                    <?php foreach ($vehicles as $v): ?>
                                        <option value="<?= $v['id'] ?>" data-mileage="<?= $v['mileage'] ?>">
                                            <?= htmlspecialchars($v['plate'] . ' - ' . $v['brand'] . ' ' . $v['model']) ?>
                                            (<?= number_format($v['mileage']) ?> km)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="row g-3 mb-3">
                                <div class="col-6">
                                    <label for="type" class="form-label">Tipo <span class="text-danger">*</span></label>
                                    <select class="form-select" id="type" name="type" required>
                                        <?php foreach (MaintenanceManager::TYPES as $key => $type): ?>
                                            <option value="<?= $key ?>"><?= $type['name'] ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label for="status" class="form-label">Estado</label>
                                    <select class="form-select" id="status" name="status">
                                        <?php foreach (MaintenanceManager::STATUSES as $key => $status): ?>
                                            <option value="<?= $key ?>"><?= $status['name'] ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="description" class="form-label">Descripción <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="description" name="description" 
                                       placeholder="Ej: Cambio de aceite y filtro" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="details" class="form-label">Detalles</label>
                                <textarea class="form-control" id="details" name="details" rows="3"
                                          placeholder="Detalles adicionales del trabajo realizado..."></textarea>
                            </div>
                            
                            <div class="row g-3">
                                <div class="col-6">
                                    <label for="date" class="form-label">Fecha</label>
                                    <input type="date" class="form-control" id="date" name="date" 
                                           value="<?= date('Y-m-d') ?>">
                                </div>
                                <div class="col-6">
                                    <label for="mileage" class="form-label">Kilometraje</label>
                                    <div class="input-group">
                                        <input type="number" class="form-control" id="mileage" name="mileage" 
                                               min="0" step="1" value="0">
                                        <span class="input-group-text">km</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Columna Derecha -->
                        <div class="col-md-6">
                            <div class="card bg-light mb-3">
                                <div class="card-header">
                                    <i class="bi bi-cash-stack me-2"></i>Costos
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label for="cost" class="form-label">Costo de Materiales</label>
                                            <div class="input-group">
                                                <span class="input-group-text">$</span>
                                                <input type="number" class="form-control cost-input" id="cost" name="cost" 
                                                       step="0.01" min="0" value="0">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label for="labor_cost" class="form-label">Mano de Obra</label>
                                            <div class="input-group">
                                                <span class="input-group-text">$</span>
                                                <input type="number" class="form-control cost-input" id="labor_cost" name="labor_cost" 
                                                       step="0.01" min="0" value="0">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label for="parts_cost" class="form-label">Repuestos</label>
                                            <div class="input-group">
                                                <span class="input-group-text">$</span>
                                                <input type="number" class="form-control cost-input" id="parts_cost" name="parts_cost" 
                                                       step="0.01" min="0" value="0">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <hr>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <strong>Total:</strong>
                                                <strong class="fs-4 text-success" id="totalCost">$0.00</strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row g-3">
                                <div class="col-6">
                                    <label for="provider" class="form-label">Proveedor / Taller</label>
                                    <input type="text" class="form-control" id="provider" name="provider" 
                                           placeholder="Nombre del taller">
                                </div>
                                <div class="col-6">
                                    <label for="invoice_number" class="form-label">Nº Factura</label>
                                    <input type="text" class="form-control" id="invoice_number" name="invoice_number">
                                </div>
                            </div>
                            
                            <div class="mt-3">
                                <label for="scheduled_date" class="form-label">Fecha Programada</label>
                                <input type="date" class="form-control" id="scheduled_date" name="scheduled_date">
                                <small class="text-muted">Para mantenimientos futuros</small>
                            </div>
                            
                            <div class="mt-3">
                                <label for="notes" class="form-label">Notas</label>
                                <textarea class="form-control" id="notes" name="notes" rows="2"
                                          placeholder="Observaciones adicionales..."></textarea>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <i class="bi bi-check-lg me-2"></i>Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View Maintenance Modal -->
<div class="modal fade" id="viewMaintenanceModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-tools me-2"></i>
                    <span id="viewMaintenanceTitle">Detalles del Mantenimiento</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="viewMaintenanceContent">
                <!-- Content loaded dynamically -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <?php if ($canEdit): ?>
                <button type="button" class="btn btn-success d-none" id="viewCompleteBtn">
                    <i class="bi bi-check-circle me-2"></i>Completar
                </button>
                <button type="button" class="btn btn-primary" id="viewEditBtn">
                    <i class="bi bi-pencil me-2"></i>Editar
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="maintenance_id" id="deleteMaintenanceId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title text-danger">
                        <i class="bi bi-exclamation-triangle me-2"></i>Eliminar Mantenimiento
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <p>¿Estás seguro de que deseas eliminar este registro de mantenimiento?</p>
                    <p class="text-danger mb-0">
                        <i class="bi bi-exclamation-circle me-1"></i>
                        Esta acción no se puede deshacer.
                    </p>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-trash me-2"></i>Eliminar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Complete Confirmation Modal -->
<div class="modal fade" id="completeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" value="complete">
                <input type="hidden" name="maintenance_id" id="completeMaintenanceId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title text-success">
                        <i class="bi bi-check-circle me-2"></i>Completar Mantenimiento
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <p>¿Marcar este mantenimiento como completado?</p>
                    <div class="mb-3">
                        <label for="final_cost" class="form-label">Costo Final (opcional)</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="number" class="form-control" id="final_cost" name="final_cost" 
                                   step="0.01" min="0" placeholder="Dejar vacío para mantener el actual">
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check-lg me-2"></i>Completar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$canEditJs = $canEdit ? 'true' : 'false';
$maintenanceTypes = json_encode(MaintenanceManager::TYPES);
$maintenanceStatuses = json_encode(MaintenanceManager::STATUSES);
$preFilterVehicleIdJs = json_encode($preFilterVehicleId);

$extraScripts = <<<HTML
<script>
    const canEdit = {$canEditJs};
    const maintenanceTypes = {$maintenanceTypes};
    const maintenanceStatuses = {$maintenanceStatuses};
    const preFilterVehicleId = {$preFilterVehicleIdJs};
    
    let maintenancesTable;
    let currentMaintenanceData = null;
    
    const maintenanceModal = new bootstrap.Modal(document.getElementById('maintenanceModal'));
    const viewMaintenanceModal = new bootstrap.Modal(document.getElementById('viewMaintenanceModal'));
    const deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
    const completeModal = new bootstrap.Modal(document.getElementById('completeModal'));
    
    // Build initial URL with filter
    function getInitialUrl() {
        let url = '<?= BASE_URL ?>/api/maintenances.php?action=datatable';
        if (preFilterVehicleId) {
            url += '&vehicle_id=' + preFilterVehicleId;
        }
        return url;
    }
    
    // Initialize DataTable
    $(document).ready(function() {
        // Set initial filter if prefiltered
        if (preFilterVehicleId) {
            $('#filterVehicle').val(preFilterVehicleId);
        }
        
        maintenancesTable = $('#maintenancesTable').DataTable({
            processing: true,
            serverSide: false,
            ajax: {
                url: getInitialUrl(),
                dataSrc: 'data'
            },
            columns: [
                { 
                    data: 'date_formatted',
                    render: function(data, type, row) {
                        return '<span class="text-nowrap">' + data + '</span>';
                    }
                },
                { 
                    data: null,
                    render: function(data, type, row) {
                        return '<strong class="text-primary">' + row.vehicle_plate + '</strong><br>' +
                               '<small class="text-muted">' + row.vehicle_name + '</small>';
                    }
                },
                { data: 'type_badge' },
                { 
                    data: 'description',
                    render: function(data) {
                        return data.length > 40 ? data.substring(0, 40) + '...' : data;
                    }
                },
                { 
                    data: 'mileage',
                    render: function(data) {
                        return formatNumber(data) + ' km';
                    }
                },
                { 
                    data: 'cost_formatted',
                    className: 'text-end'
                },
                { data: 'status_badge' },
                {
                    data: null,
                    orderable: false,
                    className: 'text-end',
                    render: function(data, type, row) {
                        let html = '<button class="btn btn-sm btn-outline-secondary me-1" onclick="viewMaintenance(\'' + row.id + '\')" title="Ver detalles"><i class="bi bi-eye"></i></button>';
                        if (canEdit) {
                            if (row.status !== 'completed' && row.status !== 'cancelled') {
                                html += '<button class="btn btn-sm btn-outline-success me-1" onclick="completeMaintenance(\'' + row.id + '\')" title="Completar"><i class="bi bi-check-circle"></i></button>';
                            }
                            html += '<button class="btn btn-sm btn-outline-primary me-1" onclick="editMaintenance(\'' + row.id + '\')" title="Editar"><i class="bi bi-pencil"></i></button>';
                            html += '<button class="btn btn-sm btn-outline-danger" onclick="deleteMaintenance(\'' + row.id + '\')" title="Eliminar"><i class="bi bi-trash"></i></button>';
                        }
                        return html;
                    }
                }
            ],
            order: [[0, 'desc']],
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            }
        });
        
        // Filters
        $('#filterVehicle, #filterType, #filterStatus').on('change', function() {
            reloadTable();
        });
        
        $('#searchInput').on('keyup', function() {
            maintenancesTable.search(this.value).draw();
        });
        
        $('#clearFilters').on('click', function() {
            $('#filterVehicle, #filterType, #filterStatus').val('');
            $('#searchInput').val('');
            reloadTable();
        });
        
        // Calculate total cost
        $('.cost-input').on('input', calculateTotalCost);
        
        // Auto-fill mileage when vehicle changes
        $('#vehicle_id').on('change', function() {
            const selected = this.options[this.selectedIndex];
            const mileage = selected.dataset.mileage || 0;
            $('#mileage').val(mileage).attr('min', mileage);
        });
    });
    
    function reloadTable() {
        const vehicleId = $('#filterVehicle').val();
        const type = $('#filterType').val();
        const status = $('#filterStatus').val();
        
        let url = '<?= BASE_URL ?>/api/maintenances.php?action=datatable';
        if (vehicleId) url += '&vehicle_id=' + vehicleId;
        if (type) url += '&type=' + type;
        if (status) url += '&status=' + status;
        
        maintenancesTable.ajax.url(url).load();
    }
    
    function calculateTotalCost() {
        const cost = parseFloat($('#cost').val()) || 0;
        const laborCost = parseFloat($('#labor_cost').val()) || 0;
        const partsCost = parseFloat($('#parts_cost').val()) || 0;
        const total = cost + laborCost + partsCost;
        $('#totalCost').text(formatMoney(total));
    }
    
    // Reset modal for new maintenance
    document.getElementById('maintenanceModal').addEventListener('show.bs.modal', function(e) {
        if (!e.relatedTarget) return;
        resetMaintenanceForm();
    });
    
    function resetMaintenanceForm() {
        document.getElementById('maintenanceForm').reset();
        document.getElementById('formAction').value = 'create';
        document.getElementById('maintenanceId').value = '';
        document.getElementById('modalTitle').innerHTML = '<i class="bi bi-tools me-2"></i>Nuevo Mantenimiento';
        document.getElementById('vehicle_id').disabled = false;
        document.getElementById('date').value = new Date().toISOString().split('T')[0];
        document.getElementById('mileage').removeAttribute('min');
        $('#totalCost').text('$0.00');
    }
    
    // View maintenance details
    async function viewMaintenance(id) {
        try {
            const response = await fetch('<?= BASE_URL ?>/api/maintenances.php?id=' + id);
            const data = await response.json();
            
            if (!data.success) {
                showToast(data.message, 'danger');
                return;
            }
            
            const m = data.maintenance;
            currentMaintenanceData = m;
            
            const typeInfo = maintenanceTypes[m.type] || { name: m.type, color: 'secondary' };
            const statusInfo = maintenanceStatuses[m.status] || { name: m.status, color: 'secondary' };
            
            document.getElementById('viewMaintenanceTitle').textContent = m.description;
            document.getElementById('viewMaintenanceContent').innerHTML = \`
                <div class="row g-4">
                    <div class="col-md-6">
                        <h6 class="text-muted mb-3"><i class="bi bi-info-circle me-2"></i>Información General</h6>
                        <table class="table table-sm">
                            <tr><th width="40%">Vehículo</th><td><strong>\${m.vehicle?.plate || 'N/A'}</strong> - \${m.vehicle?.brand || ''} \${m.vehicle?.model || ''}</td></tr>
                            <tr><th>Tipo</th><td><span class="badge bg-\${typeInfo.color}">\${typeInfo.name}</span></td></tr>
                            <tr><th>Estado</th><td><span class="badge bg-\${statusInfo.color}">\${statusInfo.name}</span></td></tr>
                            <tr><th>Fecha</th><td>\${formatDate(m.date)}</td></tr>
                            <tr><th>Kilometraje</th><td>\${formatNumber(m.mileage)} km</td></tr>
                            \${m.scheduled_date ? '<tr><th>Programado</th><td>' + formatDate(m.scheduled_date) + '</td></tr>' : ''}
                            \${m.completed_date ? '<tr><th>Completado</th><td>' + formatDate(m.completed_date) + '</td></tr>' : ''}
                        </table>
                    </div>
                    <div class="col-md-6">
                        <h6 class="text-muted mb-3"><i class="bi bi-cash-stack me-2"></i>Costos</h6>
                        <table class="table table-sm">
                            <tr><th width="50%">Materiales</th><td class="text-end">\${formatMoney(m.cost || 0)}</td></tr>
                            <tr><th>Mano de Obra</th><td class="text-end">\${formatMoney(m.labor_cost || 0)}</td></tr>
                            <tr><th>Repuestos</th><td class="text-end">\${formatMoney(m.parts_cost || 0)}</td></tr>
                            <tr class="table-success"><th><strong>Total</strong></th><td class="text-end"><strong>\${formatMoney(m.total_cost || 0)}</strong></td></tr>
                        </table>
                        
                        \${m.provider ? '<p class="mb-1"><strong>Proveedor:</strong> ' + m.provider + '</p>' : ''}
                        \${m.invoice_number ? '<p class="mb-1"><strong>Factura:</strong> ' + m.invoice_number + '</p>' : ''}
                    </div>
                    \${m.details ? '<div class="col-12"><h6 class="text-muted mb-2">Detalles</h6><p>' + m.details + '</p></div>' : ''}
                    \${m.notes ? '<div class="col-12"><h6 class="text-muted mb-2">Notas</h6><p class="text-muted">' + m.notes + '</p></div>' : ''}
                </div>
            \`;
            
            // Show/hide complete button
            const completeBtn = document.getElementById('viewCompleteBtn');
            if (completeBtn) {
                if (m.status !== 'completed' && m.status !== 'cancelled') {
                    completeBtn.classList.remove('d-none');
                } else {
                    completeBtn.classList.add('d-none');
                }
            }
            
            viewMaintenanceModal.show();
        } catch (error) {
            showToast('Error al cargar los datos', 'danger');
            console.error(error);
        }
    }
    
    // Edit from view modal
    document.getElementById('viewEditBtn')?.addEventListener('click', function() {
        if (currentMaintenanceData) {
            viewMaintenanceModal.hide();
            setTimeout(() => editMaintenance(currentMaintenanceData.id), 300);
        }
    });
    
    // Complete from view modal
    document.getElementById('viewCompleteBtn')?.addEventListener('click', function() {
        if (currentMaintenanceData) {
            viewMaintenanceModal.hide();
            setTimeout(() => completeMaintenance(currentMaintenanceData.id), 300);
        }
    });
    
    // Edit maintenance
    async function editMaintenance(id) {
        try {
            const response = await fetch('<?= BASE_URL ?>/api/maintenances.php?id=' + id);
            const data = await response.json();
            
            if (!data.success) {
                showToast(data.message, 'danger');
                return;
            }
            
            const m = data.maintenance;
            
            document.getElementById('formAction').value = 'update';
            document.getElementById('maintenanceId').value = m.id;
            document.getElementById('modalTitle').innerHTML = '<i class="bi bi-pencil me-2"></i>Editar Mantenimiento';
            
            document.getElementById('vehicle_id').value = m.vehicle_id;
            document.getElementById('vehicle_id').disabled = true;
            document.getElementById('type').value = m.type;
            document.getElementById('status').value = m.status;
            document.getElementById('description').value = m.description;
            document.getElementById('details').value = m.details || '';
            document.getElementById('date').value = m.date;
            document.getElementById('mileage').value = m.mileage;
            document.getElementById('cost').value = m.cost || 0;
            document.getElementById('labor_cost').value = m.labor_cost || 0;
            document.getElementById('parts_cost').value = m.parts_cost || 0;
            document.getElementById('provider').value = m.provider || '';
            document.getElementById('invoice_number').value = m.invoice_number || '';
            document.getElementById('scheduled_date').value = m.scheduled_date || '';
            document.getElementById('notes').value = m.notes || '';
            
            calculateTotalCost();
            
            maintenanceModal.show();
        } catch (error) {
            showToast('Error al cargar los datos', 'danger');
            console.error(error);
        }
    }
    
    // Delete maintenance
    function deleteMaintenance(id) {
        document.getElementById('deleteMaintenanceId').value = id;
        deleteModal.show();
    }
    
    // Complete maintenance
    function completeMaintenance(id) {
        document.getElementById('completeMaintenanceId').value = id;
        document.getElementById('final_cost').value = '';
        completeModal.show();
    }
    
    // Format date
    function formatDate(dateStr) {
        if (!dateStr) return 'N/A';
        return new Date(dateStr).toLocaleDateString('es-MX', { 
            day: '2-digit', 
            month: '2-digit', 
            year: 'numeric' 
        });
    }
</script>
HTML;

include __DIR__ . '/views/layout/footer.php';
?>
