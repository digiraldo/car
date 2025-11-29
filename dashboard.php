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

// Calcular estadísticas
$totalVehicles = count($vehicles);
$availableVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'available'));
$rentedVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'rented'));
$maintenanceVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'maintenance'));

// Calcular ingresos totales de rentas completadas
$totalIncome = 0;
$completedRentals = 0;
$activeRentals = count(array_filter($rentals, fn($r) => empty($r['return_date'])));

foreach ($rentals as $rental) {
    if (!empty($rental['return_date']) && isset($rental['total_amount'])) {
        $totalIncome += floatval($rental['total_amount']);
        $completedRentals++;
    }
}

// Calcular gastos de mantenimiento
$totalMaintenanceCost = 0;
foreach ($maintenances as $maintenance) {
    $totalMaintenanceCost += floatval($maintenance['cost'] ?? 0);
}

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

<!-- Statistics Cards -->
<div class="row g-4 mb-4">
    <!-- Total Vehicles -->
    <div class="col-sm-6 col-xl-3">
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
                <div class="mt-3">
                    <a href="<?= BASE_URL ?>/vehicles.php" class="text-primary text-decoration-none small">
                        Ver todos <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Available Vehicles -->
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card success h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Disponibles</p>
                        <h3 class="mb-0 fw-bold"><?= $availableVehicles ?></h3>
                    </div>
                    <div class="stat-icon success">
                        <i class="bi bi-check-circle"></i>
                    </div>
                </div>
                <div class="mt-3 small">
                    <span class="text-success">
                        <i class="bi bi-car-front me-1"></i>
                        <?= $rentedVehicles ?> en renta
                    </span>
                    <span class="text-warning ms-2">
                        <i class="bi bi-tools me-1"></i>
                        <?= $maintenanceVehicles ?> en taller
                    </span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Active Rentals -->
    <div class="col-sm-6 col-xl-3">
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
                <div class="mt-3">
                    <a href="<?= BASE_URL ?>/rentals.php" class="text-info text-decoration-none small">
                        Gestionar rentas <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Total Income -->
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card warning h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-muted mb-1 small">Ingresos Totales</p>
                        <h3 class="mb-0 fw-bold"><?= formatMoney($totalIncome) ?></h3>
                    </div>
                    <div class="stat-icon warning">
                        <i class="bi bi-currency-dollar"></i>
                    </div>
                </div>
                <div class="mt-3 small">
                    <span class="text-muted">
                        <?= $completedRentals ?> rentas completadas
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>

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
                                    <tr>
                                        <td><?= htmlspecialchars($rental['client_name'] ?? 'N/A') ?></td>
                                        <td>
                                            <small class="text-muted">
                                                <?= htmlspecialchars($rental['vehicle_plate'] ?? 'N/A') ?>
                                            </small>
                                        </td>
                                        <td>
                                            <?php if (empty($rental['return_date'])): ?>
                                                <span class="badge bg-primary">En Renta</span>
                                            <?php else: ?>
                                                <span class="badge bg-success">Completada</span>
                                            <?php endif; ?>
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
$extraScripts = <<<HTML
<script>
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
                        {$totalVehicles} - {$availableVehicles} - {$rentedVehicles} - {$maintenanceVehicles}
                    ],
                    backgroundColor: [
                        'rgba(40, 167, 69, 0.8)',
                        'rgba(0, 123, 255, 0.8)',
                        'rgba(255, 193, 7, 0.8)',
                        'rgba(220, 53, 69, 0.8)'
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
                            padding: 20,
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
