<?php
/**
 * CarTracker - Gestión de Rentas
 * 
 * @package CarTracker
 * @version 1.0.0
 */

require_once __DIR__ . '/config.php';

// Verificar autenticación
Middleware::requireAuth();

if (!hasPermission('rentals')) {
    setFlashMessage('error', 'No tienes permisos para acceder a esta sección.');
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$rentalManager = new RentalManager();
$vehicleManager = new VehicleManager();

$canCheckout = hasPermission('rentals_checkout');
$canCheckin = hasPermission('rentals_checkin');

$error = '';

// Procesar acciones POST
if (Middleware::isPost()) {
    Middleware::requireCsrf();
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'checkout':
            if (!$canCheckout) {
                setFlashMessage('error', 'No tienes permisos para registrar salidas');
                break;
            }
            
            $tripType = $_POST['trip_type'] ?? 'rental';
            $clientName = $tripType === 'rental' 
                ? ($_POST['client_name'] ?? '') 
                : ($_POST['responsible_name'] ?? '');
            
            $result = $rentalManager->checkout([
                'vehicle_id' => $_POST['vehicle_id'] ?? '',
                'trip_type' => $tripType,
                'client_name' => $clientName,
                'client_phone' => $_POST['client_phone'] ?? '',
                'client_email' => $_POST['client_email'] ?? '',
                'client_document' => $_POST['client_document'] ?? '',
                'checkout_date' => $_POST['checkout_date'] ?? date('Y-m-d'),
                'checkout_time' => $_POST['checkout_time'] ?? date('H:i'),
                'km_initial' => $_POST['km_initial'] ?? null,
                'rate_per_km' => $_POST['rate_per_km'] ?? null,
                'destination' => $_POST['destination'] ?? '',
                'purpose' => $_POST['purpose'] ?? '',
                'notes' => $_POST['custom_notes'] ?? $_POST['notes'] ?? ''
            ]);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
                header('Location: ' . BASE_URL . '/rentals.php');
                exit;
            } else {
                $error = $result['message'];
            }
            break;
            
        case 'checkin':
            if (!$canCheckin) {
                setFlashMessage('error', 'No tienes permisos para registrar retornos');
                break;
            }
            
            $id = $_POST['rental_id'] ?? '';
            $result = $rentalManager->checkin($id, [
                'checkin_date' => $_POST['checkin_date'] ?? date('Y-m-d'),
                'checkin_time' => $_POST['checkin_time'] ?? date('H:i'),
                'km_final' => $_POST['km_final'] ?? 0,
                'additional_charges' => $_POST['additional_charges'] ?? 0,
                'additional_charges_description' => $_POST['additional_charges_description'] ?? '',
                'discounts' => $_POST['discounts'] ?? 0,
                'discounts_description' => $_POST['discounts_description'] ?? '',
                'notes' => $_POST['notes'] ?? ''
            ]);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
                header('Location: ' . BASE_URL . '/rentals.php');
                exit;
            } else {
                $error = $result['message'];
            }
            break;
            
        case 'cancel':
            if (!$canCheckin) {
                setFlashMessage('error', 'No tienes permisos para cancelar rentas');
                break;
            }
            
            $id = $_POST['rental_id'] ?? '';
            $reason = $_POST['reason'] ?? '';
            $result = $rentalManager->cancel($id, $reason);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
            } else {
                setFlashMessage('error', $result['message']);
            }
            
            header('Location: ' . BASE_URL . '/rentals.php');
            exit;
            break;
            
        case 'delete':
            $id = $_POST['rental_id'] ?? '';
            $result = $rentalManager->delete($id);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
            } else {
                setFlashMessage('error', $result['message']);
            }
            
            header('Location: ' . BASE_URL . '/rentals.php');
            exit;
            break;
    }
}

// Obtener estadísticas
$stats = $rentalManager->getStatistics();

// Obtener vehículos disponibles para checkout
$availableVehicles = $vehicleManager->getAll(['status' => 'available']);

// Obtener rentas activas para checkin
$activeRentals = $rentalManager->getActiveRentals();
foreach ($activeRentals as &$rental) {
    $rental['vehicle'] = $vehicleManager->getById($rental['vehicle_id']);
}
unset($rental);

// Obtener configuración de salidas (destinos y propósitos)
$jsonHandler = new JsonHandler();
$settings = $jsonHandler->read('settings') ?? [];
$tripDestinations = $settings['trips']['destinations'] ?? [
    'Oficina Central', 'Aeropuerto', 'Terminal de Autobuses', 'Centro Comercial',
    'Banco', 'Proveedor', 'Cliente', 'Taller Mecánico', 'Gasolinera', 'Otro'
];
$tripPurposes = $settings['trips']['purposes'] ?? [
    'Traslado de personal', 'Entrega de documentos', 'Recolección de mercancía',
    'Compras de oficina', 'Trámites bancarios', 'Visita a cliente', 'Otro'
];

$pageTitle = 'Gestión de Rentas';
include __DIR__ . '/views/layout/header.php';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1 class="page-title">
            <i class="bi bi-key me-2 text-primary"></i>
            Salidas y Rentas
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active">Salidas y Rentas</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <?php if ($canCheckout && !empty($availableVehicles)): ?>
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#checkoutModal">
            <i class="bi bi-box-arrow-right me-2"></i>Nueva Salida
        </button>
        <?php endif; ?>
        <?php if ($canCheckin && !empty($activeRentals)): ?>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#checkinModal">
            <i class="bi bi-box-arrow-in-left me-2"></i>Registrar Retorno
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

<!-- Statistics Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card stat-card primary">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Activas</p>
                        <h4 class="mb-0"><?= $stats['by_status']['active'] ?? 0 ?></h4>
                    </div>
                    <i class="bi bi-key fs-3 text-primary opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card success">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Completadas</p>
                        <h4 class="mb-0"><?= $stats['by_status']['completed'] ?? 0 ?></h4>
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
                        <p class="text-muted mb-0 small">Km Totales</p>
                        <h4 class="mb-0"><?= number_format($stats['total_km']) ?></h4>
                    </div>
                    <i class="bi bi-speedometer2 fs-3 text-info opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card warning">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-0 small">Ingresos</p>
                        <h4 class="mb-0">$<?= number_format($stats['total_revenue'], 0) ?></h4>
                    </div>
                    <i class="bi bi-currency-dollar fs-3 text-warning opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($activeRentals)): ?>
<!-- Active Rentals Alert -->
<div class="card border-primary mb-4">
    <div class="card-header bg-primary text-white">
        <i class="bi bi-key me-2"></i>Vehículos en Renta (<?= count($activeRentals) ?>)
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Vehículo</th>
                        <th>Cliente</th>
                        <th>Fecha Salida</th>
                        <th>Km Inicial</th>
                        <th>Tarifa/Km</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activeRentals as $rental): ?>
                    <tr>
                        <td>
                            <strong class="text-primary"><?= htmlspecialchars($rental['vehicle']['plate'] ?? 'N/A') ?></strong><br>
                            <small class="text-muted"><?= htmlspecialchars(($rental['vehicle']['brand'] ?? '') . ' ' . ($rental['vehicle']['model'] ?? '')) ?></small>
                        </td>
                        <td>
                            <strong><?= htmlspecialchars($rental['client_name']) ?></strong><br>
                            <small class="text-muted"><?= htmlspecialchars($rental['client_phone'] ?? '') ?></small>
                        </td>
                        <td><?= date('d/m/Y H:i', strtotime($rental['checkout_date'] . ' ' . ($rental['checkout_time'] ?? ''))) ?></td>
                        <td><?= number_format($rental['km_initial']) ?> km</td>
                        <td>$<?= number_format($rental['rate_per_km'], 2) ?></td>
                        <td class="text-end">
                            <button class="btn btn-sm btn-outline-secondary me-1" onclick="viewRental('<?= $rental['id'] ?>')" title="Ver detalles">
                                <i class="bi bi-eye"></i>
                            </button>
                            <?php if ($canCheckin): ?>
                            <button class="btn btn-sm btn-primary" onclick="openCheckin('<?= $rental['id'] ?>')" title="Check-in">
                                <i class="bi bi-box-arrow-in-left me-1"></i>Check-in
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Filters -->
<div class="card mb-4">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small text-muted">Estado</label>
                <select class="form-select" id="filterStatus">
                    <option value="">Todos los estados</option>
                    <?php foreach (RentalManager::STATUSES as $key => $status): ?>
                        <option value="<?= $key ?>"><?= $status['name'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small text-muted">Buscar</label>
                <input type="text" class="form-control" id="searchInput" placeholder="Cliente, placa, vehículo...">
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted">Vehículo</label>
                <select class="form-select" id="filterVehicle">
                    <option value="">Todos</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="button" class="btn btn-outline-secondary w-100" id="clearFilters">
                    <i class="bi bi-x-lg me-1"></i>Limpiar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Rentals Table -->
<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover" id="rentalsTable">
                <thead>
                    <tr>
                        <th>Salida</th>
                        <th>Tipo</th>
                        <th>Vehículo</th>
                        <th>Cliente/Responsable</th>
                        <th>Retorno</th>
                        <th>Km</th>
                        <th>Total</th>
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

<!-- Check-out Modal -->
<div class="modal fade" id="checkoutModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="" id="checkoutForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" value="checkout">
                <input type="hidden" name="trip_type" id="trip_type_value" value="rental">
                
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="bi bi-box-arrow-right me-2"></i>Nueva Salida
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="row g-3">
                        <!-- Tipo de Salida - 3 Botones Grandes -->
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
                                    <button type="button" class="btn btn-outline-secondary w-100 py-3 trip-type-btn" data-type="other">
                                        <i class="bi bi-three-dots d-block fs-3 mb-1"></i>
                                        <span class="fw-bold">Otro</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Vehículo -->
                        <div class="col-12">
                            <label for="checkout_vehicle_id" class="form-label">Vehículo <span class="text-danger">*</span></label>
                            <select class="form-select" id="checkout_vehicle_id" name="vehicle_id" required>
                                <option value="">Seleccionar vehículo disponible...</option>
                                <?php foreach ($availableVehicles as $v): ?>
                                    <option value="<?= $v['id'] ?>" 
                                            data-mileage="<?= $v['mileage'] ?>" 
                                            data-rate="<?= $v['rate_per_km'] ?? 0 ?>">
                                        <?= htmlspecialchars($v['plate'] . ' - ' . $v['brand'] . ' ' . $v['model']) ?>
                                        (<?= number_format($v['mileage']) ?> km)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Datos del cliente (solo para rentas) -->
                        <div class="col-12" id="clientSection">
                            <hr class="my-2">
                            <h6 class="text-muted"><i class="bi bi-person me-2"></i>Datos del Cliente</h6>
                        </div>
                        
                        <div class="col-md-6 client-field">
                            <label for="client_name" class="form-label">Nombre <span class="text-danger client-required">*</span></label>
                            <input type="text" class="form-control" id="client_name" name="client_name" required>
                        </div>
                        
                        <div class="col-md-6 client-field">
                            <label for="client_phone" class="form-label">Teléfono</label>
                            <input type="tel" class="form-control" id="client_phone" name="client_phone">
                        </div>
                        
                        <div class="col-md-6 client-field">
                            <label for="client_email" class="form-label">Email</label>
                            <input type="email" class="form-control" id="client_email" name="client_email">
                        </div>
                        
                        <div class="col-md-6 client-field">
                            <label for="client_document" class="form-label">Documento / Licencia</label>
                            <input type="text" class="form-control" id="client_document" name="client_document">
                        </div>
                        
                        <!-- Datos de uso interno (Diligencia/Otro) -->
                        <div class="col-12 internal-section" style="display: none;">
                            <hr class="my-2">
                            <h6 class="text-muted"><i class="bi bi-signpost-2 me-2"></i>Información del Viaje</h6>
                        </div>
                        
                        <div class="col-md-6 internal-field" style="display: none;">
                            <label for="responsible_name" class="form-label">Responsable <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="responsible_name" name="responsible_name" placeholder="Nombre del responsable">
                        </div>
                        
                        <div class="col-md-6 internal-field" style="display: none;">
                            <label for="destination" class="form-label">Destino</label>
                            <select class="form-select" id="destination" name="destination">
                                <option value="">Seleccionar destino...</option>
                                <?php foreach ($tripDestinations as $dest): ?>
                                    <option value="<?= htmlspecialchars($dest) ?>"><?= htmlspecialchars($dest) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6 internal-field" style="display: none;">
                            <label for="purpose" class="form-label">Propósito</label>
                            <select class="form-select" id="purpose" name="purpose">
                                <option value="">Seleccionar propósito...</option>
                                <?php foreach ($tripPurposes as $purp): ?>
                                    <option value="<?= htmlspecialchars($purp) ?>"><?= htmlspecialchars($purp) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6 internal-field" style="display: none;">
                            <label for="custom_notes" class="form-label">Descripción adicional</label>
                            <input type="text" class="form-control" id="custom_notes" name="custom_notes" placeholder="Detalles adicionales...">
                        </div>
                        
                        <!-- Datos de salida -->
                        <div class="col-12">
                            <hr class="my-2">
                            <h6 class="text-muted"><i class="bi bi-calendar-event me-2"></i>Datos de Salida</h6>
                        </div>
                        
                        <div class="col-md-3">
                            <label for="checkout_date" class="form-label">Fecha</label>
                            <input type="date" class="form-control" id="checkout_date" name="checkout_date" value="<?= date('Y-m-d') ?>">
                        </div>
                        
                        <div class="col-md-3">
                            <label for="checkout_time" class="form-label">Hora</label>
                            <input type="time" class="form-control" id="checkout_time" name="checkout_time" value="<?= date('H:i') ?>">
                        </div>
                        
                        <div class="col-md-3">
                            <label for="km_initial" class="form-label">Km Inicial</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="km_initial" name="km_initial" min="0">
                                <span class="input-group-text">km</span>
                            </div>
                        </div>
                        
                        <div class="col-md-3 rental-rate-field">
                            <label for="rate_per_km" class="form-label">Tarifa/Km</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="rate_per_km" name="rate_per_km" step="0.01" min="0">
                            </div>
                        </div>
                        
                        <div class="col-12">
                            <label for="notes_checkout" class="form-label">Notas de salida</label>
                            <textarea class="form-control" id="notes_checkout" name="notes" rows="2" placeholder="Observaciones sobre el estado del vehículo..."></textarea>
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

<!-- Check-in Modal -->
<div class="modal fade" id="checkinModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="" id="checkinForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" value="checkin">
                <input type="hidden" name="rental_id" id="checkin_rental_id" value="">
                
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="bi bi-box-arrow-in-left me-2"></i>Check-in (Retorno)
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <!-- Rental Info -->
                    <div class="alert alert-info mb-3" id="checkinRentalInfo">
                        <!-- Se llena dinámicamente -->
                    </div>
                    
                    <div class="row g-3">
                        <!-- Seleccionar renta activa -->
                        <div class="col-12" id="selectRentalGroup">
                            <label for="select_rental" class="form-label">Seleccionar Renta Activa <span class="text-danger">*</span></label>
                            <select class="form-select" id="select_rental">
                                <option value="">Seleccionar...</option>
                                <?php foreach ($activeRentals as $r): ?>
                                    <option value="<?= $r['id'] ?>" 
                                            data-km="<?= $r['km_initial'] ?>"
                                            data-rate="<?= $r['rate_per_km'] ?>"
                                            data-client="<?= htmlspecialchars($r['client_name']) ?>"
                                            data-vehicle="<?= htmlspecialchars(($r['vehicle']['plate'] ?? '') . ' - ' . ($r['vehicle']['brand'] ?? '') . ' ' . ($r['vehicle']['model'] ?? '')) ?>">
                                        <?= htmlspecialchars(($r['vehicle']['plate'] ?? 'N/A') . ' - ' . $r['client_name']) ?>
                                        (Km: <?= number_format($r['km_initial']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Datos de retorno -->
                        <div class="col-md-3">
                            <label for="checkin_date" class="form-label">Fecha Retorno</label>
                            <input type="date" class="form-control" id="checkin_date" name="checkin_date" value="<?= date('Y-m-d') ?>">
                        </div>
                        
                        <div class="col-md-3">
                            <label for="checkin_time" class="form-label">Hora Retorno</label>
                            <input type="time" class="form-control" id="checkin_time" name="checkin_time" value="<?= date('H:i') ?>">
                        </div>
                        
                        <div class="col-md-6">
                            <label for="km_final" class="form-label">Km Final <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="km_final" name="km_final" min="0" required>
                                <span class="input-group-text">km</span>
                            </div>
                        </div>
                        
                        <!-- Cálculo de costos -->
                        <div class="col-12">
                            <div class="card border">
                                <div class="card-header bg-transparent border-bottom">
                                    <i class="bi bi-calculator me-2"></i>Cálculo de Costos
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label small text-muted">Km Recorridos</label>
                                            <div class="fs-4 fw-bold text-primary" id="km_traveled_display">0 km</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small text-muted">Tarifa/Km</label>
                                            <div class="fs-4" id="rate_display">$0.00</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small text-muted">Costo Renta</label>
                                            <div class="fs-4 fw-bold text-success" id="rental_cost_display">$0.00</div>
                                        </div>
                                    </div>
                                    
                                    <hr>
                                    
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="additional_charges" class="form-label">Aportes Adicionales (+)</label>
                                            <div class="input-group">
                                                <span class="input-group-text">$</span>
                                                <input type="number" class="form-control" id="additional_charges" name="additional_charges" step="0.01" min="0" value="0">
                                            </div>
                                            <input type="text" class="form-control form-control-sm mt-1" name="additional_charges_description" placeholder="Descripción (gasolina, peajes, etc.)">
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label for="discounts" class="form-label">Gastos a Reembolsar (-)</label>
                                            <div class="input-group">
                                                <span class="input-group-text">$</span>
                                                <input type="number" class="form-control" id="discounts" name="discounts" step="0.01" min="0" value="0">
                                            </div>
                                            <input type="text" class="form-control form-control-sm mt-1" name="discounts_description" placeholder="Descripción (descuento, reembolso, etc.)">
                                        </div>
                                    </div>
                                    
                                    <hr>
                                    
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="fs-5">TOTAL A PAGAR:</span>
                                        <span class="fs-3 fw-bold text-success" id="total_amount_display">$0.00</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-12">
                            <label for="notes_checkin" class="form-label">Notas de retorno</label>
                            <textarea class="form-control" id="notes_checkin" name="notes" rows="2" placeholder="Observaciones sobre el estado del vehículo al retorno..."></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="checkinSubmitBtn" disabled>
                        <i class="bi bi-box-arrow-in-left me-2"></i>Registrar Retorno
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View Rental Modal -->
<div class="modal fade" id="viewRentalModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-key me-2"></i>
                    <span id="viewRentalTitle">Detalles de la Renta</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="viewRentalContent">
                <!-- Content loaded dynamically -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <?php if ($canCheckin): ?>
                <button type="button" class="btn btn-primary d-none" id="viewCheckinBtn">
                    <i class="bi bi-box-arrow-in-left me-2"></i>Check-in
                </button>
                <button type="button" class="btn btn-danger d-none" id="viewCancelBtn">
                    <i class="bi bi-x-circle me-2"></i>Cancelar Renta
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Cancel Rental Modal -->
<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="rental_id" id="cancelRentalId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title text-danger">
                        <i class="bi bi-x-circle me-2"></i>Cancelar Renta
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <p>¿Estás seguro de cancelar esta renta?</p>
                    <p class="text-warning"><i class="bi bi-exclamation-triangle me-1"></i>El vehículo volverá a estar disponible.</p>
                    <div class="mb-3">
                        <label for="cancelReason" class="form-label">Motivo de cancelación</label>
                        <textarea class="form-control" id="cancelReason" name="reason" rows="2" placeholder="Ingrese el motivo..."></textarea>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Volver</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-x-circle me-2"></i>Confirmar Cancelación
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$baseUrl = BASE_URL;
$canCheckinJs = $canCheckin ? 'true' : 'false';
$rentalStatuses = json_encode(RentalManager::STATUSES);
$tripTypes = json_encode(RentalManager::TRIP_TYPES);
$activeRentalsJson = json_encode($activeRentals);

$extraScripts = <<<HTML
<script>
    const canCheckin = {$canCheckinJs};
    const rentalStatuses = {$rentalStatuses};
    const tripTypes = {$tripTypes};
    const activeRentals = {$activeRentalsJson};
    
    let rentalsTable;
    let currentRentalData = null;
    let checkinData = { km_initial: 0, rate_per_km: 0 };
    
    const checkoutModal = new bootstrap.Modal(document.getElementById('checkoutModal'));
    const checkinModal = new bootstrap.Modal(document.getElementById('checkinModal'));
    const viewRentalModal = new bootstrap.Modal(document.getElementById('viewRentalModal'));
    const cancelModal = new bootstrap.Modal(document.getElementById('cancelModal'));
    
    // Handle trip type change with buttons
    document.querySelectorAll('.trip-type-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const tripType = this.dataset.type;
            document.getElementById('trip_type_value').value = tripType;
            
            // Update button styles
            document.querySelectorAll('.trip-type-btn').forEach(b => {
                b.classList.remove('active', 'btn-success', 'btn-info', 'btn-secondary');
                b.classList.add('btn-outline-' + (b.dataset.type === 'rental' ? 'success' : b.dataset.type === 'errand' ? 'info' : 'secondary'));
            });
            
            // Set active button
            this.classList.remove('btn-outline-success', 'btn-outline-info', 'btn-outline-secondary');
            this.classList.add('active', tripType === 'rental' ? 'btn-success' : tripType === 'errand' ? 'btn-info' : 'btn-secondary');
            
            const isRental = tripType === 'rental';
            
            // Show/hide client section
            document.getElementById('clientSection').style.display = isRental ? '' : 'none';
            document.querySelectorAll('.client-field').forEach(el => {
                el.style.display = isRental ? '' : 'none';
            });
            
            // Show/hide internal section
            document.querySelector('.internal-section').style.display = isRental ? 'none' : '';
            document.querySelectorAll('.internal-field').forEach(el => {
                el.style.display = isRental ? 'none' : '';
            });
            
            // Show/hide rate field
            document.querySelector('.rental-rate-field').style.display = isRental ? '' : 'none';
            
            // Update required attributes
            const clientNameInput = document.getElementById('client_name');
            const responsibleInput = document.getElementById('responsible_name');
            
            if (isRental) {
                clientNameInput.setAttribute('required', 'required');
                responsibleInput.removeAttribute('required');
            } else {
                clientNameInput.removeAttribute('required');
                responsibleInput.setAttribute('required', 'required');
            }
        });
    });
    
    // Initialize DataTable
    $(document).ready(function() {
        rentalsTable = $('#rentalsTable').DataTable({
            processing: true,
            serverSide: false,
            ajax: {
                url: '{$baseUrl}/api/rentals.php?action=datatable',
                dataSrc: 'data'
            },
            columns: [
                { data: 'checkout_formatted' },
                { data: 'trip_type_badge' },
                { 
                    data: null,
                    render: function(data, type, row) {
                        return '<strong class="text-primary">' + row.vehicle_plate + '</strong><br>' +
                               '<small class="text-muted">' + row.vehicle_name + '</small>';
                    }
                },
                { 
                    data: 'client_name',
                    render: function(data, type, row) {
                        let html = '<strong>' + data + '</strong>';
                        if (row.client_phone) {
                            html += '<br><small class="text-muted">' + row.client_phone + '</small>';
                        }
                        return html;
                    }
                },
                { data: 'checkin_formatted' },
                { data: 'km_info' },
                { data: 'total_formatted' },
                { data: 'status_badge' },
                {
                    data: null,
                    orderable: false,
                    className: 'text-end',
                    render: function(data, type, row) {
                        let html = '<button class="btn btn-sm btn-outline-secondary me-1" onclick="viewRental(\'' + row.id + '\')" title="Ver detalles"><i class="bi bi-eye"></i></button>';
                        if (canCheckin && row.status === 'active') {
                            html += '<button class="btn btn-sm btn-primary me-1" onclick="openCheckin(\'' + row.id + '\')" title="Retorno"><i class="bi bi-box-arrow-in-left"></i></button>';
                            html += '<button class="btn btn-sm btn-outline-danger" onclick="cancelRental(\'' + row.id + '\')" title="Cancelar"><i class="bi bi-x-circle"></i></button>';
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
        $('#filterStatus').on('change', reloadTable);
        $('#filterVehicle').on('change', reloadTable);
        
        $('#searchInput').on('keyup', function() {
            rentalsTable.search(this.value).draw();
        });
        
        $('#clearFilters').on('click', function() {
            $('#filterStatus, #filterVehicle').val('');
            $('#searchInput').val('');
            reloadTable();
        });
    });
    
    function reloadTable() {
        const status = $('#filterStatus').val();
        const vehicleId = $('#filterVehicle').val();
        
        let url = '{$baseUrl}/api/rentals.php?action=datatable';
        if (status) url += '&status=' + status;
        if (vehicleId) url += '&vehicle_id=' + vehicleId;
        
        rentalsTable.ajax.url(url).load();
    }
    
    // Checkout - Auto-fill vehicle data
    $('#checkout_vehicle_id').on('change', function() {
        const selected = this.options[this.selectedIndex];
        const mileage = selected.dataset.mileage || 0;
        const rate = selected.dataset.rate || 0;
        
        $('#km_initial').val(mileage);
        $('#rate_per_km').val(rate);
    });
    
    // Checkin - Select rental
    $('#select_rental').on('change', function() {
        const selected = this.options[this.selectedIndex];
        
        if (!this.value) {
            $('#checkin_rental_id').val('');
            $('#checkinRentalInfo').html('<em>Seleccione una renta activa</em>');
            $('#checkinSubmitBtn').prop('disabled', true);
            checkinData = { km_initial: 0, rate_per_km: 0 };
            calculateCheckinTotal();
            return;
        }
        
        $('#checkin_rental_id').val(this.value);
        checkinData.km_initial = parseInt(selected.dataset.km) || 0;
        checkinData.rate_per_km = parseFloat(selected.dataset.rate) || 0;
        
        $('#checkinRentalInfo').html(
            '<strong>Vehículo:</strong> ' + selected.dataset.vehicle + '<br>' +
            '<strong>Cliente:</strong> ' + selected.dataset.client + '<br>' +
            '<strong>Km Inicial:</strong> ' + formatNumber(checkinData.km_initial) + ' km | ' +
            '<strong>Tarifa:</strong> ' + formatMoney(checkinData.rate_per_km) + '/km'
        );
        
        $('#km_final').attr('min', checkinData.km_initial);
        $('#rate_display').text(formatMoney(checkinData.rate_per_km));
        $('#checkinSubmitBtn').prop('disabled', false);
        
        calculateCheckinTotal();
    });
    
    // Checkin - Calculate totals
    $('#km_final, #additional_charges, #discounts').on('input', calculateCheckinTotal);
    
    function calculateCheckinTotal() {
        const kmFinal = parseInt($('#km_final').val()) || 0;
        const kmTraveled = Math.max(0, kmFinal - checkinData.km_initial);
        const rentalCost = kmTraveled * checkinData.rate_per_km;
        const additionalCharges = parseFloat($('#additional_charges').val()) || 0;
        const discounts = parseFloat($('#discounts').val()) || 0;
        const total = rentalCost + additionalCharges - discounts;
        
        $('#km_traveled_display').text(formatNumber(kmTraveled) + ' km');
        $('#rental_cost_display').text(formatMoney(rentalCost));
        $('#total_amount_display').text(formatMoney(total));
    }
    
    // Open checkin for specific rental
    function openCheckin(rentalId) {
        $('#select_rental').val(rentalId).trigger('change');
        checkinModal.show();
    }
    
    // View rental details
    async function viewRental(id) {
        try {
            const response = await fetch('{$baseUrl}/api/rentals.php?id=' + id);
            const data = await response.json();
            
            if (!data.success) {
                showToast(data.message, 'danger');
                return;
            }
            
            const r = data.rental;
            currentRentalData = r;
            
            const statusInfo = rentalStatuses[r.status] || { name: r.status, color: 'secondary' };
            
            // Trip type info
            const tripTypes = {
                'rental': { name: 'Renta', color: 'success', icon: 'car-front' },
                'transfer': { name: 'Traslado', color: 'info', icon: 'people' },
                'delivery': { name: 'Entrega/Recol.', color: 'warning', icon: 'box-seam' },
                'shopping': { name: 'Compras', color: 'secondary', icon: 'cart3' },
                'admin': { name: 'Administrativo', color: 'dark', icon: 'briefcase' },
                'personal': { name: 'Personal', color: 'primary', icon: 'person' },
                'other': { name: 'Otro', color: 'light', icon: 'three-dots' }
            };
            const tripType = r.trip_type || 'rental';
            const tripInfo = tripTypes[tripType] || tripTypes['rental'];
            const clientLabel = tripType === 'rental' ? 'Cliente' : 'Responsable';
            
            let html = '<div class="row g-4">';
            
            // Columna izquierda
            html += '<div class="col-md-6">';
            html += '<h6 class="text-muted mb-3"><i class="bi bi-truck me-2"></i>Vehículo</h6>';
            html += '<table class="table table-sm">';
            html += '<tr><th>Placa</th><td><strong class="text-primary">' + (r.vehicle?.plate || 'N/A') + '</strong></td></tr>';
            html += '<tr><th>Vehículo</th><td>' + (r.vehicle?.brand || '') + ' ' + (r.vehicle?.model || '') + '</td></tr>';
            html += '</table>';
            
            html += '<h6 class="text-muted mb-3 mt-4"><i class="bi bi-person me-2"></i>' + clientLabel + '</h6>';
            html += '<table class="table table-sm">';
            html += '<tr><th>Nombre</th><td><strong>' + r.client_name + '</strong></td></tr>';
            if (tripType === 'rental') {
                html += '<tr><th>Teléfono</th><td>' + (r.client_phone || 'N/A') + '</td></tr>';
                html += '<tr><th>Email</th><td>' + (r.client_email || 'N/A') + '</td></tr>';
                html += '<tr><th>Documento</th><td>' + (r.client_document || 'N/A') + '</td></tr>';
            }
            html += '</table>';
            html += '</div>';
            
            // Columna derecha
            html += '<div class="col-md-6">';
            html += '<h6 class="text-muted mb-3"><i class="bi bi-calendar me-2"></i>Información de Salida</h6>';
            html += '<table class="table table-sm">';
            html += '<tr><th>Tipo</th><td><span class="badge bg-' + tripInfo.color + '"><i class="bi bi-' + tripInfo.icon + ' me-1"></i>' + tripInfo.name + '</span></td></tr>';
            html += '<tr><th>Estado</th><td><span class="badge bg-' + statusInfo.color + '">' + statusInfo.name + '</span></td></tr>';
            html += '<tr><th>Salida</th><td>' + formatDate(r.checkout_date) + ' ' + (r.checkout_time || '') + '</td></tr>';
            html += '<tr><th>Km Inicial</th><td>' + formatNumber(r.km_initial) + ' km</td></tr>';
            html += '<tr><th>Tarifa/Km</th><td>' + formatMoney(r.rate_per_km) + '</td></tr>';
            
            if (r.status === 'completed') {
                html += '<tr><th>Retorno</th><td>' + formatDate(r.checkin_date) + ' ' + (r.checkin_time || '') + '</td></tr>';
                html += '<tr><th>Km Final</th><td>' + formatNumber(r.km_final) + ' km</td></tr>';
                html += '<tr><th>Km Recorridos</th><td><strong class="text-primary">' + formatNumber(r.km_traveled) + ' km</strong></td></tr>';
            }
            html += '</table>';
            
            if (r.status === 'completed') {
                const costLabel = tripType === 'rental' ? 'Costo Renta' : 'Costo Operación';
                html += '<h6 class="text-muted mb-3 mt-4"><i class="bi bi-cash me-2"></i>Financiero</h6>';
                html += '<table class="table table-sm">';
                html += '<tr><th>' + costLabel + '</th><td class="text-end">' + formatMoney(r.rental_cost) + '</td></tr>';
                if (r.additional_charges > 0) {
                    html += '<tr><th>Adicionales</th><td class="text-end">+' + formatMoney(r.additional_charges) + '</td></tr>';
                }
                if (r.discounts > 0) {
                    html += '<tr><th>Descuentos</th><td class="text-end">-' + formatMoney(r.discounts) + '</td></tr>';
                }
                html += '<tr class="table-success"><th><strong>TOTAL</strong></th><td class="text-end"><strong>' + formatMoney(r.total_amount) + '</strong></td></tr>';
                html += '</table>';
            }
            html += '</div>';
            html += '</div>';
            
            // Notas
            if (r.notes_checkout || r.notes_checkin) {
                html += '<hr><div class="row"><div class="col-12">';
                if (r.notes_checkout) {
                    html += '<p class="mb-1"><strong>Notas de salida:</strong> ' + r.notes_checkout + '</p>';
                }
                if (r.notes_checkin) {
                    html += '<p class="mb-0"><strong>Notas de retorno:</strong> ' + r.notes_checkin + '</p>';
                }
                html += '</div></div>';
            }
            
            const titleSuffix = tripInfo.name + ' - ' + r.client_name;
            document.getElementById('viewRentalTitle').textContent = r.vehicle?.plate + ' - ' + titleSuffix;
            document.getElementById('viewRentalContent').innerHTML = html;
            
            // Show/hide action buttons
            const checkinBtn = document.getElementById('viewCheckinBtn');
            const cancelBtn = document.getElementById('viewCancelBtn');
            
            if (checkinBtn && cancelBtn) {
                if (r.status === 'active') {
                    checkinBtn.classList.remove('d-none');
                    cancelBtn.classList.remove('d-none');
                } else {
                    checkinBtn.classList.add('d-none');
                    cancelBtn.classList.add('d-none');
                }
            }
            
            viewRentalModal.show();
        } catch (error) {
            showToast('Error al cargar los datos', 'danger');
            console.error(error);
        }
    }
    
    // Checkin from view modal
    document.getElementById('viewCheckinBtn')?.addEventListener('click', function() {
        if (currentRentalData) {
            viewRentalModal.hide();
            setTimeout(() => openCheckin(currentRentalData.id), 300);
        }
    });
    
    // Cancel from view modal
    document.getElementById('viewCancelBtn')?.addEventListener('click', function() {
        if (currentRentalData) {
            viewRentalModal.hide();
            setTimeout(() => cancelRental(currentRentalData.id), 300);
        }
    });
    
    // Cancel rental
    function cancelRental(id) {
        document.getElementById('cancelRentalId').value = id;
        document.getElementById('cancelReason').value = '';
        cancelModal.show();
    }
    
    // Format date helper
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
