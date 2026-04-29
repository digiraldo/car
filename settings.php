<?php
/**
 * settings.php - Configuración del Sistema
 * 
 * Panel de configuración para ajustes generales del sistema.
 * Solo accesible para Owner y Primary Admin.
 */
require_once __DIR__ . '/config.php';

// Verificar autenticación
Middleware::requireAuth();

// Solo Owner y Primary Admin pueden acceder
$isOwner = Middleware::isOwner();
$selectedArea = Middleware::getSelectedArea();
$contextualRole = Middleware::getUserRoleInSelectedArea();

if (!$isOwner && $contextualRole !== 'primary_admin') {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

// Instanciar managers
$tripConfigManager = new TripConfigManager();
$backupManager = new BackupManager();
$notificationManager = new NotificationManager();

// Obtener estadísticas de backups (solo para Owner)
$backupStats = $isOwner ? $backupManager->getStats() : null;
$backups = $isOwner ? $backupManager->list() : [];

// Obtener configuración actual
$config = $tripConfigManager->getConfig();
$destinations = $config['destinations'] ?? [];
$purposes = $config['purposes'] ?? [];
$vehicleExpenses = $config['vehicle_expenses'] ?? [];
$allowCustomDestination = $config['allow_custom_destination'] ?? true;
$allowCustomPurpose = $config['allow_custom_purpose'] ?? true;
$blockRentalsOnOverdueMaintenanceKm = $config['block_rentals_on_overdue_maintenance_km'] ?? false;
$notificationsEmailEnabled = $config['notifications_email_enabled'] ?? false;
$notificationsEmailRecipient = $config['notifications_email_recipient'] ?? '';
$notificationsEmailEvents = $config['notifications_email_events'] ?? 'maintenance_overdue_km';
$notificationsWpPostSmtpEndpoint = $config['notifications_wp_postsmtp_endpoint'] ?? '';
$notificationsWpPostSmtpToken = $config['notifications_wp_postsmtp_token'] ?? '';
$notificationsAllowSelfSignedSsl = $config['notifications_allow_self_signed_ssl'] ?? false;

// Procesar acciones POST
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verificar CSRF
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = 'Token de seguridad inválido';
        $messageType = 'danger';
    } else {
        $action = $_POST['action'] ?? '';
        
        switch ($action) {
            case 'add_destination':
                $result = $tripConfigManager->addDestination($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'remove_destination':
                $result = $tripConfigManager->removeDestination($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'add_purpose':
                $result = $tripConfigManager->addPurpose($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'remove_purpose':
                $result = $tripConfigManager->removePurpose($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'add_expense':
                $result = $tripConfigManager->addVehicleExpense($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'remove_expense':
                $result = $tripConfigManager->removeVehicleExpense($_POST['value'] ?? '');
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;
                
            case 'update_settings':
                $result = $tripConfigManager->updateConfig([
                    'allow_custom_destination' => isset($_POST['allow_custom_destination']),
                    'allow_custom_purpose' => isset($_POST['allow_custom_purpose']),
                    'block_rentals_on_overdue_maintenance_km' => isset($_POST['block_rentals_on_overdue_maintenance_km']),
                    'notifications_email_enabled' => isset($_POST['notifications_email_enabled']),
                    'notifications_email_recipient' => trim((string)($_POST['notifications_email_recipient'] ?? '')),
                    'notifications_email_events' => trim((string)($_POST['notifications_email_events'] ?? '')),
                    'notifications_wp_postsmtp_endpoint' => trim((string)($_POST['notifications_wp_postsmtp_endpoint'] ?? '')),
                    'notifications_wp_postsmtp_token' => trim((string)($_POST['notifications_wp_postsmtp_token'] ?? '')),
                    'notifications_allow_self_signed_ssl' => isset($_POST['notifications_allow_self_signed_ssl'])
                ]);
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'danger';
                break;

            case 'test_notification_email':
                $result = $notificationManager->sendTestEmail();
                $message = $result['message'] ?? 'Resultado de prueba no disponible';
                $messageType = ($result['success'] ?? false) ? 'success' : 'danger';
                break;

            case 'recalculate_maintenance_alerts':
                $jsonHandler = new JsonHandler();
                $selectedAreaId = $_SESSION['selected_area_id'] ?? null;
                $selectedArea = Middleware::getSelectedArea();

                $allVehicles = $jsonHandler->read('vehicles') ?? [];
                $occupiedVehicles = [];

                if ($selectedAreaId) {
                    $areaVehicleIds = $selectedArea['vehicles'] ?? [];
                    foreach ($allVehicles as $v) {
                        if (in_array($v['id'], $areaVehicleIds, true) && in_array($v['status'] ?? '', ['rented', 'maintenance', 'unavailable'], true)) {
                            $occupiedVehicles[] = $v;
                        }
                    }
                } else {
                    foreach ($allVehicles as $v) {
                        if (in_array($v['status'] ?? '', ['rented', 'maintenance', 'unavailable'], true)) {
                            $occupiedVehicles[] = $v;
                        }
                    }
                }

                $vehicleMileageMap = [];
                foreach ($allVehicles as $v) {
                    $vehicleMileageMap[$v['id']] = [
                        'plate' => $v['plate'] ?? 'Sin placa',
                        'brand' => $v['brand'] ?? '',
                        'model' => $v['model'] ?? '',
                        'mileage' => (int)($v['mileage'] ?? 0)
                    ];
                }

                $maintenanceMileageAlertsDue = [];
                $maintenanceMileageAlertsOverdue = [];
                $maintenanceMileageProgrammed = [];
                $rentalsData = $jsonHandler->read('rentals') ?? [];
                foreach ($rentalsData as $r) {
                    if (($r['trip_type'] ?? '') !== 'maintenance' || ($r['status'] ?? '') !== 'returned') {
                        continue;
                    }

                    $vehicleId = $r['vehicle_id'] ?? '';
                    if (!isset($vehicleMileageMap[$vehicleId])) {
                        continue;
                    }

                    $currentMileage = $vehicleMileageMap[$vehicleId]['mileage'];
                    $dueMin = $r['maintenance']['next_service_due_odometer_min'] ?? null;
                    $dueMax = $r['maintenance']['next_service_due_odometer_max'] ?? null;

                    if ($dueMin !== null) {
                        $dueMin = (int)$dueMin;
                    }
                    if ($dueMax !== null) {
                        $dueMax = (int)$dueMax;
                    }

                    if ($dueMin === null && $dueMax === null) {
                        continue;
                    }

                    $alertItem = [
                        'vehicle_id' => $vehicleId,
                        'plate' => $vehicleMileageMap[$vehicleId]['plate'],
                        'vehicle_name' => trim($vehicleMileageMap[$vehicleId]['brand'] . ' ' . $vehicleMileageMap[$vehicleId]['model']),
                        'current_mileage' => $currentMileage,
                        'due_min' => $dueMin,
                        'due_max' => $dueMax
                    ];

                    if ($dueMax !== null && $currentMileage >= $dueMax) {
                        $maintenanceMileageAlertsOverdue[$vehicleId] = $alertItem;
                        continue;
                    }

                    if ($dueMin !== null && $currentMileage >= $dueMin) {
                        $maintenanceMileageAlertsDue[$vehicleId] = $alertItem;
                        continue;
                    }

                    // Aún no llega al km de aviso: queda programado
                    $maintenanceMileageProgrammed[$vehicleId] = $alertItem;
                }

                $maintenanceMileageAlertsDue = array_values($maintenanceMileageAlertsDue);
                $maintenanceMileageAlertsOverdue = array_values($maintenanceMileageAlertsOverdue);
                $maintenanceMileageProgrammed = array_values($maintenanceMileageProgrammed);

                $syncResult = $notificationManager->syncVehicleNotifications(
                    $occupiedVehicles,
                    $maintenanceMileageAlertsDue,
                    $maintenanceMileageAlertsOverdue,
                    $selectedAreaId,
                    $maintenanceMileageProgrammed
                );

                if (($syncResult['success'] ?? false) === true) {
                    $message = 'Alertas recalculadas. Programados: ' . count($maintenanceMileageProgrammed)
                        . ' | Due: ' . count($maintenanceMileageAlertsDue)
                        . ' | Overdue: ' . count($maintenanceMileageAlertsOverdue)
                        . ' | Creadas: ' . (int)($syncResult['created'] ?? 0)
                        . ' | Actualizadas: ' . (int)($syncResult['updated'] ?? 0)
                        . ' | Desactivadas: ' . (int)($syncResult['deactivated'] ?? 0);
                    $messageType = 'success';
                } else {
                    $message = 'No se pudieron recalcular las alertas de mantenimiento';
                    $messageType = 'danger';
                }
                break;
        }
        
        // Recargar configuración
        if ($messageType === 'success') {
            $config = $tripConfigManager->getConfig();
            $destinations = $config['destinations'] ?? [];
            $purposes = $config['purposes'] ?? [];
            $vehicleExpenses = $config['vehicle_expenses'] ?? [];
            $allowCustomDestination = $config['allow_custom_destination'] ?? true;
            $allowCustomPurpose = $config['allow_custom_purpose'] ?? true;
            $blockRentalsOnOverdueMaintenanceKm = $config['block_rentals_on_overdue_maintenance_km'] ?? false;
            $notificationsEmailEnabled = $config['notifications_email_enabled'] ?? false;
            $notificationsEmailRecipient = $config['notifications_email_recipient'] ?? '';
            $notificationsEmailEvents = $config['notifications_email_events'] ?? 'maintenance_overdue_km';
            $notificationsWpPostSmtpEndpoint = $config['notifications_wp_postsmtp_endpoint'] ?? '';
            $notificationsWpPostSmtpToken = $config['notifications_wp_postsmtp_token'] ?? '';
            $notificationsAllowSelfSignedSsl = $config['notifications_allow_self_signed_ssl'] ?? false;
        }
    }
}

$pageTitle = 'Configuración';
include ROOT_PATH . '/views/layout/header.php';
?>

<!-- Estilos personalizados para la página de configuración -->
<style>
/* Popover de auditoría - estilos modernos */
.audit-popover {
    --bs-popover-max-width: 280px;
    --bs-popover-border-color: var(--bs-border-color);
    --bs-popover-header-bg: var(--bs-tertiary-bg);
    --bs-popover-body-padding-x: 0.75rem;
    --bs-popover-body-padding-y: 0.5rem;
}

.audit-popover .popover-header {
    font-size: 0.8rem;
    font-weight: 600;
    border-bottom: 1px solid var(--bs-border-color);
}

.audit-popover .popover-body ul {
    padding-left: 0;
}

.audit-popover .popover-body li {
    padding: 0.25rem 0;
    border-bottom: 1px solid var(--bs-border-color-translucent);
}

.audit-popover .popover-body li:last-child {
    border-bottom: none;
}

/* Badge interactivo para popovers */
[data-bs-toggle="popover"] {
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

[data-bs-toggle="popover"]:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}
</style>

<div class="container-fluid py-4">
    <!-- Encabezado -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">
                <i class="bi bi-gear text-primary me-2"></i>Configuración
            </h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                    <li class="breadcrumb-item active">Configuración</li>
                </ol>
            </nav>
        </div>
    </div>
    
    <?php if ($message): ?>
    <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
        <i class="bi bi-<?= $messageType === 'success' ? 'check-circle' : 'exclamation-triangle' ?> me-2"></i>
        <?= htmlspecialchars($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <!-- Pestañas de configuración -->
    <ul class="nav nav-tabs mb-4" id="settingsTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" id="trips-tab" data-bs-toggle="tab" data-bs-target="#trips" type="button">
                <i class="bi bi-signpost-2 me-1"></i>Configuración de Salidas
            </button>
        </li>
        <?php if ($isOwner): ?>
        <li class="nav-item">
            <button class="nav-link" id="backups-tab" data-bs-toggle="tab" data-bs-target="#backups" type="button">
                <i class="bi bi-cloud-arrow-down me-1"></i>Backups
                <?php if ($backupStats && $backupStats['total_backups'] > 0): ?>
                <span class="badge bg-primary ms-1"><?= $backupStats['total_backups'] ?></span>
                <?php endif; ?>
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" id="audit-tab" data-bs-toggle="tab" data-bs-target="#audit" type="button">
                <i class="bi bi-shield-check me-1"></i>Auditoría
            </button>
        </li>
        <?php endif; ?>
    </ul>
    
    <div class="tab-content" id="settingsTabContent">
        <!-- Configuración de Salidas -->
        <div class="tab-pane fade show active" id="trips" role="tabpanel">
            <div class="row">
                <!-- Destinos -->
                <div class="col-lg-4 mb-4">
                    <div class="card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-geo-alt text-primary me-2"></i>Destinos</span>
                            <span class="badge bg-primary"><?= count($destinations) ?></span>
                        </div>
                        <div class="card-body">
                            <form method="post" class="mb-3">
                                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                <input type="hidden" name="action" value="add_destination">
                                <div class="input-group">
                                    <input type="text" name="value" class="form-control" placeholder="Nuevo destino..." required>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </form>
                            
                            <div class="list-group list-group-flush" style="max-height: 300px; overflow-y: auto;">
                                <?php foreach ($destinations as $destination): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span><i class="bi bi-geo-alt-fill text-muted me-2"></i><?= htmlspecialchars($destination) ?></span>
                                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este destino?')">
                                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                        <input type="hidden" name="action" value="remove_destination">
                                        <input type="hidden" name="value" value="<?= htmlspecialchars($destination) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" data-bs-toggle="tooltip" data-bs-placement="left" title="Eliminar destino">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                                <?php endforeach; ?>
                                
                                <?php if (empty($destinations)): ?>
                                <div class="text-center text-muted py-3">
                                    <i class="bi bi-inbox display-6"></i>
                                    <p class="mb-0">No hay destinos configurados</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Propósitos -->
                <div class="col-lg-4 mb-4">
                    <div class="card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-list-task text-info me-2"></i>Propósitos</span>
                            <span class="badge bg-info"><?= count($purposes) ?></span>
                        </div>
                        <div class="card-body">
                            <form method="post" class="mb-3">
                                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                <input type="hidden" name="action" value="add_purpose">
                                <div class="input-group">
                                    <input type="text" name="value" class="form-control" placeholder="Nuevo propósito..." required>
                                    <button type="submit" class="btn btn-info">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </form>
                            
                            <div class="list-group list-group-flush" style="max-height: 300px; overflow-y: auto;">
                                <?php foreach ($purposes as $purpose): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span><i class="bi bi-check2-square text-muted me-2"></i><?= htmlspecialchars($purpose) ?></span>
                                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este propósito?')">
                                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                        <input type="hidden" name="action" value="remove_purpose">
                                        <input type="hidden" name="value" value="<?= htmlspecialchars($purpose) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" data-bs-toggle="tooltip" data-bs-placement="left" title="Eliminar propósito">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                                <?php endforeach; ?>
                                
                                <?php if (empty($purposes)): ?>
                                <div class="text-center text-muted py-3">
                                    <i class="bi bi-inbox display-6"></i>
                                    <p class="mb-0">No hay propósitos configurados</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Tipos de Gastos -->
                <div class="col-lg-4 mb-4">
                    <div class="card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-receipt text-warning me-2"></i>Gastos de Vehículo</span>
                            <span class="badge bg-warning text-dark"><?= count($vehicleExpenses) ?></span>
                        </div>
                        <div class="card-body">
                            <form method="post" class="mb-3">
                                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                <input type="hidden" name="action" value="add_expense">
                                <div class="input-group">
                                    <input type="text" name="value" class="form-control" placeholder="Nuevo tipo de gasto..." required>
                                    <button type="submit" class="btn btn-warning">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </form>
                            
                            <div class="list-group list-group-flush" style="max-height: 300px; overflow-y: auto;">
                                <?php foreach ($vehicleExpenses as $expense): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span><i class="bi bi-currency-dollar text-muted me-2"></i><?= htmlspecialchars($expense) ?></span>
                                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este tipo de gasto?')">
                                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                        <input type="hidden" name="action" value="remove_expense">
                                        <input type="hidden" name="value" value="<?= htmlspecialchars($expense) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" data-bs-toggle="tooltip" data-bs-placement="left" title="Eliminar gasto">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                                <?php endforeach; ?>
                                
                                <?php if (empty($vehicleExpenses)): ?>
                                <div class="text-center text-muted py-3">
                                    <i class="bi bi-inbox display-6"></i>
                                    <p class="mb-0">No hay gastos configurados</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Opciones adicionales -->
            <div class="card">
                <div class="card-header">
                    <i class="bi bi-sliders text-secondary me-2"></i>Opciones Adicionales
                </div>
                <div class="card-body">
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                        <input type="hidden" name="action" value="update_settings">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-check form-switch mb-3">
                                    <input type="checkbox" class="form-check-input" name="allow_custom_destination" 
                                           id="allowCustomDestination" <?= $allowCustomDestination ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="allowCustomDestination">
                                        <strong>Permitir destinos personalizados</strong>
                                        <br>
                                        <small class="text-muted">Los usuarios pueden escribir destinos no listados</small>
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch mb-3">
                                    <input type="checkbox" class="form-check-input" name="allow_custom_purpose" 
                                           id="allowCustomPurpose" <?= $allowCustomPurpose ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="allowCustomPurpose">
                                        <strong>Permitir propósitos personalizados</strong>
                                        <br>
                                        <small class="text-muted">Los usuarios pueden escribir propósitos no listados</small>
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="form-check form-switch mb-3">
                                    <input type="checkbox" class="form-check-input" name="block_rentals_on_overdue_maintenance_km"
                                           id="blockRentalsOnOverdueMaintenanceKm" <?= $blockRentalsOnOverdueMaintenanceKm ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="blockRentalsOnOverdueMaintenanceKm">
                                        <strong>Bloquear nuevas rentas por mantenimiento vencido (km)</strong>
                                        <br>
                                        <small class="text-muted">Si está activo, no se podrá registrar una nueva renta cuando el vehículo superó el km máximo de próximo mantenimiento.</small>
                                    </label>
                                </div>
                            </div>

                            <div class="col-md-12">
                                <hr>
                                <h6 class="mb-3"><i class="bi bi-envelope me-2 text-primary"></i>Notificaciones por Correo (WordPress Post SMTP)</h6>
                            </div>

                            <div class="col-md-6">
                                <div class="form-check form-switch mb-3">
                                    <input type="checkbox" class="form-check-input" name="notifications_email_enabled"
                                           id="notificationsEmailEnabled" <?= $notificationsEmailEnabled ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="notificationsEmailEnabled">
                                        <strong>Habilitar envío por correo</strong>
                                        <br>
                                        <small class="text-muted">Usa tu endpoint de WordPress con Post SMTP para despachar alertas.</small>
                                    </label>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label for="notificationsEmailRecipient" class="form-label">Correo destinatario especial</label>
                                <input type="email" class="form-control" name="notifications_email_recipient" id="notificationsEmailRecipient"
                                       value="<?= htmlspecialchars($notificationsEmailRecipient) ?>" placeholder="alertas@tuempresa.com">
                            </div>

                            <div class="col-md-12">
                                <label for="notificationsEmailEvents" class="form-label">Eventos a enviar (separados por coma)</label>
                                <input type="text" class="form-control" name="notifications_email_events" id="notificationsEmailEvents"
                                       value="<?= htmlspecialchars($notificationsEmailEvents) ?>" placeholder="maintenance_overdue_km,maintenance_due_km">
                                <small class="text-muted">Ejemplos: <code>maintenance_overdue_km</code>, <code>maintenance_due_km</code>, <code>vehicle_occupied</code>.</small>
                            </div>

                            <div class="col-md-8">
                                <label for="notificationsWpPostSmtpEndpoint" class="form-label">Endpoint WordPress/Post SMTP</label>
                                <input type="url" class="form-control" name="notifications_wp_postsmtp_endpoint" id="notificationsWpPostSmtpEndpoint"
                                       value="<?= htmlspecialchars($notificationsWpPostSmtpEndpoint) ?>" placeholder="https://tu-sitio.com/wp-json/...">
                                <small class="text-muted">Debe ser un endpoint propio en WordPress que reciba JSON y use Post SMTP para enviar.</small>
                            </div>

                            <div class="col-md-4">
                                <label for="notificationsWpPostSmtpToken" class="form-label">Token (opcional)</label>
                                <input type="text" class="form-control" name="notifications_wp_postsmtp_token" id="notificationsWpPostSmtpToken"
                                       value="<?= htmlspecialchars($notificationsWpPostSmtpToken) ?>" placeholder="Bearer token">
                            </div>

                            <div class="col-md-12">
                                <div class="form-check form-switch mt-2">
                                    <input type="checkbox" class="form-check-input" name="notifications_allow_self_signed_ssl"
                                           id="notificationsAllowSelfSignedSsl" <?= $notificationsAllowSelfSignedSsl ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="notificationsAllowSelfSignedSsl">
                                        <strong>Permitir SSL autofirmado (solo local)</strong>
                                        <br>
                                        <small class="text-muted">Activa esto solo en desarrollo (localhost) cuando WordPress use certificado self-signed. En producción mantenlo desactivado.</small>
                                    </label>
                                </div>
                            </div>

                            <div class="col-md-12">
                                <div class="alert alert-info mt-2 mb-0">
                                    <strong>Brevo + Post SMTP:</strong> en WordPress configura Post SMTP con Brevo (SMTP host <code>smtp-relay.brevo.com</code>, puerto <code>587</code>, cifrado <code>TLS</code>, usuario y clave SMTP de Brevo). Luego expón un endpoint REST en WordPress que reciba <code>to</code>, <code>subject</code> y <code>message</code>.
                                </div>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary me-2">
                            <i class="bi bi-save me-2"></i>Guardar Opciones
                        </button>

                        <button type="submit" class="btn btn-outline-success" name="action" value="test_notification_email">
                            <i class="bi bi-envelope-check me-2"></i>Enviar Correo de Prueba
                        </button>

                        <button type="submit" class="btn btn-outline-warning ms-2" name="action" value="recalculate_maintenance_alerts">
                            <i class="bi bi-arrow-repeat me-2"></i>Recalcular alertas de mantenimiento
                        </button>
                    </form>
                </div>
            </div>
        </div>
        
        <?php if ($isOwner): ?>
        <!-- Tab de Backups -->
        <div class="tab-pane fade" id="backups" role="tabpanel">
            <!-- Estadísticas de Backups -->
            <div class="row g-3 mb-4">
                <div class="col-md-3 col-6">
                    <div class="stat-card h-100" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                        <div class="d-flex flex-column align-items-center">
                            <i class="bi bi-archive stat-icon"></i>
                            <div class="stat-value" id="statTotalBackups"><?= $backupStats['total_backups'] ?? 0 ?></div>
                            <div class="stat-label">Total Backups</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-card h-100" style="background: linear-gradient(135deg, #17a2b8, #138496);">
                        <div class="d-flex flex-column align-items-center">
                            <i class="bi bi-hdd stat-icon"></i>
                            <div class="stat-value" id="statTotalSize"><?= $backupStats['total_size_formatted'] ?? '0 B' ?></div>
                            <div class="stat-label">Espacio Usado</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-card h-100" style="background: linear-gradient(135deg, #28a745, #20c997);">
                        <div class="d-flex flex-column align-items-center">
                            <i class="bi bi-calendar-check stat-icon"></i>
                            <div class="stat-value small" id="statLatestBackup">
                                <?php if ($backupStats['latest_backup']): ?>
                                <?= date('d/m/Y H:i', strtotime($backupStats['latest_backup']['created_at'])) ?>
                                <?php else: ?>
                                Ninguno
                                <?php endif; ?>
                            </div>
                            <div class="stat-label">Último Backup</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-card h-100" style="background: linear-gradient(135deg, #ffc107, #fd7e14);">
                        <div class="d-flex flex-column align-items-center">
                            <i class="bi bi-file-earmark-zip stat-icon"></i>
                            <div class="stat-value" id="statAvgSize">
                                <?php 
                                if ($backupStats['total_backups'] > 0) {
                                    $avgSize = $backupStats['total_size'] / $backupStats['total_backups'];
                                    $units = ['B', 'KB', 'MB', 'GB'];
                                    $pow = floor(($avgSize ? log($avgSize) : 0) / log(1024));
                                    $pow = min($pow, count($units) - 1);
                                    echo round($avgSize / pow(1024, $pow), 1) . ' ' . $units[$pow];
                                } else {
                                    echo '-';
                                }
                                ?>
                            </div>
                            <div class="stat-label">Tamaño Promedio</div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Acciones de Backup -->
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-cloud-arrow-up text-primary me-2"></i>Crear Nuevo Backup</span>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="backupDescription" class="form-label">Descripción del Backup (opcional)</label>
                            <input type="text" class="form-control" id="backupDescription" 
                                   placeholder="Ej: Backup antes de actualización, Backup mensual..." maxlength="200">
                        </div>
                        <div class="col-md-6">
                            <div class="card h-100 border-primary">
                                <div class="card-body text-center">
                                    <i class="bi bi-database display-4 text-primary mb-2"></i>
                                    <h6 class="card-title">Backup de Datos</h6>
                                    <p class="card-text small text-body-secondary mb-3">
                                        Solo archivos JSON de configuración y datos del sistema.
                                    </p>
                                    <button type="button" class="btn btn-primary w-100" id="btnCreateBackup">
                                        <i class="bi bi-database-add me-2"></i>Crear Backup de Datos
                                    </button>
                                </div>
                                <div class="card-footer bg-transparent small text-body-secondary">
                                    <i class="bi bi-file-earmark-code me-1"></i>
                                    Todos los JSON de data/ (areas, users, vehicles, rentals, maintenances, trip_config, notifications, etc.)
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card h-100 border-success">
                                <div class="card-body text-center">
                                    <i class="bi bi-archive display-4 text-success mb-2"></i>
                                    <h6 class="card-title">Backup Completo</h6>
                                    <p class="card-text small text-body-secondary mb-3">
                                        Datos del sistema + imágenes y archivos adjuntos.
                                    </p>
                                    <button type="button" class="btn btn-success w-100" id="btnCreateFullBackup">
                                        <i class="bi bi-archive me-2"></i>Crear Backup Completo
                                    </button>
                                </div>
                                <div class="card-footer bg-transparent small text-body-secondary">
                                    <i class="bi bi-folder me-1"></i>
                                    data/ + uploads/ (fotos de perfil, adjuntos de mantenimientos)
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Lista de Backups -->
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-list-ul text-secondary me-2"></i>Backups Disponibles</span>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary" id="btnRefreshBackups" data-bs-toggle="tooltip" title="Actualizar lista">
                            <i class="bi bi-arrow-clockwise"></i>
                        </button>
                        <button type="button" class="btn btn-outline-primary" id="btnUploadBackup" data-bs-toggle="tooltip" title="Subir backup">
                            <i class="bi bi-upload"></i>
                        </button>
                        <button type="button" class="btn btn-outline-warning" id="btnCleanupBackups" data-bs-toggle="tooltip" title="Limpiar backups antiguos">
                            <i class="bi bi-trash3"></i>
                        </button>
                        <button type="button" class="btn btn-outline-danger" id="btnResetApp" data-bs-toggle="tooltip" title="Resetear aplicación">
                            <i class="bi bi-exclamation-triangle"></i>
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0" id="backupsTable">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Tipo</th>
                                    <th>Descripción</th>
                                    <th>Archivos</th>
                                    <th>Tamaño</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="backupsTableBody">
                                <?php if (empty($backups)): ?>
                                <tr id="noBackupsRow">
                                    <td colspan="6" class="text-center text-muted py-4">
                                        <i class="bi bi-archive display-6 d-block mb-2"></i>
                                        No hay backups disponibles
                                    </td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($backups as $backup): 
                                    $isFullBackup = ($backup['type'] ?? 'data') === 'full';
                                ?>
                                <tr data-backup-file="<?= htmlspecialchars($backup['file']) ?>" data-backup-type="<?= $isFullBackup ? 'full' : 'data' ?>">
                                    <td>
                                        <i class="bi bi-file-earmark-zip text-warning me-2"></i>
                                        <?= date('d/m/Y H:i', strtotime($backup['created_at'])) ?>
                                    </td>
                                    <td>
                                        <?php if ($isFullBackup): ?>
                                            <span class="badge text-bg-success" data-bs-toggle="tooltip" title="Incluye datos y archivos adjuntos">
                                                <i class="bi bi-archive me-1"></i>Completo
                                            </span>
                                        <?php else: ?>
                                            <span class="badge text-bg-primary" data-bs-toggle="tooltip" title="Solo archivos de datos JSON">
                                                <i class="bi bi-database me-1"></i>Datos
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($backup['description'] ?: '-') ?>
                                    </td>
                                    <td>
                                        <?php if ($isFullBackup): ?>
                                            <span class="badge bg-body-secondary text-body border" data-bs-toggle="tooltip" 
                                                  title="<?= $backup['data_files_count'] ?? 0 ?> archivos de datos + <?= $backup['uploads_files_count'] ?? 0 ?> adjuntos">
                                                <?= $backup['file_count'] ?> archivos
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary"><?= $backup['file_count'] ?> archivos</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($backup['size_formatted']) ?></td>
                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-outline-primary btn-download-backup" 
                                                    data-file="<?= htmlspecialchars($backup['file']) ?>"
                                                    data-bs-toggle="tooltip" title="Descargar">
                                                <i class="bi bi-download"></i>
                                            </button>
                                            <button type="button" class="btn btn-outline-warning btn-restore-backup" 
                                                    data-file="<?= htmlspecialchars($backup['file']) ?>"
                                                    data-type="<?= $isFullBackup ? 'full' : 'data' ?>"
                                                    data-date="<?= date('d/m/Y H:i', strtotime($backup['created_at'])) ?>"
                                                    data-bs-toggle="tooltip" title="Restaurar">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                            <button type="button" class="btn btn-outline-danger btn-delete-backup" 
                                                    data-file="<?= htmlspecialchars($backup['file']) ?>"
                                                    data-bs-toggle="tooltip" title="Eliminar">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Advertencias de Seguridad -->
            <div class="alert alert-warning">
                <h6 class="alert-heading"><i class="bi bi-exclamation-triangle me-2"></i>Importante</h6>
                <ul class="mb-0 small">
                    <li>Los backups se guardan en el servidor. Descárgalos regularmente para tener copias locales seguras.</li>
                    <li>Al restaurar un backup, se creará automáticamente un backup de seguridad de los datos actuales.</li>
                    <li>La restauración sobrescribe los datos actuales. Esta acción no se puede deshacer.</li>
                    <li>Recomendamos mantener un máximo de 10 backups para no saturar el almacenamiento.</li>
                </ul>
            </div>
        </div>
        
        <!-- Tab de Auditoría -->
        <div class="tab-pane fade" id="audit" role="tabpanel">
            <!-- Resumen de Auditoría -->
            <div class="row g-3 mb-4">
                <div class="col-md-3 col-6">
                    <div class="stat-card h-100" style="background: linear-gradient(135deg, #6f42c1, #e83e8c);">
                        <div class="d-flex flex-column align-items-center">
                            <i class="bi bi-journal-text stat-icon"></i>
                            <div class="stat-value" id="auditTotalLogs">-</div>
                            <div class="stat-label">Total Registros</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-card h-100" style="background: linear-gradient(135deg, #28a745, #20c997);">
                        <div class="d-flex flex-column align-items-center">
                            <i class="bi bi-calendar-event stat-icon"></i>
                            <div class="stat-value small" id="auditLastEntry">-</div>
                            <div class="stat-label">Última Actividad</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-card h-100" style="background: linear-gradient(135deg, #17a2b8, #138496);">
                        <div class="d-flex flex-column align-items-center">
                            <i class="bi bi-person-check stat-icon"></i>
                            <div class="stat-value" id="auditActiveUsers">-</div>
                            <div class="stat-label">Usuarios Activos</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-card h-100" style="background: linear-gradient(135deg, #ffc107, #fd7e14);">
                        <div class="d-flex flex-column align-items-center">
                            <i class="bi bi-activity stat-icon"></i>
                            <div class="stat-value" id="auditTodayOps">-</div>
                            <div class="stat-label">Operaciones Hoy</div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Filtros -->
            <div class="card mb-4">
                <div class="card-header">
                    <i class="bi bi-funnel me-2"></i>Filtros de Búsqueda
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Tipo de Operación</label>
                            <select class="form-select" id="filterOperation">
                                <option value="">Todas las operaciones</option>
                                <optgroup label="Rentas/Viajes">
                                    <option value="rental_create">Crear renta/viaje</option>
                                    <option value="rental_update">Actualizar renta/viaje</option>
                                    <option value="rental_checkin">Check-in de renta</option>
                                    <option value="rental_delete">Eliminar renta/viaje</option>
                                </optgroup>
                                <optgroup label="Mantenimientos">
                                    <option value="maintenance_create">Crear mantenimiento</option>
                                    <option value="maintenance_update">Actualizar mantenimiento</option>
                                    <option value="maintenance_delete">Eliminar mantenimiento</option>
                                </optgroup>
                                <optgroup label="Backups">
                                    <option value="backup_create">Crear backup</option>
                                    <option value="backup_restore">Restaurar backup</option>
                                    <option value="backup_delete">Eliminar backup</option>
                                </optgroup>
                                <optgroup label="Usuarios">
                                    <option value="user_create">Crear usuario</option>
                                    <option value="user_update">Actualizar usuario</option>
                                    <option value="user_delete">Eliminar usuario</option>
                                </optgroup>
                                <optgroup label="Sesiones">
                                    <option value="login_success">Inicio de sesión</option>
                                    <option value="login_failed">Inicio fallido</option>
                                    <option value="logout">Cierre de sesión</option>
                                </optgroup>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Usuario</label>
                            <select class="form-select" id="filterUser">
                                <option value="">Todos los usuarios</option>
                                <!-- Se carga dinámicamente -->
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Desde</label>
                            <input type="date" class="form-control" id="filterDateFrom">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Hasta</label>
                            <input type="date" class="form-control" id="filterDateTo">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Dirección IP</label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="filterIp" placeholder="Ej: 192.168.1.1">
                                <button type="button" class="btn btn-primary" id="btnApplyFilters" data-bs-toggle="tooltip" title="Aplicar filtros">
                                    <i class="bi bi-search"></i>
                                </button>
                                <button type="button" class="btn btn-outline-secondary" id="btnClearFilters" data-bs-toggle="tooltip" title="Limpiar filtros">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Acciones -->
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <span class="text-muted" id="auditResultsInfo">Cargando registros...</span>
                </div>
                <div class="btn-group">
                    <button type="button" class="btn btn-outline-success" id="btnExportAudit" data-bs-toggle="tooltip" title="Exportar a CSV">
                        <i class="bi bi-download me-1"></i>Exportar CSV
                    </button>
                    <button type="button" class="btn btn-outline-danger" id="btnCleanupAudit" data-bs-toggle="tooltip" title="Limpiar logs antiguos">
                        <i class="bi bi-trash3 me-1"></i>Limpiar
                    </button>
                    <button type="button" class="btn btn-outline-secondary" id="btnRefreshAudit" data-bs-toggle="tooltip" title="Actualizar">
                        <i class="bi bi-arrow-clockwise"></i>
                    </button>
                </div>
            </div>
            
            <!-- Tabla de Logs -->
            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0" id="auditTable">
                            <thead class="table-dark">
                                <tr>
                                    <th style="width: 150px;">Fecha/Hora</th>
                                    <th style="width: 150px;">Usuario</th>
                                    <th style="width: 180px;">Operación</th>
                                    <th>Detalles</th>
                                    <th style="width: 120px;">IP</th>
                                </tr>
                            </thead>
                            <tbody id="auditTableBody">
                                <tr>
                                    <td colspan="5" class="text-center py-4">
                                        <div class="spinner-border text-primary" role="status">
                                            <span class="visually-hidden">Cargando...</span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer">
                    <nav aria-label="Paginación de auditoría">
                        <ul class="pagination pagination-sm justify-content-center mb-0" id="auditPagination">
                        </ul>
                    </nav>
                </div>
            </div>
            
            <!-- Info de Auditoría -->
            <div class="alert alert-info mt-4">
                <h6 class="alert-heading"><i class="bi bi-info-circle me-2"></i>Sobre el Sistema de Auditoría</h6>
                <ul class="mb-0 small">
                    <li>Se registran automáticamente las operaciones sensibles: creación, edición y eliminación de rentas, mantenimientos y backups.</li>
                    <li>Cada registro incluye: fecha/hora, usuario, dirección IP y detalles de la operación.</li>
                    <li>Los logs se mantienen por 90 días por defecto. Use la opción "Limpiar" para eliminar registros antiguos.</li>
                    <li>Puede exportar los logs filtrados a CSV para análisis externo.</li>
                </ul>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal de Limpieza de Auditoría -->
<div class="modal fade" id="cleanupAuditModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="bi bi-trash3 me-2"></i>Limpiar Logs de Auditoría
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Seleccione cuántos días de registros desea conservar. Los más antiguos serán eliminados permanentemente.</p>
                <div class="mb-3">
                    <label for="auditKeepDays" class="form-label">Mantener registros de los últimos:</label>
                    <select class="form-select" id="auditKeepDays">
                        <option value="30">30 días</option>
                        <option value="60">60 días</option>
                        <option value="90" selected>90 días</option>
                        <option value="180">180 días</option>
                        <option value="365">365 días</option>
                    </select>
                </div>
                <div class="alert alert-warning mb-0">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    Los registros eliminados no se pueden recuperar.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="btnConfirmCleanupAudit">
                    <i class="bi bi-trash3 me-2"></i>Limpiar Logs
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Confirmación de Restauración -->
<div class="modal fade" id="restoreModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title">
                    <i class="bi bi-exclamation-triangle me-2"></i>Confirmar Restauración
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-octagon me-2"></i>
                    <strong>¡Atención!</strong> Esta acción sobrescribirá todos los datos actuales.
                </div>
                <p>¿Está seguro que desea restaurar el backup del <strong id="restoreBackupDate"></strong>?</p>
                <p class="text-muted small mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    Se creará un backup de seguridad automático antes de la restauración.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-warning" id="btnConfirmRestore">
                    <i class="bi bi-arrow-counterclockwise me-2"></i>Restaurar Backup
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Limpieza de Backups -->
<div class="modal fade" id="cleanupModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title">
                    <i class="bi bi-trash3 me-2"></i>Limpiar Backups Antiguos
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Seleccione cuántos backups desea conservar. Los más antiguos serán eliminados.</p>
                <div class="mb-3">
                    <label for="keepCount" class="form-label">Mantener los últimos:</label>
                    <select class="form-select" id="keepCount">
                        <option value="5">5 backups</option>
                        <option value="10" selected>10 backups</option>
                        <option value="15">15 backups</option>
                        <option value="20">20 backups</option>
                    </select>
                </div>
                <div class="alert alert-warning mb-0">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    Los backups eliminados no se pueden recuperar.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-warning" id="btnConfirmCleanup">
                    <i class="bi bi-trash3 me-2"></i>Limpiar Backups
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Subir Backup -->
<div class="modal fade" id="uploadBackupModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="bi bi-upload me-2"></i>Subir Backup
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Seleccione un archivo de backup (.zip) previamente descargado para subirlo al sistema.</p>
                <div class="mb-3">
                    <label for="backupFile" class="form-label">Archivo de Backup</label>
                    <input type="file" class="form-control" id="backupFile" accept=".zip">
                    <div class="form-text">Solo se permiten archivos ZIP generados por el sistema.</div>
                </div>
                <div class="alert alert-info mb-0">
                    <i class="bi bi-info-circle me-2"></i>
                    El backup se agregará a la lista. Use la opción "Restaurar" para aplicar los datos.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btnConfirmUpload" disabled>
                    <i class="bi bi-upload me-2"></i>Subir Backup
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Resetear Aplicación -->
<div class="modal fade" id="resetAppModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="bi bi-exclamation-triangle me-2"></i>Resetear Aplicación
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger">
                    <h6 class="alert-heading"><i class="bi bi-exclamation-octagon me-2"></i>¡ADVERTENCIA!</h6>
                    <p class="mb-0">Esta acción eliminará <strong>TODOS</strong> los datos de la aplicación excepto:</p>
                </div>
                <ul class="list-group mb-3">
                    <li class="list-group-item d-flex align-items-center">
                        <i class="bi bi-check-circle text-success me-2"></i>
                        <span>Usuarios del sistema <code>data/users.json</code></span>
                    </li>
                    <li class="list-group-item d-flex align-items-center">
                        <i class="bi bi-check-circle text-success me-2"></i>
                        <span>Áreas configuradas <code>data/areas.json</code></span>
                    </li>
                    <li class="list-group-item d-flex align-items-center">
                        <i class="bi bi-check-circle text-success me-2"></i>
                        <span>Imágenes de perfil <code>uploads/profiles/</code></span>
                    </li>
                    <li class="list-group-item d-flex align-items-center">
                        <i class="bi bi-check-circle text-success me-2"></i>
                        <span>Imágenes de áreas <code>uploads/areas/</code></span>
                    </li>
                </ul>
                <div class="alert alert-warning">
                    <i class="bi bi-trash me-2"></i>Se eliminarán: vehículos, rentas, mantenimientos, reportes, backups y archivos adjuntos.
                </div>
                <div class="alert alert-info">
                    <i class="bi bi-download me-2"></i><strong>Backup automático:</strong> Antes de resetear, se creará y descargará automáticamente un backup completo de seguridad.
                </div>
                <div class="mb-3">
                    <label for="resetConfirmText" class="form-label">Para confirmar, escriba <strong>RESETEAR</strong>:</label>
                    <input type="text" class="form-control" id="resetConfirmText" placeholder="Escriba RESETEAR" autocomplete="off">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="btnConfirmReset" disabled>
                    <i class="bi bi-exclamation-triangle me-2"></i>Resetear Todo
                </button>
            </div>
        </div>
    </div>
</div>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>

<?php if ($isOwner): ?>
<script>
// Variables globales
const baseUrl = '<?= BASE_URL ?>';
const csrfToken = '<?= generateCsrfToken() ?>';
let currentRestoreFile = '';

// ========================================
// CREAR BACKUP (Solo Datos)
// ========================================
document.getElementById('btnCreateBackup')?.addEventListener('click', async function() {
    const description = document.getElementById('backupDescription').value.trim();
    const btn = this;
    
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Creando...';
    
    try {
        const response = await fetch(`${baseUrl}/api/backups.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'create',
                description: description,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showToast('Backup de datos creado exitosamente', 'success');
            document.getElementById('backupDescription').value = '';
            refreshBackupsList();
            updateStats();
        } else {
            showToast(data.message || 'Error al crear backup', 'danger');
        }
    } catch (error) {
        showToast('Error de conexión', 'danger');
        console.error(error);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-database me-2"></i>Backup Datos';
    }
});

// ========================================
// CREAR BACKUP COMPLETO (Datos + Uploads)
// ========================================
document.getElementById('btnCreateFullBackup')?.addEventListener('click', async function() {
    const description = document.getElementById('backupDescription').value.trim();
    const btn = this;
    
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Creando...';
    
    try {
        const response = await fetch(`${baseUrl}/api/backups.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'create_full',
                description: description,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            showToast('Backup completo creado exitosamente', 'success');
            document.getElementById('backupDescription').value = '';
            refreshBackupsList();
            updateStats();
        } else {
            showToast(data.message || 'Error al crear backup completo', 'danger');
        }
    } catch (error) {
        showToast('Error de conexión', 'danger');
        console.error(error);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-archive me-2"></i>Backup Completo';
    }
});

// ========================================
// REFRESCAR LISTA DE BACKUPS
// ========================================
document.getElementById('btnRefreshBackups')?.addEventListener('click', refreshBackupsList);

async function refreshBackupsList() {
    const tbody = document.getElementById('backupsTableBody');
    tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Cargando...</td></tr>';
    
    try {
        const response = await fetch(`${baseUrl}/api/backups.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'list' })
        });
        
        const data = await response.json();
        
        if (data.success) {
            renderBackupsList(data.backups);
        } else {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-danger py-4">Error al cargar backups</td></tr>';
        }
    } catch (error) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-danger py-4">Error de conexión</td></tr>';
        console.error(error);
    }
}

function renderBackupsList(backups) {
    const tbody = document.getElementById('backupsTableBody');
    
    if (!backups || backups.length === 0) {
        tbody.innerHTML = `
            <tr id="noBackupsRow">
                <td colspan="6" class="text-center text-muted py-4">
                    <i class="bi bi-archive display-6 d-block mb-2"></i>
                    No hay backups disponibles
                </td>
            </tr>`;
        return;
    }
    
    tbody.innerHTML = backups.map(backup => {
        const date = new Date(backup.created_at);
        const formattedDate = date.toLocaleDateString('es-ES') + ' ' + date.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' });
        const backupType = backup.type || 'data';
        const typeBadge = backupType === 'full' 
            ? '<span class="badge bg-success"><i class="bi bi-archive me-1"></i>Completo</span>'
            : '<span class="badge bg-info"><i class="bi bi-database me-1"></i>Datos</span>';
        
        return `
            <tr data-backup-file="${escapeHtml(backup.file)}">
                <td>
                    <i class="bi bi-file-earmark-zip text-warning me-2"></i>
                    ${formattedDate}
                </td>
                <td>${escapeHtml(backup.description || '-')}</td>
                <td>${typeBadge}</td>
                <td>
                    <span class="badge bg-secondary">${backup.file_count} archivos</span>
                </td>
                <td>${escapeHtml(backup.size_formatted)}</td>
                <td class="text-end">
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-primary btn-download-backup" 
                                data-file="${escapeHtml(backup.file)}"
                                data-bs-toggle="tooltip" title="Descargar">
                            <i class="bi bi-download"></i>
                        </button>
                        <button type="button" class="btn btn-outline-warning btn-restore-backup" 
                                data-file="${escapeHtml(backup.file)}"
                                data-date="${formattedDate}"
                                data-bs-toggle="tooltip" title="Restaurar">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </button>
                        <button type="button" class="btn btn-outline-danger btn-delete-backup" 
                                data-file="${escapeHtml(backup.file)}"
                                data-bs-toggle="tooltip" title="Eliminar">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </td>
            </tr>`;
    }).join('');
    
    // Reinicializar tooltips
    const tooltips = tbody.querySelectorAll('[data-bs-toggle="tooltip"]');
    tooltips.forEach(el => new bootstrap.Tooltip(el));
    
    // Reasignar eventos
    attachBackupButtonEvents();
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// ========================================
// DESCARGAR BACKUP
// ========================================
function attachBackupButtonEvents() {
    // Descargar
    document.querySelectorAll('.btn-download-backup').forEach(btn => {
        btn.addEventListener('click', function() {
            const file = this.dataset.file;
            window.location.href = `${baseUrl}/api/backups.php?action=download&file=${encodeURIComponent(file)}`;
        });
    });
    
    // Restaurar
    document.querySelectorAll('.btn-restore-backup').forEach(btn => {
        btn.addEventListener('click', function() {
            currentRestoreFile = this.dataset.file;
            document.getElementById('restoreBackupDate').textContent = this.dataset.date;
            new bootstrap.Modal(document.getElementById('restoreModal')).show();
        });
    });
    
    // Eliminar
    document.querySelectorAll('.btn-delete-backup').forEach(btn => {
        btn.addEventListener('click', async function() {
            if (!confirm('¿Está seguro de eliminar este backup? Esta acción no se puede deshacer.')) {
                return;
            }
            
            const file = this.dataset.file;
            const btn = this;
            btn.disabled = true;
            
            try {
                const response = await fetch(`${baseUrl}/api/backups.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'delete',
                        file: file,
                        csrf_token: csrfToken
                    })
                });
                
                const data = await response.json();
                
                if (data.success) {
                    showToast('Backup eliminado', 'success');
                    refreshBackupsList();
                    updateStats();
                } else {
                    showToast(data.message || 'Error al eliminar', 'danger');
                }
            } catch (error) {
                showToast('Error de conexión', 'danger');
            } finally {
                btn.disabled = false;
            }
        });
    });
}

// Asignar eventos iniciales
attachBackupButtonEvents();

// ========================================
// RESTAURAR BACKUP
// ========================================
document.getElementById('btnConfirmRestore')?.addEventListener('click', async function() {
    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Restaurando...';
    
    try {
        const response = await fetch(`${baseUrl}/api/backups.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'restore',
                file: currentRestoreFile,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            bootstrap.Modal.getInstance(document.getElementById('restoreModal')).hide();
            showToast(`Backup restaurado exitosamente. ${data.files_count} archivos restaurados.`, 'success');
            refreshBackupsList();
            updateStats();
        } else {
            showToast(data.message || 'Error al restaurar', 'danger');
        }
    } catch (error) {
        showToast('Error de conexión', 'danger');
        console.error(error);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-arrow-counterclockwise me-2"></i>Restaurar Backup';
    }
});

// ========================================
// LIMPIAR BACKUPS
// ========================================
document.getElementById('btnCleanupBackups')?.addEventListener('click', function() {
    new bootstrap.Modal(document.getElementById('cleanupModal')).show();
});

document.getElementById('btnConfirmCleanup')?.addEventListener('click', async function() {
    const keepCount = document.getElementById('keepCount').value;
    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Limpiando...';
    
    try {
        const response = await fetch(`${baseUrl}/api/backups.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'cleanup',
                keep_count: keepCount,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            bootstrap.Modal.getInstance(document.getElementById('cleanupModal')).hide();
            if (data.deleted_count > 0) {
                showToast(`Se eliminaron ${data.deleted_count} backups antiguos`, 'success');
            } else {
                showToast('No hay backups para eliminar', 'info');
            }
            refreshBackupsList();
            updateStats();
        } else {
            showToast(data.message || 'Error al limpiar', 'danger');
        }
    } catch (error) {
        showToast('Error de conexión', 'danger');
        console.error(error);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-trash3 me-2"></i>Limpiar Backups';
    }
});

// ========================================
// SUBIR BACKUP
// ========================================
document.getElementById('btnUploadBackup')?.addEventListener('click', function() {
    document.getElementById('backupFile').value = '';
    document.getElementById('btnConfirmUpload').disabled = true;
    new bootstrap.Modal(document.getElementById('uploadBackupModal')).show();
});

document.getElementById('backupFile')?.addEventListener('change', function() {
    const file = this.files[0];
    const btn = document.getElementById('btnConfirmUpload');
    
    if (file && file.name.endsWith('.zip')) {
        btn.disabled = false;
    } else {
        btn.disabled = true;
        if (file) {
            showToast('Solo se permiten archivos ZIP', 'warning');
            this.value = '';
        }
    }
});

document.getElementById('btnConfirmUpload')?.addEventListener('click', async function() {
    const fileInput = document.getElementById('backupFile');
    const file = fileInput.files[0];
    
    if (!file) {
        showToast('Seleccione un archivo', 'warning');
        return;
    }
    
    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Subiendo...';
    
    try {
        const formData = new FormData();
        formData.append('action', 'upload');
        formData.append('backup_file', file);
        formData.append('csrf_token', csrfToken);
        
        const response = await fetch(`${baseUrl}/api/backups.php`, {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            bootstrap.Modal.getInstance(document.getElementById('uploadBackupModal')).hide();
            showToast('Backup subido exitosamente', 'success');
            refreshBackupsList();
            updateStats();
        } else {
            showToast(data.message || 'Error al subir backup', 'danger');
        }
    } catch (error) {
        showToast('Error de conexión', 'danger');
        console.error(error);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-upload me-2"></i>Subir Backup';
    }
});

// ========================================
// RESETEAR APLICACIÓN
// ========================================
document.getElementById('btnResetApp')?.addEventListener('click', function() {
    document.getElementById('resetConfirmText').value = '';
    document.getElementById('btnConfirmReset').disabled = true;
    new bootstrap.Modal(document.getElementById('resetAppModal')).show();
});

document.getElementById('resetConfirmText')?.addEventListener('input', function() {
    const btn = document.getElementById('btnConfirmReset');
    btn.disabled = this.value.toUpperCase() !== 'RESETEAR';
});

document.getElementById('btnConfirmReset')?.addEventListener('click', async function() {
    const confirmText = document.getElementById('resetConfirmText').value;
    
    if (confirmText.toUpperCase() !== 'RESETEAR') {
        showToast('Debe escribir RESETEAR para confirmar', 'warning');
        return;
    }
    
    const btn = this;
    btn.disabled = true;
    
    try {
        // Paso 1: Crear backup completo antes de resetear
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Creando backup de seguridad...';
        
        const backupResponse = await fetch(`${baseUrl}/api/backups.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'create_full',
                description: 'Backup automático antes de resetear aplicación',
                csrf_token: csrfToken
            })
        });
        
        const backupData = await backupResponse.json();
        
        if (!backupData.success) {
            showToast('Error al crear backup de seguridad: ' + (backupData.message || 'Error desconocido'), 'danger');
            return;
        }
        
        // Obtener el nombre del archivo del backup
        const backupFilename = backupData.backup?.file || backupData.filename;
        
        if (!backupFilename) {
            showToast('Error: No se pudo obtener el nombre del backup', 'danger');
            return;
        }
        
        // Paso 2: Descargar el backup automáticamente
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Descargando backup...';
        showToast('Descargando backup de seguridad...', 'info');
        
        // Crear link de descarga y activarlo
        const downloadUrl = `${baseUrl}/api/backups.php?action=download&file=${encodeURIComponent(backupFilename)}`;
        const downloadLink = document.createElement('a');
        downloadLink.href = downloadUrl;
        downloadLink.download = backupFilename;
        document.body.appendChild(downloadLink);
        downloadLink.click();
        document.body.removeChild(downloadLink);
        
        // Esperar un momento para que inicie la descarga
        await new Promise(resolve => setTimeout(resolve, 1500));
        
        // Paso 3: Proceder con el reset
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Reseteando aplicación...';
        
        const response = await fetch(`${baseUrl}/api/backups.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'reset_app',
                confirm: 'RESETEAR',
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            bootstrap.Modal.getInstance(document.getElementById('resetAppModal')).hide();
            showToast('Aplicación reseteada exitosamente. Se descargó un backup de seguridad.', 'success');
            refreshBackupsList();
            updateStats();
        } else {
            showToast(data.message || 'Error al resetear', 'danger');
        }
    } catch (error) {
        showToast('Error de conexión', 'danger');
        console.error(error);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-exclamation-triangle me-2"></i>Resetear Todo';
    }
});

// ========================================
// ACTUALIZAR ESTADÍSTICAS
// ========================================
async function updateStats() {
    try {
        const response = await fetch(`${baseUrl}/api/backups.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'stats' })
        });
        
        const data = await response.json();
        
        if (data.success && data.stats) {
            document.getElementById('statTotalBackups').textContent = data.stats.total_backups;
            document.getElementById('statTotalSize').textContent = data.stats.total_size_formatted;
            
            if (data.stats.latest_backup) {
                const date = new Date(data.stats.latest_backup.created_at);
                document.getElementById('statLatestBackup').textContent = 
                    date.toLocaleDateString('es-ES') + ' ' + date.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' });
            } else {
                document.getElementById('statLatestBackup').textContent = 'Ninguno';
            }
        }
    } catch (error) {
        console.error('Error al actualizar estadísticas:', error);
    }
}

// ========================================
// TOAST NOTIFICATIONS
// ========================================
function showToast(message, type = 'info') {
    // Verificar si existe el contenedor de toasts
    let container = document.querySelector('.toast-container');
    if (!container) {
        container = document.createElement('div');
        container.className = 'toast-container position-fixed top-0 end-0 p-3';
        container.style.zIndex = '1100';
        document.body.appendChild(container);
    }
    
    const toastId = 'toast_' + Date.now();
    const bgClass = type === 'success' ? 'bg-success' : type === 'danger' ? 'bg-danger' : type === 'warning' ? 'bg-warning' : 'bg-info';
    const textClass = type === 'warning' ? 'text-dark' : 'text-white';
    
    const toastHtml = `
        <div id="${toastId}" class="toast ${bgClass} ${textClass}" role="alert">
            <div class="toast-body d-flex align-items-center">
                <i class="bi ${type === 'success' ? 'bi-check-circle' : type === 'danger' ? 'bi-x-circle' : 'bi-info-circle'} me-2"></i>
                ${message}
                <button type="button" class="btn-close ${textClass === 'text-white' ? 'btn-close-white' : ''} ms-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>`;
    
    container.insertAdjacentHTML('beforeend', toastHtml);
    
    const toastEl = document.getElementById(toastId);
    const toast = new bootstrap.Toast(toastEl, { delay: 5000 });
    toast.show();
    
    toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
}

// ========================================
// SISTEMA DE AUDITORÍA
// ========================================
let auditCurrentPage = 1;
const auditPerPage = 25;

// Cargar auditoría al activar la pestaña
document.getElementById('audit-tab')?.addEventListener('shown.bs.tab', function() {
    loadAuditLogs();
    loadAuditSummary();
    loadAuditUsers();
});

// Cargar usuarios para filtro de auditoría
async function loadAuditUsers() {
    const select = document.getElementById('filterUser');
    if (!select || select.options.length > 1) return; // Ya cargados
    
    try {
        const formData = new FormData();
        formData.append('action', 'list');
        
        const response = await fetch(`${baseUrl}/api/users.php`, {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success && data.users) {
            data.users.forEach(user => {
                const option = document.createElement('option');
                option.value = user.id;
                option.textContent = `${user.full_name} (${user.username})`;
                select.appendChild(option);
            });
        }
    } catch (error) {
        console.error('Error al cargar usuarios para filtro:', error);
    }
}

// Mapeo de operaciones a etiquetas legibles
const operationLabels = {
    'rental_create': { label: 'Crear renta/viaje', badge: 'success', icon: 'plus-circle' },
    'rental_update': { label: 'Actualizar renta', badge: 'info', icon: 'pencil' },
    'rental_checkin': { label: 'Check-in', badge: 'primary', icon: 'box-arrow-in-right' },
    'rental_delete': { label: 'Eliminar renta', badge: 'danger', icon: 'trash' },
    'maintenance_create': { label: 'Crear mantenimiento', badge: 'success', icon: 'plus-circle' },
    'maintenance_update': { label: 'Actualizar mantenimiento', badge: 'info', icon: 'pencil' },
    'maintenance_delete': { label: 'Eliminar mantenimiento', badge: 'danger', icon: 'trash' },
    'backup_create': { label: 'Crear backup', badge: 'success', icon: 'cloud-upload' },
    'backup_restore': { label: 'Restaurar backup', badge: 'warning', icon: 'arrow-counterclockwise' },
    'backup_delete': { label: 'Eliminar backup', badge: 'danger', icon: 'trash' },
    'user_create': { label: 'Crear usuario', badge: 'success', icon: 'person-plus' },
    'user_update': { label: 'Actualizar usuario', badge: 'info', icon: 'person-gear' },
    'user_delete': { label: 'Eliminar usuario', badge: 'danger', icon: 'person-x' },
    'login_success': { label: 'Inicio de sesión', badge: 'success', icon: 'box-arrow-in-right' },
    'login_failed': { label: 'Inicio fallido', badge: 'danger', icon: 'x-circle' },
    'logout': { label: 'Cierre de sesión', badge: 'secondary', icon: 'box-arrow-right' }
};

// Cargar logs de auditoría
async function loadAuditLogs(page = 1) {
    auditCurrentPage = page;
    const tbody = document.getElementById('auditTableBody');
    
    tbody.innerHTML = `
        <tr>
            <td colspan="5" class="text-center py-4">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Cargando...</span>
                </div>
            </td>
        </tr>`;
    
    try {
        const filters = {
            action: 'list',
            page: page,
            per_page: auditPerPage,
            operation: document.getElementById('filterOperation')?.value || '',
            user_id: document.getElementById('filterUser')?.value || '',
            date_from: document.getElementById('filterDateFrom')?.value || '',
            date_to: document.getElementById('filterDateTo')?.value || '',
            ip_address: document.getElementById('filterIp')?.value || ''
        };
        
        const formData = new FormData();
        Object.keys(filters).forEach(key => formData.append(key, filters[key]));
        
        const response = await fetch(`${baseUrl}/api/audit.php`, {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            renderAuditTable(data.logs, data.pagination);
        } else {
            tbody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-4 text-danger">
                        <i class="bi bi-exclamation-triangle me-2"></i>${data.message || 'Error al cargar'}
                    </td>
                </tr>`;
        }
    } catch (error) {
        console.error('Error:', error);
        tbody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center py-4 text-danger">
                    <i class="bi bi-exclamation-triangle me-2"></i>Error de conexión
                </td>
            </tr>`;
    }
}

// Helper para formatear bytes
function formatBytes(bytes) {
    if (bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
}

// Renderizar tabla de auditoría
function renderAuditTable(logs, pagination) {
    const tbody = document.getElementById('auditTableBody');
    
    if (!logs || logs.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted"><i class="bi bi-inbox display-6 d-block mb-2"></i>No hay registros de auditoría</td></tr>';
        document.getElementById('auditResultsInfo').textContent = 'Sin resultados';
        document.getElementById('auditPagination').innerHTML = '';
        return;
    }
    
    tbody.innerHTML = logs.map(log => {
        const opInfo = operationLabels[log.operation] || { 
            label: log.operation, 
            badge: 'secondary', 
            icon: 'circle' 
        };
        
        const date = new Date(log.timestamp);
        const formattedDate = date.toLocaleDateString('es-ES');
        const formattedTime = date.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' });
        
        const userName = log.user_info?.name || log.user_id || 'Sistema';
        const userRole = log.user_info?.role || '';
        
        // Iconos de rol
        const roleIcons = {
            'owner': '👑',
            'primary_admin': '🛡️',
            'admin': '⚙️',
            'editor': '✏️',
            'driver': '🚗'
        };
        const roleIcon = roleIcons[userRole.toLowerCase()] || '👤';
        
        // Formatear detalles de forma más legible
        let detailsHtml = '<span class="text-body-secondary">-</span>';
        
        if (log.details && Object.keys(log.details).length > 0) {
            const details = log.details;
            const chips = [];
            
            // Helper para crear badge con tooltip
            const badge = (color, icon, text, tooltip) => {
                return '<span class="badge text-bg-' + color + ' me-1" data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="' + tooltip.replace(/"/g, '&quot;') + '"><i class="bi bi-' + icon + ' me-1"></i>' + text + '</span>';
            };
            
            // Badge con borde para modo claro/oscuro
            const badgeOutline = (icon, text, tooltip) => {
                return '<span class="badge border text-body bg-body-secondary me-1" data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="' + tooltip.replace(/"/g, '&quot;') + '"><i class="bi bi-' + icon + ' me-1"></i>' + text + '</span>';
            };
            
            // Badge con popover para mostrar listas
            const badgePopover = (color, icon, text, title, content) => {
                const safeTitle = title.replace(/"/g, '&quot;');
                const safeContent = content.replace(/"/g, '&quot;');
                return '<span class="badge text-bg-' + color + ' me-1" style="cursor: pointer;" data-bs-toggle="popover" data-bs-trigger="hover focus" data-bs-placement="top" data-bs-html="true" data-bs-title="' + safeTitle + '" data-bs-content="' + safeContent + '"><i class="bi bi-' + icon + ' me-1"></i>' + text + '</span>';
            };
            
            // Diccionario de traducción de campos
            const fieldLabels = {
                'status': 'Estado',
                'completed_at': 'Fecha completado',
                'actual_cost': 'Costo real',
                'odometer_end': 'Kilometraje final',
                'odometer_start': 'Kilometraje inicial',
                'completion_notes': 'Notas de completado',
                'updated_at': 'Fecha actualización',
                'created_at': 'Fecha creación',
                'scheduled_date': 'Fecha programada',
                'description': 'Descripción',
                'type': 'Tipo',
                'provider': 'Proveedor',
                'estimated_cost': 'Costo estimado',
                'notes': 'Notas',
                'attachments': 'Adjuntos',
                'vehicle_id': 'Vehículo',
                'customer_name': 'Cliente',
                'responsible_name': 'Responsable',
                'destination': 'Destino',
                'departure_date': 'Fecha salida',
                'return_date': 'Fecha retorno',
                'km_start': 'Km inicial',
                'km_end': 'Km final',
                'fuel_start': 'Combustible inicial',
                'fuel_end': 'Combustible final',
                'total_cost': 'Costo total',
                'rental_price': 'Precio renta',
                'trip_type': 'Tipo de viaje',
                'active': 'Estado activo',
                'full_name': 'Nombre completo',
                'email': 'Correo electrónico',
                'phone': 'Teléfono',
                'role': 'Rol',
                'username': 'Usuario',
                'password': 'Contraseña',
                'profile_image': 'Imagen de perfil',
                'priority': 'Prioridad',
                'contact': 'Contacto',
                'area_id': 'Área',
                'estimated_duration': 'Duración estimada',
                'started_at': 'Fecha inicio',
                'return_datetime': 'Fecha retorno',
                'departure_datetime': 'Fecha salida',
                'return_odometer': 'Km retorno',
                'departure_odometer': 'Km salida'
            };
            
            // Función para traducir nombre de campo
            const translateField = (field) => fieldLabels[field] || field.replace(/_/g, ' ');
            
            // Vehículo - mostrar modelo y tooltip con marca + modelo
            if (details.vehicle_id) {
                let vehicleLabel = '';
                let vehicleTooltip = '';
                
                // Prioridad para label: model > plate > short ID
                if (details.vehicle_model) {
                    vehicleLabel = details.vehicle_model;
                    vehicleTooltip = (details.vehicle_brand ? details.vehicle_brand + ' ' : '') + details.vehicle_model;
                } else if (details.model) {
                    vehicleLabel = details.model;
                    vehicleTooltip = (details.brand ? details.brand + ' ' : '') + details.model;
                } else if (details.plate) {
                    vehicleLabel = details.plate;
                    vehicleTooltip = 'Placa: ' + details.plate;
                } else {
                    // No mostrar badge de vehículo si solo tenemos ID
                    vehicleLabel = '';
                }
                
                // Agregar placa al tooltip si existe y no es el label principal
                if (vehicleLabel && details.plate && vehicleLabel !== details.plate) {
                    vehicleTooltip += ' • Placa: ' + details.plate;
                }
                
                if (vehicleLabel) {
                    chips.push(badge('primary', 'car-front', vehicleLabel, vehicleTooltip));
                }
            }
            
            // Tipo de operación específica (rentas/viajes)
            if (details.trip_type) {
                const tripLabels = { 'rental': 'Renta', 'errand': 'Diligencia', 'other': 'Otro' };
                const tripIcons = { 'rental': 'currency-dollar', 'errand': 'briefcase', 'other': 'three-dots' };
                chips.push(badge('info', tripIcons[details.trip_type] || 'tag', tripLabels[details.trip_type] || details.trip_type, 'Tipo de viaje'));
            }
            
            // Tipo de mantenimiento
            if (details.type && !details.trip_type) {
                const typeLabels = { 'preventive': 'Preventivo', 'corrective': 'Correctivo', 'inspection': 'Inspección' };
                const typeIcons = { 'preventive': 'shield-check', 'corrective': 'wrench', 'inspection': 'search' };
                if (typeLabels[details.type]) {
                    chips.push(badge('info', typeIcons[details.type] || 'tag', typeLabels[details.type], 'Tipo de mantenimiento'));
                }
            }
            
            // Cliente o responsable
            if (details.customer_name || details.responsible_name) {
                const personName = details.customer_name || details.responsible_name;
                chips.push(badgeOutline('person', personName, 'Cliente/Responsable'));
            }
            
            // Destino
            if (details.destination) {
                const destText = details.destination.length > 20 ? details.destination.substring(0, 20) + '...' : details.destination;
                chips.push(badgeOutline('geo-alt', destText, 'Destino: ' + details.destination));
            }
            
            // Descripción del mantenimiento
            if (details.description) {
                const descText = details.description.length > 25 ? details.description.substring(0, 25) + '...' : details.description;
                chips.push(badgeOutline('card-text', descText, details.description));
            }
            
            // ========================================
            // OPERACIONES DE BACKUP
            // ========================================
            
            // Backup creado/subido
            if (details.backup_name || details.saved_as) {
                const backupName = details.backup_name || details.saved_as || '';
                const shortName = backupName.length > 20 ? backupName.substring(0, 20) + '...' : backupName;
                let tooltipText = 'Archivo: ' + backupName;
                if (details.backup_type) {
                    tooltipText += ' • Tipo: ' + (details.backup_type === 'full' ? 'Completo' : 'Datos');
                }
                if (details.total_size) {
                    tooltipText += ' • Tamaño: ' + formatBytes(details.total_size);
                }
                chips.push(badge('warning', 'file-earmark-zip', shortName, tooltipText));
            }
            
            // Tipo de backup
            if (details.backup_type && !details.backup_name && !details.saved_as) {
                const typeLabel = details.backup_type === 'full' ? 'Completo' : 'Datos';
                const typeIcon = details.backup_type === 'full' ? 'archive' : 'database';
                chips.push(badge('info', typeIcon, typeLabel, 'Tipo de backup'));
            }
            
            // Conteo de archivos en backup
            if (details.total_files_count || details.data_files_count) {
                const dataCount = details.data_files_count || 0;
                const uploadsCount = details.uploads_files_count || 0;
                const totalCount = details.total_files_count || (dataCount + uploadsCount);
                let tooltipParts = [];
                if (dataCount > 0) tooltipParts.push(dataCount + ' archivos de datos');
                if (uploadsCount > 0) tooltipParts.push(uploadsCount + ' archivos adjuntos');
                chips.push(badge('secondary', 'files', totalCount + ' archivos', tooltipParts.join(' • ') || 'Total de archivos'));
            }
            
            // Archivos restaurados
            if (details.files_count !== undefined && details.uploads_count !== undefined) {
                let tooltipText = details.files_count + ' datos, ' + details.uploads_count + ' adjuntos restaurados';
                chips.push(badge('success', 'arrow-repeat', (details.files_count + details.uploads_count) + ' restaurados', tooltipText));
            }
            
            // Backup file (restauración/descarga)
            if (details.backup_file && !details.backup_name) {
                const shortName = details.backup_file.length > 20 ? details.backup_file.substring(0, 20) + '...' : details.backup_file;
                chips.push(badge('warning', 'file-zip', shortName, 'Archivo: ' + details.backup_file));
            }
            
            // ========================================
            // OPERACIONES DE USUARIO
            // ========================================
            
            // Usuario afectado (para operaciones de usuarios)
            if (details.username) {
                let tooltipText = 'Usuario: ' + details.username;
                if (details.full_name) tooltipText += ' • Nombre: ' + details.full_name;
                if (details.email) tooltipText += ' • Email: ' + details.email;
                chips.push(badge('dark', 'person-badge', details.username, tooltipText));
            }
            
            // Nombre completo (si no hay username)
            if (details.full_name && !details.username) {
                chips.push(badgeOutline('person', details.full_name, 'Nombre del usuario'));
            }
            
            // Rol del usuario afectado
            if (details.role && !details.username) {
                const roleLabels = { 'owner': 'Propietario', 'primary_admin': 'Admin Principal', 'admin': 'Admin', 'editor': 'Editor', 'driver': 'Conductor', 'none': 'Sin rol' };
                chips.push(badge('secondary', 'shield', roleLabels[details.role] || details.role, 'Rol asignado'));
            }
            
            // ========================================
            // OPERACIONES DE SESIÓN
            // ========================================
            
            // Login/Logout
            if (details.login_time) {
                chips.push(badge('success', 'box-arrow-in-right', 'Ingreso', 'Fecha: ' + details.login_time));
            }
            if (details.logout_time) {
                chips.push(badge('secondary', 'box-arrow-right', 'Salida', 'Fecha: ' + details.logout_time));
            }
            
            // Método de autenticación
            if (details.auth_method) {
                const methodLabels = { 'password': 'Contraseña', 'remember': 'Recordar sesión', 'qr': 'Código QR' };
                chips.push(badgeOutline('key', methodLabels[details.auth_method] || details.auth_method, 'Método de autenticación'));
            }
            
            // ========================================
            // OPERACIONES DE RESET/SISTEMA
            // ========================================
            
            // Reset de aplicación
            if (details.deleted_files_count !== undefined) {
                let tooltipText = details.deleted_files_count + ' archivos eliminados';
                if (details.deleted_dirs_count) tooltipText += ', ' + details.deleted_dirs_count + ' carpetas';
                if (details.errors_count) tooltipText += ', ' + details.errors_count + ' errores';
                chips.push(badge('danger', 'trash', details.deleted_files_count + ' eliminados', tooltipText));
            }
            
            // Elementos preservados en reset
            if (details.preserved && Array.isArray(details.preserved)) {
                let popoverContent = '<ul class=&quot;list-unstyled mb-0 small&quot;>';
                details.preserved.forEach(item => {
                    popoverContent += '<li><i class=&quot;bi bi-check-circle text-success me-1&quot;></i>' + item + '</li>';
                });
                popoverContent += '</ul>';
                chips.push(badgePopover('success', 'shield-check', details.preserved.length + ' preservados', '<i class=&quot;bi bi-folder-check me-1&quot;></i>Archivos preservados', popoverContent));
            }
            
            // ========================================
            // OPERACIONES DE ÁREA
            // ========================================
            
            // Área
            if (details.area_name) {
                chips.push(badge('info', 'diagram-3', details.area_name, 'Área organizacional'));
            }
            
            // Transferencia de vehículo entre áreas
            if (details.from_area && details.to_area) {
                chips.push(badge('warning', 'arrow-left-right', details.from_area + ' → ' + details.to_area, 'Transferencia entre áreas'));
            }
            
            // ========================================
            // KILOMETRAJE Y COSTOS
            // ========================================
            if (details.km_traveled) {
                chips.push(badge('secondary', 'speedometer2', details.km_traveled + ' km', 'Kilometraje recorrido'));
            }
            
            // Kilometraje inicio/fin
            if (details.km_start && details.km_end) {
                chips.push(badge('secondary', 'arrow-left-right', details.km_start + ' → ' + details.km_end, 'Kilometraje: inicio → fin'));
            }
            
            // Costo
            if (details.total_cost) {
                chips.push(badge('success', 'cash', '$' + parseFloat(details.total_cost).toFixed(2), 'Costo total'));
            }
            
            // Costo del mantenimiento (actual_cost o cost)
            if (details.actual_cost && !details.total_cost) {
                chips.push(badge('success', 'cash', '$' + parseFloat(details.actual_cost).toFixed(2), 'Costo real'));
            } else if (details.cost && !details.total_cost && !details.actual_cost) {
                chips.push(badge('success', 'cash', '$' + parseFloat(details.cost).toFixed(2), 'Costo'));
            }
            
            // Taller/Proveedor
            if (details.provider) {
                chips.push(badgeOutline('building', details.provider, 'Proveedor/Taller'));
            }
            
            // Cambios realizados - con popover mostrando lista detallada
            if (details.changes && Array.isArray(details.changes) && details.changes.length > 0) {
                const translatedChanges = details.changes.map(field => translateField(field));
                // Crear lista HTML para el popover
                let popoverContent = '<ul class=&quot;list-unstyled mb-0 small&quot;>';
                translatedChanges.forEach(field => {
                    popoverContent += '<li><i class=&quot;bi bi-check2 text-success me-1&quot;></i>' + field + '</li>';
                });
                popoverContent += '</ul>';
                chips.push(badgePopover('warning', 'pencil-square', details.changes.length + ' cambio(s)', '<i class=&quot;bi bi-list-check me-1&quot;></i>Campos modificados', popoverContent));
            }
            
            // Estado nuevo (para cambios de estado)
            if (details.new_status) {
                const statusLabels = { 'scheduled': 'Programado', 'in_progress': 'En progreso', 'completed': 'Completado', 'cancelled': 'Cancelado' };
                const statusColors = { 'scheduled': 'info', 'in_progress': 'warning', 'completed': 'success', 'cancelled': 'danger' };
                chips.push(badge(statusColors[details.new_status] || 'secondary', 'arrow-right-circle', statusLabels[details.new_status] || details.new_status, 'Nuevo estado'));
            }
            
            // Prioridad
            if (details.priority) {
                const priorityLabels = { 'high': 'Alta', 'medium': 'Media', 'low': 'Baja' };
                const priorityColors = { 'high': 'danger', 'medium': 'warning', 'low': 'info' };
                chips.push(badge(priorityColors[details.priority] || 'secondary', 'flag', priorityLabels[details.priority] || details.priority, 'Prioridad'));
            }
            
            // Acción específica (para logs genéricos)
            if (details.action && !details.trip_type && !details.type) {
                const actionLabels = { 
                    'upload': 'Subido', 
                    'download': 'Descargado',
                    'create': 'Creado',
                    'update': 'Actualizado',
                    'delete': 'Eliminado'
                };
                if (actionLabels[details.action]) {
                    chips.push(badgeOutline('gear', actionLabels[details.action], 'Acción realizada'));
                }
            }
            
            // ID del objetivo (solo si no hay otra información más útil)
            if (log.target_id && chips.length === 0) {
                chips.push('<span class="badge border text-body-secondary bg-body-tertiary me-1 small" data-bs-toggle="tooltip" data-bs-title="ID del registro">ID: ' + log.target_id.substring(0, 8) + '...</span>');
            }
            
            if (chips.length > 0) {
                detailsHtml = '<div class="d-flex flex-wrap gap-1">' + chips.join('') + '</div>';
            }
        }
        
        // Construir fila HTML
        let row = '<tr class="align-middle">';
        row += '<td><div class="d-flex flex-column"><span class="fw-medium">' + formattedDate + '</span>';
        row += '<small class="text-body-secondary"><i class="bi bi-clock me-1"></i>' + formattedTime + '</small></div></td>';
        row += '<td><div class="d-flex align-items-center gap-2">';
        row += '<div class="avatar-sm bg-body-secondary rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">';
        row += '<span>' + roleIcon + '</span></div>';
        row += '<div><span class="fw-medium d-block">' + userName + '</span>';
        if (userRole) {
            row += '<small class="text-body-secondary text-capitalize">' + userRole.replace('_', ' ') + '</small>';
        }
        row += '</div></div></td>';
        row += '<td><span class="badge text-bg-' + opInfo.badge + ' d-inline-flex align-items-center gap-1">';
        row += '<i class="bi bi-' + opInfo.icon + '"></i><span>' + opInfo.label + '</span></span></td>';
        row += '<td>' + detailsHtml + '</td>';
        row += '<td><code class="small bg-body-secondary px-2 py-1 rounded text-body">' + (log.ip_address || '-') + '</code></td>';
        row += '</tr>';
        
        return row;
    }).join('');
    
    // Reinicializar tooltips de Bootstrap
    const tooltipElements = tbody.querySelectorAll('[data-bs-toggle="tooltip"]');
    tooltipElements.forEach(el => {
        // Destruir tooltip existente si hay
        const existingTooltip = bootstrap.Tooltip.getInstance(el);
        if (existingTooltip) existingTooltip.dispose();
        // Crear nuevo tooltip
        new bootstrap.Tooltip(el);
    });
    
    // Reinicializar popovers de Bootstrap
    const popoverElements = tbody.querySelectorAll('[data-bs-toggle="popover"]');
    popoverElements.forEach(el => {
        // Destruir popover existente si hay
        const existingPopover = bootstrap.Popover.getInstance(el);
        if (existingPopover) existingPopover.dispose();
        // Crear nuevo popover con opciones personalizadas
        new bootstrap.Popover(el, {
            container: 'body',
            customClass: 'audit-popover'
        });
    });
    
    // Actualizar info de resultados
    const start = (pagination.current_page - 1) * pagination.per_page + 1;
    const end = Math.min(pagination.current_page * pagination.per_page, pagination.total_items);
    document.getElementById('auditResultsInfo').textContent = 
        'Mostrando ' + start + '-' + end + ' de ' + pagination.total_items + ' registros';
    
    // Renderizar paginación
    renderAuditPagination(pagination);
}

// Renderizar paginación
function renderAuditPagination(pagination) {
    const container = document.getElementById('auditPagination');
    
    if (pagination.total_pages <= 1) {
        container.innerHTML = '';
        return;
    }
    
    let html = '';
    
    // Botón anterior
    html += `
        <li class="page-item ${pagination.current_page === 1 ? 'disabled' : ''}">
            <a class="page-link" href="#" onclick="loadAuditLogs(${pagination.current_page - 1}); return false;">
                <i class="bi bi-chevron-left"></i>
            </a>
        </li>`;
    
    // Páginas
    const startPage = Math.max(1, pagination.current_page - 2);
    const endPage = Math.min(pagination.total_pages, pagination.current_page + 2);
    
    if (startPage > 1) {
        html += `<li class="page-item"><a class="page-link" href="#" onclick="loadAuditLogs(1); return false;">1</a></li>`;
        if (startPage > 2) {
            html += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
        }
    }
    
    for (let i = startPage; i <= endPage; i++) {
        html += `
            <li class="page-item ${i === pagination.current_page ? 'active' : ''}">
                <a class="page-link" href="#" onclick="loadAuditLogs(${i}); return false;">${i}</a>
            </li>`;
    }
    
    if (endPage < pagination.total_pages) {
        if (endPage < pagination.total_pages - 1) {
            html += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
        }
        html += `<li class="page-item"><a class="page-link" href="#" onclick="loadAuditLogs(${pagination.total_pages}); return false;">${pagination.total_pages}</a></li>`;
    }
    
    // Botón siguiente
    html += `
        <li class="page-item ${pagination.current_page >= pagination.total_pages ? 'disabled' : ''}">
            <a class="page-link" href="#" onclick="loadAuditLogs(${pagination.current_page + 1}); return false;">
                <i class="bi bi-chevron-right"></i>
            </a>
        </li>`;
    
    container.innerHTML = html;
}

// Cargar resumen de auditoría
async function loadAuditSummary() {
    try {
        const today = new Date().toISOString().split('T')[0];
        
        const formData = new FormData();
        formData.append('action', 'summary');
        
        const response = await fetch(`${baseUrl}/api/audit.php`, {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success && data.summary) {
            document.getElementById('auditTotalLogs').textContent = data.summary.total_logs || 0;
            
            // Usuarios activos (cantidad de usuarios únicos)
            const uniqueUsers = Object.keys(data.summary.by_user || {}).length;
            document.getElementById('auditActiveUsers').textContent = uniqueUsers;
            
            // Operaciones de hoy (hacer otra petición con filtro)
            loadTodayOperations();
        }
        
        // Cargar última entrada
        const logsResponse = await fetch(`${baseUrl}/api/audit.php`, {
            method: 'POST',
            body: new URLSearchParams({ action: 'list', per_page: 1 })
        });
        
        const logsData = await logsResponse.json();
        
        if (logsData.success && logsData.logs && logsData.logs.length > 0) {
            const lastDate = new Date(logsData.logs[0].timestamp);
            document.getElementById('auditLastEntry').textContent = 
                lastDate.toLocaleDateString('es-ES', { day: '2-digit', month: '2-digit' }) + ' ' +
                lastDate.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' });
        }
        
    } catch (error) {
        console.error('Error al cargar resumen:', error);
    }
}

// Cargar operaciones de hoy
async function loadTodayOperations() {
    try {
        const today = new Date().toISOString().split('T')[0];
        
        const formData = new FormData();
        formData.append('action', 'list');
        formData.append('date_from', today);
        formData.append('date_to', today);
        formData.append('per_page', 1);
        
        const response = await fetch(`${baseUrl}/api/audit.php`, {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success && data.pagination) {
            document.getElementById('auditTodayOps').textContent = data.pagination.total_items || 0;
        }
    } catch (error) {
        console.error('Error:', error);
    }
}

// Aplicar filtros
document.getElementById('btnApplyFilters')?.addEventListener('click', function() {
    loadAuditLogs(1);
});

// Limpiar filtros
document.getElementById('btnClearFilters')?.addEventListener('click', function() {
    document.getElementById('filterOperation').value = '';
    document.getElementById('filterUser').value = '';
    document.getElementById('filterDateFrom').value = '';
    document.getElementById('filterDateTo').value = '';
    document.getElementById('filterIp').value = '';
    loadAuditLogs(1);
});

// Refrescar
document.getElementById('btnRefreshAudit')?.addEventListener('click', function() {
    loadAuditLogs(auditCurrentPage);
    loadAuditSummary();
});

// Exportar CSV
document.getElementById('btnExportAudit')?.addEventListener('click', async function() {
    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Exportando...';
    
    try {
        const filters = {
            action: 'export',
            operation: document.getElementById('filterOperation')?.value || '',
            user_id: document.getElementById('filterUser')?.value || '',
            date_from: document.getElementById('filterDateFrom')?.value || '',
            date_to: document.getElementById('filterDateTo')?.value || ''
        };
        
        const formData = new FormData();
        Object.keys(filters).forEach(key => formData.append(key, filters[key]));
        
        const response = await fetch(`${baseUrl}/api/audit.php`, {
            method: 'POST',
            body: formData
        });
        
        if (response.headers.get('content-type')?.includes('text/csv')) {
            const blob = await response.blob();
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `audit_log_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            window.URL.revokeObjectURL(url);
            a.remove();
            showToast('Archivo CSV descargado', 'success');
        } else {
            const data = await response.json();
            showToast(data.message || 'No hay datos para exportar', 'warning');
        }
    } catch (error) {
        showToast('Error al exportar', 'danger');
        console.error(error);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-download me-1"></i>Exportar CSV';
    }
});

// Mostrar modal de limpieza
document.getElementById('btnCleanupAudit')?.addEventListener('click', function() {
    new bootstrap.Modal(document.getElementById('cleanupAuditModal')).show();
});

// Confirmar limpieza
document.getElementById('btnConfirmCleanupAudit')?.addEventListener('click', async function() {
    const daysToKeep = document.getElementById('auditKeepDays').value;
    const btn = this;
    
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Limpiando...';
    
    try {
        const formData = new FormData();
        formData.append('action', 'cleanup');
        formData.append('days_to_keep', daysToKeep);
        
        const response = await fetch(`${baseUrl}/api/audit.php`, {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            bootstrap.Modal.getInstance(document.getElementById('cleanupAuditModal')).hide();
            showToast(`Limpieza completada: ${data.removed_count} registros eliminados`, 'success');
            loadAuditLogs(1);
            loadAuditSummary();
        } else {
            showToast(data.message || 'Error al limpiar', 'danger');
        }
    } catch (error) {
        showToast('Error de conexión', 'danger');
        console.error(error);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-trash3 me-2"></i>Limpiar Logs';
    }
});
</script>
<?php endif; ?>
