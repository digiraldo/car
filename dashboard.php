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
$tripConfigManager = new TripConfigManager();

// Obtener gastos del vehículo para el modal de check-in
$vehicleExpenses = $tripConfigManager->getVehicleExpenses();

// Niveles de combustible y condiciones
$fuelLevels = RentalManager::getFuelLevels();
$vehicleConditions = RentalManager::getVehicleConditions();

// Obtener IDs de vehículos accesibles
if ($selectedAreaId) {
    $accessibleVehicleIds = $areaManager->getVehicleIds($selectedAreaId);
} else {
    $accessibleVehicleIds = Middleware::getUserVehicleIds();
}

// Obtener todos los datos y filtrar
$allVehicles = $jsonHandler->read('vehicles') ?? [];
$allRentals = $jsonHandler->read('rentals') ?? [];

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

// Filtrar mantenimientos del sistema unificado (trip_type = 'maintenance')
$maintenances = array_filter($allRentals, function($r) use ($accessibleVehicleIds) {
    return in_array($r['vehicle_id'] ?? '', $accessibleVehicleIds) 
           && ($r['trip_type'] ?? '') === 'maintenance';
});
$maintenances = array_values($maintenances);

// Obtener áreas accesibles del usuario
$userAreas = Middleware::getUserAreas();

// Estadísticas de mantenimientos del sistema unificado
$maintenanceStats = [
    'total' => count($maintenances),
    'by_status' => [
        'in_progress' => count(array_filter($maintenances, fn($m) => in_array(($m['status'] ?? ''), ['in_progress', 'active'], true))),
        'completed' => count(array_filter($maintenances, fn($m) => ($m['status'] ?? '') === 'returned')),
        'cancelled' => count(array_filter($maintenances, fn($m) => ($m['status'] ?? '') === 'cancelled')),
        'scheduled' => 0 // No existe en sistema unificado
    ],
    'pending' => count(array_filter($maintenances, fn($m) => in_array(($m['status'] ?? ''), ['in_progress', 'active'], true))),
    'overdue' => 0,
    'scheduled_this_week' => 0
];

// Estadísticas básicas (por ahora sin filtrar por área)
$totalVehicles = count($vehicles);
$availableVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'available'));
$rentedVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'rented'));
$maintenanceVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'maintenance'));
$unavailableVehicles = count(array_filter($vehicles, fn($v) => ($v['status'] ?? '') === 'unavailable'));

// Rentas activas (excluyendo mantenimientos)
$activeRentals = count(array_filter($rentals, fn($r) => 
    in_array(($r['status'] ?? ''), ['in_progress', 'active'], true) && ($r['trip_type'] ?? '') !== 'maintenance'
));
$pendingMaintenances = $maintenanceStats['by_status']['in_progress'];

// Recordatorios de próximo mantenimiento por kilometraje
$vehicleMileageMap = [];
foreach ($vehicles as $v) {
    $vehicleMileageMap[$v['id']] = (int)($v['mileage'] ?? 0);
}

$maintenanceMileageDueSoon = [];
$maintenanceMileageOverdue = [];
foreach ($maintenances as $m) {
    if (($m['status'] ?? '') !== 'returned') {
        continue;
    }

    $vehicleId = $m['vehicle_id'] ?? '';
    $currentMileage = $vehicleMileageMap[$vehicleId] ?? null;
    if ($currentMileage === null) {
        continue;
    }

    $dueMin = $m['maintenance']['next_service_due_odometer_min'] ?? null;
    $dueMax = $m['maintenance']['next_service_due_odometer_max'] ?? null;

    if ($dueMin !== null) {
        $dueMin = (int)$dueMin;
    }
    if ($dueMax !== null) {
        $dueMax = (int)$dueMax;
    }

    if ($dueMin === null && $dueMax === null) {
        continue;
    }

    $item = [
        'vehicle_id' => $vehicleId,
        'current_mileage' => $currentMileage,
        'due_min' => $dueMin,
        'due_max' => $dueMax
    ];

    if ($dueMax !== null && $currentMileage >= $dueMax) {
        $maintenanceMileageOverdue[] = $item;
        continue;
    }

    if ($dueMin !== null && $currentMileage >= $dueMin) {
        $maintenanceMileageDueSoon[] = $item;
    }
}

$maintenanceMileageDueSoonCount = count($maintenanceMileageDueSoon);
$maintenanceMileageOverdueCount = count($maintenanceMileageOverdue);

// Estadísticas detalladas de mantenimientos
$scheduledMaintenances = $maintenanceStats['by_status']['scheduled'] ?? 0;
$inProgressMaintenances = $maintenanceStats['by_status']['in_progress'] ?? 0;
$completedMaintenances = $maintenanceStats['by_status']['completed'] ?? 0;
$overdueMaintenances = $maintenanceStats['overdue'] ?? 0;
$scheduledThisWeek = $maintenanceStats['scheduled_this_week'] ?? 0;

// Obtener vehículos ocupados con detalles de rentas activas
$occupiedVehiclesData = [];
$activeRentalsMap = [];
foreach ($rentals as $rental) {
    if (in_array(($rental['status'] ?? ''), ['in_progress', 'active'], true)) {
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

// =====================================================
// DATOS PARA GRÁFICOS ADICIONALES (Fase 12 PRD)
// =====================================================

// 1. Kilometraje por vehículo (basado en rentas completadas)
$kmByVehicle = [];
$vehicleLabels = [];
foreach ($vehicles as $vehicle) {
    $vehicleId = $vehicle['id'];
    $plate = $vehicle['plate'] ?? 'Sin placa';
    $totalKm = 0;
    
    foreach ($rentals as $rental) {
        // Verificar si la renta está completada (tiene return con datos o return_datetime)
        $hasReturn = !empty($rental['return']['datetime']) || !empty($rental['return_datetime']) || !empty($rental['return_odometer']);
        $isReturned = ($rental['status'] ?? '') === 'returned';
        
        if ($rental['vehicle_id'] === $vehicleId && ($hasReturn || $isReturned)) {
            $departureKm = $rental['departure']['odometer'] ?? $rental['departure_odometer'] ?? 0;
            $returnKm = $rental['return']['odometer'] ?? $rental['return_odometer'] ?? 0;
            $tripKm = max(0, $returnKm - $departureKm);
            $totalKm += $tripKm;
        }
    }
    
    $kmByVehicle[] = $totalKm;
    $vehicleLabels[] = $plate;
}

// 2. Uso por área (salidas por período) - Últimos 6 meses
$usageByArea = [];
$areaLabelsUsage = [];
$months = [];

// Generar últimos 6 meses
for ($i = 5; $i >= 0; $i--) {
    $date = new DateTime();
    $date->modify("-$i months");
    $months[] = [
        'key' => $date->format('Y-m'),
        'label' => $date->format('M Y')
    ];
}

// Obtener todas las áreas accesibles
$allAreas = $areaManager->getAll();
$accessibleAreas = $isOwner ? $allAreas : $userAreas;

// Inicializar datos de uso por área
foreach ($accessibleAreas as $area) {
    $areaId = $area['id'];
    $areaName = $area['name'];
    $areaLabelsUsage[] = $areaName;
    
    // Obtener vehículos del área
    $areaVehicleIds = $area['vehicles'] ?? [];
    
    // Contar salidas por mes
    $monthlyUsage = [];
    foreach ($months as $month) {
        $count = 0;
        foreach ($allRentals as $rental) {
            if (in_array($rental['vehicle_id'], $areaVehicleIds)) {
                $rentalDate = $rental['created_at'] ?? $rental['departure']['datetime'] ?? '';
                if (substr($rentalDate, 0, 7) === $month['key']) {
                    $count++;
                }
            }
        }
        $monthlyUsage[] = $count;
    }
    $usageByArea[$areaName] = $monthlyUsage;
}

// Preparar labels de meses para el gráfico
$monthLabels = array_map(fn($m) => $m['label'], $months);

// 3. Estadísticas de período para selector
$periodStats = [
    'week' => ['rentals' => 0, 'km' => 0],
    'month' => ['rentals' => 0, 'km' => 0],
    'year' => ['rentals' => 0, 'km' => 0]
];

$now = new DateTime();
$weekAgo = (clone $now)->modify('-7 days');
$monthAgo = (clone $now)->modify('-30 days');
$yearAgo = (clone $now)->modify('-365 days');

foreach ($rentals as $rental) {
    $rentalDate = new DateTime($rental['created_at'] ?? $rental['departure']['datetime'] ?? 'now');
    $departureKm = $rental['departure']['odometer'] ?? $rental['departure_odometer'] ?? 0;
    $returnKm = $rental['return']['odometer'] ?? $rental['return_odometer'] ?? 0;
    $tripKm = max(0, $returnKm - $departureKm);
    
    if ($rentalDate >= $yearAgo) {
        $periodStats['year']['rentals']++;
        $periodStats['year']['km'] += $tripKm;
        
        if ($rentalDate >= $monthAgo) {
            $periodStats['month']['rentals']++;
            $periodStats['month']['km'] += $tripKm;
            
            if ($rentalDate >= $weekAgo) {
                $periodStats['week']['rentals']++;
                $periodStats['week']['km'] += $tripKm;
            }
        }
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
                                    <th data-bs-toggle="tooltip" title="Placa, marca y modelo del vehículo">Vehículo</th>
                                    <th data-bs-toggle="tooltip" title="Estado actual: En Uso, Mantenimiento o No Disponible">Estado</th>
                                    <th data-bs-toggle="tooltip" title="Tipo de salida: Renta, Diligencia u Otro">Tipo</th>
                                    <th data-bs-toggle="tooltip" title="Persona responsable del vehículo actualmente">Responsable/Cliente</th>
                                    <th data-bs-toggle="tooltip" title="Fecha y hora de salida del vehículo">Salida</th>
                                    <th class="text-end" data-bs-toggle="tooltip" title="Ver detalles, registrar retorno o ver mantenimientos">Acciones</th>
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
                                            <button type="button" onclick="viewVehicleDetails('<?= htmlspecialchars($vehicle['id']) ?>')" 
                                               class="btn btn-outline-primary" data-bs-toggle="tooltip" data-bs-placement="top" title="Ver vehículo">
                                                <i class="bi bi-car-front"></i>
                                            </button>
                                            <?php if ($rental): ?>
                                            <button type="button" onclick="viewRentalDetails('<?= htmlspecialchars($rental['id']) ?>')" 
                                               class="btn btn-outline-success" data-bs-toggle="tooltip" data-bs-placement="top" title="Ver salida">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <?php endif; ?>
                                            <?php if ($status === 'rented' && $rental): ?>
                                            <button type="button" onclick="openCheckinModal('<?= htmlspecialchars($rental['id']) ?>')" 
                                               class="btn btn-outline-warning" data-bs-toggle="tooltip" data-bs-placement="top" title="Registrar retorno">
                                                <i class="bi bi-box-arrow-in-left"></i>
                                            </button>
                                            <?php elseif ($status === 'maintenance'): ?>
                                            <a href="<?= BASE_URL ?>/maintenances.php?vehicle_id=<?= htmlspecialchars($vehicle['id']) ?>" 
                                               class="btn btn-outline-info" data-bs-toggle="tooltip" data-bs-placement="top" title="Ver mantenimientos">
                                                <i class="bi bi-tools"></i>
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
                        <i class="bi bi-tools me-2 text-info"></i>Tareas Pendientes
                    </h5>
                    <a href="<?= BASE_URL ?>/maintenances.php" class="btn btn-sm btn-outline-info">Ver todo</a>
                </div>
                <div class="card-body">
                    <?php if ($pendingMaintenances === 0 && $activeRentals === 0 && $maintenanceMileageDueSoonCount === 0 && $maintenanceMileageOverdueCount === 0): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-check-circle fs-1 d-block mb-3 text-success"></i>
                        <p class="mb-0">No hay tareas pendientes</p>
                    </div>
                    <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php if ($activeRentals > 0): ?>
                        <div class="list-group-item d-flex align-items-center justify-content-between py-3">
                            <div class="d-flex align-items-center">
                                <span class="badge bg-warning text-dark rounded-pill me-3 px-3 py-2"><?= $activeRentals ?></span>
                                <div>
                                    <strong>Salidas activas</strong>
                                    <br><small class="text-muted">Vehículos en uso</small>
                                </div>
                            </div>
                            <a href="<?= BASE_URL ?>/rentals.php?status=in_progress" class="btn btn-sm btn-outline-warning">
                                <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                        <?php endif; ?>

                        <?php if ($maintenanceMileageOverdueCount > 0): ?>
                        <div class="list-group-item d-flex align-items-center justify-content-between py-3 border-danger bg-danger bg-opacity-10">
                            <div class="d-flex align-items-center">
                                <span class="badge bg-danger rounded-pill me-3 px-3 py-2"><?= $maintenanceMileageOverdueCount ?></span>
                                <div>
                                    <strong class="text-danger">Mantenimiento por km vencido</strong>
                                    <br><small class="text-danger">Se superó el km máximo recomendado</small>
                                </div>
                            </div>
                            <a href="<?= BASE_URL ?>/maintenances.php" class="btn btn-sm btn-outline-danger">
                                <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                        <?php endif; ?>

                        <?php if ($maintenanceMileageDueSoonCount > 0): ?>
                        <div class="list-group-item d-flex align-items-center justify-content-between py-3 border-warning bg-warning bg-opacity-10">
                            <div class="d-flex align-items-center">
                                <span class="badge bg-warning text-dark rounded-pill me-3 px-3 py-2"><?= $maintenanceMileageDueSoonCount ?></span>
                                <div>
                                    <strong class="text-warning-emphasis">Próximo mantenimiento por km</strong>
                                    <br><small class="text-muted">Vehículos ya dentro del rango recomendado</small>
                                </div>
                            </div>
                            <a href="<?= BASE_URL ?>/maintenances.php" class="btn btn-sm btn-outline-warning">
                                <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($overdueMaintenances > 0): ?>
                        <div class="list-group-item d-flex align-items-center justify-content-between py-3 border-danger bg-danger bg-opacity-10">
                            <div class="d-flex align-items-center">
                                <span class="badge bg-danger rounded-pill me-3 px-3 py-2"><?= $overdueMaintenances ?></span>
                                <div>
                                    <strong class="text-danger">Mantenimientos vencidos</strong>
                                    <br><small class="text-danger">Requieren atención urgente</small>
                                </div>
                            </div>
                            <a href="<?= BASE_URL ?>/maintenances.php?status=scheduled" class="btn btn-sm btn-outline-danger">
                                <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($scheduledMaintenances > 0): ?>
                        <div class="list-group-item d-flex align-items-center justify-content-between py-3">
                            <div class="d-flex align-items-center">
                                <span class="badge bg-secondary rounded-pill me-3 px-3 py-2"><?= $scheduledMaintenances ?></span>
                                <div>
                                    <strong>Mantenimientos programados</strong>
                                    <br><small class="text-muted">Pendientes de iniciar</small>
                                </div>
                            </div>
                            <a href="<?= BASE_URL ?>/maintenances.php?status=scheduled" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($inProgressMaintenances > 0): ?>
                        <div class="list-group-item d-flex align-items-center justify-content-between py-3">
                            <div class="d-flex align-items-center">
                                <span class="badge bg-info rounded-pill me-3 px-3 py-2"><?= $inProgressMaintenances ?></span>
                                <div>
                                    <strong>Mantenimientos en progreso</strong>
                                    <br><small class="text-muted">En taller/reparación</small>
                                </div>
                            </div>
                            <a href="<?= BASE_URL ?>/maintenances.php?status=in_progress" class="btn btn-sm btn-outline-info">
                                <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($scheduledThisWeek > 0): ?>
                        <div class="list-group-item d-flex align-items-center justify-content-between py-3 bg-light">
                            <div class="d-flex align-items-center">
                                <span class="badge bg-primary rounded-pill me-3 px-3 py-2"><?= $scheduledThisWeek ?></span>
                                <div>
                                    <strong>Esta semana</strong>
                                    <br><small class="text-muted">Mantenimientos programados</small>
                                </div>
                            </div>
                            <i class="bi bi-calendar-week text-primary fs-4"></i>
                        </div>
                        <?php endif; ?>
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
    <div class="row g-4 mb-4">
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
    
    <!-- Tercera fila: Gráficos de mantenimientos -->
    <?php if ($maintenanceStats['total'] > 0): ?>
    <div class="row g-4 mb-4">
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">
                        <i class="bi bi-graph-up me-2 text-primary"></i>Mantenimientos por Estado
                    </h5>
                    <span class="badge bg-info"><?= $maintenanceStats['total'] ?> total</span>
                </div>
                <div class="card-body">
                    <canvas id="maintenanceStatusChart" height="200"></canvas>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">
                        <i class="bi bi-wrench me-2 text-warning"></i>Mantenimientos por Tipo
                    </h5>
                </div>
                <div class="card-body">
                    <canvas id="maintenanceTypeChart" height="200"></canvas>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Cuarta fila: Gráficos de Kilometraje y Uso (Fase 12 PRD) -->
    <div class="row g-4 mb-4">
        <!-- Gráfico de Kilometraje por Vehículo -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">
                        <i class="bi bi-speedometer2 me-2 text-success"></i>Kilometraje por Vehículo
                    </h5>
                    <span class="badge bg-success" data-bs-toggle="tooltip" title="Total km recorridos en salidas completadas">
                        <?= number_format(array_sum($kmByVehicle)) ?> km total
                    </span>
                </div>
                <div class="card-body">
                    <?php if (array_sum($kmByVehicle) > 0): ?>
                    <div style="position: relative; height: 220px;">
                        <canvas id="kmByVehicleChart"></canvas>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-speedometer fs-1 d-block mb-3"></i>
                        <p class="mb-0">No hay datos de kilometraje registrados</p>
                        <small>Complete salidas con retorno para ver estadísticas</small>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Gráfico de Uso por Área -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="mb-0">
                        <i class="bi bi-bar-chart-line me-2 text-info"></i>Uso por Área
                    </h5>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Selector de período">
                        <button type="button" class="btn btn-outline-info period-btn active" data-period="6months">
                            6 Meses
                        </button>
                        <button type="button" class="btn btn-outline-info period-btn" data-period="week">
                            Semana
                        </button>
                        <button type="button" class="btn btn-outline-info period-btn" data-period="month">
                            Mes
                        </button>
                        <button type="button" class="btn btn-outline-info period-btn" data-period="year">
                            Año
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (count($accessibleAreas) > 0): ?>
                    <div style="position: relative; height: 220px;">
                        <canvas id="usageByAreaChart"></canvas>
                    </div>
                    <!-- Resumen de período seleccionado -->
                    <div id="periodSummary" class="mt-3 pt-3 border-top">
                        <div class="row text-center">
                            <div class="col-6">
                                <small class="text-muted d-block">Total Salidas</small>
                                <strong class="fs-5 text-primary" id="periodRentals"><?= $periodStats['month']['rentals'] ?></strong>
                            </div>
                            <div class="col-6">
                                <small class="text-muted d-block">Km Recorridos</small>
                                <strong class="fs-5 text-success" id="periodKm"><?= number_format($periodStats['month']['km']) ?></strong>
                            </div>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-building fs-1 d-block mb-3"></i>
                        <p class="mb-0">No hay áreas disponibles</p>
                    </div>
                    <?php endif; ?>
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
    
    <?php if ($maintenanceStats['total'] > 0): ?>
    // Gráfica de mantenimientos por estado
    const statusCtx = document.getElementById('maintenanceStatusChart').getContext('2d');
    new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: ['Programados', 'En Progreso', 'Completados', 'Cancelados'],
            datasets: [{
                data: [
                    <?= $maintenanceStats['by_status']['scheduled'] ?? 0 ?>,
                    <?= $maintenanceStats['by_status']['in_progress'] ?? 0 ?>,
                    <?= $maintenanceStats['by_status']['completed'] ?? 0 ?>,
                    <?= $maintenanceStats['by_status']['cancelled'] ?? 0 ?>
                ],
                backgroundColor: ['#6c757d', '#ffc107', '#28a745', '#343a40'],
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
    
    // Gráfica de mantenimientos por tipo
    const typeCtx = document.getElementById('maintenanceTypeChart').getContext('2d');
    new Chart(typeCtx, {
        type: 'bar',
        data: {
            labels: ['Preventivo', 'Correctivo', 'Inspección'],
            datasets: [{
                label: 'Cantidad',
                data: [
                    <?= $maintenanceStats['by_type']['preventive'] ?? 0 ?>,
                    <?= $maintenanceStats['by_type']['corrective'] ?? 0 ?>,
                    <?= $maintenanceStats['by_type']['inspection'] ?? 0 ?>
                ],
                backgroundColor: ['#0d6efd', '#dc3545', '#17a2b8'],
                borderRadius: 8,
                borderSkipped: false
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1
                    }
                }
            }
        }
    });
    <?php endif; ?>
    
    // =====================================================
    // GRÁFICO DE KILOMETRAJE POR VEHÍCULO (Fase 12 PRD)
    // =====================================================
    <?php if (array_sum($kmByVehicle) > 0): ?>
    const kmCtx = document.getElementById('kmByVehicleChart');
    if (kmCtx && !kmCtx.chart) {
        const kmChart = new Chart(kmCtx.getContext('2d'), {
            type: 'bar',
            data: {
                labels: <?= json_encode($vehicleLabels) ?>,
                datasets: [{
                    label: 'Km Recorridos',
                    data: <?= json_encode($kmByVehicle) ?>,
                    backgroundColor: 'rgba(40, 167, 69, 0.7)',
                    borderColor: '#28a745',
                    borderWidth: 1,
                    borderRadius: 6,
                    borderSkipped: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                resizeDelay: 0,
                indexAxis: <?= count($vehicles) > 5 ? "'y'" : "'x'" ?>,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.raw.toLocaleString() + ' km';
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return value.toLocaleString() + ' km';
                            }
                        }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return value.toLocaleString() + ' km';
                            }
                        }
                    }
                }
            }
        });
        kmCtx.chart = kmChart;
    }
    <?php endif; ?>
    
    // =====================================================
    // GRÁFICO DE USO POR ÁREA (Fase 12 PRD)
    // =====================================================
    <?php if (count($accessibleAreas) > 0): ?>
    const usageCtx = document.getElementById('usageByAreaChart');
    
    // Datos de uso por área (6 meses)
    const usageByAreaData = <?= json_encode($usageByArea) ?>;
    const monthLabels = <?= json_encode($monthLabels) ?>;
    const areaColors = [
        'rgba(54, 162, 235, 0.7)',
        'rgba(255, 99, 132, 0.7)',
        'rgba(255, 206, 86, 0.7)',
        'rgba(75, 192, 192, 0.7)',
        'rgba(153, 102, 255, 0.7)',
        'rgba(255, 159, 64, 0.7)',
        'rgba(199, 199, 199, 0.7)',
        'rgba(83, 102, 255, 0.7)'
    ];
    
    // Datos de períodos para el selector
    const periodStats = {
        'week': { rentals: <?= $periodStats['week']['rentals'] ?>, km: <?= $periodStats['week']['km'] ?> },
        'month': { rentals: <?= $periodStats['month']['rentals'] ?>, km: <?= $periodStats['month']['km'] ?> },
        'year': { rentals: <?= $periodStats['year']['rentals'] ?>, km: <?= $periodStats['year']['km'] ?> },
        '6months': { rentals: <?= array_sum(array_map(fn($a) => array_sum($a), $usageByArea)) ?>, km: <?= $periodStats['year']['km'] ?> }
    };
    
    if (usageCtx && !usageCtx.chart) {
        // Crear datasets para cada área
        const datasets = [];
        let colorIndex = 0;
        for (const [areaName, data] of Object.entries(usageByAreaData)) {
            datasets.push({
                label: areaName,
                data: data,
                backgroundColor: areaColors[colorIndex % areaColors.length],
                borderColor: areaColors[colorIndex % areaColors.length].replace('0.7', '1'),
                borderWidth: 1,
                borderRadius: 4,
                borderSkipped: false
            });
            colorIndex++;
        }
        
        const usageChart = new Chart(usageCtx.getContext('2d'), {
            type: 'bar',
            data: {
                labels: monthLabels,
                datasets: datasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                resizeDelay: 0,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            boxWidth: 12,
                            padding: 15
                        }
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false
                    }
                },
                scales: {
                    x: {
                        stacked: true
                    },
                    y: {
                        stacked: true,
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });
        usageCtx.chart = usageChart;
    }
    
    // Selector de período
    document.querySelectorAll('.period-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            // Actualizar botón activo
            document.querySelectorAll('.period-btn').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            
            const period = this.dataset.period;
            
            // Actualizar resumen
            const stats = periodStats[period];
            document.getElementById('periodRentals').textContent = stats.rentals.toLocaleString();
            document.getElementById('periodKm').textContent = stats.km.toLocaleString();
        });
    });
    <?php endif; ?>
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

const baseUrl = '<?= BASE_URL ?>';

// ========== MODAL DE DETALLES DEL VEHÍCULO ==========
function viewVehicleDetails(vehicleId) {
    fetch(`${baseUrl}/api/vehicles.php?action=get&id=${vehicleId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.vehicle) {
                const v = data.vehicle;
                const statusLabels = {
                    'available': { label: 'Disponible', color: 'success', icon: 'check-circle' },
                    'rented': { label: 'En Uso', color: 'warning', icon: 'key' },
                    'maintenance': { label: 'Mantenimiento', color: 'info', icon: 'tools' },
                    'unavailable': { label: 'No Disponible', color: 'secondary', icon: 'x-circle' }
                };
                const statusInfo = statusLabels[v.status] || statusLabels['available'];
                
                let photosHtml = '';
                if (v.photos && v.photos.length > 0) {
                    photosHtml = `
                        <div class="mb-3">
                            <div class="row g-2">
                                ${v.photos.map(photo => `
                                    <div class="col-4">
                                        <img src="${baseUrl}/${photo}" class="img-fluid rounded" 
                                             style="height: 80px; width: 100%; object-fit: cover; cursor: pointer;"
                                             onclick="window.open('${baseUrl}/${photo}', '_blank')">
                                    </div>
                                `).join('')}
                            </div>
                        </div>
                    `;
                }
                
                document.getElementById('vehicleModalContent').innerHTML = `
                    ${photosHtml}
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <h5 class="mb-1"><strong>${v.brand || ''} ${v.model || ''}</strong></h5>
                            <span class="badge bg-dark">${v.plate || 'Sin placa'}</span>
                            <span class="badge ms-1" style="background-color: ${v.area_color || '#667eea'};">
                                ${v.area_name || 'Sin área'}
                            </span>
                        </div>
                        <span class="badge bg-${statusInfo.color} fs-6">
                            <i class="bi bi-${statusInfo.icon} me-1"></i>${statusInfo.label}
                        </span>
                    </div>
                    
                    <div class="row">
                        <div class="col-6">
                            <table class="table table-sm table-borderless">
                                <tr><th>Año:</th><td>${v.year || '-'}</td></tr>
                                <tr><th>Color:</th><td>${v.color || '-'}</td></tr>
                                <tr><th>Kilometraje:</th><td>${v.mileage ? v.mileage.toLocaleString() + ' km' : '-'}</td></tr>
                            </table>
                        </div>
                        <div class="col-6">
                            <table class="table table-sm table-borderless">
                                <tr><th>Tipo:</th><td>${v.vehicle_type || '-'}</td></tr>
                                <tr><th>Combustible:</th><td>${v.fuel_type || '-'}</td></tr>
                                <tr><th>Transmisión:</th><td>${v.transmission || '-'}</td></tr>
                            </table>
                        </div>
                    </div>
                    
                    ${v.vin ? `<p class="mb-2"><small class="text-muted">VIN: ${v.vin}</small></p>` : ''}
                    ${v.notes ? `<div class="alert alert-light mb-0"><small>${v.notes}</small></div>` : ''}
                `;
                
                document.getElementById('vehicleModalTitle').textContent = `${v.plate || 'Vehículo'} - Detalles`;
                new bootstrap.Modal(document.getElementById('vehicleDetailsModal')).show();
            } else {
                alert(data.message || 'Error al cargar el vehículo');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error de conexión');
        });
}

// ========== MODAL DE DETALLES DE LA SALIDA ==========
function viewRentalDetails(rentalId) {
    fetch(`${baseUrl}/api/rentals.php?action=get&id=${rentalId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.rental) {
                const r = data.rental;
                const v = r.vehicle_info || {};
                const tripTypes = {
                    'rental': { label: 'Renta', color: 'primary' },
                    'errand': { label: 'Diligencia', color: 'info' },
                    'other': { label: 'Otro', color: 'secondary' }
                };
                const tripInfo = tripTypes[r.trip_type] || tripTypes['other'];
                
                let kmTraveled = '-';
                if (r.return_odometer && r.departure_odometer) {
                    kmTraveled = (r.return_odometer - r.departure_odometer).toLocaleString() + ' km';
                }
                
                // Info de responsable/cliente
                let assignedInfo = r.assigned_to || 'N/A';
                if (r.trip_type === 'rental' && r.client) {
                    assignedInfo = r.client.name || r.assigned_to || 'N/A';
                } else if (r.internal) {
                    assignedInfo = r.internal.responsible || r.assigned_to || 'N/A';
                }
                
                // Fecha formateada
                const departureDate = r.departure_datetime ? new Date(r.departure_datetime).toLocaleString('es-ES') : '-';
                const returnDate = r.return_date ? new Date(r.return_date).toLocaleString('es-ES') : 'En progreso';
                
                document.getElementById('rentalModalContent').innerHTML = `
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <h5 class="mb-1"><strong>${v.plate || 'Sin placa'}</strong></h5>
                            <small class="text-muted">${v.brand || ''} ${v.model || ''}</small>
                        </div>
                        <span class="badge bg-${tripInfo.color} fs-6">${tripInfo.label}</span>
                    </div>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="card bg-light">
                                <div class="card-body p-3">
                                    <h6 class="card-title mb-2"><i class="bi bi-person me-1"></i>Responsable</h6>
                                    <p class="mb-1"><strong>${assignedInfo}</strong></p>
                                    ${r.client?.phone || r.internal?.phone ? `<small class="text-muted"><i class="bi bi-telephone me-1"></i>${r.client?.phone || ''}</small>` : ''}
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card bg-light">
                                <div class="card-body p-3">
                                    <h6 class="card-title mb-2"><i class="bi bi-geo-alt me-1"></i>Destino</h6>
                                    <p class="mb-0">${r.destination || r.internal?.destination || '-'}</p>
                                    ${r.purpose || r.internal?.purpose ? `<small class="text-muted">${r.purpose || r.internal?.purpose}</small>` : ''}
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <div class="row">
                        <div class="col-6">
                            <table class="table table-sm table-borderless mb-0">
                                <tr><th>Salida:</th><td>${departureDate}</td></tr>
                                <tr><th>Km Salida:</th><td>${r.departure_odometer ? r.departure_odometer.toLocaleString() : '-'}</td></tr>
                            </table>
                        </div>
                        <div class="col-6">
                            <table class="table table-sm table-borderless mb-0">
                                <tr><th>Retorno:</th><td>${returnDate}</td></tr>
                                <tr><th>Km Retorno:</th><td>${r.return_odometer ? r.return_odometer.toLocaleString() : '-'}</td></tr>
                            </table>
                        </div>
                    </div>
                    
                    ${kmTraveled !== '-' ? `
                    <div class="alert alert-info mt-3 mb-0">
                        <strong>Km Recorridos:</strong> ${kmTraveled}
                    </div>
                    ` : ''}
                    
                    ${r.notes_checkout ? `<div class="alert alert-light mt-3 mb-0"><small><strong>Notas:</strong> ${r.notes_checkout}</small></div>` : ''}
                `;
                
                document.getElementById('rentalModalTitle').textContent = `Salida - ${v.plate || 'Detalles'}`;
                new bootstrap.Modal(document.getElementById('rentalDetailsModal')).show();
            } else {
                alert(data.message || 'Error al cargar la salida');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error de conexión');
        });
}

// ========== MODAL DE CHECK-IN (RETORNO) ==========
let currentCheckinData = null;
let departureKm = 0;
let ratePerKm = 0;

const tripTypes = {
    'rental': { label: 'Renta', color: 'primary' },
    'errand': { label: 'Diligencia', color: 'info' },
    'other': { label: 'Otro', color: 'secondary' }
};

function openCheckinModal(rentalId) {
    fetch(`${baseUrl}/api/rentals.php?action=get&id=${rentalId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.rental) {
                const r = data.rental;
                currentCheckinData = r;
                const v = r.vehicle_info || {};
                const tripType = r.trip_type || 'rental';
                
                // Guardar datos para cálculos
                departureKm = r.departure?.odometer || r.departure_odometer || 0;
                ratePerKm = r.financials?.rate_per_km || 0;
                
                // Configurar hidden fields
                document.getElementById('checkinRentalId').value = r.id;
                document.getElementById('checkinTripType').value = tripType;
                document.getElementById('checkinRatePerKm').value = ratePerKm;
                
                // Info del vehículo
                document.getElementById('checkinVehicleInfo').textContent = 
                    `${v.plate || ''} - ${v.brand || ''} ${v.model || ''}`;
                document.getElementById('checkinDepartureKm').textContent = departureKm.toLocaleString();
                
                // Tipo de salida badge
                const tripTypeLabel = document.getElementById('checkinTripTypeLabel');
                tripTypeLabel.textContent = tripTypes[tripType]?.label || tripType;
                tripTypeLabel.className = `badge bg-${tripTypes[tripType]?.color || 'secondary'} me-1`;
                
                // Cliente/Responsable
                let clientInfo = '';
                if (tripType === 'rental' && r.client) {
                    clientInfo = r.client.name || r.assigned_to || '';
                } else if (r.internal) {
                    clientInfo = r.internal.responsible || r.assigned_to || '';
                } else {
                    clientInfo = r.assigned_to || '';
                }
                document.getElementById('checkinClientInfo').textContent = clientInfo;
                
                // Mostrar/ocultar secciones según tipo
                const rentalCostsSection = document.getElementById('rentalCostsSection');
                const errandExpensesSection = document.getElementById('errandExpensesSection');
                
                if (tripType === 'rental') {
                    rentalCostsSection.style.display = 'block';
                    errandExpensesSection.style.display = 'none';
                    // Mostrar tarifa
                    document.getElementById('rateDisplay').textContent = `$${ratePerKm.toFixed(2)}`;
                } else {
                    rentalCostsSection.style.display = 'none';
                    errandExpensesSection.style.display = 'block';
                }
                
                // Limpiar campos
                document.getElementById('checkinReturnKm').value = '';
                document.getElementById('checkinReturnKm').min = departureKm;
                document.getElementById('checkinDate').value = new Date().toISOString().split('T')[0];
                document.getElementById('checkinTime').value = new Date().toTimeString().slice(0,5);
                document.getElementById('checkinReturnFuel').value = 'full';
                document.getElementById('checkinReturnCondition').value = 'good';
                document.getElementById('checkinNotes').value = '';
                document.getElementById('needsMaintenance').checked = false;
                
                // Limpiar costos de renta
                if (tripType === 'rental') {
                    document.getElementById('additionalCharges').value = 0;
                    document.getElementById('additionalChargesDesc').value = '';
                    document.getElementById('discounts').value = 0;
                    document.getElementById('discountsDesc').value = '';
                    document.getElementById('kmTraveledDisplay').textContent = '0 km';
                    document.getElementById('rentalCostDisplay').textContent = '$0.00';
                    document.getElementById('totalAmountDisplay').textContent = '$0.00';
                }
                
                // Limpiar gastos de diligencia
                document.querySelectorAll('.expense-checkbox').forEach(cb => {
                    cb.checked = false;
                });
                document.querySelectorAll('.expense-amount').forEach(input => {
                    input.value = 0;
                    input.disabled = true;
                });
                document.getElementById('totalExpensesDisplay').textContent = '$0.00';
                
                new bootstrap.Modal(document.getElementById('checkinModal')).show();
            } else {
                alert(data.message || 'Error al cargar la salida');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error de conexión');
        });
}

// Calcular costos cuando cambia el kilometraje
function setupCostCalculationListeners() {
    const returnKmInput = document.getElementById('checkinReturnKm');
    const additionalChargesInput = document.getElementById('additionalCharges');
    const discountsInput = document.getElementById('discounts');
    
    if (returnKmInput) {
        returnKmInput.addEventListener('input', updateCostCalculations);
    }
    if (additionalChargesInput) {
        additionalChargesInput.addEventListener('input', updateCostCalculations);
    }
    if (discountsInput) {
        discountsInput.addEventListener('input', updateCostCalculations);
    }
    
    // Configurar listeners de gastos
    document.querySelectorAll('.expense-checkbox').forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            const expenseName = this.dataset.expense;
            const amountInput = document.querySelector(`.expense-amount[data-expense="${expenseName}"]`);
            if (amountInput) {
                amountInput.disabled = !this.checked;
                if (!this.checked) amountInput.value = 0;
                updateTotalExpenses();
            }
        });
    });
    
    document.querySelectorAll('.expense-amount').forEach(input => {
        input.addEventListener('input', updateTotalExpenses);
    });
}

// Inicializar listeners cuando el DOM esté listo
document.addEventListener('DOMContentLoaded', setupCostCalculationListeners);

function updateCostCalculations() {
    const returnKm = parseFloat(document.getElementById('checkinReturnKm').value) || 0;
    const kmTraveled = Math.max(0, returnKm - departureKm);
    const rentalCost = kmTraveled * ratePerKm;
    const additionalCharges = parseFloat(document.getElementById('additionalCharges').value) || 0;
    const discounts = parseFloat(document.getElementById('discounts').value) || 0;
    const total = rentalCost + additionalCharges - discounts;
    
    document.getElementById('kmTraveledDisplay').textContent = `${kmTraveled.toLocaleString()} km`;
    document.getElementById('rentalCostDisplay').textContent = `$${rentalCost.toFixed(2)}`;
    document.getElementById('totalAmountDisplay').textContent = `$${total.toFixed(2)}`;
}

function updateTotalExpenses() {
    let total = 0;
    document.querySelectorAll('.expense-amount').forEach(input => {
        if (!input.disabled) {
            total += parseFloat(input.value) || 0;
        }
    });
    document.getElementById('totalExpensesDisplay').textContent = `$${total.toFixed(2)}`;
}

// Procesar Check-in - también dentro de DOMContentLoaded
document.addEventListener('DOMContentLoaded', function() {
    const checkinForm = document.getElementById('checkinForm');
    if (checkinForm) {
        checkinForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const rentalId = document.getElementById('checkinRentalId').value;
            const tripType = document.getElementById('checkinTripType').value;
            const returnKm = document.getElementById('checkinReturnKm').value;
            const returnFuel = document.getElementById('checkinReturnFuel').value;
            const returnCondition = document.getElementById('checkinReturnCondition').value;
            const notes = document.getElementById('checkinNotes').value;
            const checkinDate = document.getElementById('checkinDate').value;
            const checkinTime = document.getElementById('checkinTime').value;
    const needsMaintenance = document.getElementById('needsMaintenance').checked;
    
    if (!returnKm) {
        alert('Por favor ingrese el kilometraje de retorno');
        return;
    }
    
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    
    // Preparar datos según tipo
    let requestData = {
        action: 'checkin',
        csrf_token: csrfToken,
        id: rentalId,
        checkin_date: checkinDate,
        checkin_time: checkinTime,
        return_odometer: returnKm,
        fuel_end: returnFuel,
        vehicle_condition_end: returnCondition,
        return_notes: notes,
        needs_maintenance: needsMaintenance ? 1 : 0
    };
    
    if (tripType === 'rental') {
        // Datos de renta
        requestData.additional_charges = document.getElementById('additionalCharges').value || 0;
        requestData.additional_charges_desc = document.getElementById('additionalChargesDesc').value || '';
        requestData.discounts = document.getElementById('discounts').value || 0;
        requestData.discounts_desc = document.getElementById('discountsDesc').value || '';
    } else {
        // Datos de gastos para diligencia/otro
        const expenses = {};
        document.querySelectorAll('.expense-checkbox:checked').forEach(checkbox => {
            const expenseName = checkbox.dataset.expense;
            const amountInput = document.querySelector(`.expense-amount[data-expense="${expenseName}"]`);
            if (amountInput && parseFloat(amountInput.value) > 0) {
                expenses[expenseName] = parseFloat(amountInput.value);
            }
        });
        requestData.expenses = expenses;
    }
    
    try {
        const response = await fetch(`${baseUrl}/api/rentals.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(requestData)
        });
        
        const result = await response.json();
        
        if (result.success) {
            bootstrap.Modal.getInstance(document.getElementById('checkinModal')).hide();
            alert('Retorno registrado exitosamente');
            window.location.reload();
        } else {
            alert(result.message || 'Error al registrar el retorno');
        }
    } catch (error) {
        console.error('Error:', error);
        alert('Error de conexión');
    }
        });
    }
});
</script>

<!-- Modal: Detalles del Vehículo -->
<div class="modal fade" id="vehicleDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="vehicleModalTitle">
                    <i class="bi bi-car-front me-2"></i>Detalles del Vehículo
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="vehicleModalContent">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Detalles de la Salida -->
<div class="modal fade" id="rentalDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="rentalModalTitle">
                    <i class="bi bi-key me-2"></i>Detalles de la Salida
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="rentalModalContent">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Registrar Retorno (Check-in) - Completo -->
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
                <input type="hidden" id="checkinRentalId">
                <input type="hidden" id="checkinTripType" value="rental">
                <input type="hidden" id="checkinRatePerKm" value="0">
                
                <div class="modal-body">
                    <!-- Info del viaje -->
                    <div class="alert alert-info mb-3">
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
                            <label class="form-label">Fecha Retorno <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="checkinDate" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Hora Retorno <span class="text-danger">*</span></label>
                            <input type="time" class="form-control" id="checkinTime" value="<?= date('H:i') ?>" required>
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Km Final <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="checkinReturnKm" min="0" required>
                                <span class="input-group-text">km</span>
                            </div>
                        </div>
                        
                        <!-- Cálculo de costos (solo para tipo rental) -->
                        <div class="col-12" id="rentalCostsSection">
                            <div class="card border">
                                <div class="card-header bg-transparent border-bottom py-2">
                                    <i class="bi bi-calculator me-2"></i>Cálculo de Costos
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-md-4 text-center">
                                            <label class="form-label small text-muted">Km Recorridos</label>
                                            <div class="fs-4 fw-bold text-primary" id="kmTraveledDisplay">0 km</div>
                                        </div>
                                        <div class="col-md-4 text-center">
                                            <label class="form-label small text-muted">Tarifa/Km</label>
                                            <div class="fs-4" id="rateDisplay">$0.00</div>
                                        </div>
                                        <div class="col-md-4 text-center">
                                            <label class="form-label small text-muted">Costo Renta</label>
                                            <div class="fs-4 fw-bold text-success" id="rentalCostDisplay">$0.00</div>
                                        </div>
                                    </div>
                                    
                                    <hr>
                                    
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Aportes Adicionales (+)</label>
                                            <div class="input-group">
                                                <span class="input-group-text">$</span>
                                                <input type="number" class="form-control" id="additionalCharges" step="0.01" min="0" value="0">
                                            </div>
                                            <input type="text" class="form-control form-control-sm mt-1" id="additionalChargesDesc" placeholder="Descripción (gasolina, peajes, etc.)">
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label class="form-label">Gastos a Reembolsar (-)</label>
                                            <div class="input-group">
                                                <span class="input-group-text">$</span>
                                                <input type="number" class="form-control" id="discounts" step="0.01" min="0" value="0">
                                            </div>
                                            <input type="text" class="form-control form-control-sm mt-1" id="discountsDesc" placeholder="Descripción (descuento, reembolso, etc.)">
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
                        
                        <!-- Gastos del vehículo (para errand/other) -->
                        <div class="col-12" id="errandExpensesSection" style="display: none;">
                            <div class="card border">
                                <div class="card-header bg-transparent border-bottom py-2">
                                    <i class="bi bi-receipt me-2"></i>Gastos del Vehículo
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
                            <label class="form-label"><i class="bi bi-fuel-pump me-1"></i>Combustible</label>
                            <select class="form-select" id="checkinReturnFuel">
                                <?php foreach ($fuelLevels as $value => $label): ?>
                                <option value="<?= $value ?>"><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Condición Final -->
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-check2-square me-1"></i>Condición</label>
                            <select class="form-select" id="checkinReturnCondition">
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
                                <input class="form-check-input" type="checkbox" id="needsMaintenance" value="1">
                                <label class="form-check-label" for="needsMaintenance">
                                    <i class="bi bi-tools me-1"></i>Requiere mantenimiento
                                </label>
                            </div>
                        </div>
                        
                        <!-- Notas de retorno -->
                        <div class="col-12">
                            <label class="form-label">Observaciones</label>
                            <textarea class="form-control" id="checkinNotes" rows="2" placeholder="Observaciones sobre el estado del vehículo al retorno..."></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-box-arrow-in-left me-2"></i>Registrar Retorno
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
