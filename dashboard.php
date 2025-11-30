<?php
/**
 * CarTracker - Dashboard Principal
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación
Middleware::requireAuth();

// Cargar datos para las estadísticas
$jsonHandler = new JsonHandler();

$vehicles = $jsonHandler->read('vehicles');
$rentals = $jsonHandler->read('rentals');
$maintenances = $jsonHandler->read('maintenances');

// Calcular estadísticas de vehículos
$totalVehicles = count($vehicles);
$availableVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'available'));
$rentedVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'rented'));
$maintenanceVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'maintenance'));
$unavailableVehicles = $totalVehicles - $availableVehicles - $rentedVehicles - $maintenanceVehicles;

// Calcular estadísticas de rentas
$totalIncome = 0;
$completedRentals = 0;
$activeRentals = 0;
$pendingRentals = 0;
$totalKmRented = 0;

// Ingresos del mes actual
$currentMonth = date('Y-m');
$monthlyIncome = 0;
$monthlyRentals = 0;

foreach ($rentals as $rental) {
    $status = $rental['status'] ?? '';
    
    if ($status === 'completed') {
        $totalIncome += floatval($rental['total_amount'] ?? 0);
        $totalKmRented += intval($rental['km_traveled'] ?? 0);
        $completedRentals++;
        
        // Ingresos del mes
        $rentalMonth = substr($rental['checkin_date'] ?? '', 0, 7);
        if ($rentalMonth === $currentMonth) {
            $monthlyIncome += floatval($rental['total_amount'] ?? 0);
            $monthlyRentals++;
        }
    } elseif ($status === 'active') {
        $activeRentals++;
    } elseif ($status === 'pending') {
        $pendingRentals++;
    }
}

// Calcular gastos de mantenimiento
$totalMaintenanceCost = 0;
$monthlyMaintenanceCost = 0;
$pendingMaintenances = 0;

foreach ($maintenances as $maintenance) {
    $status = $maintenance['status'] ?? 'completed';
    $cost = floatval($maintenance['total_cost'] ?? $maintenance['cost'] ?? 0);
    
    if ($status === 'completed') {
        $totalMaintenanceCost += $cost;
        
        // Gastos del mes
        $maintenanceMonth = substr($maintenance['date'] ?? '', 0, 7);
        if ($maintenanceMonth === $currentMonth) {
            $monthlyMaintenanceCost += $cost;
        }
    } elseif (in_array($status, ['pending', 'in_progress'])) {
        $pendingMaintenances++;
    }
}

// Balance
$totalBalance = $totalIncome - $totalMaintenanceCost;
$monthlyBalance = $monthlyIncome - $monthlyMaintenanceCost;

// Título de la página
$pageTitle = 'Dashboard';

// Incluir header
include __DIR__ . '/views/layout/header.php';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1 class="page-title">Dashboard</h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item active">Inicio</li>
            </ol>
        </nav>
    </div>
    <div>
        <span class="text-muted">
            <i class="bi bi-calendar3 me-1"></i>
            <?= date('d/m/Y H:i') ?>
        </span>
    </div>
</div>

<!-- Statistics Cards Row 1 -->
<div class="row g-3 mb-4">
    <!-- Total Vehicles -->
    <div class="col-6 col-xl-3">
        <div class="card stat-card primary h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Total Vehículos</p>
                        <h3 class="mb-0 fw-bold"><?= $totalVehicles ?></h3>
                    </div>
                    <div class="stat-icon primary">
                        <i class="bi bi-truck"></i>
                    </div>
                </div>
                <div class="mt-2 small">
                    <span class="text-success"><i class="bi bi-check-circle me-1"></i><?= $availableVehicles ?> disponibles</span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Active Rentals -->
    <div class="col-6 col-xl-3">
        <div class="card stat-card info h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Rentas Activas</p>
                        <h3 class="mb-0 fw-bold"><?= $activeRentals ?></h3>
                    </div>
                    <div class="stat-icon info">
                        <i class="bi bi-key"></i>
                    </div>
                </div>
                <div class="mt-2 small">
                    <span class="text-warning"><i class="bi bi-clock me-1"></i><?= $pendingRentals ?> pendientes</span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Monthly Income -->
    <div class="col-6 col-xl-3">
        <div class="card stat-card success h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Ingresos del Mes</p>
                        <h3 class="mb-0 fw-bold text-success"><?= formatMoney($monthlyIncome) ?></h3>
                    </div>
                    <div class="stat-icon success">
                        <i class="bi bi-arrow-up-circle"></i>
                    </div>
                </div>
                <div class="mt-2 small">
                    <span class="text-muted"><?= $monthlyRentals ?> rentas completadas</span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Monthly Balance -->
    <div class="col-6 col-xl-3">
        <div class="card stat-card <?= $monthlyBalance >= 0 ? 'warning' : 'danger' ?> h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Balance del Mes</p>
                        <h3 class="mb-0 fw-bold <?= $monthlyBalance >= 0 ? 'text-success' : 'text-danger' ?>"><?= formatMoney($monthlyBalance) ?></h3>
                    </div>
                    <div class="stat-icon <?= $monthlyBalance >= 0 ? 'warning' : 'danger' ?>">
                        <i class="bi bi-<?= $monthlyBalance >= 0 ? 'graph-up-arrow' : 'graph-down-arrow' ?>"></i>
                    </div>
                </div>
                <div class="mt-2 small">
                    <span class="text-danger"><i class="bi bi-arrow-down me-1"></i><?= formatMoney($monthlyMaintenanceCost) ?> gastos</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Alerts Row -->
<?php if ($pendingMaintenances > 0 || $activeRentals > 0): ?>
<div class="row g-3 mb-4">
    <?php if ($pendingMaintenances > 0): ?>
    <div class="col-md-6">
        <div class="alert alert-warning mb-0 d-flex align-items-center">
            <i class="bi bi-exclamation-triangle-fill me-3 fs-4"></i>
            <div>
                <strong><?= $pendingMaintenances ?> mantenimiento(s) pendiente(s)</strong>
                <br><small>Hay vehículos que requieren atención</small>
            </div>
            <a href="<?= BASE_URL ?>/maintenances.php?status=pending" class="btn btn-warning btn-sm ms-auto">Ver</a>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($activeRentals > 0): ?>
    <div class="col-md-6">
        <div class="alert alert-info mb-0 d-flex align-items-center">
            <i class="bi bi-info-circle-fill me-3 fs-4"></i>
            <div>
                <strong><?= $activeRentals ?> renta(s) activa(s)</strong>
                <br><small>Vehículos actualmente en renta</small>
            </div>
            <a href="<?= BASE_URL ?>/rentals.php?status=active" class="btn btn-info btn-sm ms-auto">Ver</a>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Charts Row -->
<div class="row g-4 mb-4">
    <!-- Vehicle Status Chart -->
    <div class="col-md-6 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-pie-chart me-2 text-primary"></i>
                    Estado de Vehículos
                </h5>
            </div>
            <div class="card-body">
                <?php if ($totalVehicles > 0): ?>
                    <canvas id="vehicleStatusChart" height="250"></canvas>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-truck display-4"></i>
                        <p class="mt-3">No hay vehículos registrados</p>
                        <a href="<?= BASE_URL ?>/vehicles.php?action=new" class="btn btn-primary btn-sm">
                            <i class="bi bi-plus-lg me-1"></i>Agregar vehículo
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Financial Summary -->
    <div class="col-md-6 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-cash-stack me-2 text-success"></i>
                    Resumen Financiero
                </h5>
            </div>
            <div class="card-body">
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-muted">Ingresos por Rentas</span>
                        <span class="fw-semibold text-success"><?= formatMoney($totalIncome) ?></span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-muted">Gastos Mantenimiento</span>
                        <span class="fw-semibold text-danger"><?= formatMoney($totalMaintenanceCost) ?></span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between px-0 border-top-2">
                        <span class="fw-semibold">Balance</span>
                        <span class="fw-bold <?= ($totalIncome - $totalMaintenanceCost) >= 0 ? 'text-success' : 'text-danger' ?>">
                            <?= formatMoney($totalIncome - $totalMaintenanceCost) ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Quick Actions -->
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-transparent border-0">
                <h5 class="card-title mb-0">
                    <i class="bi bi-lightning me-2 text-warning"></i>
                    Acciones Rápidas
                </h5>
            </div>
            <div class="card-body">
                <div class="d-grid gap-2">
                    <?php if (hasPermission('vehicles')): ?>
                    <a href="<?= BASE_URL ?>/vehicles.php?action=new" class="btn btn-outline-primary">
                        <i class="bi bi-plus-lg me-2"></i>Nuevo Vehículo
                    </a>
                    <?php endif; ?>
                    
                    <?php if (hasPermission('rentals_checkout')): ?>
                    <a href="<?= BASE_URL ?>/rentals.php?action=checkout" class="btn btn-outline-success">
                        <i class="bi bi-box-arrow-right me-2"></i>Nueva Renta (Salida)
                    </a>
                    <?php endif; ?>
                    
                    <?php if (hasPermission('rentals_checkin')): ?>
                    <a href="<?= BASE_URL ?>/rentals.php?action=checkin" class="btn btn-outline-info">
                        <i class="bi bi-box-arrow-in-left me-2"></i>Retorno de Renta
                    </a>
                    <?php endif; ?>
                    
                    <?php if (hasPermission('maintenances')): ?>
                    <a href="<?= BASE_URL ?>/maintenances.php?action=new" class="btn btn-outline-warning">
                        <i class="bi bi-tools me-2"></i>Registrar Mantenimiento
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Recent Activity -->
<div class="row g-4">
    <!-- Recent Rentals -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">
                    <i class="bi bi-clock-history me-2 text-info"></i>
                    Rentas Recientes
                </h5>
                <a href="<?= BASE_URL ?>/rentals.php" class="btn btn-sm btn-outline-secondary">
                    Ver todas
                </a>
            </div>
            <div class="card-body p-0">
                <?php
                // Obtener las 5 rentas más recientes
                $recentRentals = array_slice(array_reverse($rentals), 0, 5);
                ?>
                
                <?php if (empty($recentRentals)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="bi bi-inbox display-6"></i>
                        <p class="mt-2 mb-0">No hay rentas registradas</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Cliente</th>
                                    <th>Vehículo</th>
                                    <th>Estado</th>
                                    <th>Fecha</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentRentals as $rental): ?>
                                    <?php
                                    $status = $rental['status'] ?? 'pending';
                                    $statusInfo = RentalManager::STATUSES[$status] ?? ['name' => 'N/A', 'color' => 'secondary'];
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($rental['client_name'] ?? 'N/A') ?></td>
                                        <td>
                                            <small class="text-muted">
                                                <?= htmlspecialchars($rental['vehicle_plate'] ?? $rental['vehicle_id'] ?? 'N/A') ?>
                                            </small>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?= $statusInfo['color'] ?>">
                                                <?= $statusInfo['name'] ?>
                                            </span>
                                        </td>
                                        <td>
                                            <small><?= date('d/m/Y', strtotime($rental['checkout_date'] ?? 'now')) ?></small>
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
    
    <!-- Recent Maintenances -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">
                    <i class="bi bi-wrench me-2 text-warning"></i>
                    Mantenimientos Recientes
                </h5>
                <a href="<?= BASE_URL ?>/maintenances.php" class="btn btn-sm btn-outline-secondary">
                    Ver todos
                </a>
            </div>
            <div class="card-body p-0">
                <?php
                // Obtener los 5 mantenimientos más recientes
                $recentMaintenances = array_slice(array_reverse($maintenances), 0, 5);
                ?>
                
                <?php if (empty($recentMaintenances)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="bi bi-inbox display-6"></i>
                        <p class="mt-2 mb-0">No hay mantenimientos registrados</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Vehículo</th>
                                    <th>Tipo</th>
                                    <th>Costo</th>
                                    <th>Fecha</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentMaintenances as $maintenance): ?>
                                    <tr>
                                        <td>
                                            <small class="text-muted">
                                                <?= htmlspecialchars($maintenance['vehicle_plate'] ?? 'N/A') ?>
                                            </small>
                                        </td>
                                        <td>
                                            <?php
                                            $type = $maintenance['type'] ?? 'preventive';
                                            $typeInfo = MAINTENANCE_TYPES[$type] ?? ['name' => 'N/A', 'color' => 'secondary'];
                                            ?>
                                            <span class="badge bg-<?= $typeInfo['color'] ?>">
                                                <?= $typeInfo['name'] ?>
                                            </span>
                                        </td>
                                        <td><?= formatMoney($maintenance['cost'] ?? 0) ?></td>
                                        <td>
                                            <small><?= date('d/m/Y', strtotime($maintenance['date'] ?? 'now')) ?></small>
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
</div>

<?php
// Scripts adicionales para los gráficos
$baseUrl = BASE_URL;
$extraScripts = <<<HTML
<script>
    const baseUrl = '{$baseUrl}';
    
    // Vehicle Status Chart
    const vehicleStatusCtx = document.getElementById('vehicleStatusChart');
    
    if (vehicleStatusCtx) {
        new Chart(vehicleStatusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Disponibles', 'En Renta', 'En Taller', 'No Disponibles'],
                datasets: [{
                    data: [
                        {$availableVehicles},
                        {$rentedVehicles},
                        {$maintenanceVehicles},
                        {$unavailableVehicles}
                    ],
                    backgroundColor: [
                        'rgba(40, 167, 69, 0.8)',
                        'rgba(0, 123, 255, 0.8)',
                        'rgba(255, 193, 7, 0.8)',
                        'rgba(108, 117, 125, 0.8)'
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 15,
                            usePointStyle: true
                        }
                    }
                },
                cutout: '60%'
            }
        });
    }
</script>
HTML;

include __DIR__ . '/views/layout/footer.php';
?>
