<?php
/**
 * CarTracker - Gestión de Vehículos
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación y permiso de visualización
Middleware::requireAuth();

if (!hasPermission('vehicles_view')) {
    setFlashMessage('error', 'No tienes permisos para acceder a esta sección.');
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$vehicleManager = new VehicleManager();
$canEdit = hasPermission('vehicles');

$success = '';
$error = '';

// Procesar acciones POST
if (Middleware::isPost() && $canEdit) {
    Middleware::requireCsrf();
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'create':
            $result = $vehicleManager->create([
                'plate' => $_POST['plate'] ?? '',
                'brand' => $_POST['brand'] ?? '',
                'model' => $_POST['model'] ?? '',
                'year' => $_POST['year'] ?? '',
                'color' => $_POST['color'] ?? '',
                'vin' => $_POST['vin'] ?? '',
                'fuel_type' => $_POST['fuel_type'] ?? 'gasoline',
                'transmission' => $_POST['transmission'] ?? 'manual',
                'mileage' => $_POST['mileage'] ?? 0,
                'rate_per_km' => $_POST['rate_per_km'] ?? 0,
                'status' => $_POST['status'] ?? 'available',
                'description' => $_POST['description'] ?? '',
                'insurance_expiry' => $_POST['insurance_expiry'] ?? null,
                'next_service_mileage' => $_POST['next_service_mileage'] ?? 0
            ]);
            
            if ($result['success']) {
                // Subir fotos si se proporcionaron
                if (!empty($_FILES['photos']['name'][0])) {
                    $uploader = new FileUploader();
                    $uploadResult = $uploader->uploadMultipleImages($_FILES['photos'], 'veh_' . substr($result['vehicle']['id'], 4, 8));
                    
                    foreach ($uploadResult['uploaded'] as $filename) {
                        $vehicleManager->addPhoto($result['vehicle']['id'], $filename);
                    }
                }
                
                setFlashMessage('success', $result['message']);
                header('Location: ' . BASE_URL . '/vehicles.php');
                exit;
            } else {
                $error = $result['message'];
            }
            break;
            
        case 'update':
            $id = $_POST['vehicle_id'] ?? '';
            $result = $vehicleManager->update($id, [
                'brand' => $_POST['brand'] ?? '',
                'model' => $_POST['model'] ?? '',
                'year' => $_POST['year'] ?? '',
                'color' => $_POST['color'] ?? '',
                'vin' => $_POST['vin'] ?? '',
                'fuel_type' => $_POST['fuel_type'] ?? 'gasoline',
                'transmission' => $_POST['transmission'] ?? 'manual',
                'rate_per_km' => $_POST['rate_per_km'] ?? 0,
                'status' => $_POST['status'] ?? 'available',
                'description' => $_POST['description'] ?? '',
                'insurance_expiry' => $_POST['insurance_expiry'] ?? null,
                'next_service_mileage' => $_POST['next_service_mileage'] ?? 0
            ]);
            
            if ($result['success']) {
                // Subir fotos nuevas si se proporcionaron
                if (!empty($_FILES['photos']['name'][0])) {
                    $uploader = new FileUploader();
                    $uploadResult = $uploader->uploadMultipleImages($_FILES['photos'], 'veh_' . substr($id, 4, 8));
                    
                    foreach ($uploadResult['uploaded'] as $filename) {
                        $vehicleManager->addPhoto($id, $filename);
                    }
                }
                
                setFlashMessage('success', $result['message']);
                header('Location: ' . BASE_URL . '/vehicles.php');
                exit;
            } else {
                $error = $result['message'];
            }
            break;
            
        case 'delete':
            $id = $_POST['vehicle_id'] ?? '';
            $result = $vehicleManager->delete($id);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
            } else {
                setFlashMessage('error', $result['message']);
            }
            
            header('Location: ' . BASE_URL . '/vehicles.php');
            exit;
            break;
            
        case 'delete_photo':
            $id = $_POST['vehicle_id'] ?? '';
            $filename = $_POST['filename'] ?? '';
            $result = $vehicleManager->removePhoto($id, $filename);
            
            jsonResponse($result, $result['success'] ? 200 : 400);
            break;
    }
}

// Obtener estadísticas
$stats = $vehicleManager->countByStatus();
$totalVehicles = array_sum($stats);

$pageTitle = 'Gestión de Vehículos';
include __DIR__ . '/views/layout/header.php';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1 class="page-title">Gestión de Vehículos</h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active">Vehículos</li>
            </ol>
        </nav>
    </div>
    <?php if ($canEdit): ?>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#vehicleModal">
        <i class="bi bi-plus-lg me-2"></i>Nuevo Vehículo
    </button>
    <?php endif; ?>
</div>

<!-- Error Alert -->
<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Statistics Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card stat-card primary">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Total</p>
                        <h4 class="mb-0"><?= $totalVehicles ?></h4>
                    </div>
                    <i class="bi bi-truck fs-3 text-primary opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card success">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Disponibles</p>
                        <h4 class="mb-0"><?= $stats['available'] ?? 0 ?></h4>
                    </div>
                    <i class="bi bi-check-circle fs-3 text-success opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card info">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">En Renta</p>
                        <h4 class="mb-0"><?= $stats['rented'] ?? 0 ?></h4>
                    </div>
                    <i class="bi bi-key fs-3 text-info opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card warning">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">En Taller</p>
                        <h4 class="mb-0"><?= $stats['maintenance'] ?? 0 ?></h4>
                    </div>
                    <i class="bi bi-tools fs-3 text-warning opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-4">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small text-muted">Estado</label>
                <select class="form-select" id="filterStatus">
                    <option value="">Todos los estados</option>
                    <?php foreach (VEHICLE_STATES as $key => $state): ?>
                        <option value="<?= $key ?>"><?= $state['name'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted">Combustible</label>
                <select class="form-select" id="filterFuel">
                    <option value="">Todos</option>
                    <?php foreach (FUEL_TYPES as $key => $name): ?>
                        <option value="<?= $key ?>"><?= $name ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small text-muted">Buscar</label>
                <input type="text" class="form-control" id="searchInput" placeholder="Placa, marca, modelo...">
            </div>
            <div class="col-md-2">
                <button type="button" class="btn btn-outline-secondary w-100" id="clearFilters">
                    <i class="bi bi-x-lg me-1"></i>Limpiar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Vehicles Table -->
<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover" id="vehiclesTable">
                <thead>
                    <tr>
                        <th>Placa</th>
                        <th>Vehículo</th>
                        <th>Año</th>
                        <th>Kilometraje</th>
                        <th>Tarifa/Km</th>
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

<!-- Vehicle Modal (Create/Edit) -->
<div class="modal fade" id="vehicleModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <form method="POST" action="" id="vehicleForm" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="vehicle_id" id="vehicleId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">
                        <i class="bi bi-truck me-2"></i>Nuevo Vehículo
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <ul class="nav nav-tabs mb-4" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" data-bs-toggle="tab" href="#tabGeneral">
                                <i class="bi bi-info-circle me-1"></i>General
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-bs-toggle="tab" href="#tabTechnical">
                                <i class="bi bi-gear me-1"></i>Técnico
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-bs-toggle="tab" href="#tabPhotos">
                                <i class="bi bi-images me-1"></i>Fotos
                            </a>
                        </li>
                    </ul>
                    
                    <div class="tab-content">
                        <!-- Tab General -->
                        <div class="tab-pane fade show active" id="tabGeneral">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="plate" class="form-label">Placa <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control text-uppercase" id="plate" name="plate" 
                                           pattern="[A-Za-z0-9\-]{4,10}" maxlength="10" required>
                                    <small class="text-muted">Ej: ABC-1234</small>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="brand" class="form-label">Marca <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="brand" name="brand" 
                                           list="brandList" required>
                                    <datalist id="brandList">
                                        <option value="Toyota">
                                        <option value="Honda">
                                        <option value="Nissan">
                                        <option value="Ford">
                                        <option value="Chevrolet">
                                        <option value="Volkswagen">
                                        <option value="Mazda">
                                        <option value="Kia">
                                        <option value="Hyundai">
                                        <option value="BMW">
                                        <option value="Mercedes-Benz">
                                        <option value="Audi">
                                    </datalist>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="model" class="form-label">Modelo <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="model" name="model" required>
                                </div>
                                
                                <div class="col-md-3">
                                    <label for="year" class="form-label">Año <span class="text-danger">*</span></label>
                                    <input type="number" class="form-control" id="year" name="year" 
                                           min="1900" max="<?= date('Y') + 1 ?>" required>
                                </div>
                                
                                <div class="col-md-3">
                                    <label for="color" class="form-label">Color <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="color" name="color" required>
                                </div>
                                
                                <div class="col-md-3">
                                    <label for="status" class="form-label">Estado</label>
                                    <select class="form-select" id="status" name="status">
                                        <?php foreach (VEHICLE_STATES as $key => $state): ?>
                                            <option value="<?= $key ?>"><?= $state['name'] ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-3">
                                    <label for="rate_per_km" class="form-label">Tarifa por Km</label>
                                    <div class="input-group">
                                        <span class="input-group-text">$</span>
                                        <input type="number" class="form-control" id="rate_per_km" name="rate_per_km" 
                                               step="0.01" min="0" value="0">
                                    </div>
                                </div>
                                
                                <div class="col-12">
                                    <label for="description" class="form-label">Descripción</label>
                                    <textarea class="form-control" id="description" name="description" rows="2"></textarea>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Tab Técnico -->
                        <div class="tab-pane fade" id="tabTechnical">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="vin" class="form-label">Número de Serie (VIN)</label>
                                    <input type="text" class="form-control text-uppercase" id="vin" name="vin" maxlength="17">
                                </div>
                                
                                <div class="col-md-3">
                                    <label for="fuel_type" class="form-label">Combustible</label>
                                    <select class="form-select" id="fuel_type" name="fuel_type">
                                        <?php foreach (FUEL_TYPES as $key => $name): ?>
                                            <option value="<?= $key ?>"><?= $name ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-3">
                                    <label for="transmission" class="form-label">Transmisión</label>
                                    <select class="form-select" id="transmission" name="transmission">
                                        <?php foreach (TRANSMISSION_TYPES as $key => $name): ?>
                                            <option value="<?= $key ?>"><?= $name ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="mileage" class="form-label">Kilometraje Actual</label>
                                    <div class="input-group">
                                        <input type="number" class="form-control" id="mileage" name="mileage" 
                                               min="0" step="1" value="0">
                                        <span class="input-group-text">km</span>
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="next_service_mileage" class="form-label">Próximo Servicio (Km)</label>
                                    <div class="input-group">
                                        <input type="number" class="form-control" id="next_service_mileage" name="next_service_mileage" 
                                               min="0" step="1" value="0">
                                        <span class="input-group-text">km</span>
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="insurance_expiry" class="form-label">Vencimiento Seguro</label>
                                    <input type="date" class="form-control" id="insurance_expiry" name="insurance_expiry">
                                </div>
                            </div>
                        </div>
                        
                        <!-- Tab Fotos -->
                        <div class="tab-pane fade" id="tabPhotos">
                            <div class="mb-3">
                                <label for="photos" class="form-label">Subir Fotos</label>
                                <input type="file" class="form-control" id="photos" name="photos[]" 
                                       accept="image/jpeg,image/png,image/webp" multiple>
                                <small class="text-muted">Máximo 5MB por imagen. Formatos: JPG, PNG, WebP</small>
                            </div>
                            
                            <div id="currentPhotos" class="row g-3">
                                <!-- Fotos actuales se cargan dinámicamente -->
                            </div>
                            
                            <div id="previewPhotos" class="row g-3 mt-2">
                                <!-- Preview de nuevas fotos -->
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

<!-- View Vehicle Modal -->
<div class="modal fade" id="viewVehicleModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-truck me-2"></i>
                    <span id="viewVehicleTitle">Detalles del Vehículo</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="viewVehicleContent">
                <!-- Content loaded dynamically -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <?php if (hasPermission('maintenances_view')): ?>
                <button type="button" class="btn btn-outline-warning" id="viewMaintenanceHistoryBtn">
                    <i class="bi bi-tools me-2"></i>Historial Mant.
                </button>
                <?php endif; ?>
                <?php if ($canEdit): ?>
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
                <input type="hidden" name="vehicle_id" id="deleteVehicleId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title text-danger">
                        <i class="bi bi-exclamation-triangle me-2"></i>Eliminar Vehículo
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <p>¿Estás seguro de que deseas eliminar el vehículo <strong id="deleteVehiclePlate"></strong>?</p>
                    <p class="text-danger mb-0">
                        <i class="bi bi-exclamation-circle me-1"></i>
                        Esta acción eliminará también todas las fotos asociadas y no se puede deshacer.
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

<?php
$canEditJs = $canEdit ? 'true' : 'false';
$extraScripts = <<<HTML
<script>
    const canEdit = {$canEditJs};
    let vehiclesTable;
    let currentVehicleData = null;
    
    const vehicleModal = new bootstrap.Modal(document.getElementById('vehicleModal'));
    const viewVehicleModal = new bootstrap.Modal(document.getElementById('viewVehicleModal'));
    const deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
    
    // Initialize DataTable
    $(document).ready(function() {
        vehiclesTable = $('#vehiclesTable').DataTable({
            processing: true,
            serverSide: false,
            ajax: {
                url: '<?= BASE_URL ?>/api/vehicles.php?action=datatable',
                dataSrc: 'data'
            },
            columns: [
                { 
                    data: 'plate',
                    render: function(data, type, row) {
                        return '<strong class="text-primary">' + data + '</strong>';
                    }
                },
                { 
                    data: null,
                    render: function(data, type, row) {
                        let html = '<div class="d-flex align-items-center">';
                        if (row.photos && row.photos.length > 0) {
                            html += '<img src="<?= UPLOADS_URL ?>/' + row.photos[0] + '" class="rounded me-2" style="width: 40px; height: 40px; object-fit: cover;">';
                        } else {
                            html += '<div class="rounded me-2 bg-light d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;"><i class="bi bi-truck text-muted"></i></div>';
                        }
                        html += '<div><div class="fw-semibold">' + row.brand + ' ' + row.model + '</div>';
                        html += '<small class="text-muted">' + row.color + '</small></div></div>';
                        return html;
                    }
                },
                { data: 'year' },
                { 
                    data: 'mileage',
                    render: function(data) {
                        return data + ' km';
                    }
                },
                { data: 'rate_per_km' },
                { 
                    data: 'status_badge',
                    orderable: true
                },
                {
                    data: null,
                    orderable: false,
                    className: 'text-end',
                    render: function(data, type, row) {
                        let html = '<button class="btn btn-sm btn-outline-secondary me-1" onclick="viewVehicle(\'' + row.id + '\')" title="Ver detalles"><i class="bi bi-eye"></i></button>';
                        if (canEdit) {
                            html += '<button class="btn btn-sm btn-outline-primary me-1" onclick="editVehicle(\'' + row.id + '\')" title="Editar"><i class="bi bi-pencil"></i></button>';
                            if (row.status !== 'rented') {
                                html += '<button class="btn btn-sm btn-outline-danger" onclick="deleteVehicle(\'' + row.id + '\', \'' + row.plate + '\')" title="Eliminar"><i class="bi bi-trash"></i></button>';
                            }
                        }
                        return html;
                    }
                }
            ],
            order: [[0, 'asc']],
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            }
        });
        
        // Custom filters
        $('#filterStatus, #filterFuel').on('change', function() {
            applyFilters();
        });
        
        $('#searchInput').on('keyup', function() {
            vehiclesTable.search(this.value).draw();
        });
        
        $('#clearFilters').on('click', function() {
            $('#filterStatus, #filterFuel').val('');
            $('#searchInput').val('');
            vehiclesTable.search('').draw();
        });
    });
    
    function applyFilters() {
        const status = $('#filterStatus').val();
        const fuel = $('#filterFuel').val();
        
        // Custom column search
        vehiclesTable.column(5).search(status);
        vehiclesTable.draw();
    }
    
    // Reset modal for new vehicle
    document.getElementById('vehicleModal').addEventListener('show.bs.modal', function(e) {
        if (!e.relatedTarget) return;
        
        resetVehicleForm();
    });
    
    function resetVehicleForm() {
        document.getElementById('vehicleForm').reset();
        document.getElementById('formAction').value = 'create';
        document.getElementById('vehicleId').value = '';
        document.getElementById('modalTitle').innerHTML = '<i class="bi bi-truck me-2"></i>Nuevo Vehículo';
        document.getElementById('plate').disabled = false;
        document.getElementById('mileage').disabled = false;
        document.getElementById('currentPhotos').innerHTML = '';
        document.getElementById('previewPhotos').innerHTML = '';
        
        // Reset to first tab
        const firstTab = document.querySelector('#vehicleModal .nav-link');
        const tab = new bootstrap.Tab(firstTab);
        tab.show();
    }
    
    // View vehicle details
    async function viewVehicle(id) {
        try {
            const response = await fetch('<?= BASE_URL ?>/api/vehicles.php?id=' + id);
            const data = await response.json();
            
            if (!data.success) {
                showToast(data.message, 'danger');
                return;
            }
            
            const v = data.vehicle;
            currentVehicleData = v;
            
            const statusInfo = <?= json_encode(VEHICLE_STATES) ?>;
            const fuelTypes = <?= json_encode(FUEL_TYPES) ?>;
            const transTypes = <?= json_encode(TRANSMISSION_TYPES) ?>;
            
            let photosHtml = '';
            if (v.photos && v.photos.length > 0) {
                photosHtml = '<div class="row g-2 mb-3">';
                v.photos.forEach(photo => {
                    photosHtml += '<div class="col-3"><img src="<?= UPLOADS_URL ?>/' + photo + '" class="img-fluid rounded" style="height: 80px; width: 100%; object-fit: cover;"></div>';
                });
                photosHtml += '</div>';
            }
            
            document.getElementById('viewVehicleTitle').textContent = v.plate + ' - ' + v.brand + ' ' + v.model;
            document.getElementById('viewVehicleContent').innerHTML = \`
                \${photosHtml}
                <div class="row g-3">
                    <div class="col-md-6">
                        <table class="table table-sm">
                            <tr><th class="text-muted" width="40%">Placa</th><td><strong>\${v.plate}</strong></td></tr>
                            <tr><th class="text-muted">Marca</th><td>\${v.brand}</td></tr>
                            <tr><th class="text-muted">Modelo</th><td>\${v.model}</td></tr>
                            <tr><th class="text-muted">Año</th><td>\${v.year}</td></tr>
                            <tr><th class="text-muted">Color</th><td>\${v.color}</td></tr>
                            <tr><th class="text-muted">VIN</th><td>\${v.vin || 'N/A'}</td></tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-sm">
                            <tr><th class="text-muted" width="40%">Estado</th><td><span class="badge bg-\${statusInfo[v.status]?.color || 'secondary'}">\${statusInfo[v.status]?.name || v.status}</span></td></tr>
                            <tr><th class="text-muted">Kilometraje</th><td>\${formatNumber(v.mileage || 0)} km</td></tr>
                            <tr><th class="text-muted">Tarifa/Km</th><td>\${formatMoney(v.rate_per_km || 0)}</td></tr>
                            <tr><th class="text-muted">Combustible</th><td>\${fuelTypes[v.fuel_type] || v.fuel_type}</td></tr>
                            <tr><th class="text-muted">Transmisión</th><td>\${transTypes[v.transmission] || v.transmission}</td></tr>
                            <tr><th class="text-muted">Próx. Servicio</th><td>\${formatNumber(v.next_service_mileage || 0)} km</td></tr>
                        </table>
                    </div>
                    \${v.description ? '<div class="col-12"><p class="text-muted mb-0"><strong>Descripción:</strong> ' + v.description + '</p></div>' : ''}
                </div>
            \`;
            
            viewVehicleModal.show();
        } catch (error) {
            showToast('Error al cargar los datos', 'danger');
            console.error(error);
        }
    }
    
    // Edit from view modal
    document.getElementById('viewEditBtn')?.addEventListener('click', function() {
        if (currentVehicleData) {
            viewVehicleModal.hide();
            setTimeout(() => editVehicle(currentVehicleData.id), 300);
        }
    });
    
    // View maintenance history from view modal
    document.getElementById('viewMaintenanceHistoryBtn')?.addEventListener('click', function() {
        if (currentVehicleData) {
            window.location.href = '<?= BASE_URL ?>/maintenances.php?vehicle_id=' + currentVehicleData.id;
        }
    });
    
    // Edit vehicle
    async function editVehicle(id) {
        try {
            const response = await fetch('<?= BASE_URL ?>/api/vehicles.php?id=' + id);
            const data = await response.json();
            
            if (!data.success) {
                showToast(data.message, 'danger');
                return;
            }
            
            const v = data.vehicle;
            
            document.getElementById('formAction').value = 'update';
            document.getElementById('vehicleId').value = v.id;
            document.getElementById('modalTitle').innerHTML = '<i class="bi bi-pencil me-2"></i>Editar Vehículo';
            
            document.getElementById('plate').value = v.plate;
            document.getElementById('plate').disabled = true;
            document.getElementById('brand').value = v.brand;
            document.getElementById('model').value = v.model;
            document.getElementById('year').value = v.year;
            document.getElementById('color').value = v.color;
            document.getElementById('status').value = v.status;
            document.getElementById('rate_per_km').value = v.rate_per_km || 0;
            document.getElementById('description').value = v.description || '';
            
            document.getElementById('vin').value = v.vin || '';
            document.getElementById('fuel_type').value = v.fuel_type || 'gasoline';
            document.getElementById('transmission').value = v.transmission || 'manual';
            document.getElementById('mileage').value = v.mileage || 0;
            document.getElementById('mileage').disabled = true; // Mileage updated via rentals/maintenance
            document.getElementById('next_service_mileage').value = v.next_service_mileage || 0;
            document.getElementById('insurance_expiry').value = v.insurance_expiry || '';
            
            // Load current photos
            let photosHtml = '';
            if (v.photos && v.photos.length > 0) {
                v.photos.forEach(photo => {
                    photosHtml += \`
                        <div class="col-4 col-md-3 position-relative" id="photo-\${photo}">
                            <img src="<?= UPLOADS_URL ?>/\${photo}" class="img-fluid rounded" style="height: 100px; width: 100%; object-fit: cover;">
                            <button type="button" class="btn btn-danger btn-sm position-absolute top-0 end-0 m-1" onclick="removePhoto('\${v.id}', '\${photo}')">
                                <i class="bi bi-x"></i>
                            </button>
                        </div>
                    \`;
                });
            }
            document.getElementById('currentPhotos').innerHTML = photosHtml;
            
            vehicleModal.show();
        } catch (error) {
            showToast('Error al cargar los datos', 'danger');
            console.error(error);
        }
    }
    
    // Remove photo
    async function removePhoto(vehicleId, filename) {
        if (!confirm('¿Eliminar esta foto?')) return;
        
        try {
            const formData = new FormData();
            formData.append('vehicle_id', vehicleId);
            formData.append('filename', filename);
            
            const response = await fetch('<?= BASE_URL ?>/api/vehicles.php?action=delete-photo', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken
                },
                body: formData
            });
            
            const data = await response.json();
            
            if (data.success) {
                document.getElementById('photo-' + filename)?.remove();
                showToast('Foto eliminada', 'success');
            } else {
                showToast(data.message, 'danger');
            }
        } catch (error) {
            showToast('Error al eliminar la foto', 'danger');
            console.error(error);
        }
    }
    
    // Delete vehicle
    function deleteVehicle(id, plate) {
        document.getElementById('deleteVehicleId').value = id;
        document.getElementById('deleteVehiclePlate').textContent = plate;
        deleteModal.show();
    }
    
    // Photo preview
    document.getElementById('photos').addEventListener('change', function(e) {
        const previewContainer = document.getElementById('previewPhotos');
        previewContainer.innerHTML = '';
        
        Array.from(e.target.files).forEach(file => {
            const reader = new FileReader();
            reader.onload = function(event) {
                const div = document.createElement('div');
                div.className = 'col-4 col-md-3';
                div.innerHTML = '<img src="' + event.target.result + '" class="img-fluid rounded" style="height: 100px; width: 100%; object-fit: cover;">';
                previewContainer.appendChild(div);
            };
            reader.readAsDataURL(file);
        });
    });
</script>
HTML;

include __DIR__ . '/views/layout/footer.php';
?>
