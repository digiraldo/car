<?php
/**
 * dashboard.php - Panel principal
 * 
 * Muestra estadísticas y resumen de la información
 * del área seleccionada o de todo el sistema (para Owner).
 * 
 * Utiliza el sistema RBAC (Middleware) para verificar permisos
 * y filtrar datos por área.
 */
require_once __DIR__ . '/config.php';

// Verificar autenticación usando Middleware
Middleware::requireAuth();

// Obtener contexto del usuario
$userRole = Middleware::getUserRole();
$userId = Middleware::getUserId();
$isOwner = Middleware::isOwner();
$selectedAreaId = $_SESSION['selected_area_id'] ?? null;
$selectedVehicleId = $_SESSION['selected_vehicle_id'] ?? null;

// Verificar selección de área (Owner puede ver todo sin área seleccionada)
Middleware::requireAreaSelection();

// Obtener área seleccionada si existe
$selectedArea = Middleware::getSelectedArea();
$selectedAreaName = $selectedArea ? $selectedArea['name'] : 'Todas las áreas';
$areaColor = $selectedArea ? $selectedArea['color'] : '#667eea';

// Obtener datos filtrados según el área
$jsonHandler = new JsonHandler();
$areaManager = new AreaManager();

// Obtener IDs de vehículos accesibles
if ($selectedAreaId) {
    $accessibleVehicleIds = $areaManager->getVehicleIds($selectedAreaId);
} else {
    $accessibleVehicleIds = Middleware::getUserVehicleIds();
}

// Obtener todos los datos y filtrar
$allVehicles = $jsonHandler->read('vehicles') ?? [];
$allRentals = $jsonHandler->read('rentals') ?? [];
$allMaintenances = $jsonHandler->read('maintenances') ?? [];

// Filtrar vehículos por área
$vehicles = array_filter($allVehicles, function($v) use ($accessibleVehicleIds) {
    return in_array($v['id'] ?? '', $accessibleVehicleIds);
});
$vehicles = array_values($vehicles);

// Si hay vehículo seleccionado, filtrar aún más
$selectedVehicle = null;
if ($selectedVehicleId) {
    // Verificar que el vehículo pertenece a los accesibles
    foreach ($vehicles as $v) {
        if ($v['id'] === $selectedVehicleId) {
            $selectedVehicle = $v;
            break;
        }
    }
    
    if ($selectedVehicle) {
        // Filtrar solo a ese vehículo
        $vehicles = [$selectedVehicle];
        $accessibleVehicleIds = [$selectedVehicleId];
    }
}

// Filtrar rentas por vehículos accesibles
$rentals = array_filter($allRentals, function($r) use ($accessibleVehicleIds) {
    return in_array($r['vehicle_id'] ?? '', $accessibleVehicleIds);
});
$rentals = array_values($rentals);

// Filtrar mantenimientos por vehículos accesibles
$maintenances = array_filter($allMaintenances, function($m) use ($accessibleVehicleIds) {
    return in_array($m['vehicle_id'] ?? '', $accessibleVehicleIds);
});
$maintenances = array_values($maintenances);

// Obtener áreas accesibles del usuario
$userAreas = Middleware::getUserAreas();

// Estadísticas básicas (por ahora sin filtrar por área)
$totalVehicles = count($vehicles);
$availableVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'available'));
$rentedVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'rented'));
$maintenanceVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'maintenance'));
$unavailableVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'unavailable'));

$activeRentals = count(array_filter($rentals, fn($r) => !isset($r['return_date']) || empty($r['return_date'])));
$pendingMaintenances = count(array_filter($maintenances, fn($m) => ($m['status'] ?? '') === 'pending'));

// Obtener vehículos ocupados con detalles de rentas activas
$occupiedVehiclesData = [];
$activeRentalsMap = [];
foreach ($rentals as $rental) {
    if (empty($rental['return_date'])) {
        $activeRentalsMap[$rental['vehicle_id']] = $rental;
    }
}

foreach ($vehicles as $vehicle) {
    $status = $vehicle['status'] ?? 'available';
    if (in_array($status, ['rented', 'maintenance', 'unavailable'])) {
        $vehicleData = $vehicle;
        $vehicleData['active_rental'] = $activeRentalsMap[$vehicle['id']] ?? null;
        $occupiedVehiclesData[] = $vehicleData;
    }
}

$pageTitle = 'Dashboard';

// Incluir header
include ROOT_PATH . '/views/layout/header.php';
?>

<div class="container-fluid py-4">
    <!-- Título y selector de área -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">
                <i class="bi bi-speedometer2 me-2"></i>Dashboard
            </h1>
            <p class="text-muted mb-0">
                <?php if ($selectedVehicle): ?>
                    Vehículo: <strong><?= htmlspecialchars($selectedVehicle['plate'] ?? 'Sin placa') ?></strong>
                    <span class="text-muted">
                        (<?= htmlspecialchars(($selectedVehicle['brand'] ?? '') . ' ' . ($selectedVehicle['model'] ?? '')) ?>)
                    </span>
                    <a href="<?= BASE_URL ?>/api/session.php?action=clear_vehicle" 
                       class="btn btn-sm btn-outline-secondary ms-2"
                       onclick="event.preventDefault(); clearVehicleSelection(); return false;">
                        <i class="bi bi-x-circle me-1"></i>Limpiar filtro
                    </a>
                <?php elseif ($selectedAreaId): ?>
                    Área: <strong><?= htmlspecialchars($selectedAreaName) ?></strong>
                <?php else: ?>
                    Mostrando todas las áreas
                <?php endif; ?>
            </p>
        </div>
        
        <?php if ($isOwner || count($userAreas) > 1): ?>
        <a href="<?= BASE_URL ?>/select-area.php" class="btn btn-outline-primary">
            <i class="bi bi-building me-2"></i>Cambiar Área
        </a>
        <?php endif; ?>
    </div>
    
    <!-- Tarjetas de estadísticas de vehículos (5 columnas) -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">Total</p>
                        <h2 class="stat-value mb-0"><?= $totalVehicles ?></h2>
                    </div>
                    <i class="bi bi-car-front stat-icon"></i>
                </div>
            </div>
        </div>
        
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #28a745, #20c997);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">Disponibles</p>
                        <h2 class="stat-value mb-0"><?= $availableVehicles ?></h2>
                    </div>
                    <i class="bi bi-check-circle stat-icon"></i>
                </div>
            </div>
        </div>
        
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #ffc107, #fd7e14);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">En Uso</p>
                        <h2 class="stat-value mb-0"><?= $rentedVehicles ?></h2>
                    </div>
                    <i class="bi bi-key stat-icon"></i>
                </div>
            </div>
        </div>
        
        <div class="col-6 col-md-6 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #17a2b8, #138496);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">Mantenimiento</p>
                        <h2 class="stat-value mb-0"><?= $maintenanceVehicles ?></h2>
                    </div>
                    <i class="bi bi-tools stat-icon"></i>
                </div>
            </div>
        </div>
        
        <div class="col-6 col-md-6 col-xl">
            <div class="stat-card h-100" style="background: linear-gradient(135deg, #6c757d, #495057);">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="stat-label mb-1">No Disponibles</p>
                        <h2 class="stat-value mb-0"><?= $unavailableVehicles ?></h2>
                    </div>
                    <i class="bi bi-x-circle stat-icon"></i>
                </div>
            </div>
        </div>
    </div>
    
    <!-- ========== ALERTA DE VEHÍCULOS OCUPADOS ========== -->
    <?php if (!empty($occupiedVehiclesData)): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-warning">
                <div class="card-header bg-warning bg-opacity-25 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 text-warning-emphasis">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        Vehículos Ocupados (<?= count($occupiedVehiclesData) ?>)
                    </h5>
                    <span class="badge bg-warning text-dark fs-6">
                        <i class="bi bi-car-front me-1"></i>
                        <?= count($occupiedVehiclesData) ?> de <?= $totalVehicles ?>
                    </span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Vehículo</th>
                                    <th>Estado</th>
                                    <th>Tipo</th>
                                    <th>Responsable/Cliente</th>
                                    <th>Salida</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $statusLabels = [
                                    'rented' => ['label' => 'En Uso', 'bg' => 'warning', 'icon' => 'key'],
                                    'maintenance' => ['label' => 'Mantenimiento', 'bg' => 'info', 'icon' => 'tools'],
                                    'unavailable' => ['label' => 'No Disponible', 'bg' => 'secondary', 'icon' => 'x-circle']
                                ];
                                $tripLabels = ['rental' => 'Renta', 'errand' => 'Diligencia', 'other' => 'Otro'];
                                
                                foreach ($occupiedVehiclesData as $vehicle): 
                                    $status = $vehicle['status'] ?? 'unavailable';
                                    $statusInfo = $statusLabels[$status] ?? ['label' => 'Ocupado', 'bg' => 'secondary', 'icon' => 'dash-circle'];
                                    $rental = $vehicle['active_rental'];
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="vehicle-icon me-3 rounded-circle d-flex align-items-center justify-content-center"
                                                 style="width: 45px; height: 45px; background: var(--bs-<?= $statusInfo['bg'] ?>); color: <?= $status === 'rented' ? '#000' : '#fff' ?>;">
                                                <i class="bi bi-<?= $statusInfo['icon'] ?> fs-5"></i>
                                            </div>
                                            <div>
                                                <strong class="d-block"><?= htmlspecialchars($vehicle['plate'] ?? 'Sin placa') ?></strong>
                                                <small class="text-muted"><?= htmlspecialchars(($vehicle['brand'] ?? '') . ' ' . ($vehicle['model'] ?? '')) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?= $statusInfo['bg'] ?> <?= $status === 'rented' ? 'text-dark' : '' ?>">
                                            <i class="bi bi-<?= $statusInfo['icon'] ?> me-1"></i>
                                            <?= $statusInfo['label'] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($rental && !empty($rental['trip_type'])): ?>
                                        <span class="badge bg-outline-primary border border-primary text-primary">
                                            <?= $tripLabels[$rental['trip_type']] ?? ucfirst($rental['trip_type']) ?>
                                        </span>
                                        <?php if (!empty($rental['destination'])): ?>
                                        <br><small class="text-muted"><?= htmlspecialchars($rental['destination']) ?></small>
                                        <?php endif; ?>
                                        <?php else: ?>
                                        <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($rental): ?>
                                        <div>
                                            <i class="bi bi-person me-1 text-muted"></i>
                                            <strong><?= htmlspecialchars($rental['assigned_to'] ?? 'Sin asignar') ?></strong>
                                        </div>
                                        <?php if (!empty($rental['phone']) || !empty($rental['client']['phone'] ?? '')): ?>
                                        <small class="text-muted">
                                            <i class="bi bi-telephone me-1"></i>
                                            <?= htmlspecialchars($rental['phone'] ?? $rental['client']['phone'] ?? '') ?>
                                        </small>
                                        <?php endif; ?>
                                        <?php else: ?>
                                        <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($rental && !empty($rental['departure_datetime'])): ?>
                                        <div>
                                            <i class="bi bi-calendar me-1 text-muted"></i>
                                            <?= date('d/m/Y', strtotime($rental['departure_datetime'])) ?>
                                        </div>
                                        <small class="text-muted">
                                            <i class="bi bi-clock me-1"></i>
                                            <?= date('H:i', strtotime($rental['departure_datetime'])) ?>
                                            <span class="ms-1 text-info">
                                                (<?php 
                                                $diff = (new DateTime())->diff(new DateTime($rental['departure_datetime']));
                                                if ($diff->days > 0) echo $diff->days . 'd ';
                                                echo $diff->h . 'h';
                                                ?>)
                                            </span>
                                        </small>
                                        <?php else: ?>
                                        <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm">
                                            <a href="<?= BASE_URL ?>/vehicles.php?id=<?= htmlspecialchars($vehicle['id']) ?>" 
                                               class="btn btn-outline-primary" title="Ver vehículo">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <?php if ($rental): ?>
                                            <a href="<?= BASE_URL ?>/rentals.php?id=<?= htmlspecialchars($rental['id']) ?>" 
                                               class="btn btn-outline-success" title="Ver salida">
                                                <i class="bi bi-box-arrow-right"></i>
                                            </a>
                                            <?php endif; ?>
                                            <?php if ($status === 'rented' && $rental): ?>
                                            <a href="<?= BASE_URL ?>/driver-checkout.php?qr=<?= htmlspecialchars($vehicle['qr_code'] ?? $vehicle['id']) ?>" 
                                               class="btn btn-outline-warning" title="Registrar retorno" target="_blank">
                                                <i class="bi bi-box-arrow-in-left"></i>
                                            </a>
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
    </div>
    <?php endif; ?>
    
    <!-- Segunda fila de estadísticas -->
    <div class="row g-4 mb-4">
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">
                        <i class="bi bi-activity me-2 text-primary"></i>Actividad Reciente
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($rentals) && empty($maintenances)): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-inbox fs-1 d-block mb-3"></i>
                        <p>No hay actividad reciente</p>
                    </div>
                    <?php else: ?>
                    <div class="list-group list-group-flush">
                        <div class="list-group-item d-flex align-items-center">
                            <span class="badge bg-warning me-3"><?= $activeRentals ?></span>
                            <span>Salidas activas</span>
                        </div>
                        <div class="list-group-item d-flex align-items-center">
                            <span class="badge bg-danger me-3"><?= $pendingMaintenances ?></span>
                            <span>Mantenimientos pendientes</span>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">
                        <i class="bi bi-pie-chart me-2 text-primary"></i>Estado de Flota
                    </h5>
                </div>
                <div class="card-body">
                    <?php if ($totalVehicles > 0): ?>
                    <canvas id="fleetChart" height="200"></canvas>
                    <?php else: ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-car-front fs-1 d-block mb-3"></i>
                        <p>No hay vehículos registrados</p>
                        <?php if ($isOwner || Middleware::can('create_vehicles', $selectedAreaId)): ?>
                        <a href="<?= BASE_URL ?>/vehicles.php" class="btn btn-primary btn-sm">
                            <i class="bi bi-plus-circle me-1"></i>Agregar Vehículo
                        </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Accesos rápidos -->
    <div class="row g-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="bi bi-lightning me-2 text-warning"></i>Accesos Rápidos
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-6 col-md-3">
                            <a href="<?= BASE_URL ?>/vehicles.php" class="btn btn-outline-primary w-100 py-3">
                                <i class="bi bi-car-front d-block fs-4 mb-2"></i>
                                Vehículos
                            </a>
                        </div>
                        <div class="col-6 col-md-3">
                            <a href="<?= BASE_URL ?>/rentals.php" class="btn btn-outline-success w-100 py-3">
                                <i class="bi bi-key d-block fs-4 mb-2"></i>
                                Salidas
                            </a>
                        </div>
                        <div class="col-6 col-md-3">
                            <a href="<?= BASE_URL ?>/maintenances.php" class="btn btn-outline-warning w-100 py-3">
                                <i class="bi bi-tools d-block fs-4 mb-2"></i>
                                Mantenimiento
                            </a>
                        </div>
                        <div class="col-6 col-md-3">
                            <a href="<?= BASE_URL ?>/reports.php" class="btn btn-outline-info w-100 py-3">
                                <i class="bi bi-graph-up d-block fs-4 mb-2"></i>
                                Reportes
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($totalVehicles > 0): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Gráfica de estado de flota
    const ctx = document.getElementById('fleetChart').getContext('2d');
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: ['Disponibles', 'En Uso', 'Mantenimiento', 'No Disponibles'],
            datasets: [{
                data: [<?= $availableVehicles ?>, <?= $rentedVehicles ?>, <?= $maintenanceVehicles ?>, <?= $unavailableVehicles ?>],
                backgroundColor: ['#28a745', '#ffc107', '#17a2b8', '#6c757d'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom'
                }
            }
        }
    });
});
</script>
<?php endif; ?>

<script>
/**
 * Limpiar la selección de vehículo
 */
function clearVehicleSelection() {
    fetch('<?= BASE_URL ?>/api/session.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({
            action: 'set_vehicle',
            vehicle_id: ''
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            window.location.reload();
        } else {
            alert(data.message || 'Error al limpiar la selección');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error de conexión');
    });
}
</script>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
