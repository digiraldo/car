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

// Añadir información del área a cada vehículo
foreach ($vehicles as &$vehicle) {
    if (!empty($vehicle['area_id'])) {
        $area = $areaManager->getById($vehicle['area_id']);
        $vehicle['area_name'] = $area ? $area['name'] : 'Área desconocida';
        $vehicle['area_color'] = $area ? ($area['color'] ?? '#667eea') : '#667eea';
    } else {
        $vehicle['area_name'] = 'Sin asignar';
        $vehicle['area_color'] = '#6c757d';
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
        <div class="col-6 col-md-3">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h2 mb-0 text-primary"><?= $stats['total'] ?></div>
                    <small class="text-muted">Total</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h2 mb-0 text-success"><?= $stats['available'] ?></div>
                    <small class="text-muted">Disponibles</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h2 mb-0 text-warning"><?= $stats['rented'] ?></div>
                    <small class="text-muted">En Uso</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h2 mb-0 text-danger"><?= $stats['maintenance'] ?></div>
                    <small class="text-muted">Mantenimiento</small>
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
                            <th>Vehículo</th>
                            <th>Placa</th>
                            <th>Tipo</th>
                            <th>Estado</th>
                            <th>Área</th>
                            <th>Kilometraje</th>
                            <th class="text-end">Acciones</th>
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
                                            title="Ver detalles">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <?php if ($canEdit): ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" 
                                            onclick="editVehicle('<?= htmlspecialchars($vehicle['id']) ?>')"
                                            title="Editar">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" 
                                            onclick="deleteVehicle('<?= htmlspecialchars($vehicle['id']) ?>', '<?= htmlspecialchars($vehicle['plate']) ?>')"
                                            title="Eliminar">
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

<script>
// Variables globales
const baseUrl = '<?= BASE_URL ?>';
const csrfToken = '<?= generateCsrfToken() ?>';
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
                    vehicleTable.columns(3).search(status === 'available' ? 'Disponible' : 
                                                   status === 'rented' ? 'En Uso' : 'Mantenimiento').draw();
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
}

/**
 * Editar vehículo existente
 */
function editVehicle(id) {
    currentVehicleId = id;
    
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
                    
                    <div class="mt-3 pt-3 border-top">
                        <small class="text-muted">
                            Creado: ${formatDate(v.created_at)} | 
                            Actualizado: ${formatDate(v.updated_at)}
                        </small>
                    </div>
                `;
                
                // Configurar botón de editar
                const editBtn = document.getElementById('editFromViewBtn');
                if (editBtn) {
                    editBtn.onclick = () => {
                        bootstrap.Modal.getInstance(document.getElementById('viewVehicleModal')).hide();
                        editVehicle(id);
                    };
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
function handleFormSubmit(e) {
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
    
    fetch(`${baseUrl}/api/vehicles.php`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify(data)
    })
    .then(response => response.json())
    .then(result => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = `<i class="bi bi-check-circle me-1"></i><span id="submitBtnText">${isEdit ? 'Actualizar' : 'Guardar'}</span>`;
        
        if (result.success) {
            bootstrap.Modal.getInstance(document.getElementById('vehicleModal')).hide();
            showAlert('success', result.message);
            setTimeout(() => location.reload(), 1500);
        } else {
            showAlert('error', result.message || 'Error al guardar');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        submitBtn.disabled = false;
        submitBtn.innerHTML = `<i class="bi bi-check-circle me-1"></i><span id="submitBtnText">${isEdit ? 'Actualizar' : 'Guardar'}</span>`;
        showAlert('error', 'Error de conexión');
    });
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
</script>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
