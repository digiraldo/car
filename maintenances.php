<?php
/**
 * maintenances.php - Vista Simplificada de Mantenimientos
 *
 * Pantalla simplificada para consulta rapida de mantenimientos.
 * El registro y la gestion operativa se realizan desde rentals.php
 * mediante el modal unico de salidas (trip_type = maintenance).
 */
require_once __DIR__ . '/config.php';

Middleware::requireAuth();
Middleware::requireAreaSelection();

$userId = Middleware::getUserId();
$isOwner = Middleware::isOwner();
$selectedAreaId = $_SESSION['selected_area_id'] ?? null;
$selectedArea = Middleware::getSelectedArea();
$selectedAreaName = $selectedArea ? $selectedArea['name'] : 'Todas las areas';

$contextualRole = Middleware::getUserRoleInSelectedArea();
$canManage = Middleware::canManageMaintenances();
$canCreate = $canManage;

$rentalManager = new RentalManager();
$vehicleManager = new VehicleManager();
$areaManager = new AreaManager();

if ($selectedAreaId) {
    $accessibleVehicleIds = $areaManager->getVehicleIds($selectedAreaId);
} else {
    $accessibleVehicleIds = Middleware::getUserVehicleIds();
}

$allMaintenances = $rentalManager->getByTripType('maintenance');

if (!($isOwner && !$selectedAreaId)) {
    $maintenances = array_values(array_filter($allMaintenances, function($m) use ($accessibleVehicleIds) {
        return in_array($m['vehicle_id'] ?? '', $accessibleVehicleIds);
    }));
} else {
    $maintenances = $allMaintenances;
}

$availableVehicles = [];
foreach ($accessibleVehicleIds as $vehicleId) {
    $vehicle = $vehicleManager->getById($vehicleId);
    if ($vehicle && ($vehicle['status'] ?? 'available') === 'available') {
        $availableVehicles[] = $vehicle;
    }
}

$maintenanceSubtypes = RentalManager::getMaintenanceSubtypes();
$maintenancePriorities = RentalManager::getMaintenancePriorities();
$rentalStatuses = RentalManager::getRentalStatuses();

foreach ($maintenances as $idx => $maintenance) {
    $vehicle = $vehicleManager->getById($maintenance['vehicle_id'] ?? '');
    $area = null;

    if ($vehicle && !empty($vehicle['area_id'])) {
        $area = $areaManager->getById($vehicle['area_id']);
    }

    $subtype = $maintenance['maintenance']['subtype'] ?? 'corrective';
    $priority = $maintenance['maintenance']['priority'] ?? 'medium';
    $status = $maintenance['status'] ?? 'in_progress';

    $maintenances[$idx]['vehicle_display'] = $vehicle
        ? trim(($vehicle['brand'] ?? '') . ' ' . ($vehicle['model'] ?? '')) . ' (' . ($vehicle['plate'] ?? 'N/A') . ')'
        : 'Vehiculo no encontrado';

    $maintenances[$idx]['area_name'] = $area['name'] ?? 'Sin area';
    $maintenances[$idx]['area_color'] = $area['color'] ?? '#6c757d';

    $maintenances[$idx]['subtype'] = $subtype;
    $maintenances[$idx]['subtype_label'] = $maintenanceSubtypes[$subtype]['label'] ?? $subtype;

    $maintenances[$idx]['priority'] = $priority;
    $maintenances[$idx]['priority_label'] = $maintenancePriorities[$priority]['label'] ?? $priority;

    $maintenances[$idx]['status_label'] = $rentalStatuses[$status]['label'] ?? $status;
    $maintenances[$idx]['status_color'] = $rentalStatuses[$status]['color'] ?? 'secondary';

    $maintenances[$idx]['description'] = $maintenance['maintenance']['description'] ?? '';
    $maintenances[$idx]['provider'] = $maintenance['maintenance']['provider'] ?? '';
    $maintenances[$idx]['estimated_cost'] = (float)($maintenance['maintenance']['estimated_cost'] ?? 0);
    $maintenances[$idx]['actual_cost'] = (float)($maintenance['maintenance']['actual_cost'] ?? 0);
    $maintenances[$idx]['departure_datetime'] = $maintenance['departure']['datetime'] ?? $maintenance['departure_datetime'] ?? null;
    $maintenances[$idx]['return_datetime'] = $maintenance['return']['datetime'] ?? $maintenance['return_datetime'] ?? null;

    $attachmentsRaw = $maintenance['maintenance']['attachments'] ?? ($maintenance['attachments'] ?? []);
    if (!is_array($attachmentsRaw)) {
        $attachmentsRaw = [];
    }

    $attachments = [];
    foreach ($attachmentsRaw as $attachment) {
        if (is_string($attachment) && $attachment !== '') {
            $attachments[] = [
                'path' => $attachment,
                'original_name' => basename($attachment),
                'type' => '',
                'size' => 0
            ];
            continue;
        }

        if (is_array($attachment) && !empty($attachment['path'])) {
            $attachments[] = [
                'path' => $attachment['path'],
                'original_name' => $attachment['original_name'] ?? basename($attachment['path']),
                'type' => $attachment['type'] ?? '',
                'size' => (int)($attachment['size'] ?? 0)
            ];
        }
    }

    $maintenances[$idx]['attachments'] = $attachments;
    $maintenances[$idx]['attachments_count'] = count($attachments);

    $currentMileage = (int)($vehicle['mileage'] ?? 0);
    $dueMin = $maintenance['maintenance']['next_service_due_odometer_min'] ?? null;
    $dueMax = $maintenance['maintenance']['next_service_due_odometer_max'] ?? null;
    $maintenances[$idx]['next_due_min'] = $dueMin !== null ? (int)$dueMin : null;
    $maintenances[$idx]['next_due_max'] = $dueMax !== null ? (int)$dueMax : null;
    $maintenances[$idx]['current_mileage'] = $currentMileage;

    $statusKm = 'none';
    if ($maintenances[$idx]['next_due_max'] !== null && $currentMileage >= $maintenances[$idx]['next_due_max']) {
        $statusKm = 'overdue';
    } elseif ($maintenances[$idx]['next_due_min'] !== null && $currentMileage >= $maintenances[$idx]['next_due_min']) {
        $statusKm = 'due';
    }
    $maintenances[$idx]['next_due_status'] = $statusKm;
}

usort($maintenances, function($a, $b) {
    $aDate = RentalManager::parseDateToTimestamp($a['departure_datetime'] ?? null);
    $bDate = RentalManager::parseDateToTimestamp($b['departure_datetime'] ?? null);
    return $bDate <=> $aDate;
});

$stats = [
    'total' => count($maintenances),
    'in_progress' => count(array_filter($maintenances, fn($m) => ($m['status'] ?? '') === 'in_progress')),
    'returned' => count(array_filter($maintenances, fn($m) => ($m['status'] ?? '') === 'returned')),
    'cancelled' => count(array_filter($maintenances, fn($m) => ($m['status'] ?? '') === 'cancelled'))
];

$pageTitle = 'Mantenimientos';
include ROOT_PATH . '/views/layout/header.php';
?>

<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h1 class="h3 mb-0">
                <i class="bi bi-tools me-2"></i>Mantenimientos
            </h1>
            <p class="text-muted mb-0">
                <?php if ($selectedAreaId): ?>
                    Area: <strong><?= htmlspecialchars($selectedAreaName) ?></strong>
                <?php else: ?>
                    Mostrando todas las areas
                <?php endif; ?>
                <span class="badge bg-secondary ms-2"><?= count($maintenances) ?> registro(s)</span>
            </p>
        </div>

        <div class="d-flex gap-2">
            <a href="rentals.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left-right me-2"></i>Ver Salidas
            </a>
            <?php if ($canCreate && !empty($availableVehicles)): ?>
            <a href="rentals.php?action=new&type=maintenance" class="btn btn-warning">
                <i class="bi bi-plus-circle me-2"></i>Registrar Mantenimiento
            </a>
            <?php elseif ($canCreate): ?>
            <button type="button" class="btn btn-secondary" disabled title="No hay vehiculos disponibles para registrar mantenimiento.">
                <i class="bi bi-plus-circle me-2"></i>Registrar Mantenimiento
            </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="alert alert-info mb-4">
        <i class="bi bi-info-circle me-2"></i>
        Esta pantalla fue simplificada a modo consulta. El alta y cierre de mantenimientos se realiza en
        <a href="rentals.php" class="alert-link">Salidas</a> usando el tipo <strong>Mantenimiento/Reparacion</strong>.
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <div class="h3 mb-0 text-primary"><?= $stats['total'] ?></div>
                    <small class="text-muted">Total</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <div class="h3 mb-0 text-warning"><?= $stats['in_progress'] ?></div>
                    <small class="text-muted">En progreso</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <div class="h3 mb-0 text-success"><?= $stats['returned'] ?></div>
                    <small class="text-muted">Completados</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <div class="h3 mb-0 text-secondary"><?= $stats['cancelled'] ?></div>
                    <small class="text-muted">Cancelados</small>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <?php if (empty($maintenances)): ?>
                <div class="text-center py-5">
                    <i class="bi bi-tools fs-1 text-muted d-block mb-3"></i>
                    <h5 class="text-muted">No hay mantenimientos registrados</h5>
                    <p class="text-muted mb-3">Crea el primero desde el modulo unificado de Salidas.</p>
                    <?php if ($canCreate && !empty($availableVehicles)): ?>
                    <a href="rentals.php?action=new&type=maintenance" class="btn btn-warning">
                        <i class="bi bi-plus-circle me-2"></i>Registrar Mantenimiento
                    </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table id="maintenancesTable" class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Vehiculo</th>
                                <th>Tipo</th>
                                <th>Descripcion</th>
                                <th>Taller/Proveedor</th>
                                <th>Próximo por Km</th>
                                <th>Costo</th>
                                <th>Recibos</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($maintenances as $m): ?>
                            <?php
                            $maintenanceDepartureRaw = $m['departure_datetime'] ?? null;
                            $maintenanceDepartureTs = RentalManager::parseDateToTimestamp($maintenanceDepartureRaw);
                            $maintenanceDepartureFormatted = RentalManager::formatDateForDisplay($maintenanceDepartureRaw);
                            ?>
                            <tr>
                                <td data-order="<?= (int)$maintenanceDepartureTs ?>">
                                    <?= htmlspecialchars($maintenanceDepartureFormatted) ?>
                                </td>
                                <td>
                                    <div><?= htmlspecialchars($m['vehicle_display']) ?></div>
                                    <small class="text-muted">
                                        <span class="badge" style="background-color: <?= htmlspecialchars($m['area_color']) ?>;">
                                            <?= htmlspecialchars($m['area_name']) ?>
                                        </span>
                                    </small>
                                </td>
                                <td>
                                    <span class="badge bg-warning text-dark"><?= htmlspecialchars($m['subtype_label']) ?></span>
                                    <br>
                                    <small class="text-muted">Prioridad: <?= htmlspecialchars($m['priority_label']) ?></small>
                                </td>
                                <td style="max-width: 320px;">
                                    <span title="<?= htmlspecialchars($m['description']) ?>">
                                        <?= htmlspecialchars($m['description'] ?: '-') ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($m['provider'] ?: '-') ?></td>
                                <td>
                                    <?php if ($m['next_due_min'] !== null || $m['next_due_max'] !== null): ?>
                                        <?php if ($m['next_due_status'] === 'overdue'): ?>
                                            <span class="badge bg-danger">Vencido por km</span>
                                        <?php elseif ($m['next_due_status'] === 'due'): ?>
                                            <span class="badge bg-warning text-dark">Dentro de rango</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Programado</span>
                                        <?php endif; ?>
                                        <br>
                                        <small class="text-muted">
                                            <?= $m['next_due_min'] !== null ? number_format($m['next_due_min']) : '-' ?>
                                            -
                                            <?= $m['next_due_max'] !== null ? number_format($m['next_due_max']) : '-' ?> km
                                        </small>
                                        <br>
                                        <small class="text-muted">Actual: <?= number_format($m['current_mileage']) ?> km</small>
                                    <?php else: ?>
                                        <span class="text-muted">Sin definir</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (($m['actual_cost'] ?? 0) > 0): ?>
                                        <strong>$<?= number_format($m['actual_cost'], 2) ?></strong>
                                        <br><small class="text-muted">Real</small>
                                    <?php else: ?>
                                        $<?= number_format($m['estimated_cost'] ?? 0, 2) ?>
                                        <br><small class="text-muted">Estimado</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (($m['attachments_count'] ?? 0) > 0): ?>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-primary"
                                            data-attachments="<?= htmlspecialchars(json_encode($m['attachments'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
                                            data-vehicle="<?= htmlspecialchars($m['vehicle_display'], ENT_QUOTES, 'UTF-8') ?>"
                                            onclick="openReceiptsModal(this)">
                                            <i class="bi bi-receipt-cutoff me-1"></i>
                                            Ver (<?= (int)$m['attachments_count'] ?>)
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted">Sin recibos</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?= htmlspecialchars($m['status_color']) ?>">
                                        <?= htmlspecialchars($m['status_label']) ?>
                                    </span>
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

<div class="modal fade" id="receiptsModal" tabindex="-1" aria-labelledby="receiptsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="receiptsModalLabel">
                    <i class="bi bi-receipt-cutoff me-2"></i>Recibos del mantenimiento
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-3" id="receiptsModalVehicle"></p>
                <div id="receiptsModalList"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
const baseUrl = <?= json_encode(BASE_URL) ?>;

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function encodePath(path) {
    return String(path || '')
        .split('/')
        .map(part => encodeURIComponent(part))
        .join('/');
}

function isImageAttachment(type, path) {
    if (String(type || '').startsWith('image/')) {
        return true;
    }

    return /\.(jpg|jpeg|png|gif|webp)$/i.test(String(path || ''));
}

function openReceiptsModal(button) {
    let attachments = [];

    try {
        attachments = JSON.parse(button.dataset.attachments || '[]');
    } catch (error) {
        attachments = [];
    }

    const vehicleText = button.dataset.vehicle || '';
    const vehicleEl = document.getElementById('receiptsModalVehicle');
    const listEl = document.getElementById('receiptsModalList');

    vehicleEl.innerHTML = vehicleText ? `<strong>Vehiculo:</strong> ${escapeHtml(vehicleText)}` : '';

    if (!attachments.length) {
        listEl.innerHTML = '<p class="text-muted mb-0">No hay recibos disponibles para este mantenimiento.</p>';
    } else {
        listEl.innerHTML = attachments.map((item) => {
            const path = String(item.path || '');
            const name = String(item.original_name || path.split('/').pop() || 'Archivo');
            const type = String(item.type || '');
            const url = `${baseUrl}/${encodePath(path)}`;

            if (isImageAttachment(type, path)) {
                return `
                    <div class="card border-0 shadow-sm mb-3">
                        <div class="card-body">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <strong class="text-break">${escapeHtml(name)}</strong>
                                <a href="${url}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-box-arrow-up-right me-1"></i>Abrir
                                </a>
                            </div>
                            <img src="${url}" alt="${escapeHtml(name)}" class="img-fluid rounded border" loading="lazy">
                        </div>
                    </div>
                `;
            }

            return `
                <a href="${url}" target="_blank" rel="noopener" class="list-group-item list-group-item-action d-flex align-items-center justify-content-between mb-2 rounded border">
                    <span class="text-break pe-3"><i class="bi bi-file-earmark-text me-2"></i>${escapeHtml(name)}</span>
                    <span class="badge bg-light text-dark border">Abrir</span>
                </a>
            `;
        }).join('');
    }

    const modalElement = document.getElementById('receiptsModal');
    const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    modal.show();
}

document.addEventListener('DOMContentLoaded', function () {
    if (typeof DataTable !== 'undefined' && document.getElementById('maintenancesTable')) {
        new DataTable('#maintenancesTable', {
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            },
            pageLength: 25,
            order: [[0, 'desc']]
        });
    }
});
</script>

<?php include ROOT_PATH . '/views/layout/footer.php'; ?>
